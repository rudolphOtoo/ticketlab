<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Organization;
use App\Models\TicketType;
use App\Models\User;
use App\Reports\EventFinancials;
use App\Support\ActiveEvent;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Overview')]
class AdminOverview extends Component
{
    public function render(): View
    {
        $user = Auth::user();
        $event = ActiveEvent::resolve($user instanceof User ? $user->organization_id : null);
        $zoneId = $user instanceof User ? $user->subdivision_id : null;

        $stats = ['sold' => 0, 'capacity' => 0, 'checked_in' => 0, 'revenue' => 0.0];
        $financials = null;

        if ($event !== null) {
            $financials = EventFinancials::for($event->organization_id, $event->id, $zoneId);

            $stats = [
                'sold' => $financials->passes(),
                'capacity' => (int) TicketType::query()->where('event_id', $event->id)->sum('total_capacity'),
                'checked_in' => $financials->checkedIn(),
                'revenue' => $financials->grandTotal(),
            ];
        }

        $organization =
            $user instanceof User && $user->organization_id !== null
                ? Organization::query()->find($user->organization_id)
                : null;

        return view('livewire.admin.admin-overview', [
            'user' => $user,
            'event' => $event,
            'stats' => $stats,
            'pendingOrganization' => $organization?->status->isPending() ? $organization : null,
            // Organisation-wide admins get every zone side by side; a zone admin's figures above are already theirs.
            'zoneRows' => $financials === null || $zoneId !== null ? [] : $this->zoneRows($financials),
        ]);
    }

    /**
     * Passes, check-ins and grand revenue per zone for one event, including a "No zone" row when such sales exist.
     *
     * @return list<array{name: string, sold: int, checked_in: int, revenue: float}>
     */
    private function zoneRows(EventFinancials $financials): array
    {
        return array_map(static fn(array $zone): array => [
            'name' => $zone['name'],
            'sold' => $zone['passes'],
            'checked_in' => $zone['checked_in'],
            'revenue' => $zone['grand_total'],
        ], $financials->zoneRows);
    }
}
