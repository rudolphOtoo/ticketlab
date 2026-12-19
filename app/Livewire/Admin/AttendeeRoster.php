<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Attendee;
use App\Models\Order;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Mail\TicketEmailer;
use App\Services\Payment\AttendeeIssuer;
use App\Services\Zones\ZoneAssignment;
use App\Support\ActiveEvent;
use App\Support\CsvWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.admin')]
#[Title('Attendee Roster & Gate Check-Ins')]
class AttendeeRoster extends Component
{
    use WithPagination;

    public string $search = '';

    public string $zoneFilter = '';

    public string $statusFilter = 'all';

    public string $paymentStatusFilter = 'all';

    public string $tierFilter = '';

    #[Locked]
    public int $perPage = 10;

    public ?int $selectedAttendeeId = null;

    /** @var list<int|string> Passes ticked for a bulk zone assignment. */
    public array $selectedAttendeeIds = [];

    public ?int $assignZoneId = null;

    public ?string $flashMessage = null;

    // Manual Pass Issuance (Complimentary / VIP / Guest)
    public bool $isManualPassModalOpen = false;
    public string $manual_name = '';
    public string $manual_email = '';
    public string $manual_phone = '';
    public ?int $manual_ticket_type_id = null;
    public ?int $manual_subdivision_id = null;
    /** @var list<string> */
    public array $manual_tags = [];
    public string $newManualTagInput = '';

    // Edit Attendee Modal
    public bool $isEditModalOpen = false;
    public ?int $editingAttendeeId = null;
    public string $edit_name = '';
    public string $edit_email = '';
    public string $edit_phone = '';
    /** @var list<string> */
    public array $edit_tags = [];
    public string $newEditTagInput = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingZoneFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTierFilter(): void
    {
        $this->resetPage();
    }

    public function toggleCheckIn(int $attendeeId): void
    {
        $user = auth()->user();

        // Serialise concurrent toggles on the same pass so each one acts on the committed state.
        DB::transaction(function () use ($user, $attendeeId): void {
            $attendee = $this->scopedAttendees($user)->whereKey($attendeeId)->lockForUpdate()->first();

            if ($attendee === null) {
                return;
            }

            $checkingIn = !$attendee->isCheckedIn();

            $attendee->update([
                'checked_in_at' => $checkingIn ? now() : null,
                'checked_in_by' => $checkingIn ? $user?->id : null,
            ]);
        });
    }

    public function selectAttendee(int $attendeeId): void
    {
        $this->selectedAttendeeId = $attendeeId;
    }

    public function closeDetailModal(): void
    {
        $this->selectedAttendeeId = null;
    }

    public function openManualPassModal(): void
    {
        $this->resetValidation();
        $this->manual_name = '';
        $this->manual_email = '';
        $this->manual_phone = '';
        $this->manual_tags = ['Complimentary'];
        $this->newManualTagInput = '';

        $user = auth()->user();
        $eventId = ActiveEvent::id($user?->organization_id);
        $firstTier = TicketType::query()
            ->whereHas('event', static fn($q) => $q->where('organization_id', $user?->organization_id))
            ->when($eventId, static fn($q) => $q->where('event_id', $eventId))
            ->first();

        $this->manual_ticket_type_id = $firstTier?->id;
        $this->manual_subdivision_id = $user?->subdivision_id;
        $this->isManualPassModalOpen = true;
    }

    public function closeManualPassModal(): void
    {
        $this->isManualPassModalOpen = false;
    }

    public function addManualTag(): void
    {
        $trimmed = trim($this->newManualTagInput);
        if ($trimmed !== '' && !in_array($trimmed, $this->manual_tags, true)) {
            $this->manual_tags[] = $trimmed;
            $this->newManualTagInput = '';
        }
    }

    public function removeManualTag(int $index): void
    {
        if (array_key_exists($index, $this->manual_tags)) {
            $this->manual_tags = array_values(array_filter(
                $this->manual_tags,
                static fn(int $k): bool => $k !== $index,
                ARRAY_FILTER_USE_KEY,
            ));
        }
    }

    public function issueManualPass(AttendeeIssuer $issuer): void
    {
        $user = auth()->user();
        $orgId = (int) $user?->organization_id;

        // The zone field is client-writable; a zone-bound admin can only issue passes into their own zone.
        if ($user?->subdivision_id !== null) {
            $this->manual_subdivision_id = $user->subdivision_id;
        }

        $this->validate([
            'manual_name' => ['required', 'string', 'max:100'],
            'manual_email' => ['required', 'email', 'max:150'],
            'manual_phone' => ['nullable', 'string', 'max:30'],
            'manual_ticket_type_id' => ['required', 'exists:ticket_types,id'],
            'manual_subdivision_id' => [
                'nullable',
                Rule::exists(Subdivision::class, 'id')->where('organization_id', $orgId),
            ],
            'manual_tags' => ['array'],
        ]);

        $ticketType = TicketType::query()
            ->whereHas('event', static fn($q) => $q->where('organization_id', $orgId))
            ->whereKey($this->manual_ticket_type_id)
            ->first();

        if ($ticketType === null) {
            $this->addError('manual_ticket_type_id', 'Selected ticket category is invalid for this organization.');
            return;
        }

        DB::transaction(function () use ($user, $orgId, $ticketType, $issuer): void {
            $ref = 'COMP-' . strtoupper(Str::random(10));

            $order = Order::create([
                'organization_id' => $orgId,
                'subdivision_id' => $this->manual_subdivision_id,
                'reference' => $ref,
                'customer_name' => $this->manual_name,
                'customer_email' => $this->manual_email,
                'customer_phone' => $this->manualPhone(),
                'gross_amount' => 0.00,
                'net_amount' => 0.00,
                'fee_amount' => 0.00,
                'payment_status' => OrderStatus::Paid,
                'payment_method' => PaymentMethod::Complimentary,
                'metadata' => [
                    'source' => 'admin_manual_issue',
                    'quantity' => 1,
                    'issued_by_user_id' => $user?->id,
                    'tags' => $this->manual_tags,
                ],
            ]);

            $issuer->issue($order, $ticketType, 1, [
                'attendee_names' => [$this->manual_name],
                'attendee_emails' => [$this->manual_email],
                'custom_fields' => [
                    'tags' => $this->manual_tags,
                    'issued_by' => $user?->name,
                ],
            ]);

            // Comps may exceed capacity, but take a seat while one is left; the guard makes it atomic.
            TicketType::query()
                ->whereKey($ticketType->id)
                ->where('available_quantity', '>', 0)
                ->decrement('available_quantity');
        });

        $this->isManualPassModalOpen = false;
        $this->flashMessage = "Complimentary pass issued successfully for '{$this->manual_name}'.";
    }

    public function openEditAttendeeModal(int $attendeeId): void
    {
        $user = auth()->user();
        $attendee = $this->scopedAttendees($user)->whereKey($attendeeId)->first();

        if ($attendee === null) {
            return;
        }

        $this->resetValidation();
        $this->editingAttendeeId = $attendee->id;
        $this->edit_name = $attendee->name;
        $this->edit_email = $attendee->email;
        $this->edit_phone = $attendee->phone;

        $custom = $attendee->custom_fields ?? [];
        $this->edit_tags = array_values(array_filter((array) ($custom['tags'] ?? []), is_string(...)));
        $this->newEditTagInput = '';
        $this->isEditModalOpen = true;
    }

    public function closeEditAttendeeModal(): void
    {
        $this->isEditModalOpen = false;
        $this->editingAttendeeId = null;
    }

    public function addEditTag(): void
    {
        $trimmed = trim($this->newEditTagInput);
        if ($trimmed !== '' && !in_array($trimmed, $this->edit_tags, true)) {
            $this->edit_tags[] = $trimmed;
            $this->newEditTagInput = '';
        }
    }

    public function removeEditTag(int $index): void
    {
        if (array_key_exists($index, $this->edit_tags)) {
            $this->edit_tags = array_values(array_filter(
                $this->edit_tags,
                static fn(int $k): bool => $k !== $index,
                ARRAY_FILTER_USE_KEY,
            ));
        }
    }

    public function updateAttendee(): void
    {
        $user = auth()->user();

        if ($this->editingAttendeeId === null) {
            return;
        }

        $attendee = $this->scopedAttendees($user)->whereKey($this->editingAttendeeId)->first();

        if ($attendee === null) {
            return;
        }

        $this->validate([
            'edit_name' => ['required', 'string', 'max:100'],
            'edit_email' => ['required', 'email', 'max:150'],
            'edit_phone' => ['nullable', 'string', 'max:30'],
            'edit_tags' => ['array'],
        ]);

        $custom = $attendee->custom_fields ?? [];
        $custom['tags'] = $this->edit_tags;

        $attendee->update([
            'name' => $this->edit_name,
            'email' => $this->edit_email,
            'phone' => $this->edit_phone !== '' ? $this->edit_phone : $attendee->phone,
            'custom_fields' => $custom,
        ]);

        $this->isEditModalOpen = false;
        $this->editingAttendeeId = null;
        $this->flashMessage = "Attendee '{$attendee->name}' details updated.";
    }

    public function resendPassEmail(int $attendeeId): void
    {
        $user = auth()->user();
        $attendee = $this->scopedAttendees($user)->whereKey($attendeeId)->first();

        if ($attendee === null) {
            return;
        }

        $limiterKey = "resend_pass:{$attendee->id}";

        if (RateLimiter::tooManyAttempts($limiterKey, 3)) {
            $this->flashMessage =
                'Email throttle active. Please wait '
                . RateLimiter::availableIn($limiterKey)
                . ' seconds before sending again.';
            return;
        }

        RateLimiter::hit($limiterKey, 60);

        app(TicketEmailer::class)->sendSoon((int) $attendee->order_id);
        $this->flashMessage = "Ticket email sent to '{$attendee->email}'.";
    }

    public function voidPass(int $attendeeId): void
    {
        $user = auth()->user();
        $attendee = $this->scopedAttendees($user)->whereKey($attendeeId)->first();

        if ($attendee === null) {
            return;
        }

        $name = $attendee->name;

        $voided = DB::transaction(function () use ($user, $attendeeId): bool {
            // Locked re-read: a double-clicked void must restore one seat, not two.
            $locked = $this->scopedAttendees($user)->whereKey($attendeeId)->lockForUpdate()->first();

            if ($locked === null) {
                return false;
            }

            $tier = TicketType::query()->whereKey($locked->ticket_type_id)->lockForUpdate()->first();
            $locked->delete();

            // Voiding a comp issued after sell-out frees no seat, so the restock stops at unclaimed capacity.
            $tier?->restock(1);

            return true;
        });

        if (!$voided) {
            return;
        }

        $this->selectedAttendeeId = null;
        $this->flashMessage = "Pass for '{$name}' has been voided and seat restored.";
    }

    /**
     * Give one zoneless paid pass a zone. Organisation admins only; enforced in the service.
     */
    public function assignZoneToAttendee(int $attendeeId, ZoneAssignment $assignment): void
    {
        $this->assignZones([$attendeeId], $assignment);
    }

    /**
     * Give every selected zoneless paid pass the chosen zone.
     */
    public function assignZoneToSelected(ZoneAssignment $assignment): void
    {
        $this->assignZones(array_map(intval(...), $this->selectedAttendeeIds), $assignment);
        $this->selectedAttendeeIds = [];
    }

    /**
     * @param list<int> $attendeeIds
     */
    private function assignZones(array $attendeeIds, ZoneAssignment $assignment): void
    {
        $user = auth()->user();

        if (!$user instanceof User) {
            abort(401);
        }

        $this->validate(['assignZoneId' => [
            'required',
            'integer',
            Rule::exists(Subdivision::class, 'id')->where('organization_id', $user->organization_id),
        ]]);

        // Only ids inside this admin's own roster scope are passed on; the service then keeps only zoneless paid passes.
        $ids = array_values(array_map(
            intval(...),
            $this->scopedAttendees($user)->whereKey($attendeeIds)->pluck('id')->all(),
        ));
        $assigned = $assignment->assignByAdmin($user, $ids, (int) $this->assignZoneId);
        $skipped = count($attendeeIds) - $assigned;

        $this->flashMessage =
            $assigned
            . ' pass'
            . ($assigned === 1 ? '' : 'es')
            . ' assigned.'
            . (
                $skipped > 0
                    ? " {$skipped} skipped: they already have a " . strtolower($user->zoneLabel()) . ' or are unpaid.'
                    : ''
            );
    }

    public function exportCsv(): StreamedResponse
    {
        $user = auth()->user();
        $fileName = 'attendee_roster_' . now()->format('Y_m_d_His') . '.csv';
        $zoneColumn = $user?->zoneLabel() ?? 'Zone';

        return response()->streamDownload(
            function () use ($user, $zoneColumn) {
                $writer = CsvWriter::toOutput();

                $this->buildQuery($user)->chunk(500, static function ($attendees) use ($writer, $zoneColumn) {
                    foreach ($attendees as $att) {
                        $order = $att->order;
                        $status = $order->payment_status;
                        $isPaid = $status === \App\Enums\OrderStatus::Paid;
                        $isAwaiting = $status === \App\Enums\OrderStatus::AwaitingPayment;
                        $gross = round((float) $order->gross_amount, 2);
                        $writer->addRow([
                            'ID' => $att->id,
                            'Name' => self::orNa($att->name),
                            'Email' => self::orNa($att->email),
                            'Phone' => self::orNa($att->phone),
                            $zoneColumn => $att->subdivision ? $att->subdivision->name : 'None',
                            'Ticket Tier' => $att->ticketType->name,
                            'Payment Status' => match ($status) {
                                \App\Enums\OrderStatus::Paid => 'Paid',
                                \App\Enums\OrderStatus::AwaitingPayment => 'Awaiting Payment (Pay Later)',
                                \App\Enums\OrderStatus::Pending => 'Pending Payment',
                                default => ucwords(str_replace('_', ' ', $status->value)),
                            },
                            'Amount Paid (GHS)' => $isPaid ? $gross : 0.0,
                            'Amount Due (GHS)' => $isPaid ? 0.0 : $gross,
                            'Verification Code' => $isAwaiting ? $order->verification_code ?? '' : '',
                            'Order Reference' => $order->reference,
                            'Registered At' => $order->created_at?->format('Y-m-d H:i:s') ?? '',
                            'QR Code' => $isPaid ? $att->qr_code_hash : 'Not Issued',
                            'Checked In At' => $att->checked_in_at?->format('Y-m-d H:i:s') ?? 'Pending',
                            'Checked In By' => $att->checkedInByUser ? $att->checkedInByUser->name : 'N/A',
                        ]);
                    }
                });

                $writer->close();
            },
            $fileName,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ],
        );
    }

    /**
     * Organisation tenant scope plus subdivision scope for zone-bound stewards, limited to the active event.
     *
     * @return Builder<Attendee>
     */
    private function scopedAttendees(?User $user): Builder
    {
        $eventId = ActiveEvent::id($user?->organization_id);

        return Attendee::query()
            ->where('organization_id', $user?->organization_id)
            ->when($user?->subdivision_id, static fn($q, $subId) => $q->where('subdivision_id', $subId))
            ->when($eventId, static fn($q, int $id) => $q->whereIn('ticket_type_id', TicketType::query()
                ->select('id')
                ->where('event_id', $id)));
    }

    /**
     * @return Builder<Attendee>
     */
    private function buildQuery(?User $user): Builder
    {
        $query = $this->scopedAttendees($user)->with(['subdivision', 'ticketType', 'checkedInByUser', 'order']);

        // 1. Zone filter (only meaningful for users not already bound to a zone)
        if ($user?->subdivision_id === null) {
            match ($this->zoneFilter) {
                '' => null,
                'none' => $query->whereNull('subdivision_id'),
                default => $query->where('subdivision_id', (int) $this->zoneFilter),
            };
        }

        // 2. Gate status filter
        match ($this->statusFilter) {
            'checked_in' => $query->whereNotNull('checked_in_at'),
            'pending' => $query->whereNull('checked_in_at'),
            default => null,
        };

        // 2b. Payment status filter (explicit)
        match ($this->paymentStatusFilter) {
            'paid' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::Paid->value,
            )),
            'awaiting_payment' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::AwaitingPayment->value,
            )),
            'pending' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::Pending->value,
            )),
            'cancelled' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::Cancelled->value,
            )),
            'refunded' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::Refunded->value,
            )),
            'failed' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::Failed->value,
            )),
            'requires_review' => $query->whereHas('order', static fn($q) => $q->where(
                'payment_status',
                \App\Enums\OrderStatus::RequiresReview->value,
            )),
            default => null,
        };

        // 3. Ticket tier filter
        if ($this->tierFilter !== '') {
            $query->where('ticket_type_id', (int) $this->tierFilter);
        }

        // 4. Search filter
        if (trim($this->search) !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(static function ($q) use ($term) {
                $q
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('qr_code_hash', 'like', $term);
            });
        }

        return $query->latest();
    }

    /**
     * Door sales may skip the phone; orders and passes still need a placeholder value.
     */
    private function manualPhone(): string
    {
        $phone = trim($this->manual_phone);

        return $phone !== '' ? $phone : '0000000000';
    }

    public function render(): View
    {
        $user = auth()->user();

        $attendees = $this->buildQuery($user)->paginate($this->perPage);

        // Calculate summary counters for filtered view
        $baseQuery = $this->scopedAttendees($user);

        $totalCount = (clone $baseQuery)->count();
        $checkedInCount = (clone $baseQuery)->whereNotNull('checked_in_at')->count();
        $pendingCount = $totalCount - $checkedInCount;

        $subdivisions = Subdivision::query()->where('organization_id', $user?->organization_id)->get();
        $activeEventId = ActiveEvent::id($user?->organization_id);
        $ticketTypes = TicketType::query()
            ->whereHas('event', static fn($q) => $q->where('organization_id', $user?->organization_id))
            ->when($activeEventId, static fn($q, int $id) => $q->where('event_id', $id))
            ->get();

        $selectedAttendee = $this->selectedAttendeeId
            ? $this
                ->scopedAttendees($user)
                ->with(['subdivision', 'ticketType', 'order'])
                ->find($this->selectedAttendeeId)
            : null;

        return view('livewire.admin.attendee-roster', [
            'attendees' => $attendees,
            'totalCount' => $totalCount,
            'checkedInCount' => $checkedInCount,
            'pendingCount' => $pendingCount,
            'subdivisions' => $subdivisions,
            'ticketTypes' => $ticketTypes,
            'selectedAttendee' => $selectedAttendee,
            'isUserScoped' => $user && $user->subdivision_id !== null,
            // Only organisation-wide admins assign zones to passes sold before a zone was required.
            'canAssignZones' => $user instanceof User && $user->subdivision_id === null && $user->isAdmin(),
            'zonelessCount' =>
                $user instanceof User && $user->subdivision_id === null && $user->organization_id !== null
                    ? $this
                        ->scopedAttendees($user)
                        ->whereNull('subdivision_id')
                        ->whereHas('order', static fn(Builder $order) => $order->where(
                            'payment_status',
                            OrderStatus::Paid->value,
                        ))
                        ->count()
                    : 0,
            'scopedZoneName' => $user?->subdivision?->name,
        ]);
    }

    /**
     * Blank buyer details read as 'N/A' in the export; CsvWriter neutralises formula injection.
     */
    private static function orNa(?string $value): string
    {
        return $value === null || $value === '' ? 'N/A' : $value;
    }
}
