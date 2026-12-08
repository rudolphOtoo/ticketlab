<x-layouts::auth :title="__('Log in')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Log in to your account')" :description="__('Enter your email and password to access the ops terminal')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-5">
            @csrf

            <!-- Email Address -->
            <div class="flex flex-col gap-2">
                <label for="email" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Email address') }}</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="email"
                    placeholder="staff@ticketlab.test"
                    class="w-full rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3.5 py-2.5 text-sm text-[var(--text-primary)] placeholder-[var(--text-tertiary)] outline-hidden transition focus:border-[var(--border-focused)] focus:bg-[var(--bg-surface)] focus:ring-1 focus:ring-[var(--border-focused)]"
                />
                @error('email')
                    <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p>
                @enderror
            </div>

            <!-- Password -->
            <div class="flex flex-col gap-2" x-data="{ showPassword: false }">
                <div class="flex items-center justify-between">
                    <label for="password" class="text-xs font-medium text-[var(--text-secondary)]">{{ __('Password') }}</label>
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" class="text-xs text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition" wire:navigate>
                            {{ __('Forgot password?') }}
                        </a>
                    @endif
                </div>
                <div class="relative">
                    <input
                        id="password"
                        name="password"
                        x-bind:type="showPassword ? 'text' : 'password'"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="w-full rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3.5 py-2.5 pr-11 text-sm text-[var(--text-primary)] placeholder-[var(--text-tertiary)] outline-hidden transition focus:border-[var(--border-focused)] focus:bg-[var(--bg-surface)] focus:ring-1 focus:ring-[var(--border-focused)]"
                    />
                    <button
                        type="button"
                        x-on:click="showPassword = !showPassword"
                        x-bind:aria-label="showPassword ? '{{ __('Hide password') }}' : '{{ __('Show password') }}'"
                        x-bind:aria-pressed="showPassword ? 'true' : 'false'"
                        aria-label="{{ __('Show password') }}"
                        aria-pressed="false"
                        data-test="toggle-password-visibility"
                        class="absolute inset-y-0 right-0 flex cursor-pointer items-center px-3 text-[var(--text-tertiary)] transition hover:text-[var(--text-primary)] focus-visible:outline-1 focus-visible:outline-[var(--border-focused)]"
                    >
                        <svg x-show="!showPassword" class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path d="M1.75 10s3-5.25 8.25-5.25S18.25 10 18.25 10s-3 5.25-8.25 5.25S1.75 10 1.75 10Z" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="10" cy="10" r="2.5" />
                        </svg>
                        <svg x-show="showPassword" x-cloak class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path d="M2.5 2.5l15 15M8.2 5.02A8.2 8.2 0 0 1 10 4.75c5.25 0 8.25 5.25 8.25 5.25a14.6 14.6 0 0 1-2.62 3.24M5.3 6.44A14.9 14.9 0 0 0 1.75 10s3 5.25 8.25 5.25c1.06 0 2.02-.21 2.9-.57" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M8.23 8.23a2.5 2.5 0 0 0 3.54 3.54" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                </div>
                @error('password')
                    <p class="text-xs text-[var(--status-danger)]">{{ $message }}</p>
                @enderror
            </div>

            <!-- Remember Me -->
            <div class="flex items-center gap-2">
                <input
                    id="remember"
                    name="remember"
                    type="checkbox"
                    {{ old('remember') ? 'checked' : '' }}
                    class="h-4 w-4 rounded-sm border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--accent-brand)] focus:ring-1 focus:ring-[var(--border-focused)]"
                />
                <label for="remember" class="text-xs text-[var(--text-secondary)]">{{ __('Remember this device') }}</label>
            </div>

            <div class="pt-2">
                <button
                    type="submit"
                    class="w-full cursor-pointer rounded-lg bg-[var(--accent-brand)] py-2.5 px-4 text-sm font-medium text-[var(--accent-brand-fg)] shadow-xs transition hover:opacity-90 active:scale-[0.98]"
                    data-test="login-button"
                >
                    {{ __('Sign In to Operations') }}
                </button>
            </div>
        </form>

        <div class="flex flex-col items-center gap-1 text-xs text-center text-[var(--text-secondary)]">
            <span>{{ __('Host your own events?') }}</span>
            <a href="{{ route('organizations.register') }}" class="font-medium text-[var(--text-primary)] underline underline-offset-4 hover:opacity-80" wire:navigate>
                {{ __('Register your organisation') }}
            </a>
            <a href="{{ route('register') }}" class="text-[var(--text-tertiary)] underline underline-offset-4 hover:opacity-80" wire:navigate>
                {{ __('Create a buyer account') }}
            </a>
        </div>
    </div>
</x-layouts::auth>
