<div x-data="{ donationOpen: false, customGhs: '' }" @keydown.escape.window="donationOpen = false" @donation-completed.window="donationOpen = false; customGhs = ''">
    @if ($event->donations_enabled)
        <div class="flex justify-end">
            <button
                type="button"
                data-donate-open
                @click="donationOpen = true"
                class="cursor-pointer px-4 py-2 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-primary)] text-xs font-semibold hover:bg-[var(--bg-subtle)] transition shadow-2xs press-scale inline-flex items-center gap-1.5"
            >
                Support
            </button>
        </div>
        @include('livewire.public.partials.donation-modal', [
            'donationConfig' => $donationConfig,
            'donationFlashMessage' => $donationFlashMessage,
            'eventTitle' => $event->title,
        ])
        <x-donation-paystack-script />
    @endif
</div>
