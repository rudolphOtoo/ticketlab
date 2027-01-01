<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\DonationStatus;
use App\Livewire\Admin\Concerns\RequiresOrganizationWideAdmin;
use App\Models\Donation;
use App\Models\Event;
use App\Support\ActiveEvent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Event Donations')]
class DonationManager extends Component
{
    use RequiresOrganizationWideAdmin;

    #[Locked]
    public ?int $organizationId = null;

    public ?int $eventId = null;

    public function mount(?int $eventId = null): void
    {
        $this->organizationId = auth()->user()?->organization_id;

        $selected = null;
        if ($eventId !== null) {
            $selected = Event::query()->where('organization_id', $this->organizationId)->whereKey($eventId)->first();
        }

        $selected ??= ActiveEvent::resolve($this->organizationId);
        $this->eventId = $selected?->id;
    }

    public function updatedEventId(?int $eventId): void
    {
        $event =
            $eventId !== null && $this->organizationId !== null
                ? Event::query()->where('organization_id', $this->organizationId)->whereKey($eventId)->first()
                : null;

        if ($event !== null) {
            ActiveEvent::set($event);
        }
    }

    public function render(): View
    {
        $events = Event::query()->where('organization_id', $this->organizationId)->orderByDesc('id')->get();

        $selectedEventId = $this->eventId;
        $donations = Donation::query()
            ->with('event')
            ->where('organization_id', $this->organizationId)
            ->when($selectedEventId !== null, static fn($query) => $query->where('event_id', $selectedEventId))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $paid = $donations->where('status', DonationStatus::Paid);
        $totalPesewas = (int) $paid->sum('amount');

        return view('livewire.admin.donation-manager', [
            'events' => $events,
            'donations' => $donations,
            'totalPesewas' => $totalPesewas,
            'paidCount' => $paid->count(),
        ]);
    }
}
