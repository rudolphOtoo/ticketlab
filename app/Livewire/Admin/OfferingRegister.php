<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OfferingCategory;
use App\Models\Event;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\ZoneOffering;
use App\Services\Offerings\OfferingRecorder;
use App\Support\ActiveEvent;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The register where a zone (or an organisation admin) records offerings, seeds and other offline money for the
 * active event day. Ticket sales stay in orders; these entries never settle through Paystack.
 */
#[Layout('layouts.admin')]
#[Title('Offerings & Seeds')]
class OfferingRegister extends Component
{
    #[Locked]
    public ?int $eventId = null;

    /** The zone the entry belongs to. Zone admins are pinned; organisation admins choose (or leave blank). */
    public ?int $subdivisionId = null;

    public string $collectionDate = '';

    public string $programDayLabel = '';

    public string $category = 'offering';

    public string $amount = '';

    public string $currency = 'GHS';

    public string $notes = '';

    public ?int $editingId = null;

    public ?string $filterDate = null;

    public ?int $filterZoneId = null;

    public string $filterCategory = '';

    public ?string $flashMessage = null;

    public function mount(?int $eventId = null): void
    {
        $user = $this->actor();
        $this->eventId = $eventId;
        $this->subdivisionId = $user->subdivision_id;
        $this->collectionDate = now()->toDateString();
    }

    public function record(OfferingRecorder $recorder): void
    {
        $event = $this->event();

        if ($event === null) {
            $this->addError('eventId', 'Choose an active event first.');

            return;
        }

        $this->validate($this->rules());

        $actor = $this->actor();

        $offering = $recorder->record($actor, [
            'event_id' => $event->id,
            'subdivision_id' => $this->effectiveZoneId(),
            'collection_date' => $this->collectionDate,
            'program_day_label' => $this->programDayLabel,
            'category' => $this->category,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'notes' => $this->notes,
        ]);

        $this->resetForm();
        $offering->loadMissing('subdivision');
        $this->flashMessage = sprintf(
            '%s recorded for %s.',
            $offering->category->label(),
            $offering->subdivision->name ?? 'the organisation',
        );
    }

    public function startEdit(int $id): void
    {
        $offering = $this->offeringsQuery()->with('subdivision')->find($id);

        if ($offering === null) {
            abort(403, 'You can only edit offerings within your own scope.');
        }

        $this->resetValidation();
        $this->editingId = $offering->id;
        $this->subdivisionId = $offering->subdivision_id;
        $this->collectionDate = $offering->collection_date->format('Y-m-d');
        $this->programDayLabel = (string) $offering->program_day_label;
        $this->category = $offering->category->value;
        $this->amount = $offering->amount;
        $this->currency = $offering->currency;
        $this->notes = (string) $offering->notes;
    }

    public function update(OfferingRecorder $recorder): void
    {
        $offering = $this->editingId === null ? null : $this->offeringsQuery()->find($this->editingId);

        if ($offering === null) {
            $this->addError('offering', 'That offering is no longer available to edit.');

            return;
        }

        $this->validate($this->rules());

        $recorder->update($this->actor(), $offering, [
            'subdivision_id' => $this->effectiveZoneId(),
            'collection_date' => $this->collectionDate,
            'program_day_label' => $this->programDayLabel,
            'category' => $this->category,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'notes' => $this->notes,
        ]);

        $this->resetForm();
        $this->flashMessage = 'Offering updated.';
    }

    public function delete(int $id, OfferingRecorder $recorder): void
    {
        $offering = $this->offeringsQuery()->find($id);

        if ($offering === null) {
            abort(403, 'You can only delete offerings within your own scope.');
        }

        $recorder->delete($this->actor(), $offering);

        if ($this->editingId === $id) {
            $this->resetForm();
        }

        $this->flashMessage = 'Offering deleted.';
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function clearFilters(): void
    {
        $this->filterDate = null;
        $this->filterZoneId = null;
        $this->filterCategory = '';
    }

    public function render(): View
    {
        $user = $this->actor();
        $event = $this->event();
        $offerings = $this
            ->offeringsQuery()
            ->with(['subdivision', 'recorder', 'updater'])
            ->orderByDesc('collection_date')
            ->orderByDesc('id')
            ->get();

        $totals = $this->totals($offerings);

        return view('livewire.admin.offering-register', [
            'user' => $user,
            'event' => $event,
            'offerings' => $offerings,
            'categories' => OfferingCategory::cases(),
            'zones' => $this->zones(),
            'isZoneAdmin' => $user->subdivision_id !== null,
            'zoneLabel' => $user->zoneLabel(),
            'totals' => $totals,
            'grandTotal' => array_sum($totals),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'subdivisionId' => ['nullable', 'integer'],
            'collectionDate' => ['required', 'date_format:Y-m-d'],
            'programDayLabel' => ['nullable', 'string', 'max:120'],
            'category' => ['required', Rule::enum(OfferingCategory::class)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'currency' => ['required', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function effectiveZoneId(): ?int
    {
        $user = $this->actor();

        // Zone staff can never record against another zone, whatever the form carries.
        return $user->subdivision_id ?? $this->subdivisionId;
    }

    /**
     * Offerings the current actor may see and change. `editingId` and route ids are client-writable, so every lookup
     * goes through this organisation/zone scope before it is acted on.
     *
     * @return Builder<ZoneOffering>
     */
    private function offeringsQuery(): Builder
    {
        $user = $this->actor();
        $zoneScope = $user->subdivision_id;
        $zoneFilter = $this->filterZoneId;
        $eventId = $this->eventId;
        $filterDate = $this->filterDate;
        $filterCategory = $this->filterCategory;

        return ZoneOffering::query()
            ->where('organization_id', $user->organization_id)
            ->when(
                $zoneScope !== null,
                static fn(Builder $query) => $query->where('subdivision_id', $zoneScope),
                static fn(Builder $query) => $query->when($zoneFilter
                !== null, static fn(Builder $scoped) => $scoped->where('subdivision_id', $zoneFilter)),
            )
            ->when($eventId !== null, static fn(Builder $query) => $query->where('event_id', $eventId))
            ->when($filterDate !== null, static fn(Builder $query) => $query->whereDate('collection_date', $filterDate))
            ->when($filterCategory !== '', static fn(Builder $query) => $query->where('category', $filterCategory));
    }

    /**
     * @return Collection<int, Subdivision>
     */
    private function zones(): Collection
    {
        $user = $this->actor();

        return Subdivision::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->subdivision_id, static fn(Builder $query, int $zone) => $query->whereKey($zone))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @param Collection<int, ZoneOffering> $offerings
     *
     * @return array<string, float>
     */
    private function totals(Collection $offerings): array
    {
        $totals = [];

        foreach (OfferingCategory::cases() as $category) {
            $totals[$category->value] = round((float) $offerings->where('category', $category)->sum('amount'), 2);
        }

        return $totals;
    }

    private function event(): ?Event
    {
        $user = $this->actor();
        $events = Event::query()->where('organization_id', $user->organization_id);

        if ($this->eventId !== null) {
            return $events->find($this->eventId);
        }

        return ActiveEvent::resolve($user->organization_id);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->programDayLabel = '';
        $this->amount = '';
        $this->notes = '';
        $this->resetValidation();
    }

    private function actor(): User
    {
        $user = Auth::user();

        if (!$user instanceof User || $user->organization_id === null || !$user->isAdmin()) {
            abort(403);
        }

        return $user;
    }
}
