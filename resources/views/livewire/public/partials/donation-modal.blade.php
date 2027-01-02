@props(['donationConfig', 'donationFlashMessage' => null, 'eventTitle'])

<div
    x-show="donationOpen"
    x-cloak
    x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs overflow-y-auto"
    data-donation-modal
>
    <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="donation-title-{{ $this->getId() }}"
        @click.outside="donationOpen = false"
        x-trap.noscroll="donationOpen"
        class="w-full max-w-lg rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl sm:p-8 space-y-5 my-8 max-h-[90vh] overflow-y-auto motion-reduce:transform-none"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Support {{ $eventTitle }}</p>
                <h3 id="donation-title-{{ $this->getId() }}" class="mt-1 text-lg font-bold text-[var(--text-primary)]">Make a Donation</h3>
                <p class="mt-1 text-xs text-[var(--text-secondary)]">Donations go to a dedicated organiser payout account and do not issue a ticket or QR pass.</p>
            </div>
            <button
                type="button"
                @click="donationOpen = false"
                class="size-8 shrink-0 rounded-full border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] flex items-center justify-center transition cursor-pointer press-scale"
                aria-label="Close donation form"
            >
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        @if ($donationConfig['goalPesewas'] !== null)
            <p class="rounded-xl bg-[var(--bg-subtle)] px-3 py-2 text-xs text-[var(--text-secondary)]">
                Donation goal: <span class="font-semibold text-[var(--text-primary)]">GHS {{ number_format($donationConfig['goalPesewas'] / 100, 2) }}</span>
            </p>
        @endif

        @if (filled($donationFlashMessage))
            <p role="status" data-donation-flash class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800 dark:text-emerald-200">{{ $donationFlashMessage }}</p>
        @endif

        <form wire:submit="initializeDonation" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-2">Choose an amount (GHS)</label>
                <div class="flex flex-wrap gap-2" data-donation-presets>
                    @foreach ($donationConfig['suggestedPesewas'] as $pesewas)
                        <button
                            type="button"
                            data-donation-preset="{{ $pesewas }}"
                            @click="$wire.set('donationAmountPesewas', {{ $pesewas }}); customGhs = ''"
                            :class="$wire.donationAmountPesewas === {{ $pesewas }} ? 'border-[var(--color-primary)] bg-[var(--bg-subtle)] text-[var(--text-primary)]' : 'border-[var(--border-hairline)] text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]'"
                            class="cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition press-scale"
                        >GHS {{ number_format($pesewas / 100, 0) }}</button>
                    @endforeach
                </div>
                <div class="mt-3">
                    <input
                        type="number"
                        inputmode="decimal"
                        step="0.01"
                        min="{{ number_format($donationConfig['minPesewas'] / 100, 2, '.', '') }}"
                        x-model.number="customGhs"
                        @input="$wire.set('donationAmountPesewas', customGhs === '' ? null : Math.round(Number(customGhs) * 100))"
                        placeholder="Or enter a custom amount"
                        data-donation-custom-amount
                        class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-sm text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden"
                    />
                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">Minimum donation: GHS {{ number_format($donationConfig['minPesewas'] / 100, 2) }}</p>
                </div>
                @error('donationAmountPesewas') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-between gap-3 rounded-xl bg-[var(--bg-subtle)] px-3 py-2">
                <label class="text-xs font-semibold text-[var(--text-secondary)]">Give anonymously</label>
                <input type="checkbox" wire:model="donationAnonymous" data-donation-anonymous class="size-4 accent-[var(--color-primary)]" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Your name @if ($donationAnonymous)(hidden)@endif</label>
                    <input type="text" wire:model="donorName" placeholder="Optional" data-donor-name class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-sm text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden" />
                    @error('donorName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Mobile number <span class="text-rose-500">*</span></label>
                    <input type="tel" wire:model="donorPhone" placeholder="0244000000" data-donor-phone class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-sm text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden" />
                    <p class="mt-1 text-[10px] text-[var(--text-tertiary)]">Required for your appreciation SMS.</p>
                    @error('donorPhone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Email <span class="text-rose-500">*</span></label>
                <input type="email" wire:model="donorEmail" placeholder="you@example.com" data-donor-email class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-sm text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden" />
                <p class="mt-1 text-[10px] text-[var(--text-tertiary)]">Required by Paystack for your receipt.</p>
                @error('donorEmail') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Note <span class="font-normal text-[var(--text-tertiary)]">(optional)</span></label>
                <textarea wire:model="donorNote" rows="2" maxlength="300" placeholder="A short message of support" data-donor-note class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-sm text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden"></textarea>
                @error('donorNote') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <button
                type="submit"
                data-donate-submit
                class="w-full cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-3 text-sm font-semibold text-[var(--color-primary-fg)] shadow-xs hover:opacity-90 transition press-scale"
            >
                Donate with Paystack
            </button>
        </form>
    </div>
</div>
