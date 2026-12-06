@php
    $money = static fn(float|int|string $amount): string => 'GHS ' . number_format((float) $amount, 2);
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold tracking-tight sm:text-2xl">Offerings &amp; Seeds</h1>
            <p class="mt-0.5 text-xs text-[var(--text-secondary)] sm:text-sm">
                Record offline money collected at {{ $event?->title ?? 'the active event' }}.
                @if ($isZoneAdmin)
                    You are recording for <strong>{{ $zoneLabel }}</strong>.
                @else
                    Leave the zone blank for organisation-wide collections.
                @endif
            </p>
        </div>
        @if ($event !== null)
            <span class="rounded-full border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-1 text-[11px] font-medium text-[var(--text-secondary)]">
                {{ $event->title }} · {{ $event->start_at?->format('j M Y') ?? 'No date' }}
            </span>
        @endif
    </div>

    <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-900 dark:text-amber-200" data-settlement-note>
        <strong>This is offline money.</strong>
        Offerings and seeds never settle through Paystack. They are counted in event revenue but are excluded from
        {{ strtolower($zoneLabel) }} payout reconciliation, so pay the collectors by hand.
        Once a day is closed in the Financial Ledger, its offerings are frozen.
    </div>

    @if ($flashMessage)
        <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-800 dark:text-emerald-200" role="status">
            {{ $flashMessage }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs text-rose-800 dark:text-rose-200">
            <ul class="list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" data-offering-totals>
        @foreach ($categories as $option)
            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
                <p class="text-[11px] font-medium text-[var(--text-secondary)]">{{ $option->pluralLabel() }}</p>
                <p class="mt-1 text-lg font-bold tabular-nums">{{ $money($totals[$option->value] ?? 0) }}</p>
            </div>
        @endforeach
        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
            <p class="text-[11px] font-medium text-[var(--text-secondary)]">Total collected</p>
            <p class="mt-1 text-lg font-bold tabular-nums">{{ $money($grandTotal) }}</p>
        </div>
    </div>

    <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 sm:p-5">
        <div class="mb-4 flex items-center justify-between gap-3">
            <h2 class="text-sm font-bold">{{ $editingId ? 'Edit offering' : 'Record an offering' }}</h2>
            @if ($editingId)
                <button type="button" wire:click="cancelEdit" class="text-xs font-medium text-[var(--text-secondary)] underline">
                    Cancel
                </button>
            @endif
        </div>

        <form wire:submit="{{ $editingId ? 'update' : 'record' }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Date</span>
                <input type="date" wire:model="collectionDate" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm">
                @error('collectionDate') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">{{ $zoneLabel }}</span>
                @if ($isZoneAdmin)
                    <input type="text" value="{{ $zoneLabel }}" disabled class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm opacity-70">
                @else
                    <select wire:model="subdivisionId" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm">
                        <option value="">Organisation-wide (no {{ strtolower($zoneLabel) }})</option>
                        @foreach ($zones as $zone)
                            <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                        @endforeach
                    </select>
                @endif
                @error('subdivisionId') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Category</span>
                <select wire:model="category" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm">
                    @foreach ($categories as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
                @error('category') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Amount ({{ $currency }})</span>
                <input type="number" min="0" step="0.01" inputmode="decimal" wire:model="amount" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm" placeholder="0.00">
                @error('amount') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Label (optional)</span>
                <input type="text" wire:model="programDayLabel" maxlength="120" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm" placeholder="e.g. Day 2 evening offering">
                @error('programDayLabel') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Currency</span>
                <input type="text" wire:model="currency" maxlength="3" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm uppercase" placeholder="GHS">
                @error('currency') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="space-y-1 text-xs sm:col-span-2">
                <span class="font-medium text-[var(--text-secondary)]">Notes (optional)</span>
                <input type="text" wire:model="notes" maxlength="2000" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm" placeholder="Who counted it, any discrepancy">
                @error('notes') <span class="text-rose-600">{{ $message }}</span> @enderror
            </label>

            <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                <button type="submit" wire:loading.attr="disabled" class="rounded-xl bg-[var(--accent)] px-4 py-2 text-sm font-semibold text-[var(--accent-contrast)]">
                    {{ $editingId ? 'Save changes' : 'Record offering' }}
                </button>
                <span wire:loading class="text-xs text-[var(--text-secondary)]">Saving…</span>
            </div>
        </form>
    </div>

    <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
        <div class="mb-3 flex flex-wrap items-end gap-3">
            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Filter by date</span>
                <input type="date" wire:model.live="filterDate" class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm">
            </label>
            <label class="space-y-1 text-xs">
                <span class="font-medium text-[var(--text-secondary)]">Filter by category</span>
                <select wire:model.live="filterCategory" class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm">
                    <option value="">All categories</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->value }}">{{ $option->pluralLabel() }}</option>
                    @endforeach
                </select>
            </label>
            @if (!$isZoneAdmin)
                <label class="space-y-1 text-xs">
                    <span class="font-medium text-[var(--text-secondary)]">Filter by {{ strtolower($zoneLabel) }}</span>
                    <select wire:model.live="filterZoneId" class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-sm">
                        <option value="">All {{ strtolower($zoneLabel) }}s</option>
                        @foreach ($zones as $zone)
                            <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <button type="button" wire:click="clearFilters" class="text-xs font-medium text-[var(--text-secondary)] underline">Clear filters</button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-[var(--border-hairline)] text-[10px] uppercase tracking-wider text-[var(--text-tertiary)]">
                    <tr>
                        <th class="py-2 pr-3">Date</th>
                        <th class="py-2 pr-3">{{ $zoneLabel }}</th>
                        <th class="py-2 pr-3">Category</th>
                        <th class="py-2 pr-3">Label</th>
                        <th class="py-2 pr-3 text-right">Amount</th>
                        <th class="py-2 pr-3">Recorded by</th>
                        <th class="py-2 pr-3">Updated by</th>
                        <th class="py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-hairline)]">
                    @forelse ($offerings as $offering)
                        <tr wire:key="offering-{{ $offering->id }}" data-offering-row="{{ $offering->id }}">
                            <td class="py-2 pr-3 font-mono">{{ $offering->collection_date->format('Y-m-d') }}</td>
                            <td class="py-2 pr-3">{{ $offering->subdivision?->name ?? 'Organisation-wide' }}</td>
                            <td class="py-2 pr-3">
                                <span class="rounded-full bg-[var(--bg-canvas)] px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide">{{ $offering->category->label() }}</span>
                            </td>
                            <td class="py-2 pr-3 text-[var(--text-secondary)]">{{ $offering->program_day_label ?? '—' }}</td>
                            <td class="py-2 pr-3 text-right font-mono tabular-nums">{{ $money($offering->amount) }}</td>
                            <td class="py-2 pr-3">{{ $offering->recorder?->name ?? 'System' }}</td>
                            <td class="py-2 pr-3">{{ $offering->updater?->name ?? '—' }}</td>
                            <td class="py-2 text-right">
                                <button type="button" wire:click="startEdit({{ $offering->id }})" class="font-medium text-[var(--accent)] underline">Edit</button>
                                <button type="button" wire:click="delete({{ $offering->id }})" wire:confirm="Delete this offering? This cannot be undone." class="ml-2 font-medium text-rose-600 underline">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-[var(--text-secondary)]">No offerings recorded for this filter yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
