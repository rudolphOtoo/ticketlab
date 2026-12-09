<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-bold">Offer Codes</h1>
        <button type="button" wire:click="openCreateModal" class="rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)]">New Offer</button>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-800">{{ $flashMessage }}</div>
    @endif

    <div class="overflow-x-auto rounded-2xl border border-[var(--border-hairline)]">
        <table class="w-full text-xs">
            <thead class="bg-[var(--bg-subtle)]">
                <tr>
                    <th class="px-3 py-2 text-left">Code</th>
                    <th class="px-3 py-2 text-left">Name</th>
                    <th class="px-3 py-2 text-left">Type</th>
                    <th class="px-3 py-2 text-left">Value</th>
                    <th class="px-3 py-2 text-left">Uses</th>
                    <th class="px-3 py-2 text-left">Active</th>
                    <th class="px-3 py-2 text-left">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($offers as $offer)
                    <tr class="border-t border-[var(--border-hairline)]">
                        <td class="px-3 py-2 font-mono">{{ $offer->code }}</td>
                        <td class="px-3 py-2">{{ $offer->name }}</td>
                        <td class="px-3 py-2">{{ $offer->type }}</td>
                        <td class="px-3 py-2">{{ $offer->value }}</td>
                        <td class="px-3 py-2">{{ $offer->uses_count }}{{ $offer->max_uses ? '/' . $offer->max_uses : '' }}</td>
                        <td class="px-3 py-2">{{ $offer->is_active ? 'Yes' : 'No' }}</td>
                        <td class="px-3 py-2 space-x-2">
                            <button type="button" wire:click="openEditModal({{ $offer->id }})" class="text-[var(--color-primary)]">Edit</button>
                            <button type="button" wire:click="deleteOffer({{ $offer->id }})" wire:confirm="Delete this offer?" class="text-rose-600">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-4 text-center text-[var(--text-secondary)]">No offers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="space-y-2">
        <h2 class="text-sm font-bold">Recent Redemptions</h2>
        <div class="overflow-x-auto rounded-2xl border border-[var(--border-hairline)]">
            <table class="w-full text-xs">
                <thead class="bg-[var(--bg-subtle)]">
                    <tr>
                        <th class="px-3 py-2 text-left">Offer</th>
                        <th class="px-3 py-2 text-left">Customer</th>
                        <th class="px-3 py-2 text-left">Redeemed at</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($redemptions as $r)
                        <tr class="border-t border-[var(--border-hairline)]">
                            <td class="px-3 py-2 font-mono">{{ $r->offer?->code }}</td>
                            <td class="px-3 py-2">{{ $r->customer_email }}</td>
                            <td class="px-3 py-2">{{ $r->redeemed_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-3 py-4 text-center text-[var(--text-secondary)]">No redemptions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($isModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl bg-[var(--bg-surface)] p-6 space-y-4">
                <h2 class="text-sm font-bold">{{ $editingOfferId ? 'Edit Offer' : 'New Offer' }}</h2>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Code</label>
                        <input type="text" wire:model="code" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                        @error('code') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Name</label>
                        <input type="text" wire:model="name" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                        @error('name') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Type</label>
                        <select wire:model="type" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs">
                            <option value="percent">Percent</option>
                            <option value="fixed">Fixed</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Value</label>
                        <input type="number" step="0.01" wire:model="value" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                        @error('value') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Event (optional)</label>
                        <select wire:model.live="eventId" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs">
                            <option value="">All events (org-wide)</option>
                            @foreach ($events as $event)
                                <option value="{{ $event->id }}">{{ $event->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Max uses (optional)</label>
                        <input type="number" wire:model="maxUses" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Max uses per user (optional)</label>
                        <input type="number" wire:model="maxUsesPerUser" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Min order value (pesewas, optional)</label>
                        <input type="number" wire:model="minOrderValuePesewas" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Starts at</label>
                        <input type="datetime-local" wire:model="startsAt" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Ends at</label>
                        <input type="datetime-local" wire:model="endsAt" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                        @error('endsAt') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                </div>

                @if ($ticketTypes->isNotEmpty())
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Applicable ticket types (leave empty for all)</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($ticketTypes as $tt)
                                <label class="flex items-center gap-1 text-xs">
                                    <input type="checkbox" wire:model="applicableTicketTypeIds" value="{{ $tt->id }}" /> {{ $tt->name }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <label class="flex items-center gap-2 text-xs">
                    <input type="checkbox" wire:model="isActive" /> Active
                </label>

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeModal" class="rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold">Cancel</button>
                    <button type="button" wire:click="saveOffer" class="rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)]">Save</button>
                </div>
            </div>
        </div>
    @endif
</div>
