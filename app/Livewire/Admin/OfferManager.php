<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresOrganizationWideAdmin;
use App\Models\Event;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\TicketType;
use App\Support\ActiveEvent;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Offer Codes')]
class OfferManager extends Component
{
    use RequiresOrganizationWideAdmin;

    public ?int $organizationId = null;

    public ?int $selectedEventId = null;

    public bool $isModalOpen = false;

    public ?int $editingOfferId = null;

    public string $code = '';

    public string $name = '';

    public string $type = 'percent';

    public string $value = '0';

    public ?int $eventId = null;

    public ?int $maxUses = null;

    public ?int $maxUsesPerUser = null;

    public ?string $startsAt = null;

    public ?string $endsAt = null;

    public ?int $minOrderValuePesewas = null;

    /** @var array<int, int> */
    public array $applicableTicketTypeIds = [];

    public bool $isActive = true;

    public function mount(?int $eventId = null): void
    {
        $user = auth()->user();
        $this->organizationId = $user?->organization_id;

        $event = null;

        if ($eventId !== null && $this->organizationId !== null) {
            $event = Event::query()->where('organization_id', $this->organizationId)->whereKey($eventId)->first();
        }

        $event ??= ActiveEvent::resolve($this->organizationId);

        $this->selectedEventId = $event?->id;
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->editingOfferId = null;
        $this->code = '';
        $this->name = '';
        $this->type = 'percent';
        $this->value = '0';
        $this->eventId = null;
        $this->maxUses = null;
        $this->maxUsesPerUser = null;
        $this->startsAt = null;
        $this->endsAt = null;
        $this->minOrderValuePesewas = null;
        $this->applicableTicketTypeIds = [];
        $this->isActive = true;
        $this->isModalOpen = true;
    }

    public function openEditModal(int $offerId): void
    {
        $offer = Offer::query()->where('organization_id', $this->organizationId)->findOrFail($offerId);

        $this->resetValidation();
        $this->editingOfferId = $offer->id;
        $this->code = $offer->code;
        $this->name = $offer->name;
        $this->type = $offer->type;
        $this->value = (string) $offer->value;
        $this->eventId = $offer->event_id;
        $this->maxUses = $offer->max_uses;
        $this->maxUsesPerUser = $offer->max_uses_per_user;
        $this->startsAt = $this->dateTimeInput($offer->starts_at);
        $this->endsAt = $this->dateTimeInput($offer->ends_at);
        $this->applicableTicketTypeIds = $offer->applicableTicketTypeIdList();
        $this->minOrderValuePesewas = $offer->min_order_value_pesewas;

        $this->isActive = $offer->is_active;
        $this->isModalOpen = true;
    }

    private function dateTimeInput(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d\\TH:i') : null;
    }

    public function updatedEventId(): void
    {
        $this->applicableTicketTypeIds = [];
    }

    public function closeModal(): void
    {
        $this->isModalOpen = false;
    }

    public function saveOffer(): void
    {
        $this->validate([
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'eventId' => ['nullable', 'integer'],
            'maxUses' => ['nullable', 'integer', 'min:1'],
            'maxUsesPerUser' => ['nullable', 'integer', 'min:1'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after_or_equal:startsAt'],
            'minOrderValuePesewas' => ['nullable', 'integer', 'min:0'],
        ]);

        $makesFree = false;

        if ($this->type === 'percent' && (float) $this->value >= 100) {
            $makesFree = true;
        }

        $attributes = [
            'organization_id' => $this->organizationId,
            'event_id' => $this->eventId,
            'code' => strtoupper(trim($this->code)),
            'name' => trim($this->name),
            'type' => $this->type,
            'value' => $this->value,
            'max_uses' => $this->maxUses,
            'max_uses_per_user' => $this->maxUsesPerUser,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'min_order_value_pesewas' => $this->minOrderValuePesewas,
            'applicable_ticket_type_ids' => $this->applicableTicketTypeIds === []
                ? null
                : array_values($this->applicableTicketTypeIds),
            'makes_free' => $makesFree,
            'is_active' => $this->isActive,
            'created_by' => auth()->id(),
        ];

        if ($this->editingOfferId !== null) {
            $offer = Offer::query()->where('organization_id', $this->organizationId)->findOrFail($this->editingOfferId);
            $offer->update($attributes);
        } else {
            Offer::query()->create($attributes);
        }

        $this->isModalOpen = false;
        $this->flashMessage = 'Offer saved.';
    }

    public string $flashMessage = '';

    public function deleteOffer(int $offerId): void
    {
        Offer::query()->where('organization_id', $this->organizationId)->whereKey($offerId)->delete();
    }

    public function render(): View
    {
        $offers = Offer::query()->where('organization_id', $this->organizationId)->orderByDesc('id')->get();

        $events = Event::query()->where('organization_id', $this->organizationId)->orderBy('title')->get();

        $ticketTypes = collect();
        if ($this->eventId !== null) {
            $ticketTypes = TicketType::query()->where('event_id', $this->eventId)->orderBy('name')->get();
        }

        $redemptions = OfferRedemption::query()
            ->whereHas('offer', fn($q) => $q->where('organization_id', $this->organizationId))
            ->with('offer')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('livewire.admin.offer-manager', [
            'offers' => $offers,
            'events' => $events,
            'ticketTypes' => $ticketTypes,
            'redemptions' => $redemptions,
        ]);
    }
}
