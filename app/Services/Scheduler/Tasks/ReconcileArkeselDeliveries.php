<?php

declare(strict_types=1);

namespace App\Services\Scheduler\Tasks;

use App\Jobs\ReconcileArkeselDeliveries as ReconcileArkeselDeliveriesJob;
use App\Models\BroadcastDelivery;
use App\Services\Scheduler\SchedulerTask;
use App\Services\Scheduler\TaskResult;
use Carbon\CarbonImmutable;

final class ReconcileArkeselDeliveries implements SchedulerTask
{
    public function name(): string
    {
        return 'reconcile_arkesel';
    }

    public function isDue(): bool
    {
        return BroadcastDelivery::query()
            ->where('channel', 'sms')
            ->whereIn('status', [BroadcastDelivery::STATUS_SENT, BroadcastDelivery::STATUS_SENDING])
            ->whereNotNull('provider_message_id')
            ->where('updated_at', '<=', now()->subMinutes(10))
            ->exists();
    }

    public function run(CarbonImmutable $deadline): TaskResult
    {
        $result = new TaskResult();
        if (!$this->isDue()) {
            return $result;
        }

        ReconcileArkeselDeliveriesJob::dispatchSync();
        $result->add('dispatched', 1);

        return $result;
    }
}
