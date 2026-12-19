<?php

declare(strict_types=1);

namespace App\Livewire\Ops;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Support\ActiveEvent;
use App\Support\ZoneVenue;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.ops')]
#[Title('Gate Door Scanner Terminal')]
class ScannerTerminal extends Component
{
    #[Locked]
    public ?int $eventId = null;

    public string $manualSearch = '';

    /** @var array<string, string|null>|null */
    public ?array $scanResult = null;

    public string $scanState = 'idle'; // 'idle', 'success', 'duplicate', 'wrong_zone', 'invalid'

    public function mount(?int $eventId = null): void
    {
        $this->eventId = $eventId;
    }

    /**
     * Validate an optical QR code hash scanned by the camera.
     */
    public function validatePass(string $qrHash): void
    {
        $cleanHash = trim($qrHash);

        if ($cleanHash === '') {
            return;
        }

        // The zone rule and the check-in stamp run in one locked transaction, so no request can slip between them.
        $result = DB::transaction(fn(): array => $this->checkIn($cleanHash));

        $this->scanState = $result['state'];
        $this->scanResult = $result['payload'];

        $this->dispatch(match ($result['state']) {
            'success' => 'play-success-sound',
            'duplicate' => 'play-warning-sound',
            default => 'play-error-sound',
        });
    }

    public function lookupManualCode(): void
    {
        $raw = trim($this->manualSearch);

        if ($raw === '') {
            $this->scanState = 'invalid';
            $this->scanResult = self::result(
                'invalid',
                'INVALID',
                'Enter a registration code, order reference, or QR code.',
            )['payload'];

            return;
        }

        // Preserve direct QR-hash check-in path (QR hash remains the sole check-in credential).
        if (preg_match('/^[a-f0-9]{64}$/i', $raw) === 1) {
            $this->validatePass($raw);

            return;
        }

        $result = $this->resolveManualCode($raw);
        $this->scanState = $result['state'];
        $this->scanResult = $result['payload'];
    }

    /**
     * Clear the result overlay and resume scanning.
     */
    public function resetScanner(): void
    {
        $this->scanState = 'idle';
        $this->scanResult = null;
        $this->manualSearch = '';
    }

    public function render(): View
    {
        $user = auth()->user();
        $orgId = $user?->organization_id;
        $events = $this->forOrganization(Event::query(), $orgId);
        $event = match (true) {
            $this->eventId !== null => $events->find($this->eventId),
            $orgId !== null => ActiveEvent::resolve($orgId),
            default => $events->latest()->first(),
        };

        // Only zone-bound staff have a gate zone; organisation admins scan for every zone.
        $activeSubdivision = $user?->subdivision_id
            ? $this->forOrganization(Subdivision::query(), $orgId)->find($user->subdivision_id)
            : null;

        // Gate turnout covers only passes for the event on this terminal; with no event there is nothing to count.
        $totalCheckedIn = 0;
        $totalExpected = 0;

        if ($event !== null) {
            // Zone-bound operators track their own zone's turnout, though the gate admits every zone's passes.
            $attendees = $this
                ->forOrganization(Attendee::query(), $orgId)
                ->whereIn('ticket_type_id', TicketType::query()->select('id')->where('event_id', $event->id))
                ->when($user?->subdivision_id, static fn($q, int $zone) => $q->where('subdivision_id', $zone));
            $totalCheckedIn = (clone $attendees)->whereNotNull('checked_in_at')->count();
            $totalExpected = $attendees->count();
        }
        $turnoutPercent = $totalExpected > 0 ? (int) round(($totalCheckedIn / $totalExpected) * 100) : 0;

        return view('livewire.ops.scanner-terminal', [
            'event' => $event,
            'activeSubdivision' => $activeSubdivision,
            'zoneLabel' => $this->zoneLabel($orgId),
            'totalCheckedIn' => $totalCheckedIn,
            'totalExpected' => $totalExpected > 0 ? $totalExpected : 1,
            'turnoutPercent' => $turnoutPercent,
        ]);
    }

    /**
     * @return array{state: string, payload: array<string, string|null>}
     */
    private function checkIn(string $hash): array
    {
        $user = auth()->user();
        $orgId = $user?->organization_id;

        // Fail-closed: Cannot validate passes without resolved organization context.
        if ($user === null || $orgId === null) {
            return self::result('invalid', 'INVALID', 'Scanner terminal not bound to an active event or organization.');
        }

        $attendee = $this->lockedPass($hash, $orgId, $this->eventId ?? ActiveEvent::id($orgId));

        if ($attendee === null) {
            return self::result(
                'invalid',
                'INVALID',
                'Unrecognized or forged ticket credential. Direct guest to Cash Desk.',
            );
        }

        $zoneLabel = $this->zoneLabel($orgId);
        $gateZoneId = $user->subdivision_id;

        if ($attendee->ticketType->event->isCancelled()) {
            return self::passResult(
                'invalid',
                'CANCELLED',
                $attendee,
                $zoneLabel,
                'This event was cancelled. The pass is not valid for entry.',
            );
        }

        // A zone gate admits only its own zone's passes. Checked here, inside the locked check-in itself,
        // so a crafted Livewire call is refused exactly like a camera scan.
        if ($gateZoneId !== null && $attendee->subdivision_id !== $gateZoneId) {
            Log::warning('Wrong-zone pass refused at the gate.', [
                'organization_id' => $orgId,
                'gate_subdivision_id' => $gateZoneId,
                'pass_subdivision_id' => $attendee->subdivision_id,
                'attendee_id' => $attendee->id,
                'user_id' => $user->id,
            ]);

            return self::passResult(
                'wrong_zone',
                'WRONG ZONE',
                $attendee,
                $zoneLabel,
                self::wrongZoneMessage($attendee, $zoneLabel),
            );
        }

        if ($attendee->checked_in_at !== null) {
            return self::passResult(
                'duplicate',
                'DUPLICATE',
                $attendee,
                $zoneLabel,
                'Pass was already scanned earlier today.',
            );
        }

        $attendee->update(['checked_in_at' => now(), 'checked_in_by' => $user->id]);

        return self::passResult(
            'success',
            'VERIFIED',
            $attendee,
            $zoneLabel,
            $gateZoneId === null
                ? 'Admitted. This pass belongs to ' . self::passZone($attendee, $zoneLabel) . '.'
                : 'Admitted to event. Gate clearance granted.',
        );
    }

    private function lockedPass(string $hash, int $orgId, ?int $eventId): ?Attendee
    {
        return $this
            ->forOrganization(Attendee::query(), $orgId)
            ->with(['ticketType.event', 'subdivision'])
            ->where('qr_code_hash', $hash)
            ->when($eventId, static fn(
                Builder $query,
                int $event,
            ) => $query->whereHas('ticketType', static fn(Builder $tier) => $tier->where('event_id', $event)))
            ->lockForUpdate()
            ->first();
    }

    /**
     * @return array{
     *     state: string,
     *     payload: array{
     *         status: string,
     *         message: string,
     *         name?: string,
     *         tier?: string,
     *         zone?: string,
     *         venue?: string|null,
     *         scanned_at?: string,
     *         order_reference?: string,
     *         verification_code?: string|null,
     *         amount_due?: string,
     *         payment_status?: string
     *     }
     * }
     */
    private function resolveManualCode(string $code): array
    {
        $user = auth()->user();
        $orgId = $user?->organization_id;
        $eventId = $this->eventId ?? ActiveEvent::id($orgId);
        $zoneLabel = $this->zoneLabel($orgId);

        if ($user === null || $orgId === null) {
            return self::result('invalid', 'INVALID', 'Scanner terminal not bound to an active event or organization.');
        }

        $normalizedCode = Order::normalizeVerificationCode($code) ?? $code;

        $attendee = $this
            ->forOrganization(Attendee::query(), $orgId)
            ->with(['ticketType.event', 'subdivision', 'order'])
            ->where(static function (Builder $query) use ($code, $normalizedCode): void {
                $query->where('qr_code_hash', $code)->orWhereHas('order', static function (Builder $orderQuery) use (
                    $code,
                    $normalizedCode,
                ): void {
                    $orderQuery
                        ->where('verification_code', $normalizedCode)
                        ->orWhere('reference', $code)
                        ->orWhere('reference', $normalizedCode);
                });
            })
            ->when($eventId, static fn(
                Builder $query,
                int $event,
            ) => $query->whereHas('ticketType', static fn(Builder $tier) => $tier->where('event_id', $event)))
            ->latest('id')
            ->first();

        if ($attendee !== null) {
            if ($user->subdivision_id !== null && $attendee->subdivision_id !== $user->subdivision_id) {
                return self::result('wrong_zone', 'WRONG ZONE', self::wrongZoneMessage($attendee, $zoneLabel));
            }

            return self::passResult(
                $attendee->checked_in_at !== null ? 'duplicate' : 'found_paid',
                $attendee->checked_in_at !== null ? 'ALREADY CHECKED IN' : 'PAID',
                $attendee,
                $zoneLabel,
                $attendee->checked_in_at !== null
                    ? 'Paid pass already checked in.'
                    : 'Paid registration found. Scan the QR pass to admit the attendee.',
            );
        }

        $order = $this
            ->forOrganization(Order::query(), $orgId)
            ->with(['subdivision'])
            ->where(static function (Builder $query) use ($code, $normalizedCode): void {
                $query
                    ->where('verification_code', $normalizedCode)
                    ->orWhere('reference', $code)
                    ->orWhere('reference', $normalizedCode);
            })
            ->latest('id')
            ->first();

        if ($order === null) {
            return self::result(
                'invalid',
                'NOT FOUND',
                'No registration found for this code in this event/organization.',
            );
        }

        $orderEventId = is_numeric($order->metadata['event_id'] ?? null) ? (int) $order->metadata['event_id'] : null;
        if ($eventId !== null && $orderEventId !== null && $orderEventId !== $eventId) {
            return self::result(
                'invalid',
                'NOT FOUND',
                'No registration found for this code in this event/organization.',
            );
        }

        if ($user->subdivision_id !== null && (int) ($order->subdivision_id ?? 0) !== (int) $user->subdivision_id) {
            return self::result(
                'wrong_zone',
                'WRONG ZONE',
                'This registration belongs to a different ' . strtolower($zoneLabel) . '.',
            );
        }

        $status = $order->payment_status->value;
        $isUnpaid =
            $order->payment_status === \App\Enums\OrderStatus::AwaitingPayment
            || $order->payment_status === \App\Enums\OrderStatus::Pending;
        $ticketName = is_string($order->metadata['ticket_type_name'] ?? null)
            ? $order->metadata['ticket_type_name']
            : 'Ticket';
        $quantity = is_numeric($order->metadata['quantity'] ?? null) ? (int) $order->metadata['quantity'] : 1;
        $zoneName = $order->subdivision !== null ? $order->subdivision->name : 'No ' . strtolower($zoneLabel);
        $scannedAt = (string) now()->format('h:i:s A');

        return [
            'state' => $isUnpaid ? 'unpaid' : 'found_paid',
            'payload' => [
                'status' => $isUnpaid ? 'AWAITING PAYMENT' : strtoupper($status),
                'message' => $isUnpaid
                    ? 'Registration found but NOT PAID. Do not admit as paid. Collect payment first.'
                    : 'Order found. No attendee pass is available to check in.',
                'name' => $order->customer_name,
                'tier' => $ticketName . ' x' . $quantity,
                'zone' => $zoneName,
                'venue' => null,
                'scanned_at' => $scannedAt,
                'order_reference' => $order->reference,
                'verification_code' => $order->verification_code,
                'amount_due' => 'GHS ' . number_format((float) $order->gross_amount, 2),
                'payment_status' => $status,
            ],
        ];
    }

    private static function wrongZoneMessage(Attendee $attendee, string $zoneLabel): string
    {
        $word = strtoupper($zoneLabel);

        return $attendee->subdivision_id === null
            ? "WRONG {$word}: this pass is not assigned to a "
            . strtolower($zoneLabel)
            . '. Send the guest to an organisation admin.'
            : "WRONG {$word}: this pass is for " . self::passZone($attendee, $zoneLabel) . '. Not admitted.';
    }

    private static function passZone(Attendee $attendee, string $zoneLabel): string
    {
        return $attendee->subdivision->name ?? 'No ' . strtolower($zoneLabel);
    }

    /**
     * @return array{
     *     state: string,
     *     payload: array{
     *         status: string,
     *         message: string,
     *         name: string,
     *         tier: string,
     *         zone: string,
     *         venue: string|null,
     *         scanned_at: string
     *     }
     * }
     */
    private static function passResult(
        string $state,
        string $status,
        Attendee $attendee,
        string $zoneLabel,
        string $message,
    ): array {
        $result = self::result($state, $status, $message);
        $result['payload'] += [
            'name' => $attendee->name,
            'tier' => $attendee->ticketType->name,
            'zone' => self::passZone($attendee, $zoneLabel),
            'venue' => ZoneVenue::for($attendee->ticketType->event, $attendee->subdivision)->place(),
            'scanned_at' => self::scanTime($state, $attendee),
        ];

        return $result;
    }

    /**
     * A duplicate reports when the pass was first admitted; every other result reports this scan.
     */
    private static function scanTime(string $state, Attendee $attendee): string
    {
        $time =
            $state === 'duplicate' && $attendee->checked_in_at !== null
                ? $attendee->checked_in_at
                : CarbonImmutable::now();

        return $time->format('h:i:s A');
    }

    /**
     * @return array{state: string, payload: array{status: string, message: string}}
     */
    private static function result(string $state, string $status, string $message): array
    {
        return ['state' => $state, 'payload' => ['status' => $status, 'message' => $message]];
    }

    /**
     * The organisation's own word for a zone ("Zone", "Branch", "Campus"…).
     */
    private function zoneLabel(?int $orgId): string
    {
        $label = $orgId === null ? null : Organization::query()->whereKey($orgId)->value('subdivision_label');

        return is_string($label) && trim($label) !== '' ? $label : 'Zone';
    }

    /**
     * Constrain a query to the operator's organisation; users without one match no tenant rows (fail-closed).
     *
     * @template TModel of Model
     *
     * @param Builder<TModel> $query
     * @return Builder<TModel>
     */
    private function forOrganization(Builder $query, ?int $orgId): Builder
    {
        // Fail closed: a user without an organisation matches no tenant rows rather than all of them.
        return $query->where('organization_id', $orgId);
    }
}
