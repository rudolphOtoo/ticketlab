{{-- Shared Arkesel SMS provider form body. Expects $organization, $canManageSms, $inputClass, and the ManagesSmsSettings props. --}}
<div class="space-y-4" data-sms-settings>
    @if ($organization->isSmsLocked())
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-200" data-sms-locked>
            SMS settings for this organization are locked by the platform administrator.
            @if ($organization->sms_locked_at)
                <span class="block text-[11px] opacity-80">Locked {{ $organization->sms_locked_at->diffForHumans() }}@if ($organization->smsLocker) by {{ $organization->smsLocker->name }}@endif.</span>
            @endif
        </div>
    @endif

    @if ($smsFlashMessage)
        <div class="flex items-center justify-between rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-800 dark:text-emerald-300">
            <span>{{ $smsFlashMessage }}</span>
            <button type="button" wire:click="$set('smsFlashMessage', null)" class="cursor-pointer">&times;</button>
        </div>
    @endif

    @if ($smsVerificationStatus)
        <div class="flex items-center gap-2 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-800 dark:text-emerald-300" data-sms-verified-status>
            <x-ui.badge color="emerald" pill size="sm">Verified</x-ui.badge>
            <span>{{ $smsVerificationStatus }}</span>
        </div>
    @endif

    @if ($smsVerificationError)
        <div class="rounded-xl border border-rose-500/25 bg-rose-500/10 px-3.5 py-2.5 text-xs font-medium text-rose-700 dark:text-rose-300" data-sms-verification-error>
            {{ $smsVerificationError }}
        </div>
    @endif

    @unless ($canManageSms)
        <p class="text-[11px] text-[var(--text-secondary)]">Read-only: only the platform administrator can change these settings while they are locked.</p>
    @endunless

    <fieldset class="grid gap-2 sm:grid-cols-2" @disabled(!$canManageSms)>
        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3 text-xs transition-colors has-[:checked]:border-[var(--text-primary)] has-[:checked]:bg-[var(--bg-subtle)] has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
            <input type="radio" name="sms_provider" wire:model.live="smsUsesPlatform" value="1" class="mt-0.5" @disabled(!$canManageSms) />
            <span>
                <span class="block font-semibold text-[var(--text-primary)]">TicketLab Platform SMS</span>
                <span class="mt-0.5 block text-[11px] text-[var(--text-secondary)]">Send through the shared platform Arkesel account. Nothing to configure.</span>
            </span>
        </label>
        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3 text-xs transition-colors has-[:checked]:border-[var(--text-primary)] has-[:checked]:bg-[var(--bg-subtle)] has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
            <input type="radio" name="sms_provider" wire:model.live="smsUsesPlatform" value="0" class="mt-0.5" @disabled(!$canManageSms) />
            <span>
                <span class="block font-semibold text-[var(--text-primary)]">Organization Arkesel Account</span>
                <span class="mt-0.5 block text-[11px] text-[var(--text-secondary)]">Bill SMS to your own Arkesel account with your API key and approved Sender ID.</span>
            </span>
        </label>
    </fieldset>

    @unless ($smsUsesPlatform)
        <div class="grid gap-3 sm:grid-cols-2">
            <div x-data="{ showKey: false }">
                <label for="sms-provider-api-key" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Arkesel API key</label>
                <div class="relative">
                    <input
                        id="sms-provider-api-key"
                        x-bind:type="showKey ? 'text' : 'password'"
                        wire:model="smsApiKey"
                        autocomplete="new-password"
                        placeholder="{{ $organization->maskedSmsApiKey() ?? 'Paste Arkesel API key…' }}"
                        class="{{ $inputClass }} pr-14 font-mono disabled:cursor-not-allowed disabled:opacity-60"
                        @disabled(!$canManageSms)
                    />
                    <button
                        type="button"
                        x-on:click="showKey = !showKey"
                        x-text="showKey ? 'Hide' : 'Show'"
                        class="absolute inset-y-0 right-3 my-auto h-5 cursor-pointer text-[10px] font-semibold text-[var(--text-secondary)] hover:text-[var(--text-primary)]"
                    ></button>
                </div>
                <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                    @if ($organization->maskedSmsApiKey())
                        Current key: <span class="font-mono">{{ $organization->maskedSmsApiKey() }}</span>. Leave blank to keep it.
                    @else
                        Encrypted at rest and never shown again after saving.
                    @endif
                </p>
                @error('smsApiKey') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <div class="mb-1 flex items-center justify-between gap-2">
                    <label for="sms-provider-sender-id" class="block text-[11px] font-semibold text-[var(--text-secondary)]">Sender ID</label>
                    <span class="text-[10px] tabular-nums {{ mb_strlen(trim($smsSenderId)) > 11 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-[var(--text-tertiary)]' }}">{{ mb_strlen(trim($smsSenderId)) }} / 11</span>
                </div>
                <input
                    id="sms-provider-sender-id"
                    type="text"
                    wire:model.live="smsSenderId"
                    placeholder="GHAMSU"
                    class="{{ $inputClass }} font-mono uppercase disabled:cursor-not-allowed disabled:opacity-60"
                    @disabled(!$canManageSms)
                />
                <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">Uppercase letters and numbers only, max 11 characters. Never truncated.</p>
                @error('smsSenderId') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>
        </div>

        <details class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)]" data-sms-advanced>
            <summary class="cursor-pointer px-3.5 py-2.5 text-[11px] font-semibold text-[var(--text-secondary)]">Advanced: Delivery Webhook</summary>
            <div class="space-y-3 border-t border-[var(--border-hairline)] p-3.5">
                <div x-data="{ showSecret: false }">
                    <label for="sms-provider-webhook-secret" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Webhook signing secret (optional)</label>
                    <div class="relative">
                        <input
                            id="sms-provider-webhook-secret"
                            x-bind:type="showSecret ? 'text' : 'password'"
                            wire:model="smsWebhookSecret"
                            autocomplete="new-password"
                            placeholder="{{ $organization->maskedSmsWebhookSecret() ?? 'Optional Arkesel webhook signing secret…' }}"
                            class="{{ $inputClass }} pr-14 font-mono disabled:cursor-not-allowed disabled:opacity-60"
                            @disabled(!$canManageSms)
                        />
                        <button
                            type="button"
                            x-on:click="showSecret = !showSecret"
                            x-text="showSecret ? 'Hide' : 'Show'"
                            class="absolute inset-y-0 right-3 my-auto h-5 cursor-pointer text-[10px] font-semibold text-[var(--text-secondary)] hover:text-[var(--text-primary)]"
                        ></button>
                    </div>
                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                        @if ($organization->maskedSmsWebhookSecret())
                            Current secret: <span class="font-mono">{{ $organization->maskedSmsWebhookSecret() }}</span>. Leave blank to keep it.
                        @else
                            Verifies signed delivery callbacks sent to your organisation's callback URL.
                        @endif
                    </p>
                    @error('smsWebhookSecret') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                @php
                    $orgSmsWebhookUrl = url('/api/sms/arkesel/callback/' . $organization->slug);
                @endphp
                <div class="rounded-xl bg-[var(--bg-subtle)] p-3 text-[11px] text-[var(--text-secondary)]" x-data="{ copied: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span>Read-only callback URL for your Arkesel dashboard:</span>
                        <button
                            type="button"
                            x-on:click="navigator.clipboard.writeText(@js($orgSmsWebhookUrl)); copied = true; setTimeout(() => copied = false, 2000)"
                            class="cursor-pointer rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2.5 py-1 text-[10px] font-semibold text-[var(--text-primary)]"
                        >
                            <span x-show="!copied">Copy</span>
                            <span x-show="copied" style="display: none;">Copied!</span>
                        </button>
                    </div>
                    <span class="mt-1 block break-all font-mono text-[var(--text-primary)]" data-sms-webhook>{{ $orgSmsWebhookUrl }}</span>
                </div>
            </div>
        </details>
    @else
        <div>
            <div class="mb-1 flex items-center justify-between gap-2">
                <label for="sms-provider-sender-id" class="block text-[11px] font-semibold text-[var(--text-secondary)]">Sender ID (optional platform override)</label>
                <span class="text-[10px] tabular-nums {{ mb_strlen(trim($smsSenderId)) > 11 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-[var(--text-tertiary)]' }}">{{ mb_strlen(trim($smsSenderId)) }} / 11</span>
            </div>
            <input
                id="sms-provider-sender-id"
                type="text"
                wire:model.live="smsSenderId"
                placeholder="{{ config('sms.arkesel.sender_id', 'TicketLab') }}"
                class="{{ $inputClass }} font-mono uppercase disabled:cursor-not-allowed disabled:opacity-60"
                @disabled(!$canManageSms)
            />
            <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">Leave blank to use the default platform sender ID. Must be approved on the platform account (max 11 characters).</p>
            @error('smsSenderId') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>
    @endunless

    <p class="text-[11px] text-[var(--text-tertiary)]">
        Changing the API key or Sender ID invalidates verification until you re-verify.
        @if ($organization->isSmsVerified() && $organization->sms_verified_at)
            Last verified {{ $organization->sms_verified_at->diffForHumans() }}.
        @endif
    </p>

    <div class="flex flex-wrap items-center gap-2">
        @if ($smsUsesPlatform)
            <button type="button" wire:click="saveSmsSettings" @disabled(!$canManageSms) class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="saveSmsSettings">Save settings</span>
                <span wire:loading wire:target="saveSmsSettings">Saving…</span>
            </button>
        @else
            <button type="button" wire:click="saveAndVerifySmsSettings" @disabled(!$canManageSms) class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="saveAndVerifySmsSettings">Save &amp; Verify</span>
                <span wire:loading wire:target="saveAndVerifySmsSettings">Verifying with Arkesel…</span>
            </button>
            <button type="button" wire:click="saveSmsSettings" @disabled(!$canManageSms) class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold hover:bg-[var(--bg-subtle)] disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="saveSmsSettings">Save Only</span>
                <span wire:loading wire:target="saveSmsSettings">Saving…</span>
            </button>
        @endif
    </div>
</div>
