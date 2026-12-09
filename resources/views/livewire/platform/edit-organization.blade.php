@php
    $inputClass = 'w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden';
    $labelClass = 'mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]';
    $sectionClass = 'space-y-4 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5';
    $zoneWord = trim($organization->subdivision_label) !== '' ? $organization->subdivision_label : 'Zone';
@endphp

<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <a href="{{ route('platform.organizations') }}" wire:navigate class="text-xs text-[var(--text-secondary)] underline">← Organisations</a>
        <h1 class="mt-2 text-xl font-bold tracking-tight sm:text-2xl">{{ $organization->name }}</h1>
        <p class="mt-0.5 text-xs text-[var(--text-secondary)]">Web address <span class="font-mono">/{{ $organization->slug }}</span> (not editable here: it is printed on tickets and shared links).</p>
    </div>

    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-800 dark:text-emerald-300">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="cursor-pointer">&times;</button>
        </div>
    @endif

    <form wire:submit="save" class="{{ $sectionClass }}">
        <h2 class="text-sm font-bold">Identity</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="org-name" class="{{ $labelClass }}">Name</label>
                <input id="org-name" type="text" wire:model="name" class="{{ $inputClass }}" />
                @error('name') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="org-label" class="{{ $labelClass }}">What they call a subdivision</label>
                <input id="org-label" type="text" wire:model="subdivisionLabel" class="{{ $inputClass }}" />
                @error('subdivisionLabel') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="org-email" class="{{ $labelClass }}">Contact email</label>
                <input id="org-email" type="email" wire:model="contactEmail" class="{{ $inputClass }}" />
                @error('contactEmail') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="org-phone" class="{{ $labelClass }}">Contact phone</label>
                <input id="org-phone" type="tel" wire:model="contactPhone" class="{{ $inputClass }}" />
                @error('contactPhone') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2 space-y-2" data-logo-field>
                <span class="{{ $labelClass }}">Logo</span>
                @if ($this->pendingImage('logo'))
                    <div class="flex items-center gap-3">
                        <x-media-image :value="$this->pendingImage('logo')" preset="logo" alt="New logo (save to use it)" class="size-12 rounded-lg border border-[var(--border-hairline)] object-contain" data-logo-preview />
                        <span class="text-[11px] text-[var(--text-tertiary)]">New logo. Save to use it.</span>
                    </div>
                @elseif ($organization->logo_url)
                    <div class="flex items-center gap-3">
                        <x-media-image :value="$organization->logo_url" preset="logo" :alt="$organization->name . ' logo'" class="size-12 rounded-lg border border-[var(--border-hairline)] object-contain" />
                        <button type="button" wire:click="removeLogo" wire:confirm="Remove the logo?" class="cursor-pointer text-xs font-semibold text-rose-600">Remove</button>
                    </div>
                @endif
                <x-image-upload field="logo" id="org-logo-file" label="Upload logo" />
                <p class="text-[11px] text-[var(--text-tertiary)]">Or paste an https link:</p>
                <input id="org-logo" type="url" wire:model="logoUrl" placeholder="https://…" aria-label="Logo link" class="{{ $inputClass }}" />
                @error('logoUrl') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="org-color" class="{{ $labelClass }}">Brand colour</label>
                <input id="org-color" type="color" wire:model="brandColor" class="h-9 w-full cursor-pointer rounded-xl border border-[var(--border-hairline)]" />
                @error('brandColor') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="org-tz" class="{{ $labelClass }}">Timezone</label>
                <input id="org-tz" type="text" wire:model="timezone" class="{{ $inputClass }}" />
                @error('timezone') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
        </div>
        <button type="submit" class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90">Save</button>
    </form>

    <section class="{{ $sectionClass }}" data-sms-settings>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold">SMS broadcast &amp; transactional (Arkesel)</h2>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.badge color="zinc" pill size="sm">{{ $organization->sms_uses_platform ? 'Platform account' : 'Own account' }}</x-ui.badge>
                @unless ($organization->sms_uses_platform)
                    <x-ui.badge :color="$organization->isSmsVerified() ? 'emerald' : 'amber'" pill size="sm">{{ $organization->isSmsVerified() ? 'Verified' : 'Not verified' }}</x-ui.badge>
                @endunless
                <x-ui.badge :color="$smsLocked ? 'zinc' : 'emerald'" pill size="sm">{{ $smsLocked ? 'Locked' : 'Editable' }}</x-ui.badge>
            </div>
        </div>
        <p class="text-xs text-[var(--text-secondary)]">
            Choose whether this organisation uses the platform Arkesel account or its own Arkesel API key, Sender ID, and webhook secret.
        </p>

        @if ($smsVerificationStatus)
            <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-800 dark:text-emerald-300" data-sms-verified-status>
                {{ $smsVerificationStatus }}
            </div>
        @endif

        @if ($smsVerificationError)
            <div class="rounded-xl border border-rose-500/25 bg-rose-500/10 px-3.5 py-2.5 text-xs font-medium text-rose-700 dark:text-rose-300" data-sms-verification-error>
                {{ $smsVerificationError }}
            </div>
        @endif

        <form wire:submit="saveSmsSettings" class="space-y-4">
            <div>
                <label for="sms-account" class="{{ $labelClass }}">Arkesel account</label>
                <select id="sms-account" wire:model.live="smsUsesPlatform" class="{{ $inputClass }}">
                    <option value="1">Platform Arkesel account</option>
                    <option value="0">This organisation's own Arkesel account</option>
                </select>
                @error('smsUsesPlatform') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <label for="sms-sender-id" class="block text-[11px] font-semibold text-[var(--text-secondary)]">Sender ID</label>
                        <span class="text-[10px] tabular-nums {{ mb_strlen(trim($smsSenderId)) > 11 ? 'font-semibold text-rose-500' : 'text-[var(--text-tertiary)]' }}">{{ mb_strlen(trim($smsSenderId)) }}/11</span>
                    </div>
                    <input id="sms-sender-id" type="text" wire:model.live="smsSenderId" placeholder="{{ $smsUsesPlatform ? config('sms.arkesel.sender_id', 'TicketLab') : 'e.g. PerezDome' }}" class="{{ $inputClass }} font-mono" />
                    @error('smsSenderId') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="sms-daily-limit" class="{{ $labelClass }}">Daily SMS limit (optional)</label>
                    <input id="sms-daily-limit" type="number" min="1" wire:model="smsDailyLimit" class="{{ $inputClass }}" />
                    @error('smsDailyLimit') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>

                @unless ($smsUsesPlatform)
                    <div>
                        <label for="sms-api-key" class="{{ $labelClass }}">Arkesel API key</label>
                        <input id="sms-api-key" type="password" wire:model="smsApiKey" autocomplete="new-password" placeholder="{{ $organization->maskedSmsApiKey() ?? 'Paste Arkesel API key…' }}" class="{{ $inputClass }} font-mono" />
                        <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                            @if ($organization->maskedSmsApiKey())
                                Current key: <span class="font-mono">{{ $organization->maskedSmsApiKey() }}</span>. Leave blank to keep it.
                            @else
                                Encrypted at rest and never shown again.
                            @endif
                        </p>
                        @error('smsApiKey') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="sms-webhook-secret" class="{{ $labelClass }}">Webhook secret (optional)</label>
                        <input id="sms-webhook-secret" type="password" wire:model="smsWebhookSecret" autocomplete="new-password" placeholder="{{ $organization->maskedSmsWebhookSecret() ?? 'Optional Arkesel webhook secret…' }}" class="{{ $inputClass }} font-mono" />
                        <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                            @if ($organization->maskedSmsWebhookSecret())
                                Current secret: <span class="font-mono">{{ $organization->maskedSmsWebhookSecret() }}</span>. Leave blank to keep it.
                            @else
                                Used to sign org-scoped Arkesel delivery callbacks.
                            @endif
                        </p>
                        @error('smsWebhookSecret') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2 rounded-xl bg-[var(--bg-subtle)] p-3 text-[11px] text-[var(--text-secondary)]" x-data="{ copied: false }">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p>Callback URL for this organisation's Arkesel account:</p>
                            <button
                                type="button"
                                x-on:click="navigator.clipboard.writeText(@js($organization->smsWebhookUrl())); copied = true; setTimeout(() => copied = false, 2000)"
                                class="cursor-pointer rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2.5 py-1 text-[10px] font-semibold text-[var(--text-primary)]"
                            >
                                <span x-show="!copied">Copy URL</span>
                                <span x-show="copied" style="display: none;">Copied</span>
                            </button>
                        </div>
                        <p class="mt-1 break-all font-mono text-[var(--text-primary)]" data-sms-webhook>{{ $organization->smsWebhookUrl() }}</p>
                    </div>
                @endunless
            </div>

            <p class="text-[11px] text-[var(--text-tertiary)]">
                Changing the API key or Sender ID invalidates verification until re-verified.
                @if ($organization->isSmsVerified() && $organization->sms_verified_at)
                    Last verified {{ $organization->sms_verified_at->diffForHumans() }}.
                @endif
            </p>

            <div class="flex flex-wrap gap-2">
                <button type="submit" class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90">
                    <span wire:loading.remove wire:target="saveSmsSettings">Save SMS settings</span>
                    <span wire:loading wire:target="saveSmsSettings">Saving SMS settings…</span>
                </button>
                @unless ($smsUsesPlatform)
                    <button type="button" wire:click="verifySmsCredentials" class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold">
                        <span wire:loading.remove wire:target="verifySmsCredentials">Verify Arkesel Credentials</span>
                        <span wire:loading wire:target="verifySmsCredentials">Verifying…</span>
                    </button>
                @endunless
            </div>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-4">
            <div class="text-[11px] text-[var(--text-secondary)]">
                @if ($smsLocked)
                    Locked
                    @if ($organization->sms_locked_at)
                        {{ $organization->sms_locked_at->diffForHumans() }}
                    @endif
                    @if ($organization->smsLocker)
                        by {{ $organization->smsLocker->name }}
                    @endif
                    . The organisation admin cannot change SMS credentials or sender ID.
                @else
                    The organisation admin may change SMS settings. Lock them to take that control back.
                @endif
            </div>
            <button type="button" wire:click="toggleSmsLock" class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold">
                {{ $smsLocked ? 'Unlock SMS settings' : 'Lock SMS settings' }}
            </button>
        </div>
    </section>

    <section class="{{ $sectionClass }}" data-paystack-settings>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold">Paystack gateway &amp; settlement</h2>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.badge :color="$paystack->mode($organization) === 'live' ? 'red' : 'amber'" pill size="sm">
                    {{ $paystack->mode($organization) === 'unknown' ? 'No key' : ucfirst($paystack->mode($organization)) . ' keys' }}
                </x-ui.badge>
                @if ($paystackLocked)
                    <x-ui.badge color="zinc" pill size="sm">Locked</x-ui.badge>
                @endif
            </div>
        </div>
        <p class="text-xs text-[var(--text-secondary)]">
            Choose whether this organisation pays into the platform account or its own Paystack account. An organisation
            with its own keys receives ticket money directly; the platform never sees its secret.
        </p>

        <form wire:submit="savePaystackGateway" class="space-y-3">
            <div>
                <label for="paystack-account" class="{{ $labelClass }}">Paystack account</label>
                <select id="paystack-account" wire:model.live="paystackUsesPlatform" class="{{ $inputClass }}">
                    <option value="1">Platform account</option>
                    <option value="0">This organisation's own account</option>
                </select>
                @error('paystackUsesPlatform') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>

            @unless ($paystackUsesPlatform)
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="paystack-secret" class="{{ $labelClass }}">Secret key</label>
                        <input id="paystack-secret" type="password" wire:model="paystackSecretKey" autocomplete="new-password"
                               placeholder="{{ $organization->maskedPaystackSecretKey() ?? 'sk_live_…' }}" class="{{ $inputClass }} font-mono" />
                        <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                            @if ($organization->maskedPaystackSecretKey())
                                Current key: <span class="font-mono">{{ $organization->maskedPaystackSecretKey() }}</span>. Leave blank to keep it.
                            @else
                                Paste the organisation's Paystack secret key. It is encrypted at rest and never shown again.
                            @endif
                        </p>
                        @error('paystackSecretKey') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="paystack-public" class="{{ $labelClass }}">Public key (optional)</label>
                        <input id="paystack-public" type="text" wire:model="paystackPublicKey" placeholder="pk_live_…" class="{{ $inputClass }} font-mono" />
                        @error('paystackPublicKey') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="rounded-xl bg-[var(--bg-subtle)] p-3 text-[11px] text-[var(--text-secondary)]">
                    <p>Webhook URL for this organisation's Paystack dashboard:</p>
                    <p class="mt-1 break-all font-mono text-[var(--text-primary)]" data-paystack-webhook>{{ $organization->paystackWebhookUrl() }}</p>
                </div>
            @endunless

            <p class="text-[11px] text-[var(--text-tertiary)]">
                Changing the account or rotating the secret key invalidates every zone's payout verification until it is
                checked again.
            </p>

            <button type="submit" class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90">
                <span wire:loading.remove wire:target="savePaystackGateway">Save Paystack settings</span>
                <span wire:loading wire:target="savePaystackGateway">Checking with Paystack…</span>
            </button>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-4">
            <div class="text-[11px] text-[var(--text-secondary)]">
                @if ($paystackLocked)
                    Locked
                    @if ($organization->paystack_locked_at)
                        {{ $organization->paystack_locked_at->diffForHumans() }}
                    @endif
                    @if ($organization->paystackLocker)
                        by {{ $organization->paystackLocker->name }}
                    @endif
                    . The organisation admin cannot change keys or zone payout accounts.
                @else
                    The organisation admin may change these settings. Lock them to take that control back.
                @endif
            </div>
            <button type="button" wire:click="togglePaystackLock" class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold">
                {{ $paystackLocked ? 'Unlock Paystack settings' : 'Lock Paystack settings' }}
            </button>
        </div>
    </section>

    <section class="{{ $sectionClass }}" data-service-fee>
        <h2 class="text-sm font-bold">Service fee (platform fee)</h2>
                    <p class="text-xs text-[var(--text-secondary)]">
            Flat amount in GHS kept by the main Paystack account on every paid order. Super-admin only.
            @if (!$organization->paystack_uses_platform)
                Not applicable while this organisation uses its own Paystack account: the fee is forced to 0.
            @endif
        </p>
        <form wire:submit="saveServiceFee" class="space-y-3">
            <div>
                <label for="service-fee" class="{{ $labelClass }}">Service fee per ticket (GHS)</label>
                <input id="service-fee" type="number" step="0.01" min="0" max="9999.99"
                       wire:model="serviceFee"
                       @if (!$organization->paystack_uses_platform) disabled @endif
                       class="{{ $inputClass }}" />
                @error('serviceFee') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90" @if (!$organization->paystack_uses_platform) disabled @endif>
                <span wire:loading.remove wire:target="saveServiceFee">Save service fee</span>
                <span wire:loading wire:target="saveServiceFee">Saving…</span>
            </button>
        </form>
    </section>

    <section class="{{ $sectionClass }}">
        <h2 class="text-sm font-bold">{{ \Illuminate\Support\Str::plural($zoneWord) }}</h2>
        <ul class="divide-y divide-[var(--border-hairline)] text-xs" data-zone-list>
            @forelse ($zones as $zone)
                <li class="flex items-center justify-between py-2">
                    <span class="font-medium">{{ $zone->name }}</span>
                    @if ($subaccounts->forSubdivision($zone) !== null)
                        <span class="text-[var(--status-success)]">Payout account verified</span>
                    @else
                        <span class="text-[var(--status-warning)]">No verified payout account</span>
                    @endif
                </li>
            @empty
                <li class="py-2 text-[var(--text-secondary)]">None yet.</li>
            @endforelse
        </ul>

        <form wire:submit="addZone" class="grid gap-3 border-t border-[var(--border-hairline)] pt-4 sm:grid-cols-[1fr_1fr_auto]">
            <div>
                <label for="new-zone" class="{{ $labelClass }}">New {{ strtolower($zoneWord) }}</label>
                <input id="new-zone" type="text" wire:model="newZoneName" class="{{ $inputClass }}" />
                @error('newZoneName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="new-zone-acct" class="{{ $labelClass }}">Paystack subaccount (optional)</label>
                <input id="new-zone-acct" type="text" wire:model="newZoneSubaccount" placeholder="ACCT_…" class="{{ $inputClass }} font-mono" />
                @error('newZoneSubaccount') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full cursor-pointer rounded-xl border border-[var(--border-hairline)] px-3 py-2 text-xs font-semibold">Add</button>
            </div>
        </form>
        <p class="text-[11px] text-[var(--text-tertiary)]">Renaming {{ strtolower(\Illuminate\Support\Str::plural($zoneWord)) }} and changing payout accounts is done by the organisation admin under {{ $zoneWord }} Payouts.</p>
    </section>

    <section class="{{ $sectionClass }}" data-organization-status>
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-sm font-bold">Status</h2>
            <x-ui.badge :color="match ($organization->status) { \App\Enums\OrganizationStatus::Active => 'emerald', \App\Enums\OrganizationStatus::Suspended => 'amber', default => 'zinc' }" pill size="sm">{{ $organization->status->label() }}</x-ui.badge>
        </div>
        <p class="text-xs text-[var(--text-secondary)]">
            Suspending makes its public pages unavailable, stops sales and checkout, signs its users out and keeps them out, and the scheduler skips it. Archiving does the same and hides it from the organisation list. Nothing is deleted, ticket links keep working, and either can be undone.
        </p>
        <div>
            <label for="status-reason" class="{{ $labelClass }}">Reason (required, kept in the audit trail)</label>
            <textarea id="status-reason" wire:model="statusReason" rows="2" maxlength="1000" class="{{ $inputClass }}"></textarea>
            @error('statusReason') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-wrap gap-2 text-xs font-semibold">
            @unless ($organization->isActive())
                <button type="button" wire:click="changeStatus('active')" class="cursor-pointer rounded-xl bg-emerald-600 px-4 py-2 text-white hover:bg-emerald-700">Reactivate</button>
            @endunless
            @unless ($organization->status === \App\Enums\OrganizationStatus::Suspended)
                <button type="button" wire:click="changeStatus('suspended')" wire:confirm="Suspend {{ $organization->name }}? Its pages go offline, sales stop and its users are signed out." class="cursor-pointer rounded-xl border border-amber-500/40 px-4 py-2 text-amber-700 hover:bg-amber-500/10 dark:text-amber-300">Suspend</button>
            @endunless
            @unless ($organization->status === \App\Enums\OrganizationStatus::Archived)
                <button type="button" wire:click="changeStatus('archived')" wire:confirm="Archive {{ $organization->name }}? Like suspending, and it is hidden from the organisation list." class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]">Archive</button>
            @endunless
        </div>

        <div class="space-y-3 border-t border-[var(--border-hairline)] pt-4" data-delete-organization>
            <h3 class="text-xs font-bold text-rose-600">Delete organisation</h3>
            @if ($deleteBlocker !== null)
                <p class="text-xs text-[var(--text-secondary)]" data-delete-blocked>{{ $deleteBlocker }}</p>
            @else
                <p class="text-xs text-[var(--text-secondary)]">It has no orders or payments. Deleting removes its {{ strtolower(\Illuminate\Support\Str::plural($zoneWord)) }}, users, events and images for good. Its web address becomes free again, so a new organisation can take it. This can't be undone.</p>
                <form wire:submit="deleteOrganization" class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="delete-reason" class="{{ $labelClass }}">Reason (required)</label>
                        <input id="delete-reason" type="text" wire:model="deleteReason" maxlength="1000" class="{{ $inputClass }}" />
                        @error('deleteReason') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="delete-confirmation" class="{{ $labelClass }}">Type <strong class="select-all font-mono text-[var(--text-primary)]">{{ $organization->slug }}</strong> to confirm</label>
                        <input id="delete-confirmation" type="text" wire:model="deleteConfirmation" autocomplete="off" class="{{ $inputClass }} font-mono" />
                        @error('deleteConfirmation') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="cursor-pointer rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Delete {{ $organization->name }}</button>
                    </div>
                </form>
            @endif
        </div>

        @if ($history->isNotEmpty())
            <div class="space-y-2 border-t border-[var(--border-hairline)] pt-4">
                <h3 class="text-xs font-bold">History</h3>
                <ul class="space-y-2 text-xs" data-platform-audit>
                    @foreach ($history as $entry)
                        <li>
                            <span class="font-semibold">{{ \Illuminate\Support\Str::of($entry->action)->after('organization.')->headline() }}</span>
                            by {{ $entry->user?->name ?? 'a removed user' }} · {{ $entry->created_at->format('M j, Y · g:i A') }}
                            <span class="block text-[var(--text-secondary)]">{{ $entry->reason }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>
</div>
