<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The unpaid people table behind every export format: the scoped query, the columns, and each row.
 *
 * The query comes straight from the Unpaid People page, so organisation scope, zone scope and the search
 * filter apply to both CSV and Excel downloads.
 */
final readonly class UnpaidPeopleRoster
{
    /**
     * @param Builder<Order> $query
     */
    public function __construct(
        private Builder $query,
        private string $zoneColumn,
    ) {}

    /**
     * @return Builder<Order>
     */
    public function query(): Builder
    {
        return $this->query;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Name',
            'Email',
            'Phone',
            $this->zoneColumn,
            'Qty',
            'Amount Due (GHS)',
            'Registered At',
            'Method',
            'Reference',
        ];
    }

    /**
     * @return array<string, string|int|float|null>
     */
    public function row(Order $order): array
    {
        $quantity = (int) data_get($order->metadata, 'quantity', 0) ?: (int) $order->attendees_count;

        return [
            'Name' => $order->customer_name,
            'Email' => $order->customer_email,
            'Phone' => $order->customer_phone,
            $this->zoneColumn => $order->subdivision !== null ? $order->subdivision->name : 'None',
            'Qty' => max(1, $quantity),
            'Amount Due (GHS)' => round((float) $order->gross_amount, 2),
            'Registered At' => self::formatDate($order->created_at),
            'Method' => $order->payment_method->label(),
            'Reference' => $order->reference,
        ];
    }

    private static function formatDate(mixed $value): string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d H:i:s') : '';
    }
}
