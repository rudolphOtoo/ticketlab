<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\OfferingCategory;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\ZoneOffering;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place event money is added up, so the live ledger, the overview and every spreadsheet agree.
 *
 * Ticket revenue is split into online (Paystack) and gate cash from paid orders; offerings and seeds are offline
 * money recorded by a zone. All buckets are mutually exclusive and sum to the grand total. Zone payouts never use
 * this class: they reconcile Paystack settlement only.
 */
final readonly class EventFinancials
{
    /**
     * @var list<array{
     *     name: string,
     *     passes: int,
     *     checked_in: int,
     *     ticket_online: float,
     *     ticket_cash: float,
     *     online_orders: int,
     *     cash_orders: int,
     *     offerings: float,
     *     seeds: float,
     *     other: float,
     *     offerings_total: float,
     *     grand_total: float
     * }>
     */
    public array $zoneRows;

    /**
     * @var list<array{
     *     date: string,
     *     online: float,
     *     cash: float,
     *     offerings: float,
     *     seeds: float,
     *     other: float,
     *     offerings_total: float,
     *     total: float,
     *     passes: int,
     *     checked_in: int
     * }>
     */
    public array $dailyRows;

    /**
     * @param array{
     *     zones: list<array{
     *         name: string,
     *         passes: int,
     *         checked_in: int,
     *         ticket_online: float,
     *         ticket_cash: float,
     *         online_orders: int,
     *         cash_orders: int,
     *         offerings: float,
     *         seeds: float,
     *         other: float,
     *         offerings_total: float,
     *         grand_total: float
     *     }>,
     *     daily: list<array{
     *         date: string,
     *         online: float,
     *         cash: float,
     *         offerings: float,
     *         seeds: float,
     *         other: float,
     *         offerings_total: float,
     *         total: float,
     *         passes: int,
     *         checked_in: int
     *     }>
     * } $rows
     */
    public function __construct(
        public int $organizationId,
        public ?int $eventId,
        public ?int $zoneId,
        public ?CarbonImmutable $date,
        public array $rows,
    ) {
        $this->zoneRows = $rows['zones'];
        $this->dailyRows = $rows['daily'];
    }

    public static function for(
        int $organizationId,
        ?int $eventId,
        ?int $zoneId = null,
        ?CarbonImmutable $date = null,
    ): self {
        return new self(organizationId: $organizationId, eventId: $eventId, zoneId: $zoneId, date: $date, rows: [
            'zones' => self::zoneRows($organizationId, $eventId, $zoneId, $date),
            'daily' => self::dailyRows($organizationId, $eventId, $zoneId, $date),
        ]);
    }

    public function online(): float
    {
        return round((float) array_sum(array_column($this->zoneRows, 'ticket_online')), 2);
    }

    public function cash(): float
    {
        return round((float) array_sum(array_column($this->zoneRows, 'ticket_cash')), 2);
    }

    public function offerings(): float
    {
        return round((float) array_sum(array_column($this->zoneRows, 'offerings')), 2);
    }

    public function seeds(): float
    {
        return round((float) array_sum(array_column($this->zoneRows, 'seeds')), 2);
    }

    public function other(): float
    {
        return round((float) array_sum(array_column($this->zoneRows, 'other')), 2);
    }

    public function passes(): int
    {
        return (int) array_sum(array_column($this->zoneRows, 'passes'));
    }

    public function checkedIn(): int
    {
        return (int) array_sum(array_column($this->zoneRows, 'checked_in'));
    }

    public function offeringsTotal(): float
    {
        return round($this->offerings() + $this->seeds() + $this->other(), 2);
    }

    public function grandTotal(): float
    {
        return round($this->online() + $this->cash() + $this->offeringsTotal(), 2);
    }

    public function pending(): int
    {
        return $this->passes() - $this->checkedIn();
    }

    /**
     * Share of issued passes scanned in at the gate, from 0 to 1.
     */
    public function turnout(): float
    {
        return $this->passes() === 0 ? 0.0 : round($this->checkedIn() / $this->passes(), 4);
    }

    /**
     * @return list<array{key: string, label: string, amount: float}>
     */
    public function buckets(): array
    {
        return [
            ['key' => 'online', 'label' => 'Online Paystack Tickets', 'amount' => $this->online()],
            ['key' => 'cash', 'label' => 'Gate Cash Tickets', 'amount' => $this->cash()],
            ['key' => 'offerings', 'label' => 'Offerings & Seeds', 'amount' => $this->offeringsTotal()],
        ];
    }

    /**
     * Every zone in scope (so quiet zones still appear), then unzoned money, if any.
     *
     * @return list<array{
     *     name: string,
     *     passes: int,
     *     checked_in: int,
     *     ticket_online: float,
     *     ticket_cash: float,
     *     online_orders: int,
     *     cash_orders: int,
     *     offerings: float,
     *     seeds: float,
     *     other: float,
     *     offerings_total: float,
     *     grand_total: float
     * }>
     */
    private static function zoneRows(int $organizationId, ?int $eventId, ?int $zoneId, ?CarbonImmutable $date): array
    {
        $orders = self::orderSums($organizationId, $eventId, $zoneId, $date);
        $offerings = self::offeringSums($organizationId, $eventId, $zoneId, $date);
        $passes = self::countByZone(self::attendeesQuery($organizationId, $eventId, $zoneId));
        $checkedIn = self::countByZone(
            self::attendeesQuery($organizationId, $eventId, $zoneId)->whereNotNull('checked_in_at'),
        );

        $totals = [
            'orders' => $orders,
            'offerings' => $offerings,
            'passes' => $passes,
            'checked_in' => $checkedIn,
        ];

        $rows = Subdivision::query()
            ->where('organization_id', $organizationId)
            ->when($zoneId !== null, static fn(Builder $query) => $query->whereKey($zoneId))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn(Subdivision $zone): array => self::zoneRow((int) $zone->id, $zone->name, $totals))
            ->all();

        if ($zoneId === null && self::hasUnzoned($totals)) {
            $rows[] = self::zoneRow(0, 'No zone', $totals);
        }

        return array_values($rows);
    }

    /**
     * @return array<int, array{online: float, cash: float, online_orders: int, cash_orders: int}>
     */
    private static function orderSums(int $organizationId, ?int $eventId, ?int $zoneId, ?CarbonImmutable $date): array
    {
        $cash = PaymentMethod::PhysicalCash->value;

        $totals = self::ordersQuery($organizationId, $eventId, $zoneId, $date)
            ->toBase()
            ->selectRaw('coalesce(subdivision_id, 0) as zone')
            ->selectRaw('coalesce(sum(case when payment_method = ? then gross_amount else 0 end), 0) as cash', [
                $cash,
            ])
            ->selectRaw('coalesce(sum(case when payment_method != ? then gross_amount else 0 end), 0) as online', [
                $cash,
            ])
            ->selectRaw('sum(case when payment_method = ? then 1 else 0 end) as cash_orders', [$cash])
            ->selectRaw('sum(case when payment_method != ? then 1 else 0 end) as online_orders', [$cash])
            ->groupByRaw('coalesce(subdivision_id, 0)')
            ->get();

        $sums = [];

        foreach ($totals as $row) {
            $sums[(int) $row->zone] = [
                'online' => round((float) $row->online, 2),
                'cash' => round((float) $row->cash, 2),
                'online_orders' => (int) $row->online_orders,
                'cash_orders' => (int) $row->cash_orders,
            ];
        }

        return $sums;
    }

    /**
     * @return array<int, array<string, float>>
     */
    private static function offeringSums(
        int $organizationId,
        ?int $eventId,
        ?int $zoneId,
        ?CarbonImmutable $date,
    ): array {
        $totals = self::offeringsQuery($organizationId, $eventId, $zoneId, $date)
            ->toBase()
            ->selectRaw('coalesce(subdivision_id, 0) as zone, category')
            ->selectRaw('coalesce(sum(amount), 0) as total')
            ->groupByRaw('coalesce(subdivision_id, 0), category')
            ->get();

        $sums = [];

        foreach ($totals as $row) {
            $sums[(int) $row->zone][(string) $row->category] = round((float) $row->total, 2);
        }

        return $sums;
    }

    /**
     * @param Builder<Attendee> $query
     * @return array<int, int>
     */
    private static function countByZone(Builder $query): array
    {
        $totals = $query
            ->toBase()
            ->selectRaw('coalesce(subdivision_id, 0) as zone, count(*) as aggregate')
            ->groupByRaw('coalesce(subdivision_id, 0)')
            ->get();

        $sums = [];

        foreach ($totals as $row) {
            $sums[(int) $row->zone] = (int) $row->aggregate;
        }

        return $sums;
    }

    /**
     * @param array{
     *     orders: array<int, array{online: float, cash: float, online_orders: int, cash_orders: int}>,
     *     offerings: array<int, array<string, float>>,
     *     passes: array<int, int>,
     *     checked_in: array<int, int>
     * } $totals
     * @return array{
     *     name: string,
     *     passes: int,
     *     checked_in: int,
     *     ticket_online: float,
     *     ticket_cash: float,
     *     online_orders: int,
     *     cash_orders: int,
     *     offerings: float,
     *     seeds: float,
     *     other: float,
     *     offerings_total: float,
     *     grand_total: float
     * }
     */
    private static function zoneRow(int $key, string $name, array $totals): array
    {
        $sale = $totals['orders'][$key] ?? [
            'online' => 0.0,
            'cash' => 0.0,
            'online_orders' => 0,
            'cash_orders' => 0,
        ];
        $buckets = $totals['offerings'][$key] ?? [];

        $offering = $buckets[OfferingCategory::Offering->value] ?? 0.0;
        $seed = $buckets[OfferingCategory::Seed->value] ?? 0.0;
        $other = $buckets[OfferingCategory::Other->value] ?? 0.0;
        $offeringsTotal = round($offering + $seed + $other, 2);

        return [
            'name' => $name,
            'passes' => $totals['passes'][$key] ?? 0,
            'checked_in' => $totals['checked_in'][$key] ?? 0,
            'ticket_online' => $sale['online'],
            'ticket_cash' => $sale['cash'],
            'online_orders' => $sale['online_orders'],
            'cash_orders' => $sale['cash_orders'],
            'offerings' => $offering,
            'seeds' => $seed,
            'other' => $other,
            'offerings_total' => $offeringsTotal,
            'grand_total' => round($sale['online'] + $sale['cash'] + $offeringsTotal, 2),
        ];
    }

    /**
     * @param array{
     *     orders: array<int, array{online: float, cash: float, online_orders: int, cash_orders: int}>,
     *     offerings: array<int, array<string, float>>,
     *     passes: array<int, int>,
     *     checked_in: array<int, int>
     * } $totals
     */
    private static function hasUnzoned(array $totals): bool
    {
        return (
            array_key_exists(0, $totals['orders'])
            || array_key_exists(0, $totals['offerings'])
            || ($totals['passes'][0] ?? 0) > 0
            || ($totals['checked_in'][0] ?? 0) > 0
        );
    }

    /**
     * @return list<array{
     *     date: string,
     *     online: float,
     *     cash: float,
     *     offerings: float,
     *     seeds: float,
     *     other: float,
     *     offerings_total: float,
     *     total: float,
     *     passes: int,
     *     checked_in: int
     * }>
     */
    private static function dailyRows(int $organizationId, ?int $eventId, ?int $zoneId, ?CarbonImmutable $date): array
    {
        $rows = [];

        foreach (self::reportDates($organizationId, $eventId, $zoneId, $date) as $day) {
            $dayDate = CarbonImmutable::parse($day);
            $cashMethod = PaymentMethod::PhysicalCash->value;
            $orders = self::ordersQuery($organizationId, $eventId, $zoneId, $dayDate);

            $online = (float) (clone $orders)->where('payment_method', '!=', $cashMethod)->sum('gross_amount');
            $cash = (float) (clone $orders)->where('payment_method', $cashMethod)->sum('gross_amount');

            $offeringSums = self::offeringsQuery($organizationId, $eventId, $zoneId, $dayDate)
                ->toBase()
                ->selectRaw('category, coalesce(sum(amount), 0) as total')
                ->groupBy('category')
                ->pluck('total', 'category');

            $offering = round((float) ($offeringSums[OfferingCategory::Offering->value] ?? 0), 2);
            $seed = round((float) ($offeringSums[OfferingCategory::Seed->value] ?? 0), 2);
            $other = round((float) ($offeringSums[OfferingCategory::Other->value] ?? 0), 2);
            $offeringsTotal = round($offering + $seed + $other, 2);

            $passes = self::attendeesQuery($organizationId, $eventId, $zoneId)->whereDate('created_at', $day)->count();

            $checkedIn = self::attendeesQuery($organizationId, $eventId, $zoneId)
                ->whereNotNull('checked_in_at')
                ->whereDate('checked_in_at', $day)
                ->count();

            $rows[] = [
                'date' => $day,
                'online' => round($online, 2),
                'cash' => round($cash, 2),
                'offerings' => $offering,
                'seeds' => $seed,
                'other' => $other,
                'offerings_total' => $offeringsTotal,
                'total' => round($online + $cash + $offeringsTotal, 2),
                'passes' => $passes,
                'checked_in' => $checkedIn,
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private static function reportDates(int $organizationId, ?int $eventId, ?int $zoneId, ?CarbonImmutable $date): array
    {
        if ($date !== null) {
            return [(string) $date->format('Y-m-d')];
        }

        $dates = [];

        if ($eventId !== null) {
            $event = Event::query()->where('organization_id', $organizationId)->find($eventId);

            if ($event !== null) {
                $cursor = $event->start_at->startOfDay();
                $end = $event->end_at->startOfDay();

                while ($cursor->lessThanOrEqualTo($end)) {
                    $dates[] = (string) $cursor->format('Y-m-d');
                    $cursor = $cursor->addDay();
                }
            }
        }

        $dates = array_merge($dates, self::dataDates($organizationId, $eventId, $zoneId));

        $dates = array_values(array_unique($dates));
        sort($dates);

        return $dates;
    }

    /**
     * Dates that actually carry money or gate activity, so an export is never silently empty.
     *
     * @return list<string>
     */
    private static function dataDates(int $organizationId, ?int $eventId, ?int $zoneId): array
    {
        $dates = [];

        $orderDates = self::ordersQuery($organizationId, $eventId, $zoneId, null)
            ->toBase()
            ->whereNotNull('paid_at')
            ->selectRaw('date(paid_at) as day')
            ->distinct()
            ->pluck('day');

        $offeringDates = self::offeringsQuery($organizationId, $eventId, $zoneId, null)
            ->toBase()
            ->selectRaw('date(collection_date) as day')
            ->distinct()
            ->pluck('day');

        $checkedInDates = self::attendeesQuery($organizationId, $eventId, $zoneId)
            ->whereNotNull('checked_in_at')
            ->toBase()
            ->selectRaw('date(checked_in_at) as day')
            ->distinct()
            ->pluck('day');

        foreach ([$orderDates, $offeringDates, $checkedInDates] as $set) {
            foreach ($set as $value) {
                if (!is_string($value) || $value === '') {
                    continue;
                }

                $dates[] = $value;
            }
        }

        return $dates;
    }

    /**
     * @return Builder<Order>
     */
    private static function ordersQuery(
        int $organizationId,
        ?int $eventId,
        ?int $zoneId,
        ?CarbonImmutable $date,
    ): Builder {
        $query = Order::query()
            ->where('organization_id', $organizationId)
            ->where('payment_status', OrderStatus::Paid->value);

        if ($zoneId !== null) {
            $query->where('subdivision_id', $zoneId);
        }

        if ($eventId !== null) {
            $tiers = self::tierIds($eventId);
            $query->whereHas('attendees', static fn(Builder $passes) => $passes->whereIn('ticket_type_id', $tiers));
        }

        if ($date !== null) {
            $query->whereDate('paid_at', $date->format('Y-m-d'));
        }

        return $query;
    }

    /**
     * @return Builder<ZoneOffering>
     */
    private static function offeringsQuery(
        int $organizationId,
        ?int $eventId,
        ?int $zoneId,
        ?CarbonImmutable $date,
    ): Builder {
        $query = ZoneOffering::query()
            ->where('organization_id', $organizationId)
            ->when($eventId !== null, static fn(Builder $builder) => $builder->where('event_id', $eventId))
            ->when($zoneId !== null, static fn(Builder $builder) => $builder->where('subdivision_id', $zoneId));

        if ($date !== null) {
            $query->whereDate('collection_date', $date->format('Y-m-d'));
        }

        return $query;
    }

    /**
     * @return Builder<Attendee>
     */
    private static function attendeesQuery(int $organizationId, ?int $eventId, ?int $zoneId): Builder
    {
        $query = Attendee::query()
            ->where('organization_id', $organizationId)
            ->when($zoneId !== null, static fn(Builder $builder) => $builder->where('subdivision_id', $zoneId));

        if ($eventId !== null) {
            $tiers = self::tierIds($eventId);
            $query->whereIn('ticket_type_id', $tiers);
        }

        return $query;
    }

    /**
     * @return Builder<TicketType>
     */
    private static function tierIds(int $eventId): Builder
    {
        return TicketType::query()->select('id')->where('event_id', $eventId);
    }
}
