<div class="flex flex-col gap-4 sm:gap-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
            <span class="text-[10px] sm:text-xs font-semibold tracking-wider uppercase text-[var(--text-tertiary)]">Payments · Unpaid People</span>
            <h1 class="text-lg sm:text-xl md:text-2xl font-bold tracking-tight text-[var(--text-primary)]">Unpaid People</h1>
            <p class="text-xs sm:text-sm text-[var(--text-secondary)]">Track everyone who has registered but not yet paid, with buyer details, amount due, and reference.</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <!-- Export CSV Action -->
            <button
                type="button"
                wire:click="exportCsv"
                class="cursor-pointer inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-1.5 text-xs font-medium text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] shadow-xs transition active:scale-95"
            >
                <svg class="size-3.5 text-[var(--text-secondary)]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span>Export CSV</span>
            </button>

            <!-- Export Excel Action -->
            <button
                type="button"
                wire:click="exportExcel"
                class="cursor-pointer inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-1.5 text-xs font-medium text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] shadow-xs transition active:scale-95"
            >
                <svg class="size-3.5 text-[var(--text-secondary)]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span>Export Excel</span>
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3.5 sm:p-4 shadow-xs flex items-center justify-between">
            <div class="flex flex-col">
                <span class="text-[10px] sm:text-[11px] font-semibold text-[var(--text-tertiary)] uppercase tracking-wider">Unpaid Orders</span>
                <span class="text-xl font-bold font-mono text-[var(--text-primary)]">{{ number_format($unpaidCount) }}</span>
            </div>
        </div>
        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3.5 sm:p-4 shadow-xs flex items-center justify-between">
            <div class="flex flex-col">
                <span class="text-[10px] sm:text-[11px] font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wider">Total Due</span>
                <span class="text-xl font-bold font-mono text-amber-600 dark:text-amber-400">{{ number_format($totalUnpaid, 2) }}</span>
            </div>
        </div>
    </div>

    <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3.5 shadow-xs flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
        <div class="relative flex-1">
            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                <svg class="size-4 text-[var(--text-tertiary)]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>
            <input type="text"
                   wire:model.live.debounce.300ms="search"
                   placeholder="Search by name, email, phone, or order reference..."
                   class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] pl-9 pr-3 py-2 text-xs text-[var(--text-primary)] placeholder-[var(--text-tertiary)] focus:border-[var(--color-primary)] focus:outline-hidden transition" />
        </div>
    </div>

    <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] overflow-hidden shadow-xs">
        <div class="overflow-x-auto table-scrollbar">
            <table class="w-full text-left text-xs min-w-[880px]">
                <thead class="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[10px] font-bold uppercase tracking-wider text-[var(--text-secondary)]">
                    <tr>
                        <th class="py-3 px-4 min-w-[200px]">Buyer</th>
                        <th class="py-3 px-4 min-w-[160px]">Contact</th>
                        <th class="py-3 px-4 min-w-[110px]">{{ $zoneLabel }}</th>
                        <th class="py-3 px-4 min-w-[70px] text-center">Qty</th>
                        <th class="py-3 px-4 min-w-[100px] text-right">Amount Due</th>
                        <th class="py-3 px-4 min-w-[120px]">Registered At</th>
                        <th class="py-3 px-4 min-w-[110px]">Method</th>
                        <th class="py-3 px-4 min-w-[140px]">Reference</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-hairline)]">
                    @forelse($orders as $order)
                        <tr class="hover:bg-[var(--bg-subtle)]/40 transition">
                            <td class="py-3 px-4">
                                <span class="font-bold text-[var(--text-primary)]">{{ $order->customer_name }}</span>
                            </td>
                            <td class="py-3 px-4 text-[var(--text-secondary)]">
                                <div class="flex flex-col">
                                    <span>{{ $order->customer_email ?: 'No email' }}</span>
                                    <span>{{ $order->customer_phone ?: 'No phone' }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-4 text-[var(--text-secondary)]">
                                <span class="inline-flex items-center gap-1 rounded-md bg-[var(--bg-subtle)] border border-[var(--border-hairline)] px-2 py-0.5 text-[10px]">
                                    {{ $order->subdivision ? $order->subdivision->name : 'None' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center font-mono text-[var(--text-primary)]">
                                {{ (int) data_get($order->metadata, 'quantity', 0) ?: (int) $order->attendees_count ?? 0 }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-[var(--text-primary)]">
                                {{ number_format((float) $order->gross_amount, 2) }}
                            </td>
                            <td class="py-3 px-4 text-[var(--text-secondary)]">
                                {{ $order->created_at?->format('j M Y · g:i A') ?? '—' }}
                            </td>
                            <td class="py-3 px-4 text-[var(--text-secondary)]">
                                {{ $order->payment_method->label() }}
                            </td>
                            <td class="py-3 px-4 font-mono text-[10px] text-[var(--text-secondary)]">
                                {{ $order->reference }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-xs text-[var(--text-tertiary)]">
                                No unpaid people match the search.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="p-3 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)]">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>