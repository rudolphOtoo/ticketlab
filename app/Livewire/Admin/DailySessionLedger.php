<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\SessionLedger;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use App\Reports\EventFinancials;
use App\Services\Ledger\SessionReportService;
use App\Support\ActiveEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.admin')]
#[Title('Financial Closeout & Attendance')]
class DailySessionLedger extends Component
{
    #[Locked]
    public ?int $eventId = null;

    public ?int $activeSessionId = null;

    public function mount(?int $eventId = null): void
    {
        $this->eventId = $eventId;

        $session = $this->sessions()->latest('opened_at')->first();

        if (!$session) {
            $orgId = $this->orgId() ?? $this->getActiveEvent()?->organization_id;

            if ($orgId === null) {
                return;
            }

            $session = SessionLedger::create([
                'organization_id' => $orgId,
                'subdivision_id' => $this->zoneId(),
                'session_name' => $this->sessionLabel() . 'Session Day 1 — ' . now()->format('M d, Y'),
                'opened_at' => now(),
            ]);
        }

        $this->activeSessionId = $session->id;
    }

    public function lockSession(SessionReportService $reportService): void
    {
        $event = $this->getActiveEvent();
        $capacityTotal = $this->capacityTotal($event);

        $locked = DB::transaction(function () use ($reportService, $event, $capacityTotal): bool {
            $session = $this->sessions()->whereKey($this->activeSessionId)->lockForUpdate()->first();

            // Re-checked under the row lock so two concurrent closeouts cannot both freeze figures.
            if (!$session || $session->isLocked()) {
                return false;
            }

            $orgId = $session->organization_id;
            $financials = $this->financials($event, CarbonImmutable::parse($session->opened_at), $orgId);

            $zoneBreakdown = array_values(
                Subdivision::query()
                    ->where('organization_id', $orgId)
                    ->when($session->subdivision_id, static fn($q, int $zoneId) => $q->whereKey($zoneId))
                    ->withCount(['attendees as admitted' => static fn($q) => $q->whereNotNull('checked_in_at')])
                    ->get()
                    ->map(static fn(Subdivision $sub) => [
                        'name' => $sub->name,
                        'code' => $sub->slug,
                        'admitted' => (int) $sub->getAttribute('admitted'),
                    ])
                    ->all(),
            );

            $session->update([
                'locked_at' => now(),
                'locked_by' => auth()->id(),
                'total_online_momo' => $financials->online(),
                'total_cash' => $financials->cash(),
                'total_attendees' => $financials->checkedIn(),
            ]);

            $reportService->snapshot($session, $event, $capacityTotal, $zoneBreakdown);

            return true;
        });

        if ($locked) {
            $this->dispatch('session-locked');
        }
    }

    /**
     * The authorisation check is activeSession(): only this admin's organisation (and zone) can be reached. The PDF
     * is then drawn and streamed straight back; it is never stored.
     */
    public function downloadPdfReport(SessionReportService $reportService): ?StreamedResponse
    {
        $session = $this->activeSession();

        return $session === null ? null : $reportService->download($session);
    }

    private function orgId(): ?int
    {
        $user = auth()->user();

        return $user instanceof User ? $user->organization_id : null;
    }

    private function zoneId(): ?int
    {
        $user = auth()->user();

        return $user instanceof User ? $user->subdivision_id : null;
    }

    private function sessionLabel(): string
    {
        $zoneId = $this->zoneId();
        $zoneName = $zoneId === null ? null : Subdivision::query()->whereKey($zoneId)->value('name');

        return $zoneName === null ? '' : $zoneName . ' · ';
    }

    /**
     * Session ledgers visible to the current user. `activeSessionId` is client-writable,
     * so every lookup must go through this tenant scope. Zone admins keep their own zone
     * closeout; organisation-wide admins keep the organisation-wide one.
     *
     * @return Builder<SessionLedger>
     */
    private function sessions(): Builder
    {
        $zoneId = $this->zoneId();

        return SessionLedger::query()
            ->where('organization_id', $this->orgId())
            ->when(
                $zoneId,
                static fn($q, int $zone) => $q->where('subdivision_id', $zone),
                static fn($q) => $q->whereNull('subdivision_id'),
            );
    }

    private function activeSession(): ?SessionLedger
    {
        return $this->activeSessionId === null ? null : $this->sessions()->find($this->activeSessionId);
    }

    private function getActiveEvent(): ?Event
    {
        $orgId = $this->orgId();

        if ($this->eventId === null && $orgId !== null) {
            return ActiveEvent::resolve($orgId);
        }

        $events = Event::query()->where('organization_id', $orgId);

        return $this->eventId ? $events->find($this->eventId) : $events->latest()->first();
    }

    /**
     * Tier capacity is a pool shared by every zone, so a zone measures turnout against the passes issued to it.
     */
    private function capacityTotal(?Event $event): int
    {
        if ($event === null) {
            return 0;
        }

        $zoneId = $this->zoneId();
        $tierIds = TicketType::query()->select('id')->where('event_id', $event->id);

        return $zoneId === null
            ? (int) TicketType::query()->where('event_id', $event->id)->sum('total_capacity')
            : Attendee::query()->where('subdivision_id', $zoneId)->whereIn('ticket_type_id', $tierIds)->count();
    }

    private function financials(?Event $event, CarbonImmutable $date, ?int $orgId = null): EventFinancials
    {
        return EventFinancials::for($orgId ?? (int) $this->orgId(), $event?->id, $this->zoneId(), $date);
    }

    /**
     * Per-zone revenue and turnout, inside the same tenant and zone scope as the headline totals so the rows
     * always add up to them. Organisation-wide admins also get a row for sales recorded without a zone.
     *
     * @return Collection<int, array{name: string, online: float, cash: float, net: float, offerings: float, online_orders: int, cash_orders: int, admitted: int, issued: int, turnout: int}>
     */
    private function zoneRows(EventFinancials $financials): Collection
    {
        return collect($financials->zoneRows)->map(self::zoneRow(...))->values();
    }

    /**
     * @param array{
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
     * } $zone
     * @return array{name: string, online: float, cash: float, net: float, offerings: float, online_orders: int, cash_orders: int, admitted: int, issued: int, turnout: int}
     */
    private static function zoneRow(array $zone): array
    {
        $issued = $zone['passes'];
        $admitted = $zone['checked_in'];

        return [
            'name' => $zone['name'],
            'online' => $zone['ticket_online'],
            'cash' => $zone['ticket_cash'],
            'net' => $zone['grand_total'],
            'offerings' => $zone['offerings_total'],
            'online_orders' => $zone['online_orders'],
            'cash_orders' => $zone['cash_orders'],
            'admitted' => $admitted,
            'issued' => $issued,
            'turnout' => $issued > 0 ? (int) round(($admitted / $issued) * 100) : 0,
        ];
    }

    public function render(): View
    {
        $event = $this->getActiveEvent();
        $orgId = $this->orgId();
        $session = $this->activeSession();
        $financials = $this->financials(
            $event,
            CarbonImmutable::parse($session === null ? now() : $session->opened_at),
        );

        // Gate turnout and the live feed follow the active event; money follows the daily session.
        $eventAttendees = Attendee::query()
            ->where('organization_id', $orgId)
            ->when($this->zoneId(), static fn($q, int $zone) => $q->where('subdivision_id', $zone))
            ->when($event, static fn($q, Event $active) => $q->whereIn('ticket_type_id', TicketType::query()
                ->select('id')
                ->where('event_id', $active->id)));
        $turnoutCount = $financials->checkedIn();

        $capacityTotal = $this->capacityTotal($event);
        if ($capacityTotal === 0) {
            $capacityTotal = max(1, (clone $eventAttendees)->count());
        }

        $turnoutRate = (int) round(($turnoutCount / $capacityTotal) * 100);

        $zoneRows = $this->zoneRows($financials);

        $liveGateFeed = (clone $eventAttendees)
            ->with(['subdivision', 'ticketType'])
            ->whereNotNull('checked_in_at')
            ->latest('checked_in_at')
            ->take(4)
            ->get();

        return view('livewire.admin.daily-session-ledger', [
            'event' => $event,
            'session' => $session,
            'grossRevenue' => $financials->grandTotal(),
            'totalOnlinePaystack' => $financials->online(),
            'totalGateCash' => $financials->cash(),
            'totalOfferings' => $financials->offeringsTotal(),
            'turnoutCount' => $turnoutCount,
            'capacityTotal' => $capacityTotal,
            'turnoutRate' => $turnoutRate,
            'liveGateFeed' => $liveGateFeed,
            'zoneRows' => $zoneRows,
            'onlineOrderCount' => (int) $zoneRows->sum('online_orders'),
            'cashOrderCount' => (int) $zoneRows->sum('cash_orders'),
            'scopeLabel' => $this->zoneId() === null ? 'All zones' : $zoneRows->first()['name'] ?? 'Your zone',
        ]);
    }
}
