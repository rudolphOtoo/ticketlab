@php
    $inputClass = 'w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 font-mono text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden';
    $label = $organization->subdivision_label ?: 'Zone';
    $money = static fn(float|int|string $amount): string => 'GHS ' . number_format((float) $amount, 2);
    // Orders without a zone are the main account's own sales, so they are never owed to anyone.
    $totals = ['gross' => $ledger->sum('gross'), 'routed' => $ledger->sum('routed'), 'owed' => $ledger->except('none')->sum('owed')];
@endphp

<div class="space-y-6">
    <div>
        <h1 class="text-xl font-bold tracking-tight sm:text-2xl">{{ $label }} Payouts</h1>
        <p class="mt-0.5 text-xs text-[var(--text-secondary)] sm:text-sm">Connect each {{ strtolower($label) }} to its Paystack subaccount so ticket revenue settles straight to it, and reconcile what each one has received.</p>
    </div>

    <section class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5" data-paystack-settings>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold">Paystack gateway</h2>
            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                <x-ui.badge :color="$mode === 'live' ? 'red' : 'amber'" pill size="sm">{{ $mode === 'unknown' ? 'No key' : ucfirst($mode) . ' keys' }}</x-ui.badge>
                <x-ui.badge color="zinc" pill size="sm">{{ $organization->paystack_uses_platform ? 'Platform account' : 'Own account' }}</x-ui.badge>
                @if ($organization->isPaystackLocked())
                    <x-ui.badge color="zinc" pill size="sm">Locked</x-ui.badge>
                @endif
            </div>
        </div>

        @if ($organization->isPaystackLocked())
            <div class="mt-3 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-200" data-paystack-locked>
                Paystack settings for this organization are locked by the platform administrator.
                @if ($organization->paystack_locked_at)
                    <span class="block text-[11px] opacity-80">Locked {{ $organization->paystack_locked_at->diffForHumans() }}@if ($organization->paystackLocker) by {{ $organization->paystackLocker->name }}@endif.</span>
                @endif
            </div>
        @endif

        @if ($canManagePaystack)
            <form wire:submit="savePaystackGateway" class="mt-4 space-y-3">
                <div>
                    <label for="zone-paystack-account" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Paystack account</label>
                    <select id="zone-paystack-account" wire:model.live="paystackUsesPlatform" class="{{ $inputClass }}">
                        <option value="1">Platform account</option>
                        <option value="0">This organisation's own account</option>
                    </select>
                </div>

                @unless ($paystackUsesPlatform)
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="zone-paystack-secret" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Secret key</label>
                            <input id="zone-paystack-secret" type="password" wire:model="paystackSecretKey" autocomplete="new-password" placeholder="{{ $organization->maskedPaystackSecretKey() ?? 'sk_live_…' }}" class="{{ $inputClass }} font-mono" />
                            <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                                @if ($organization->maskedPaystackSecretKey())
                                    Current key: <span class="font-mono">{{ $organization->maskedPaystackSecretKey() }}</span>. Leave blank to keep it.
                                @else
                                    Paste the organisation's secret key. It is encrypted at rest and never shown again.
                                @endif
                            </p>
                            @error('paystackSecretKey') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="zone-paystack-public" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Public key (optional)</label>
                            <input id="zone-paystack-public" type="text" wire:model="paystackPublicKey" placeholder="pk_live_…" class="{{ $inputClass }} font-mono" />
                            @error('paystackPublicKey') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endunless

                <div class="rounded-xl bg-[var(--bg-subtle)] p-3 text-[11px] text-[var(--text-secondary)]">
                    Webhook URL for the Paystack dashboard:
                    <span class="mt-1 block break-all font-mono text-[var(--text-primary)]" data-paystack-webhook>{{ $organization->paystackWebhookUrl() }}</span>
                </div>

                <p class="text-[11px] text-[var(--text-tertiary)]">Changing the account or rotating the key invalidates every zone's payout verification until it is checked again.</p>

                <button type="submit" class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90">
                    <span wire:loading.remove wire:target="savePaystackGateway">Save Paystack settings</span>
                    <span wire:loading wire:target="savePaystackGateway">Checking with Paystack…</span>
                </button>
            </form>
        @else
            <p class="mt-3 text-[11px] text-[var(--text-secondary)]">Read-only: only the platform administrator can change these settings while they are locked.</p>
            <dl class="mt-3 grid gap-2 text-[11px] sm:grid-cols-2">
                <div>
                    <dt class="text-[var(--text-secondary)]">Secret key</dt>
                    <dd class="font-mono">{{ $organization->maskedPaystackSecretKey() ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[var(--text-secondary)]">Webhook URL</dt>
                    <dd class="break-all font-mono">{{ $organization->paystackWebhookUrl() }}</dd>
                </div>
            </dl>
        @endif
    </section>

    <section class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5" data-sms-settings>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold">SMS provider (Arkesel)</h2>
                <p class="mt-0.5 text-[11px] text-[var(--text-secondary)]">
                    Configure whether broadcasts and ticket confirmation SMS send via the TicketLab platform account or your organisation's own Arkesel account.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                <x-ui.badge color="zinc" pill size="sm">{{ $organization->sms_uses_platform ? 'Platform account' : 'Own account' }}</x-ui.badge>
                @unless ($organization->sms_uses_platform)
                    @if ($organization->isSmsVerified())
                        <x-ui.badge color="emerald" pill size="sm">Verified</x-ui.badge>
                    @else
                        <x-ui.badge color="amber" pill size="sm">Not verified</x-ui.badge>
                    @endif
                @endunless
                @if ($organization->isSmsLocked())
                    <x-ui.badge color="zinc" pill size="sm">Locked</x-ui.badge>
                @endif
            </div>
        </div>

        @if ($organization->isSmsLocked())
            <div class="mt-3 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-200" data-sms-locked>
                SMS settings for this organization are locked by the platform administrator.
                @if ($organization->sms_locked_at)
                    <span class="block text-[11px] opacity-80">Locked {{ $organization->sms_locked_at->diffForHumans() }}@if ($organization->smsLocker) by {{ $organization->smsLocker->name }}@endif.</span>
                @endif
            </div>
        @endif

        @if ($smsFlashMessage)
            <div class="mt-3 flex items-center justify-between rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-800 dark:text-emerald-300">
                <span>{{ $smsFlashMessage }}</span>
                <button type="button" wire:click="$set('smsFlashMessage', null)" class="cursor-pointer">&times;</button>
            </div>
        @endif

        @if ($smsVerificationStatus)
            <div class="mt-3 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-800 dark:text-emerald-300" data-sms-verified-status>
                {{ $smsVerificationStatus }}
            </div>
        @endif

        @if ($smsVerificationError)
            <div class="mt-3 rounded-xl border border-rose-500/25 bg-rose-500/10 px-3.5 py-2.5 text-xs font-medium text-rose-700 dark:text-rose-300" data-sms-verification-error>
                {{ $smsVerificationError }}
            </div>
        @endif

        @unless ($canManageSms)
            <p class="mt-3 text-[11px] text-[var(--text-secondary)]">Read-only: only the platform administrator can change these settings while they are locked.</p>
        @endunless

        <form wire:submit="saveSmsSettings" class="mt-4 space-y-4">
            <fieldset class="grid gap-2 sm:grid-cols-2" @disabled(!$canManageSms)>
                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3 text-xs has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                    <input type="radio" name="zone_sms_provider" wire:model.live="smsUsesPlatform" value="1" class="mt-0.5" @disabled(!$canManageSms) />
                    <span>
                        <span class="block font-semibold text-[var(--text-primary)]">Use TicketLab Platform SMS</span>
                        <span class="mt-0.5 block text-[11px] text-[var(--text-secondary)]">Send through the shared platform Arkesel account.</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3 text-xs has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                    <input type="radio" name="zone_sms_provider" wire:model.live="smsUsesPlatform" value="0" class="mt-0.5" @disabled(!$canManageSms) />
                    <span>
                        <span class="block font-semibold text-[var(--text-primary)]">Use Organization Arkesel Account</span>
                        <span class="mt-0.5 block text-[11px] text-[var(--text-secondary)]">Use your own Arkesel API key, approved Sender ID, and webhook secret.</span>
                    </span>
                </label>
            </fieldset>

            @unless ($smsUsesPlatform)
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="zone-sms-api-key" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Arkesel API key</label>
                        <input id="zone-sms-api-key" type="password" wire:model="smsApiKey" autocomplete="new-password" placeholder="{{ $organization->maskedSmsApiKey() ?? 'Paste Arkesel API key…' }}" class="{{ $inputClass }} font-mono disabled:cursor-not-allowed disabled:opacity-60" @disabled(!$canManageSms) />
                        <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                            @if ($organization->maskedSmsApiKey())
                                Current key: <span class="font-mono">{{ $organization->maskedSmsApiKey() }}</span>. Leave blank to keep it.
                            @else
                                Encrypted at rest and never exposed after saving.
                            @endif
                        </p>
                        @error('smsApiKey') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label for="zone-sms-sender-id" class="block text-[11px] font-semibold text-[var(--text-secondary)]">Sender ID</label>
                            <span class="text-[10px] tabular-nums {{ mb_strlen(trim($smsSenderId)) > 11 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-[var(--text-tertiary)]' }}">{{ mb_strlen(trim($smsSenderId)) }}/11</span>
                        </div>
                        <input id="zone-sms-sender-id" type="text" wire:model.live="smsSenderId" placeholder="e.g. PerezDome" class="{{ $inputClass }} font-mono disabled:cursor-not-allowed disabled:opacity-60" @disabled(!$canManageSms) />
                        <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">Approved alphanumeric Arkesel sender ID (max 11 chars, never truncated).</p>
                        @error('smsSenderId') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="zone-sms-webhook-secret" class="mb-1 block text-[11px] font-semibold text-[var(--text-secondary)]">Webhook secret (optional)</label>
                        <input id="zone-sms-webhook-secret" type="password" wire:model="smsWebhookSecret" autocomplete="new-password" placeholder="{{ $organization->maskedSmsWebhookSecret() ?? 'Optional Arkesel webhook signing secret…' }}" class="{{ $inputClass }} font-mono disabled:cursor-not-allowed disabled:opacity-60" @disabled(!$canManageSms) />
                        <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">
                            @if ($organization->maskedSmsWebhookSecret())
                                Current secret: <span class="font-mono">{{ $organization->maskedSmsWebhookSecret() }}</span>. Leave blank to keep it.
                            @else
                                Used to verify signed delivery callbacks on your organisation's callback URL.
                            @endif
                        </p>
                        @error('smsWebhookSecret') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    </div>
                </div>

                @php
                    $orgSmsWebhookUrl = url('/api/sms/arkesel/callback/' . $organization->slug);
                @endphp
                <div class="rounded-xl bg-[var(--bg-subtle)] p-3 text-[11px] text-[var(--text-secondary)]" x-data="{ copied: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span>Org-scoped Arkesel callback URL:</span>
                        <button
                            type="button"
                            x-on:click="navigator.clipboard.writeText(@js($orgSmsWebhookUrl)); copied = true; setTimeout(() => copied = false, 2000)"
                            class="cursor-pointer rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2.5 py-1 text-[10px] font-semibold text-[var(--text-primary)]"
                        >
                            <span x-show="!copied">Copy URL</span>
                            <span x-show="copied" style="display: none;">Copied</span>
                        </button>
                    </div>
                    <span class="mt-1 block break-all font-mono text-[var(--text-primary)]" data-sms-webhook>{{ $orgSmsWebhookUrl }}</span>
                </div>
            @else
                <div>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <label for="zone-sms-sender-id" class="block text-[11px] font-semibold text-[var(--text-secondary)]">Sender ID (optional platform override)</label>
                        <span class="text-[10px] tabular-nums {{ mb_strlen(trim($smsSenderId)) > 11 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-[var(--text-tertiary)]' }}">{{ mb_strlen(trim($smsSenderId)) }}/11</span>
                    </div>
                    <input id="zone-sms-sender-id" type="text" wire:model.live="smsSenderId" placeholder="{{ config('sms.arkesel.sender_id', 'TicketLab') }}" class="{{ $inputClass }} font-mono disabled:cursor-not-allowed disabled:opacity-60" @disabled(!$canManageSms) />
                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">Leave blank to use the default platform sender ID. Must be approved on the platform Arkesel account (max 11 chars).</p>
                    @error('smsSenderId') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>
            @endunless

            <p class="text-[11px] text-[var(--text-tertiary)]">
                Editing the Arkesel API key or Sender ID invalidates verification until you re-verify credentials.
                @if ($organization->isSmsVerified() && $organization->sms_verified_at)
                    Last verified {{ $organization->sms_verified_at->diffForHumans() }}.
                @endif
            </p>

            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" @disabled(!$canManageSms) class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50">
                    <span wire:loading.remove wire:target="saveSmsSettings">Save SMS settings</span>
                    <span wire:loading wire:target="saveSmsSettings">Saving SMS settings…</span>
                </button>
                @unless ($smsUsesPlatform)
                    <button type="button" wire:click="verifySmsCredentials" @disabled(!$canManageSms) class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold hover:bg-[var(--bg-subtle)] disabled:cursor-not-allowed disabled:opacity-50">
                        <span wire:loading.remove wire:target="verifySmsCredentials">Verify Arkesel Credentials</span>
                        <span wire:loading wire:target="verifySmsCredentials">Verifying with Arkesel…</span>
                    </button>
                @endunless
            </div>
        </form>
    </section>

    <div class="flex flex-wrap items-center gap-2 text-[11px]">
        <span class="text-[var(--text-secondary)]" data-payout-policy>
            Every paid ticket settles straight to its {{ strtolower($label) }}'s subaccount. A {{ strtolower($label) }} without a verified subaccount cannot sell paid tickets, and paid events cannot be published until every {{ strtolower($label) }} has one.
            Amounts listed as owed below are older sales that settled to the main account.
        </span>
    </div>

    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-800 dark:text-emerald-300">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="cursor-pointer">&times;</button>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        @foreach ([['Collected', $totals['gross']], ['Settled to subaccounts', $totals['routed']], ['Owed to ' . strtolower(\Illuminate\Support\Str::plural($label)), $totals['owed']]] as [$title, $amount])
            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
                <p class="text-[11px] font-medium text-[var(--text-secondary)]">{{ $title }}</p>
                <p class="mt-1 text-lg font-bold tabular-nums">{{ $money($amount) }}</p>
            </div>
        @endforeach
    </div>

    @if ($zones->isEmpty())
        <div class="rounded-3xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-12 text-center">
            <h3 class="text-sm font-semibold">No {{ strtolower(\Illuminate\Support\Str::plural($label)) }} yet</h3>
            <p class="mx-auto mt-1 max-w-sm text-xs text-[var(--text-secondary)]">All sales settle to the main Paystack account.</p>
        </div>
    @else
        <div class="overflow-x-auto rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)]">
            <table class="w-full min-w-[720px] text-left text-xs">
                <thead class="border-b border-[var(--border-hairline)] text-[11px] text-[var(--text-secondary)]">
                    <tr>
                        <th class="px-4 py-3 font-medium">{{ $label }}</th>
                        <th class="px-4 py-3 font-medium">Payout account</th>
                        <th class="px-4 py-3 text-right font-medium">Paid orders</th>
                        <th class="px-4 py-3 text-right font-medium">Settled</th>
                        <th class="px-4 py-3 text-right font-medium">Owed</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-hairline)]">
                    @foreach ($zones as $zone)
                        @php
                            $row = $ledger->get((string) $zone->id);
                            $code = $zone->paystack_subaccount_code;
                            $check = $checks[$zone->id] ?? null;
                            // Stored verification (what checkout uses), not a live Paystack call.
                            $payable = $subaccounts->forSubdivision($zone) !== null;
                        @endphp
                        <tr wire:key="zone-{{ $zone->id }}" class="align-top">
                            <td class="px-4 py-3 font-semibold">{{ $zone->name }}</td>
                            <td class="px-4 py-3">
                                @if ($editingZoneId === $zone->id && $canManagePaystack)
                                    <form wire:submit="saveZone" class="flex max-w-sm flex-col gap-2">
                                        <input type="text" wire:model="subaccountCode" placeholder="ACCT_xxxxxxxxxxxx" class="{{ $inputClass }}" autofocus />
                                        @error('subaccountCode')
                                            <p class="text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p>
                                        @enderror
                                        <p class="text-[10px] text-[var(--text-tertiary)]">Checked against your {{ $mode }} keys before saving. Leave empty to disconnect.</p>
                                        <div class="flex gap-2">
                                            <button type="submit" class="cursor-pointer rounded-lg bg-[var(--color-primary)] px-3 py-1.5 text-[11px] font-semibold text-[var(--color-primary-fg)] press-scale">
                                                <span wire:loading.remove wire:target="saveZone">Verify & save</span>
                                                <span wire:loading wire:target="saveZone">Checking Paystack…</span>
                                            </button>
                                            <button type="button" wire:click="cancelEdit" class="cursor-pointer rounded-lg px-3 py-1.5 text-[11px] font-semibold text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]">Cancel</button>
                                        </div>
                                    </form>
                                @elseif ($code === null)
                                    <x-ui.badge color="amber" pill size="sm">Not connected</x-ui.badge>
                                @else
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-[11px]">{{ $code }}</span>
                                        @if ($payable)
                                            <x-ui.badge color="emerald" pill size="sm">Verified</x-ui.badge>
                                        @elseif ($zone->payout_check_error !== null)
                                            <x-ui.badge color="red" pill size="sm">Not accepted</x-ui.badge>
                                        @else
                                            <x-ui.badge color="zinc" pill size="sm">Not verified</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]" data-payout-status>
                                        @if ($payable)
                                            Verified {{ $zone->payout_verified_at?->diffForHumans() }}@if ($zone->payout_check_error) · last check: {{ $zone->payout_check_error }}@endif
                                        @elseif ($zone->payout_check_error !== null)
                                            {{ $zone->payout_check_error }} Paid sales for {{ $zone->name }} are paused.
                                        @else
                                            Not verified for the {{ $mode }} keys. Click Verify. Paid sales are paused until it is.
                                        @endif
                                    </p>
                                    @if ($check !== null)
                                        <p class="mt-1 text-[11px] text-[var(--text-secondary)]">
                                            {{ $check['message'] ?? trim(($check['name'] ?? '') . ' · ' . ($check['bank'] ?? '') . ' ' . ($check['account'] ?? ''), ' ·') }}
                                        </p>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((int) ($row->orders ?? 0)) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $money($row->routed ?? 0) }}</td>
                            <td @class(['px-4 py-3 text-right tabular-nums', 'font-semibold text-amber-700 dark:text-amber-400' => (float) ($row->owed ?? 0) > 0])>{{ $money($row->owed ?? 0) }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @if ($editingZoneId !== $zone->id && $canManagePaystack)
                                    @if ($code !== null)
                                        <button type="button" wire:click="verifyZone({{ $zone->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-semibold text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]">
                                            <span wire:loading.remove wire:target="verifyZone({{ $zone->id }})">Verify</span>
                                            <span wire:loading wire:target="verifyZone({{ $zone->id }})">…</span>
                                        </button>
                                    @endif
                                    <button type="button" wire:click="editZone({{ $zone->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-semibold hover:bg-[var(--bg-subtle)]">{{ $code === null ? 'Connect' : 'Change' }}</button>
                                @elseif ($organization->isPaystackLocked())
                                    <span class="text-[11px] text-[var(--text-tertiary)]">Locked</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach

                    @if ($ledger->has('none'))
                        <tr class="text-[var(--text-secondary)]">
                            <td class="px-4 py-3">No {{ strtolower($label) }}</td>
                            <td class="px-4 py-3">Main account</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((int) $ledger->get('none')->orders) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">—</td>
                            <td class="px-4 py-3 text-right tabular-nums">—</td>
                            <td></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        <p class="text-[11px] text-[var(--text-tertiary)]">
            Settled amounts are the ticket value each {{ strtolower($label) }} receives; the platform fee and Paystack's processing fee stay with the main account. Owed amounts were collected centrally and need a manual transfer.
        </p>
    @endif
</div>
