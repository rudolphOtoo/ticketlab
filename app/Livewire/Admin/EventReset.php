<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Admin\Concerns\RequiresOrganizationWideAdmin;
use App\Models\Attendee;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\SessionLedger;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Reset event history')]
class EventReset extends Component
{
    use RequiresOrganizationWideAdmin;

    /** Shown when the event changed underneath the reset; the only failure reason a user may see. */
    private const string CONCURRENT_CHANGE_MESSAGE = 'Reset blocked: the event changed while you were confirming. Reload and try again.';

    #[Locked]
    public int $eventId;

    public bool $resetOrders = false;

    public bool $resetAttendees = false;

    public bool $resetCheckins = false;

    public bool $resetLedger = false;

    public bool $resetReservations = false;

    public bool $exportConfirmed = false;

    public string $typedTitle = '';

    public ?string $flashMessage = null;

    public ?string $flashError = null;

    public function mount(int $event): void
    {
        $this->eventId = $this->event($event)->id;
    }

    public function resetEvent(): void
    {
        $this->flashMessage = null;
        $this->flashError = null;

        $event = $this->event($this->eventId);

        if ($this->pendingUnpaidCount($event) > 0) {
            $this->flashError = 'Reset blocked: live unpaid payment attempts exist for this event.';

            return;
        }

        if ($this->activeReservationCount($event) > 0) {
            $this->flashError = 'Reset blocked: active reservations exist for this event.';

            return;
        }

        if (!$this->exportConfirmed) {
            $this->flashError = "Confirm that you have exported this event's data first.";

            return;
        }

        if (trim($this->typedTitle) !== $event->title) {
            $this->flashError = 'Type the event title exactly to confirm.';

            return;
        }

        if (
            !$this->resetOrders
            && !$this->resetAttendees
            && !$this->resetCheckins
            && !$this->resetLedger
            && !$this->resetReservations
        ) {
            $this->flashError = 'Select at least one item to reset.';

            return;
        }

        $selected = [];
        if ($this->resetOrders) {
            $selected[] = 'orders_payments';
        }
        if ($this->resetAttendees) {
            $selected[] = 'attendees';
        }
        if ($this->resetCheckins) {
            $selected[] = 'checkins';
        }
        if ($this->resetLedger) {
            $selected[] = 'financial_ledger';
        }
        if ($this->resetReservations) {
            $selected[] = 'pending_reservations';
        }

        try {
            $counts = DB::transaction(function () use ($event, $selected): array {
                $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

                if ($this->pendingUnpaidCount($locked) > 0 || $this->activeReservationCount($locked) > 0) {
                    throw new \RuntimeException(self::CONCURRENT_CHANGE_MESSAGE);
                }

                $tierIds = TicketType::query()->where('event_id', $locked->id)->pluck('id');

                $deleted = [
                    'orders' => 0,
                    'awaiting_orders' => 0,
                    'attendees' => 0,
                    'checkins' => 0,
                    'ledger' => 0,
                    'reservations' => 0,
                ];

                if ($this->resetReservations) {
                    $deleted['reservations'] = Reservation::query()->whereIn('ticket_type_id', $tierIds)->delete();
                }

                if ($this->resetOrders) {
                    $orderIds = Order::query()
                        ->where(static function ($query) use ($tierIds): void {
                            $query
                                ->whereHas('attendees', static fn($passes) => $passes->whereIn(
                                    'ticket_type_id',
                                    $tierIds,
                                ))
                                ->orWhereIn('reservation_id', Reservation::query()
                                    ->select('id')
                                    ->whereIn('ticket_type_id', $tierIds))
                                ->orWhereIn(DB::raw("CAST(metadata->>'ticket_type_id' AS INTEGER)"), $tierIds->all());
                        })
                        ->pluck('id');

                    $deleted['awaiting_orders'] = Order::query()
                        ->whereIn('id', $orderIds)
                        ->where('payment_status', OrderStatus::AwaitingPayment->value)
                        ->count();
                    $deleted['attendees'] += Attendee::query()->whereIn('order_id', $orderIds)->delete();
                    $deleted['orders'] = Order::query()->whereIn('id', $orderIds)->delete();
                }

                if ($this->resetAttendees) {
                    $deleted['attendees'] += Attendee::query()->whereIn('ticket_type_id', $tierIds)->delete();
                }

                if ($this->resetCheckins) {
                    $deleted['checkins'] = Attendee::query()
                        ->whereIn('ticket_type_id', $tierIds)
                        ->update(['checked_in_at' => null, 'checked_in_by' => null]);
                }

                if ($this->resetLedger) {
                    $deleted['ledger'] = $this->eventLedgerQuery($locked)->delete();
                }

                $user = Auth::user();

                AuditLog::query()->create([
                    'organization_id' => $locked->organization_id,
                    'user_id' => $user instanceof User ? $user->id : null,
                    'action' => 'event.reset',
                    'subject_type' => 'event',
                    'subject_id' => $locked->id,
                    'details' => [
                        'title' => $locked->title,
                        'selected' => $selected,
                        'counts' => $deleted,
                        'actor_id' => $user instanceof User ? $user->id : null,
                    ],
                ]);

                return $deleted;
            });

            $this->flashMessage = 'Reset complete.';
        } catch (\Throwable $exception) {
            // Never show the database or driver message to a user: it can name hosts, tables and columns.
            Log::error('Event reset failed; nothing was deleted.', [
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'selected' => $selected,
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
            ]);

            $this->flashError =
                $exception instanceof \RuntimeException && $exception->getMessage() === self::CONCURRENT_CHANGE_MESSAGE
                    ? self::CONCURRENT_CHANGE_MESSAGE
                    : 'Reset failed and nothing was deleted. The error was logged; please try again or contact support.';
        }
    }

    public function render(): View
    {
        $event = $this->event($this->eventId);

        return view('livewire.admin.event-reset', [
            'event' => $event,
            'pendingUnpaidCount' => $this->pendingUnpaidCount($event),
            'awaitingPaymentCount' => $this->awaitingPaymentCount($event),
            'activeReservationCount' => $this->activeReservationCount($event),
        ]);
    }

    private function event(int $id): Event
    {
        $user = Auth::user();
        $organizationId = $user instanceof User ? $user->organization_id : null;

        return Event::query()->where('organization_id', $organizationId)->whereKey($id)->firstOrFail();
    }

    private function pendingUnpaidCount(Event $event): int
    {
        return $this->eventOrderCount($event, [
            OrderStatus::Pending->value,
            OrderStatus::RequiresReview->value,
        ]);
    }

    private function awaitingPaymentCount(Event $event): int
    {
        return $this->eventOrderCount($event, [OrderStatus::AwaitingPayment->value]);
    }

    /**
     * @param list<string> $statuses
     */
    private function eventOrderCount(Event $event, array $statuses): int
    {
        $tiers = TicketType::query()->where('event_id', $event->id)->pluck('id');

        return Order::query()
            ->where('organization_id', $event->organization_id)
            ->whereIn('payment_status', $statuses)
            ->where(static function ($query) use ($tiers): void {
                $query
                    ->whereHas('attendees', static fn($passes) => $passes->whereIn('ticket_type_id', $tiers))
                    ->orWhereIn('reservation_id', Reservation::query()->select('id')->whereIn('ticket_type_id', $tiers))
                    ->orWhereIn(DB::raw("CAST(metadata->>'ticket_type_id' AS INTEGER)"), $tiers->all());
            })
            ->count();
    }

    /**
     * The session closeouts that belong to this event. On PostgreSQL the snapshot's event_id is text, so it must be
     * cast before comparing it to an integer; comparing directly fails with "operator does not exist: text = integer".
     *
     * @return Builder<SessionLedger>
     */
    private function eventLedgerQuery(Event $event): Builder
    {
        $query = SessionLedger::query()->where('organization_id', $event->organization_id);

        $connection = $query->getConnection();
        $isPgsql = $connection instanceof Connection && $connection->getDriverName() === 'pgsql';

        return (
            $isPgsql
                ? $query->whereRaw("(snapshot->>'event_id')::int = ?", [$event->id])
                : $query->where('snapshot->event_id', $event->id)
        );
    }

    private function activeReservationCount(Event $event): int
    {
        $tiers = TicketType::query()->where('event_id', $event->id)->pluck('id');

        return Reservation::query()
            ->whereIn('ticket_type_id', $tiers)
            ->where('status', ReservationStatus::Active->value)
            ->where('expires_at', '>', now())
            ->count();
    }
}
