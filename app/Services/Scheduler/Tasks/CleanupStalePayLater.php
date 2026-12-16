<?php

declare(strict_types=1);

namespace App\Services\Scheduler\Tasks;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Services\Scheduler\SchedulerTask;
use App\Services\Scheduler\TaskResult;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Cancels abandoned saved pay-later registrations that stayed awaiting payment past the configured TTL.
 * Only `awaiting_payment` pay-later orders of active organisations are touched; payment attempts and paid orders are
 * never changed. Runs in one bounded batch under a shared lock, like the other scheduled tasks.
 */
final class CleanupStalePayLater implements SchedulerTask
{
    public const string LOCK = 'payments:cleanup-pay-later';

    public function name(): string
    {
        return 'cleanup_pay_later';
    }

    public function isDue(): bool
    {
        return self::stale()->exists();
    }

    public function run(CarbonImmutable $deadline): TaskResult
    {
        $report = $this->cleanup($deadline, execute: true);
        $result = new TaskResult();

        if ($report['locked']) {
            $result->add('locked');

            return $result;
        }

        $result->add('cancelled', $report['cancelled']);
        if ($report['waiting'] > 0) {
            $result->add('waiting', $report['waiting']);
        }
        foreach ($report['errors'] as $error) {
            $result->error($error);
        }

        return $result;
    }

    /**
     * @return array{locked: bool, dry_run: bool, cancelled: int, waiting: int, errors: list<string>}
     */
    public function cleanup(CarbonImmutable $deadline, bool $execute = true, ?int $olderThanDays = null): array
    {
        $days = max(1, $olderThanDays ?? (int) config('payments.pay_later.stale_after_days', 30));
        $store = Cache::store((string) config('scheduler.lock_store'))->getStore();

        if (!$store instanceof LockProvider) {
            throw new RuntimeException('SCHEDULER_LOCK_STORE must support locks: use database or redis.');
        }

        $lock = $store->lock(self::LOCK, 600);

        if (!$lock->get()) {
            return [
                'locked' => true,
                'dry_run' => !$execute,
                'cancelled' => 0,
                'waiting' => 0,
                'errors' => [],
            ];
        }

        try {
            $batch = max(1, (int) config('scheduler.cleanup_pay_later.batch_size'));
            $orders = self::stale($days)->orderBy('created_at')->orderBy('id')->limit($batch)->get();
            $cancelled = 0;
            $waiting = 0;
            $errors = [];

            foreach ($orders as $index => $order) {
                if (CarbonImmutable::now()->greaterThanOrEqualTo($deadline)) {
                    $waiting = $orders->count() - $index;
                    break;
                }

                if (!$execute) {
                    $cancelled++;

                    continue;
                }

                try {
                    if (self::cancel((int) $order->getKey(), $days)) {
                        $cancelled++;
                    }
                } catch (Throwable $exception) {
                    Log::error('Could not cancel a stale pay-later registration; it is retried on the next run.', [
                        'task' => $this->name(),
                        'organization_id' => $order->organization_id,
                        'order_reference' => $order->reference,
                        'error' => $exception->getMessage(),
                    ]);
                    $errors[] = "order {$order->reference}: {$exception->getMessage()}";
                }
            }

            Log::info('Stale pay-later cleanup run.', [
                'task' => $this->name(),
                'execute' => $execute,
                'older_than_days' => $days,
                'cancelled' => $cancelled,
                'waiting' => $waiting,
                'errors' => count($errors),
            ]);

            return [
                'locked' => false,
                'dry_run' => !$execute,
                'cancelled' => $cancelled,
                'waiting' => $waiting,
                'errors' => $errors,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @return Builder<Order>
     */
    public static function stale(?int $olderThanDays = null): Builder
    {
        $days = max(1, $olderThanDays ?? (int) config('payments.pay_later.stale_after_days', 30));

        return Order::query()
            ->where('payment_status', OrderStatus::AwaitingPayment->value)
            ->where('metadata->registration_mode', 'pay_later')
            ->where('created_at', '<=', now()->subDays($days))
            ->whereIn('organization_id', Organization::activeIds());
    }

    private static function cancel(int $orderId, int $olderThanDays): bool
    {
        return DB::transaction(static function () use ($orderId, $olderThanDays): bool {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            if (
                $order === null
                || $order->payment_status !== OrderStatus::AwaitingPayment
                || ($order->metadata['registration_mode'] ?? null) !== 'pay_later'
                || $order->created_at === null
                || $order->created_at->greaterThan(now()->subDays($olderThanDays))
            ) {
                return false;
            }

            $order->forceFill(['payment_status' => OrderStatus::Cancelled])->save();

            return true;
        });
    }
}
