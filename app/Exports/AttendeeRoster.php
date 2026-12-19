<?php

declare(strict_types=1);

namespace App\Exports;

use App\Enums\OrderStatus;
use App\Models\Attendee;
use App\Models\EventFormField;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The attendee roster behind every export format: which passes are in scope, the columns, and each row.
 *
 * Scope is the organisation, narrowed to one event when chosen and always to the admin's zone when zone-bound.
 * Each registration question becomes its own column, headed by its question label, after the standard ones.
 */
final class AttendeeRoster
{
    /** @var list<string> */
    private const array STANDARD_COLUMNS = [
        'Attendee ID',
        'Name',
        'Email',
        'Phone',
        'Ticket Tier',
        'Zone',
        'Price Paid (GHS)',
        'Amount Paid (GHS)',
        'Amount Due (GHS)',
        'Order Reference',
        'Verification Code',
        'Payment Status',
        'Check-in Status',
        'Registered At',
        'Paid At',
        'Checked In At',
    ];

    /** 1-based position of the money column among the standard columns, for number formatting. */
    public const int PRICE_COLUMN = 7;

    /** @var array<string, array{keys: array<int, string>, ids: array<int, int>, scopes: array<int, string>, checkbox: bool, multi: bool}>|null */
    private ?array $customColumns = null;

    public function __construct(
        public readonly int $organizationId,
        public readonly ?int $zoneId,
        public readonly ?int $eventId,
    ) {}

    /**
     * @return Builder<Attendee>
     */
    public function query(): Builder
    {
        $orgId = $this->organizationId;
        $eventId = $this->eventId;

        return Attendee::query()
            ->with(['ticketType', 'order', 'subdivision'])
            ->when($this->zoneId, static fn(Builder $q, int $zone) => $q->where('subdivision_id', $zone))
            ->whereHas('ticketType.event', static function (Builder $q) use ($orgId, $eventId): void {
                $q->where('organization_id', $orgId);
                if ($eventId !== null) {
                    $q->where('id', $eventId);
                }
            });
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [...self::STANDARD_COLUMNS, ...array_keys($this->customColumns())];
    }

    /**
     * One attendee as a row keyed by heading, in heading order.
     *
     * @return array<string, string|int|float|null>
     */
    public function row(Attendee $attendee): array
    {
        $order = $attendee->order;
        $paymentStatus = $order->payment_status;
        $isPaid = $paymentStatus === OrderStatus::Paid;
        $isAwaiting = $paymentStatus === OrderStatus::AwaitingPayment;
        $gross = round((float) $order->gross_amount, 2);
        $amountPaid = $isPaid ? $gross : 0.0;
        $amountDue = $isPaid ? 0.0 : $gross;

        $row = [
            'Attendee ID' => $attendee->id,
            'Name' => $attendee->name,
            'Email' => $attendee->email,
            'Phone' => $attendee->phone,
            'Ticket Tier' => $attendee->ticketType->name,
            'Zone' => $attendee->subdivision->name ?? 'No zone',
            'Price Paid (GHS)' => round((float) $attendee->ticketType->price, 2),
            'Amount Paid (GHS)' => $amountPaid,
            'Amount Due (GHS)' => $amountDue,
            'Order Reference' => $order->reference,
            'Verification Code' => $isAwaiting ? $order->verification_code ?? '' : '',
            'Payment Status' => self::paymentStatusLabel($paymentStatus),
            'Check-in Status' => $attendee->checked_in_at !== null
                ? 'Checked-In'
                : ($isPaid ? 'Pending' : 'Not Issued'),
            'Registered At' => self::dateValue($order->created_at),
            'Paid At' => self::dateValue($order->paid_at),
            'Checked In At' => self::checkedInAt($attendee->checked_in_at),
        ];

        $custom = is_array($attendee->custom_fields) ? $attendee->custom_fields : [];
        $orderMetadata = is_array($order->metadata ?? null) ? $order->metadata : [];
        $orderCustom = is_array($orderMetadata['custom_fields'] ?? null)
            ? $orderMetadata['custom_fields']
            : (is_array($orderMetadata['form_responses'] ?? null) ? $orderMetadata['form_responses'] : []);

        foreach ($this->customColumns() as $header => $column) {
            $eventId = $attendee->ticketType->event_id;
            $fieldId = $column['ids'][$eventId] ?? null;
            $fieldKey = $column['keys'][$eventId] ?? null;

            // Blank when this attendee's event never asked the question.
            if ($fieldId === null && $fieldKey === null) {
                $row[$header] = '';
                continue;
            }

            $scope = $column['scopes'][$eventId] ?? 'order';

            // Per-ticket answers belong to this pass first; order answers belong to the order first.
            [$primary, $fallback] = $scope === 'attendee' ? [$custom, $orderCustom] : [$orderCustom, $custom];

            $value = $this->resolveAnswer($primary, $fieldId, $fieldKey);

            if ($value === null) {
                $value = $this->resolveAnswer($fallback, $fieldId, $fieldKey);
            }

            $row[$header] = self::answer($value, $column['checkbox'], $column['multi']);
        }

        return $row;
    }

    /**
     * One export column per registration question, headed by its question label. A label that matches a
     * standard column, or a duplicate label on one event, gets a stable '(' . field_key . ')' suffix.
     * Across a multi-event export, questions sharing a label share a column; each column maps
     * event id => field key. Switched-off questions stay, because passes issued earlier still hold their answers.
     *
     * @return array<string, array{keys: array<int, string>, ids: array<int, int>, scopes: array<int, string>, checkbox: bool, multi: bool}>
     */
    private function customColumns(): array
    {
        if ($this->customColumns !== null) {
            return $this->customColumns;
        }

        $fields = EventFormField::query()
            ->where('organization_id', $this->organizationId)
            ->when($this->eventId, static fn(Builder $q, int $id) => $q->where('event_id', $id))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'event_id', 'field_key', 'label', 'input_type', 'scope', 'options']);

        $keys = [];
        $ids = [];
        $scopes = [];
        $checkbox = [];
        $multi = [];

        foreach ($fields as $field) {
            $header = trim($field->label);

            if (
                in_array($header, self::STANDARD_COLUMNS, true)
                || array_key_exists($field->event_id, $keys[$header] ?? [])
            ) {
                $header .= " ({$field->field_key})";
            }

            while (array_key_exists($field->event_id, $keys[$header] ?? [])) {
                $header .= " ({$field->id})";
            }

            $keys[$header][$field->event_id] = $field->field_key;
            $ids[$header][$field->event_id] = $field->id;
            $scopes[$header][$field->event_id] = $field->scope;
            $isCheckbox = $field->field_type === 'checkbox';
            $isMulti = $isCheckbox && $field->normalizedOptions() !== [];
            $checkbox[$header] = ($checkbox[$header] ?? true) && $isCheckbox && !$isMulti;
            $multi[$header] = ($multi[$header] ?? false) || $isMulti;
        }

        // Preserve historical answers for deleted/legacy fields still present in attendee JSON.
        foreach ($this->orphanedAnswerColumns($keys) as $header => $column) {
            $keys[$header] = ($keys[$header] ?? []) + $column['keys'];
            $ids[$header] = ($ids[$header] ?? []) + $column['ids'];
            $scopes[$header] = ($scopes[$header] ?? []) + $column['scopes'];
            $checkbox[$header] = ($checkbox[$header] ?? true) && $column['checkbox'];
            $multi[$header] = ($multi[$header] ?? false) || $column['multi'];
        }

        $columns = [];

        foreach ($keys as $header => $byEvent) {
            $columns[$header] = [
                'keys' => $byEvent,
                'ids' => $ids[$header] ?? [],
                'scopes' => $scopes[$header] ?? [],
                'checkbox' => $checkbox[$header] ?? false,
                'multi' => $multi[$header] ?? false,
            ];
        }

        return $this->customColumns = $columns;
    }

    /**
     * @param array<string, array<int, string>> $knownKeys
     * @return array<string, array{keys: array<int, string>, ids: array<int, int>, scopes: array<int, string>, checkbox: bool, multi: bool}>
     */
    private function orphanedAnswerColumns(array $knownKeys): array
    {
        $knownByEvent = [];

        foreach ($knownKeys as $byEvent) {
            foreach ($byEvent as $eventId => $key) {
                $knownByEvent[$eventId][mb_strtolower($key)] = true;
            }
        }

        $columns = [];

        $this
            ->query()
            ->with(['ticketType'])
            ->lazyById(200, 'attendees.id', 'id')
            ->each(function (Attendee $attendee) use (&$columns, $knownByEvent): void {
                $eventId = $attendee->ticketType->event_id;
                $custom = is_array($attendee->custom_fields) ? $attendee->custom_fields : [];

                foreach ($custom as $rawKey => $rawValue) {
                    $meta = is_array($rawValue) ? $rawValue : null;
                    $metaKey = $meta['key'] ?? null;
                    $fieldKey = is_string($metaKey) && $metaKey !== '' ? $metaKey : ($rawKey !== '' ? $rawKey : null);

                    if ($fieldKey === null || isset($knownByEvent[$eventId][mb_strtolower($fieldKey)])) {
                        continue;
                    }

                    $label = is_string($meta['label'] ?? null) && trim((string) $meta['label']) !== ''
                        ? trim((string) $meta['label'])
                        : self::titleFromKey($fieldKey);
                    $header = $label;

                    if (
                        in_array($header, self::STANDARD_COLUMNS, true)
                        || array_key_exists($eventId, $columns[$header]['keys'] ?? [])
                    ) {
                        $header .= " ({$fieldKey})";
                    }

                    $id = isset($meta['id']) && is_numeric($meta['id']) ? (int) $meta['id'] : null;

                    while (array_key_exists($eventId, $columns[$header]['keys'] ?? [])) {
                        $header .= " ({$id})";
                    }

                    if (!isset($columns[$header])) {
                        $columns[$header] = [
                            'keys' => [],
                            'ids' => [],
                            'scopes' => [],
                            'checkbox' => false,
                            'multi' => false,
                        ];
                    }

                    if (!array_key_exists($eventId, $columns[$header]['keys'])) {
                        $columns[$header]['keys'][$eventId] = $fieldKey;
                    }

                    if ($id !== null && !array_key_exists($eventId, $columns[$header]['ids'])) {
                        $columns[$header]['ids'][$eventId] = $id;
                    }

                    if (!array_key_exists($eventId, $columns[$header]['scopes'])) {
                        $columns[$header]['scopes'][$eventId] = 'order';
                    }

                    $value = self::unwrapAnswer($rawValue);
                    $columns[$header]['multi'] = $columns[$header]['multi'] || is_array($value);
                }
            });

        return $columns;
    }

    /**
     * @param array<string, mixed> $custom
     */
    private function resolveAnswer(array $custom, ?int $fieldId, ?string $fieldKey): mixed
    {
        if ($fieldId !== null) {
            $idKey = (string) $fieldId;
            if (array_key_exists($idKey, $custom)) {
                return self::unwrapAnswer($custom[$idKey]);
            }
        }

        if ($fieldKey !== null && array_key_exists($fieldKey, $custom)) {
            return self::unwrapAnswer($custom[$fieldKey]);
        }

        // Legacy key casing/format drift: resolve case-insensitively by key metadata or key.
        $needle = $fieldKey !== null ? mb_strtolower($fieldKey) : null;
        foreach ($custom as $rawKey => $rawValue) {
            if (!is_array($rawValue)) {
                continue;
            }

            $metaKey = is_string($rawValue['key'] ?? null) ? mb_strtolower((string) $rawValue['key']) : null;
            $metaId = isset($rawValue['id']) && is_numeric($rawValue['id']) ? (int) $rawValue['id'] : null;

            if ($fieldId !== null && $metaId === $fieldId) {
                return self::unwrapAnswer($rawValue);
            }

            if ($needle !== null && ($metaKey === $needle || mb_strtolower((string) $rawKey) === $needle)) {
                return self::unwrapAnswer($rawValue);
            }
        }

        return null;
    }

    private static function unwrapAnswer(mixed $answer): mixed
    {
        return is_array($answer) && array_key_exists('value', $answer) ? $answer['value'] : $answer;
    }

    private static function checkedInAt(?CarbonInterface $at): string
    {
        return $at === null ? '' : $at->format('Y-m-d H:i:s');
    }

    private static function dateValue(mixed $value): string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d H:i:s') : '';
    }

    private static function paymentStatusLabel(?OrderStatus $status): string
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

    private static function titleFromKey(string $key): string
    {
        $label = str_replace(['_', '-'], ' ', $key);
        $label = preg_replace('/\s+/', ' ', trim($label)) ?? trim($label);

        return $label !== '' ? ucwords($label) : $key;
    }

    /**
     * Questionnaire answers are stored as JSON: confirmations are booleans, multi-choice answers are lists and
     * unanswered questions are missing (an unticked confirmation box counts as "No").
     */
    private static function answer(mixed $value, bool $checkbox = false, bool $multi = false): string
    {
        return match (true) {
            $multi && is_array($value) => implode(
                ', ',
                array_values(array_filter(
                    array_map(static fn(mixed $option): string => is_scalar($option)
                        ? trim((string) $option)
                        : '', $value),
                    static fn(string $option): bool => $option !== '',
                )),
            ),
            is_bool($value) => $value ? 'Yes' : 'No',
            $value === null && $checkbox => 'No',
            is_array($value) => implode(
                ', ',
                array_values(array_filter(
                    array_map(static fn(mixed $option): string => is_scalar($option)
                        ? trim((string) $option)
                        : '', $value),
                    static fn(string $option): bool => $option !== '',
                )),
            ),
            is_scalar($value) => trim((string) $value),
            default => '',
        };
    }
}
