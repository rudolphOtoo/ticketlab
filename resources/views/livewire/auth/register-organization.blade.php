@php
    $inputClass = 'w-full rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3.5 py-2.5 text-sm text-[var(--text-primary)] outline-hidden transition focus:border-[var(--border-focused)] focus:bg-[var(--bg-surface)] focus:ring-1 focus:ring-[var(--border-focused)]';
@endphp

<div class="flex flex-col gap-6">
    <x-auth-header
        :title="__('Register your organisation')"
        :description="__('Create an account and an organisation. The TicketLab team reviews it before it can sell tickets.')"
    />

    <form wire:submit="register" class="flex flex-col gap-5">
        <div class="flex flex-col gap-2">
            <label for="name" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Organisation name') }}</label>
            <input id="name" type="text" wire:model.live.debounce.300ms="name" required class="{{ $inputClass }}" />
            @error('name') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="slug" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Web address') }}</label>
            <div class="flex items-center gap-1 text-xs"><span class="text-[var(--text-tertiary)]">{{ url('/') }}/</span><input id="slug" type="text" wire:model.blur="slug" class="{{ $inputClass }}" /></div>
            @error('slug') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="subdivisionLabel" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('What you call a subdivision') }}</label>
            <input id="subdivisionLabel" type="text" wire:model="subdivisionLabel" placeholder="Zone, Branch, Campus…" class="{{ $inputClass }}" />
            @error('subdivisionLabel') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="adminName" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Your full name') }}</label>
            <input id="adminName" type="text" wire:model="adminName" required class="{{ $inputClass }}" />
            @error('adminName') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="adminEmail" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Email') }}</label>
            <input id="adminEmail" type="email" wire:model="adminEmail" required autocomplete="email" class="{{ $inputClass }}" />
            @error('adminEmail') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="adminPhone" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Phone (optional)') }}</label>
            <input id="adminPhone" type="tel" wire:model="adminPhone" placeholder="+233 …" class="{{ $inputClass }}" />
            @error('adminPhone') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="password" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Password') }}</label>
            <input id="password" type="password" wire:model="password" required autocomplete="new-password" class="{{ $inputClass }}" />
            @error('password') <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-col gap-2">
            <label for="password_confirmation" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Confirm password') }}</label>
            <input id="password_confirmation" type="password" wire:model="password_confirmation" required autocomplete="new-password" class="{{ $inputClass }}" />
        </div>

        <button type="submit" wire:loading.attr="disabled" class="w-full cursor-pointer rounded-lg bg-[var(--color-primary)] px-4 py-2.5 text-sm font-semibold text-[var(--color-primary-fg)] hover:opacity-90 disabled:opacity-50">
            <span wire:loading.remove wire:target="register">{{ __('Register organisation') }}</span>
            <span wire:loading wire:target="register">{{ __('Creating…') }}</span>
        </button>
    </form>

    <div class="text-xs text-center text-[var(--text-secondary)]">
        <span>{{ __('Already have an account?') }}</span>
        <a href="{{ route('login') }}" class="font-medium text-[var(--text-primary)] underline underline-offset-4 hover:opacity-80" wire:navigate>
            {{ __('Sign in') }}
        </a>
    </div>
</div>