<div class="space-y-6">
    <div>
        <h1 class="text-xl font-bold tracking-tight sm:text-2xl">Reset event history</h1>
        <p class="mt-0.5 text-xs text-[var(--text-secondary)] sm:text-sm">
            Clear finance and attendee history for {{ $event->title }}. Ticket types, zones, the event and organisation settings stay untouched.
        </p>
    </div>

    @if ($flashError)
        <div class="rounded-2xl border border-rose-500/20 bg-rose-500/10 px-4 py-3 text-xs font-medium text-rose-800 dark:text-rose-300">{{ $flashError }}</div>
    @endif
    @if ($flashMessage)
        <div class="rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-800 dark:text-emerald-300">{{ $flashMessage }}</div>
    @endif

    <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900">
        <p class="font-semibold">This cannot be undone.</p>
        <p class="mt-1">Export the event's data first. Live unpaid payment attempts or active reservations block the reset. Saved pay-later registrations do not block it.</p>
    </div>

    @if ($pendingUnpaidCount > 0 || $activeReservationCount > 0)
        <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            @if ($pendingUnpaidCount > 0)<p>Blocked: {{ $pendingUnpaidCount }} live unpaid payment attempt(s).</p>@endif
            @if ($activeReservationCount > 0)<p>Blocked: {{ $activeReservationCount }} active reservation(s).</p>@endif
        </div>
    @endif

    @if ($awaitingPaymentCount > 0)
        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4 text-sm text-[var(--text-secondary)]">
            <p>{{ $awaitingPaymentCount }} saved awaiting-payment registration(s) will be deleted only when Orders &amp; payments is selected.</p>
        </div>
    @endif

    <form wire:submit="resetEvent" class="space-y-4">
        <div class="space-y-2 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="resetOrders"> Orders &amp; payments</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="resetAttendees"> Attendees</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="resetCheckins"> Check-ins</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="resetLedger"> Financial ledger / session closeouts</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="resetReservations"> Pending reservations / holds</label>
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model="exportConfirmed">
            I have exported this event's data
        </label>

        <div>
            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Type the event title to confirm</label>
            <input type="text" wire:model="typedTitle" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs" />
        </div>

        <div class="flex gap-3">
            <a href="{{ route('admin.exports') }}?event={{ $event->id }}" class="rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold">Export data</a>
            <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:opacity-90">Reset selected</button>
        </div>
    </form>
</div>