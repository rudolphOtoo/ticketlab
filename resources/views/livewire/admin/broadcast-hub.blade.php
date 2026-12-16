@php
    $inputClass = 'w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden [color-scheme:light] dark:[color-scheme:dark]';
@endphp

<div class="space-y-6" wire:poll.5s>
    <div>
        <h1 class="text-xl font-bold tracking-tight sm:text-2xl">Broadcast Hub</h1>
        <p class="mt-0.5 text-xs text-[var(--text-secondary)] sm:text-sm">
            Queue email and SMS broadcasts to ticket holders of {{ $event?->title ?? 'the active event' }}. Delivery runs as tracked batches.
        </p>
    </div>

    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-800 dark:text-emerald-300">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="cursor-pointer">&times;</button>
        </div>
    @endif

    @if ($smsSettingsVisible)
        <section
            wire:key="sms-provider-card"
            class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-xs"
            data-sms-provider-card
            data-sms-expanded="{{ $smsSettingsExpanded ? 'true' : 'false' }}"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div class="min-w-0">
                    <h2 class="text-sm font-bold">SMS Provider &amp; Sender ID</h2>
                    <p class="mt-0.5 text-[11px] text-[var(--text-secondary)]">Choose the Arkesel account that sends broadcasts and ticket SMS.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge :color="$smsStatusTone" variant="outline" pill size="sm" data-sms-status>{{ $smsSettingsStatus }}</x-ui.badge>
                    <button
                        type="button"
                        wire:click="toggleSmsSettings"
                        aria-expanded="{{ $smsSettingsExpanded ? 'true' : 'false' }}"
                        class="cursor-pointer rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-1.5 text-[11px] font-semibold hover:bg-[var(--bg-subtle)]"
                        data-sms-manage
                    >
                        {{ $smsSettingsExpanded ? 'Close' : 'Configure' }}
                    </button>
                </div>
            </div>
            @if ($organization->isSmsLocked())
                <div class="border-t border-[var(--border-hairline)] px-5 py-3 text-xs text-amber-800 dark:text-amber-200" data-sms-locked>
                    <p>{{ \App\Services\Sms\OrganizationSmsManager::LOCKED_MESSAGE }}</p>
                    <p class="mt-0.5 text-[11px] opacity-80">
                        Read-only: only the platform administrator can change these settings.
                        @if ($organization->sms_locked_at)
                            Locked {{ $organization->sms_locked_at->diffForHumans() }}@if ($organization->smsLocker) by {{ $organization->smsLocker->name }}@endif.
                        @endif
                    </p>
                </div>
            @endif
            @if ($smsSettingsExpanded)
                <div wire:key="sms-provider-settings" class="border-t border-[var(--border-hairline)] p-5">
                    @include('livewire.admin.partials.sms-settings')
                </div>
            @endif
        </section>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <form wire:submit="send" class="space-y-4 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 shadow-xs lg:col-span-2">
            <h2 class="text-sm font-bold">Compose</h2>

            <div>
                <label for="broadcast-channel" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Channel</label>
                <select id="broadcast-channel" wire:model.live="channel" class="{{ $inputClass }} cursor-pointer">
                    <option value="email">Email</option>
                    <option value="sms">SMS (Arkesel)</option>
                    <option value="both">Both</option>
                </select>
            </div>

            <div>
                <label for="broadcast-audience" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Audience</label>
                <select id="broadcast-audience" wire:model.live="audience" class="{{ $inputClass }} cursor-pointer">
                    <option value="all">All ticket holders</option>
                    <option value="pending">Not yet checked in</option>
                    <option value="checked_in">Already checked in</option>
                    <option value="unpaid_registered">Unpaid registrants (registered, not paid)</option>
                </select>
                @if ($audience === 'unpaid_registered')
                    <p class="mt-1 text-[11px] text-[var(--text-secondary)]">Targets awaiting-payment registrations only. No attendee tickets/QRs exist until payment is completed.</p>
                @endif
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Ticket tiers (optional)</label>
                <div class="max-h-28 space-y-1 overflow-auto rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-2">
                    @forelse ($ticketTypes as $tier)
                        <label class="flex items-center gap-2 text-[11px] text-[var(--text-secondary)]">
                            <input type="checkbox" value="{{ $tier->id }}" wire:model.live="ticketTypeIds" class="rounded border-[var(--border-hairline)]">
                            <span>{{ $tier->name }}</span>
                        </label>
                    @empty
                        <p class="text-[11px] text-[var(--text-tertiary)]">No tiers for this event.</p>
                    @endforelse
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Target zone</label>
                @if ($isZoneBound)
                    <p class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-[11px] text-[var(--text-secondary)]">Scoped to your zone.</p>
                @else
                    <div class="max-h-28 space-y-1 overflow-auto rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-2">
                        @foreach ($zones as $zone)
                            <label class="flex items-center gap-2 text-[11px] text-[var(--text-secondary)]">
                                <input type="checkbox" value="{{ $zone->id }}" wire:model.live="targetZoneIds" class="rounded border-[var(--border-hairline)]">
                                <span>{{ $zone->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">Leave empty to target all zones.</p>
                @endif
            </div>

            <div class="rounded-xl bg-[var(--bg-subtle)] px-3 py-2 text-[11px] text-[var(--text-secondary)]">
                <p>Email recipients: <span class="font-semibold text-[var(--text-primary)]">{{ number_format($recipientCount) }}</span></p>
                <p>SMS recipients (valid Ghana mobile): <span class="font-semibold text-[var(--text-primary)]">{{ number_format($smsRecipientCount) }}</span></p>
                <p>SMS skipped/missing/invalid: <span class="font-semibold text-[var(--text-primary)]">{{ number_format($smsSkippedCount) }}</span></p>
                <p data-sms-provider-indicator>
                    Sending via:
                    <span class="font-semibold text-[var(--text-primary)]">
                        {{ $smsIsPlatform ? "Platform Arkesel ({$senderId})" : "Organization Arkesel ({$senderId})" }}
                    </span>
                    @if (!$smsIsPlatform && $smsIsVerified)
                        <span class="ml-1 rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">Verified</span>
                    @endif
                    @unless ($smsConfigured)
                        <span class="text-amber-600">(not configured)</span>
                    @endunless
                </p>
            </div>
            @if ($channel !== 'email' && $smsConfigError !== null)
                <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-200" data-sms-config-blocker>
                    <p class="font-semibold">{{ $smsConfigError }}</p>
                    @if ($smsSettingsVisible)
                        <p class="mt-1 font-semibold">Update “SMS Provider &amp; Sender ID” above to fix this.</p>
                    @endif
                </div>
            @endif
            @error('audience') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror

            @if ($channel !== 'sms')
                <div>
                    <label for="broadcast-subject" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Email subject <span class="text-rose-500">*</span></label>
                    <input id="broadcast-subject" type="text" wire:model="subject" placeholder="e.g. Gates open at 8:00 AM tomorrow" class="{{ $inputClass }}" />
                    @error('subject') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="broadcast-body" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Email message <span class="text-rose-500">*</span></label>
                    <textarea id="broadcast-body" rows="7" wire:model="body" class="{{ $inputClass }}" placeholder="Plain text. Event date and venue are appended automatically."></textarea>
                    @error('body') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
            @endif

            @if ($channel !== 'email')
                <div>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <label for="broadcast-sms-body" class="block text-xs font-semibold text-[var(--text-secondary)]">SMS message <span class="text-rose-500">*</span></label>
                        <div class="text-[10px] text-[var(--text-tertiary)]">{{ $smsSummary['encoding'] }} · {{ $smsSummary['length'] }} chars · {{ $smsSummary['segments'] }} segment(s) · {{ $smsSummary['remaining'] }} left</div>
                    </div>
                    <div class="mb-2 flex flex-wrap gap-1">
                        @foreach (['{first_name}', '{event_title}', '{zone_name}', '{ticket_code}', '{amount_due}', '{pay_link}', '{organization_name}'] as $tag)
                            <button type="button" wire:click="appendSmsTag('{{ $tag }}')" class="cursor-pointer rounded-md border border-[var(--border-hairline)] px-2 py-1 text-[10px] font-medium text-[var(--text-secondary)]">{{ $tag }}</button>
                        @endforeach
                    </div>
                    <textarea id="broadcast-sms-body" rows="5" wire:model.live="smsBody" class="{{ $inputClass }}" placeholder="Hi {first_name}, welcome to {event_title}..."></textarea>
                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">GSM-7: 160 chars/segment. Unicode/emoji: 70 chars/segment. One SMS per unique valid phone number.</p>
                    @error('smsBody') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>

                <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <p class="text-[11px] font-semibold text-[var(--text-secondary)]">Live SMS Preview</p>
                        <p class="text-[10px] text-[var(--text-tertiary)]">Rendered: {{ $smsRenderedSummary['encoding'] }} · {{ $smsRenderedSummary['length'] }} chars · {{ $smsRenderedSummary['segments'] }} segment(s) · {{ $smsRenderedSummary['remaining'] }} left</p>
                    </div>
                    <div class="mx-auto max-w-sm rounded-[1.25rem] border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs">
                        <p class="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--text-tertiary)]">From: {{ $senderId }}</p>
                        <div class="min-h-16 whitespace-pre-wrap rounded-2xl rounded-tl-md bg-[var(--bg-canvas)] px-3 py-2 text-[12px] leading-5 text-[var(--text-primary)]">{{ $smsPreviewMessage !== '' ? $smsPreviewMessage : 'Your SMS preview will appear here.' }}</div>
                    </div>
                    <p class="mt-2 text-[10px] text-[var(--text-tertiary)]">Preview sample: {{ $smsPreviewValues['first_name'] ?? 'Kwame' }} · {{ $smsPreviewValues['event_title'] ?? 'Event' }} · {{ ($smsPreviewValues['zone_name'] ?? null) ?: 'No zone selected' }} · {{ $smsPreviewValues['ticket_code'] ?? 'TCK-8492' }}</p>
                </div>

                <div class="rounded-xl border border-[var(--border-hairline)] p-3">
                    <label for="test-phone" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Test SMS number</label>
                    <div class="flex gap-2">
                        <input id="test-phone" type="text" wire:model="testPhone" placeholder="0244123456" class="{{ $inputClass }}" />
                        <button type="button" wire:click="sendTestSms" wire:loading.attr="disabled" class="shrink-0 cursor-pointer rounded-xl border border-[var(--border-hairline)] px-3 py-2 text-xs font-semibold">Send test</button>
                    </div>
                    @error('testPhone') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
            @endif

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:confirm="Queue this {{ $channel }} broadcast? Email: {{ $recipientCount }}. SMS: {{ $smsRecipientCount }} ({{ $smsSkippedCount }} skipped)."
                @disabled($event === null || ($channel === 'email' && $recipientCount === 0) || ($channel === 'sms' && ($smsRecipientCount === 0 || $smsConfigError !== null)) || ($channel === 'both' && (($recipientCount === 0 && $smsRecipientCount === 0) || $smsConfigError !== null)))
                class="w-full cursor-pointer rounded-xl bg-[var(--color-primary)] px-5 py-2.5 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs press-scale disabled:cursor-not-allowed disabled:opacity-50"
            >
                Queue Broadcast
            </button>
        </form>

        <section class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-xs lg:col-span-3">
            <div class="flex items-center justify-between border-b border-[var(--border-hairline)] px-5 py-4">
                <h2 class="text-sm font-bold">Recent Broadcasts</h2>
                <a href="{{ route('admin.queue-monitor') }}" wire:navigate class="text-xs font-semibold text-[var(--text-secondary)] hover:text-[var(--text-primary)]">Queue monitor →</a>
            </div>

            @forelse ($history as $broadcast)
                @php
                    $emailBatch = $emailBatches[$broadcast->id] ?? null;
                    $smsBatch = $smsBatches[$broadcast->id] ?? null;
                    $progress = $emailBatch?->progress() ?? $smsBatch?->progress() ?? 0;
                @endphp
                <div wire:key="broadcast-{{ $broadcast->id }}" class="space-y-2 border-b border-[var(--border-hairline)] px-5 py-4 last:border-b-0">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold">{{ $broadcast->subject }}</p>
                            <p class="text-[11px] text-[var(--text-secondary)]">
                                {{ strtoupper($broadcast->channel) }} · {{ $broadcast->event->title }} · {{ $broadcast->recipients_count }} email · {{ $broadcast->sms_recipients_count }} SMS · {{ $broadcast->created_at?->diffForHumans() }}{{ $broadcast->sender ? ' · ' . $broadcast->sender->name : '' }}
                            </p>
                        </div>
                        <span class="shrink-0 text-[11px] font-semibold text-[var(--text-secondary)]">
                            @if ($emailBatch === null && $smsBatch === null)
                                Queued
                            @elseif (($emailBatch?->cancelled() ?? false) || ($smsBatch?->cancelled() ?? false))
                                Cancelled
                            @elseif (($emailBatch === null || $emailBatch->finished()) && ($smsBatch === null || $smsBatch->finished()))
                                Done
                            @else
                                {{ $progress }}%
                            @endif
                        </span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-[var(--bg-subtle)]">
                        <div class="h-full rounded-full bg-[var(--status-success)] transition-[width] duration-500" style="width: {{ ($emailBatch?->finished() ?? true) && ($smsBatch?->finished() ?? true) ? 100 : $progress }}%"></div>
                    </div>
                    @if (($emailBatch !== null && !$emailBatch->finished() && !$emailBatch->cancelled()) || ($smsBatch !== null && !$smsBatch->finished() && !$smsBatch->cancelled()))
                        <button type="button" wire:click="cancelBroadcast({{ $broadcast->id }})" class="cursor-pointer text-[11px] font-semibold text-rose-600 hover:underline">Cancel remaining</button>
                    @endif
                </div>
            @empty
                <p class="px-5 py-12 text-center text-xs text-[var(--text-secondary)]">No broadcasts yet.</p>
            @endforelse
        </section>
    </div>
</div>
