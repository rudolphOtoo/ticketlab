<div class="space-y-5">
    <div class="flex flex-col gap-3 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div>
            <h1 class="text-base font-bold tracking-tight sm:text-lg">Donations</h1>
            <p class="mt-0.5 text-xs text-[var(--text-secondary)]">Standalone donation ledger for your organisation's events. Never part of ticket orders or gate check-in.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select
                wire:model.live="eventId"
                aria-label="Filter donations by event"
                data-donation-event-filter
                class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] shadow-xs focus:outline-hidden focus:border-[var(--color-primary)]"
            >
                <option value="">All events</option>
                @foreach ($events as $option)
                    <option value="{{ $option->id }}">{{ $option->title }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" data-donation-summary>
        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Paid Donations</p>
            <p class="mt-1 text-xl font-bold text-[var(--text-primary)]" data-donation-total>GHS {{ number_format($totalPesewas / 100, 2) }}</p>
        </div>
        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Confirmed Donors</p>
            <p class="mt-1 text-xl font-bold text-[var(--text-primary)]" data-donation-paid-count>{{ $paidCount }}</p>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-xs">
        @if ($donations->isEmpty())
            <p class="p-8 text-center text-xs text-[var(--text-tertiary)]" data-donation-empty>No donations yet for this selection.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs" data-donation-table>
                    <thead class="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[11px] uppercase tracking-wider text-[var(--text-tertiary)]">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Donor</th>
                            <th class="px-4 py-3 font-semibold">Amount</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">Reference</th>
                            <th class="px-4 py-3 font-semibold">Payout Account</th>
                            <th class="px-4 py-3 font-semibold">Paid Date</th>
                            <th class="px-4 py-3 font-semibold">SMS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--border-hairline)]">
                        @foreach ($donations as $donation)
                            <tr wire:key="donation-{{ $donation->id }}" data-donation-row="{{ $donation->reference }}">
                                <td class="px-4 py-3 font-medium text-[var(--text-primary)]">
                                    {{ $donation->displayName() }}
                                    <span class="block text-[10px] font-normal text-[var(--text-tertiary)]">{{ $donation->event?->title }}</span>
                                </td>
                                <td class="px-4 py-3 font-semibold text-[var(--text-primary)]">{{ $donation->currency }} {{ $donation->formattedAmount() }}</td>
                                <td class="px-4 py-3">
                                    <span @class([
                                        'inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold',
                                        'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' => $donation->status === \App\Enums\DonationStatus::Paid,
                                        'bg-amber-500/10 text-amber-700 dark:text-amber-300' => $donation->status === \App\Enums\DonationStatus::Pending,
                                        'bg-rose-500/10 text-rose-700 dark:text-rose-300' => $donation->status === \App\Enums\DonationStatus::Failed,
                                    ])>{{ ucfirst($donation->status->value) }}</span>
                                </td>
                                <td class="px-4 py-3 font-mono text-[11px] text-[var(--text-secondary)]">{{ $donation->reference }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-[var(--text-secondary)]">{{ $donation->paystack_subaccount_code ?? 'Main account' }}</td>
                                <td class="px-4 py-3 text-[var(--text-secondary)]">{{ $donation->paid_at?->format('j M Y, H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-[var(--text-secondary)]" data-donation-sms-status>
                                    {{ $donation->sms_sent_at !== null ? 'Sent' : ($donation->sms_queued_at !== null ? 'Queued' : '—') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
