<?php

declare(strict_types=1);

namespace App\Exports;

use App\Enums\OrderStatus;
use App\Models\Attendee;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Orders/registrations export (one row per order) with explicit payment-status filtering/sorting.
 * Scoped to organisation, optionally event, and always to the actor's zone when zone-bound.
 */
final class RegistrationRoster
{
    /**
     * @var list<string>
     */
    public const array COLUMNS = [
        'Order Reference',
        'Verification Code',
        'Payment Status',
        'Amount Paid (GHS)',
        'Amount Due (GHS)',
        'Gross Amount (GHS)',
        'Currency',
        'Zone',
        'Ticket Type',
        'Quantity',
        'Customer Name',
        'Customer Email',
        'Customer Phone',
        'Registered At',
        'Paid At',
        'Check-in Status',
        'Event',
    ];

    public function __construct(
        public readonly int $organizationId,
        public readonly ?int $zoneId,
        public readonly ?int $eventId,
        public readonly string $paymentStatus = 'all',
        public readonly string $sortBy = 'registered_desc',
    ) {}

    /**
     * @return Builder<Order>
     */
    public function query(): Builder
    {
        $eventId = $this->eventId;
        $status = $this->normalizeStatus($this->paymentStatus);

        $query = Order::query()
            ->with(['subdivision', 'attendees.ticketType.event'])
            ->where('organization_id', $this->organizationId)
            ->when($this->zoneId, static fn(Builder $q, int $zone) => $q->where('subdivision_id', $zone))
            ->when($eventId !== null, static function (Builder $q) use ($eventId): void {
                $ticketTypeIds = \App\Models\TicketType::query()->where('event_id', $eventId)->pluck('id')->all();

                $q->where(function (Builder $inner) use ($eventId, $ticketTypeIds): void {
                    $inner->whereHas('attendees.ticketType', static fn(Builder $t) => $t->where('event_id', $eventId));

                    if ($ticketTypeIds !== []) {
                        $inner->orWhere(function (Builder $meta) use ($ticketTypeIds): void {
                            foreach (array_values($ticketTypeIds) as $index => $id) {
                                $method = $index === 0 ? 'where' : 'orWhere';
                                $meta->{$method}('metadata->ticket_type_id', (int) $id);
                                $meta->orWhere('metadata->ticket_type_id', (string) $id);
                            }
                        });
                    }
                });
            })
            ->when($status !== null, static fn(Builder $q) => $q->where('payment_status', $status));

        return $this->applySort($query);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return self::COLUMNS;
    }

    /**
     * @return array<string, string|int|float|null>
     */
    public function row(Order $order): array
    {
        $status = $order->payment_status;
        $isPaid = $status === OrderStatus::Paid;
        $isAwaiting = $status === OrderStatus::AwaitingPayment;
        $gross = round((float) $order->gross_amount, 2);
        $amountPaid = $isPaid ? $gross : 0.0;
        $amountDue = $isPaid ? 0.0 : $gross;
        $attendee = $order->attendees->first();
        $ticketType = $attendee?->ticketType;
        $event = $ticketType?->event;
        $checkedIn = $order->attendees->contains(static fn(Attendee $a): bool => $a->checked_in_at !== null);

        return [
            'Order Reference' => $order->reference,
            'Verification Code' => $isAwaiting ? $order->verification_code ?? '' : '',
            'Payment Status' => self::paymentStatusLabel($status),
            'Amount Paid (GHS)' => $amountPaid,
            'Amount Due (GHS)' => $amountDue,
            'Gross Amount (GHS)' => $gross,
            'Currency' => $order->currency,
            'Zone' => $order->subdivision->name ?? $attendee?->subdivision->name ?? 'No zone',
            'Ticket Type' => $ticketType->name ?? '',
            'Quantity' => $order->attendees->count(),
            'Customer Name' => $order->customer_name,
            'Customer Email' => $order->customer_email,
            'Customer Phone' => $order->customer_phone,
            'Registered At' => self::dateValue($order->created_at),
            'Paid At' => self::dateValue($order->paid_at),
            'Check-in Status' => $checkedIn ? 'Checked-In' : ($isPaid ? 'Not Checked In' : 'Not Issued'),
            'Event' => $event->title ?? '',
        ];
    }

    public static function paymentStatusLabel(?OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Paid => 'Paid',
            OrderStatus::AwaitingPayment => 'Awaiting Payment (Pay Later)',
            OrderStatus::Pending => 'Pending Payment',
            OrderStatus::RequiresReview => 'Requires Review',
            OrderStatus::Failed => 'Failed',
            OrderStatus::Cancelled => 'Cancelled',
            OrderStatus::Refunded => 'Refunded',
            default => 'Unknown',
        };
    }

    private static function dateValue(mixed $value): string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d H:i:s') : '';
    }

    private function normalizeStatus(string $status): ?OrderStatus
    {
        return match ($status) {
            'paid' => OrderStatus::Paid,
            'awaiting_payment' => OrderStatus::AwaitingPayment,
            'pending' => OrderStatus::Pending,
            'cancelled' => OrderStatus::Cancelled,
            'refunded' => OrderStatus::Refunded,
            'requires_review' => OrderStatus::RequiresReview,
            'failed' => OrderStatus::Failed,
            default => null,
        };
    }

    /**
     * @param Builder<Order> $query
     * @return Builder<Order>
     */
    private function applySort(Builder $query): Builder
    {
        return match ($this->sortBy) {
            'registered_asc' => $query->orderBy('created_at')->orderBy('id'),
            'amount_due_desc' => $query
                ->orderByRaw("CASE WHEN payment_status = 'paid' THEN 0 ELSE gross_amount END DESC")
                ->orderByDesc('created_at'),
            'status' => $query->orderBy('payment_status')->orderByDesc('created_at'),
            'zone' => $query
                ->leftJoin('subdivisions', 'subdivisions.id', '=', 'orders.subdivision_id')
                ->orderBy('subdivisions.name')
                ->select('orders.*'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };
    }
}
