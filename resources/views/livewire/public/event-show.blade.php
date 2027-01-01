<div x-data="ticketCheckout" @checkout-refreshed.window="refresh($event.detail.config)" class="min-h-screen bg-[var(--bg-canvas)] text-[var(--text-primary)] pt-20 sm:pt-24 pb-12">
    {{-- Read once when Alpine starts. Kept out of x-data so a Livewire re-render never rebuilds the buyer's state. --}}
    <script type="application/json" data-checkout-config>@json($checkout)</script>
    <x-bespoke-navbar :organization="$organization" :event="$event" :collapsible="true" :is-event-page="true" />

    <div x-data="{ donationOpen: false, customGhs: '' }" @keydown.escape.window="donationOpen = false" @donation-completed.window="donationOpen = false; customGhs = ''">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <header class="mb-8">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-[var(--text-secondary)]">{{ $organization->name }}</p>
                    <h1 class="mt-1 text-3xl font-extrabold tracking-tight text-[var(--text-primary)] sm:text-4xl">
                        {{ $customization['headline'] ?? $event->title }}
                    </h1>
                    @if (!empty($customization['tagline']))
                        <p class="mt-2 text-base text-[var(--text-secondary)] font-medium">
                            {{ $customization['tagline'] }}
                        </p>
                    @endif
                </div>

                @unless ($event->isCancelled())
                <div class="flex items-center gap-2">
                    @if ($event->donations_enabled)
                        <button
                            type="button"
                            data-donate-open
                            @click="donationOpen = true"
                            class="cursor-pointer rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-4 py-2.5 text-sm font-semibold text-[var(--text-primary)] shadow-xs hover:bg-[var(--bg-subtle)] transition press-scale"
                        >
                            Support / Donate
                        </button>
                    @endif
                    <a href="#tickets" class="hidden sm:inline-flex items-center justify-center rounded-xl bg-[var(--color-primary)] px-5 py-2.5 text-sm font-semibold text-[var(--color-primary-fg)] shadow-xs hover:opacity-90 transition press-scale">
                        Get Tickets
                    </a>
                </div>
                @endunless
            </div>
        </header>

        @if ($event->isCancelled())
            <div role="alert" data-event-cancelled class="mb-8 rounded-3xl border border-rose-500/30 bg-rose-500/10 p-6 sm:p-8">
                <h2 class="text-xl font-bold tracking-tight text-rose-800 dark:text-rose-200">This event has been cancelled</h2>
                @if (filled($event->cancellation_message))
                    <p class="mt-3 whitespace-pre-line text-sm text-[var(--text-primary)]">{{ $event->cancellation_message }}</p>
                    <p class="mt-3 text-xs text-[var(--text-secondary)]">From {{ $organization->name }}</p>
                @endif
            </div>
        @endif

        <div class="grid gap-8 lg:grid-cols-3">
            <section class="space-y-8 lg:col-span-2">
                <!-- Main Event Hero Card -->
                <div class="overflow-hidden rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-md">
                    @if ($event->bannerUrl())
                        <div class="relative">
                            <x-media-image
                                :value="$event->banner_path"
                                preset="hero"
                                :alt="$event->title"
                                sizes="(min-width: 1024px) 720px, 100vw"
                                :eager="true"
                                class="h-64 w-full object-cover sm:h-80"
                                onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';"
                            />
                            <div class="hidden h-56 w-full items-center justify-center bg-gradient-to-br from-[var(--bg-subtle)] via-[var(--bg-surface)] to-[var(--bg-canvas)] border-b border-[var(--border-hairline)] p-6 text-center text-[var(--text-primary)]">
                                <div>
                                    <p class="text-xs uppercase tracking-[0.2em] text-[var(--accent-brand)] font-bold">{{ $organization->name }}</p>
                                    <p class="mt-2 text-2xl sm:text-3xl font-black text-[var(--text-primary)]">{{ $customization['headline'] ?? $event->title }}</p>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="flex h-56 w-full items-center justify-center bg-gradient-to-br from-[var(--bg-subtle)] via-[var(--bg-surface)] to-[var(--bg-canvas)] border-b border-[var(--border-hairline)] p-6 text-center text-[var(--text-primary)]">
                            <div>
                                <p class="text-xs uppercase tracking-[0.2em] text-[var(--accent-brand)] font-bold">{{ $organization->name }}</p>
                                <p class="mt-2 text-2xl sm:text-3xl font-black text-[var(--text-primary)]">{{ $customization['headline'] ?? $event->title }}</p>
                            </div>
                        </div>
                    @endif

                    <div class="space-y-5 p-5 sm:p-7">
                        <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm text-[var(--text-secondary)]">
                            <span class="inline-flex items-center gap-2 rounded-full border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 py-1 font-medium">
                                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                {{ $event->start_at->format('D, j M Y') }} · {{ $event->start_at->format('g:i A') }}@if (! $event->start_at->isSameDay($event->end_at)) – {{ $event->end_at->format('D, j M Y, g:i A') }}@else – {{ $event->end_at->format('g:i A') }}@endif
                            </span>
                            @if ($event->venue)
                                <span class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 py-1 font-medium">
                                    📍 {{ $event->venue }}
                                </span>
                            @endif
                        </div>

                        <!-- Countdown Timer -->
                        @if ($event->start_at)
                            <div
                                x-data="{
                                    target: new Date(@js($event->start_at->toIso8601String())).getTime(),
                                    now: Date.now(),
                                    days: 0, hours: 0, minutes: 0, seconds: 0,
                                    isPast: false,
                                    init() {
                                        this.update();
                                        setInterval(() => { this.now = Date.now(); this.update(); }, 1000);
                                    },
                                    update() {
                                        const diff = this.target - this.now;
                                        if (diff <= 0) {
                                            this.isPast = true;
                                            return;
                                        }
                                        this.days = Math.floor(diff / (1000 * 60 * 60 * 24));
                                        this.hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                                        this.minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                                        this.seconds = Math.floor((diff % (1000 * 60)) / 1000);
                                    }
                                }"
                                x-show="!isPast"
                                class="grid grid-cols-4 gap-2 text-center sm:max-w-md"
                            >
                                <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-2.5">
                                    <div class="font-mono text-lg font-black text-[var(--text-primary)] tabular-nums sm:text-xl" x-text="String(days).padStart(2,'0')">00</div>
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Days</div>
                                </div>
                                <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-2.5">
                                    <div class="font-mono text-lg font-black text-[var(--text-primary)] tabular-nums sm:text-xl" x-text="String(hours).padStart(2,'0')">00</div>
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Hours</div>
                                </div>
                                <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-2.5">
                                    <div class="font-mono text-lg font-black text-[var(--text-primary)] tabular-nums sm:text-xl" x-text="String(minutes).padStart(2,'0')">00</div>
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Mins</div>
                                </div>
                                <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-2.5">
                                    <div class="font-mono text-lg font-black text-[var(--text-primary)] tabular-nums sm:text-xl" x-text="String(seconds).padStart(2,'0')">00</div>
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Secs</div>
                                </div>
                            </div>
                        @endif

                        <div>
                            <h2 class="text-base font-bold tracking-tight text-[var(--text-primary)]">About this event</h2>
                            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-[var(--text-secondary)]">
                                {{ $event->description ?: 'Join us for this special gathering. Select a ticket tier below to reserve your seat.' }}
                            </p>
                        </div>
                    </div>
                </div>

                @unless ($event->isCancelled())
                <!-- Ticket Tiers Selection Section: chosen in the browser, no server round trip per tap. The cards have no
                     colour transition: a tap shows the selection in the next frame instead of animating repaints
                     (on desktop those repaints also covered the sticky order summary, the whole page wide). -->
                <div id="tickets" class="rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-md sm:p-8 space-y-5">
                    <fieldset>
                        <legend class="text-xl font-bold tracking-tight text-[var(--text-primary)]">Choose your ticket</legend>

                        <div class="mt-5 grid gap-3 sm:grid-cols-2">
                            @foreach ($checkout['tiers'] as $tier)
                                <label
                                    wire:key="ticket-{{ $tier['id'] }}"
                                    data-ticket="{{ $tier['id'] }}"
                                    class="group block rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 text-[var(--text-primary)] cursor-pointer hover:border-[var(--text-secondary)] has-checked:border-[var(--border-focused)] has-checked:bg-[var(--color-primary)] has-checked:text-[var(--color-primary-fg)] has-checked:shadow-md has-disabled:cursor-not-allowed has-disabled:opacity-50 has-disabled:bg-[var(--bg-subtle)] has-focus-visible:ring-2 has-focus-visible:ring-[var(--border-focused)] has-focus-visible:ring-offset-2"
                                >
                                    <input
                                        type="radio"
                                        name="ticket_type"
                                        value="{{ $tier['id'] }}"
                                        class="sr-only"
                                        x-model.number="ticketId"
                                        :disabled="! selectable(tier({{ $tier['id'] }}))"
                                    />
                                    @php
                                        $ticketType = $ticketTypes->firstWhere('id', $tier['id']);
                                        $seats = $tier['seats'][$subdivisionId ?? 0] ?? $tier['seats'][0];
                                    @endphp
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="font-bold text-sm">{{ $tier['name'] }}</p>
                                            <p class="mt-1 text-xs text-[var(--text-secondary)] group-has-checked:text-[var(--color-primary-fg)]/80">
                                                {{ $ticketType?->description ?: 'Standard admittance pass' }}
                                            </p>
                                        </div>
                                        <span
                                            data-badge
                                            :data-tone="badgeTone(tier({{ $tier['id'] }}))"
                                            x-text="badge(tier({{ $tier['id'] }}))"
                                            class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-semibold bg-emerald-100 text-emerald-800 data-[tone=limited]:bg-amber-100 data-[tone=limited]:text-amber-800 data-[tone=closed]:bg-zinc-200 data-[tone=closed]:text-zinc-600 group-has-checked:bg-[var(--color-primary-fg)] group-has-checked:text-[var(--color-primary)] group-has-checked:font-bold"
                                        >{{ $tier['status'] ?? ($seats <= 0 ? 'Sold Out' : ($seats <= $tier['limitedAt'] ? 'Limited' : 'Available')) }}</span>
                                    </div>

                                    <div class="mt-4 flex items-baseline justify-between">
                                        <span class="text-lg font-black">GHS {{ number_format($tier['price'] / 100, 2) }}</span>
                                        <span class="text-[11px] text-[var(--text-secondary)] group-has-checked:text-[var(--color-primary-fg)]/80">
                                            <span data-seats-left x-text="seatsLeft(tier({{ $tier['id'] }}))">{{ $seats }}</span> left
                                        </span>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    @if ($subdivisions->isNotEmpty())
                        <div class="pt-4 border-t border-[var(--border-hairline)]">
                        <fieldset data-zone-venues>
                            <div class="flex items-baseline justify-between gap-3">
                                <legend class="text-xs font-semibold text-[var(--text-primary)]">
                                    Select your {{ $organization->subdivision_label }}
                                </legend>
                                <p class="text-[11px] text-[var(--text-tertiary)]">Pick where you'll attend</p>
                            </div>

                            <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                                @foreach ($subdivisions as $zone)
                                    @php
                                        $zv = $zoneVenues[$zone->id];
                                        $defaultWhen = $event->start_at->format('D, j M Y') . ' · ' . $event->start_at->format('g:i A');
                                        $defaultPlace = $event->venue;
                                        $showWhen = filled($zv->when()) && $zv->when() !== $defaultWhen;
                                        $showPlace = filled($zv->place()) && $zv->place() !== $defaultPlace;
                                        $areasLabel = $zv->areasLabel();
                                    @endphp
                                    <li wire:key="zone-{{ $zone->id }}" class="min-w-0">
                                        <label
                                            data-zone="{{ $zone->id }}"
                                            class="group/zone relative flex h-full w-full cursor-pointer items-start gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-3 text-left text-xs hover:border-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] has-checked:border-[var(--border-focused)] has-checked:bg-[var(--bg-subtle)] has-checked:ring-1 has-checked:ring-[var(--border-focused)] has-focus-visible:ring-2 has-focus-visible:ring-[var(--border-focused)]"
                                        >
                                            <input
                                                type="radio"
                                                name="zone"
                                                id="zone-{{ $zone->id }}"
                                                value="{{ $zone->id }}"
                                                class="sr-only"
                                                x-model.number="zoneId"
                                                @checked((int) $subdivisionId === $zone->id)
                                            />
                                            <span aria-hidden="true" class="mt-0.5 inline-flex size-4 shrink-0 items-center justify-center rounded-md border border-[var(--border-hairline)] bg-[var(--bg-input)] text-[var(--text-secondary)] group-has-checked/zone:border-[var(--color-primary)] group-has-checked/zone:bg-[var(--color-primary)] group-has-checked/zone:text-[var(--color-primary-fg)]">
                                                <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M9.69 2.104a.75.75 0 01.62 0l5.25 2.333a.75.75 0 01.44.684V8.5c0 4.064-2.676 6.77-5.73 8.327a.75.75 0 01-.68 0C6.556 15.27 3.88 12.564 3.88 8.5V5.12a.75.75 0 01.44-.683l5.37-2.334zM10 4.066 5.38 6.071V8.5c0 3.09 1.93 5.342 4.62 6.784 2.69-1.442 4.62-3.693 4.62-6.784V6.07L10 4.066z" clip-rule="evenodd"/>
                                                    <path d="M10 6.25a1.75 1.75 0 100 3.5 1.75 1.75 0 000-3.5zM7.25 12a2.75 2.75 0 015.5 0v.25H7.25V12z"/>
                                                </svg>
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="flex items-start justify-between gap-2">
                                                    <span class="block min-w-0 break-words text-sm font-bold leading-5 text-[var(--text-primary)]">{{ $zone->name }}</span>
                                                    <span aria-hidden="true" class="mt-0.5 inline-flex size-4 shrink-0 items-center justify-center rounded-full border border-[var(--border-hairline)] bg-[var(--bg-input)] text-[var(--color-primary-fg)] group-has-checked/zone:border-[var(--color-primary)] group-has-checked/zone:bg-[var(--color-primary)]">
                                                        <svg class="size-2.5 opacity-0 group-has-checked/zone:opacity-100" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.5 7.5a1 1 0 01-1.42 0l-3-3a1 1 0 111.42-1.42l2.29 2.29 6.79-6.79a1 1 0 011.42 0z" clip-rule="evenodd"/></svg>
                                                    </span>
                                                </span>
                                                @if ($showPlace)
                                                    <span class="mt-1 flex min-w-0 items-start gap-1.5 text-[11px] leading-4 text-[var(--text-secondary)]">
                                                        <span aria-hidden="true" class="shrink-0">📍</span>
                                                        <span class="min-w-0 break-words">{{ $zv->place() }}</span>
                                                    </span>
                                                @endif
                                                @if ($areasLabel)
                                                    <span class="mt-1 block break-words text-[11px] leading-4 text-[var(--text-secondary)]">({{ $areasLabel }})</span>
                                                @endif
                                                @if ($showWhen)
                                                    <span class="mt-1 block break-words text-[11px] leading-4 text-[var(--text-secondary)]">{{ $zv->when() }}</span>
                                                @endif
                                                @if (! $showWhen && ! $showPlace && ! $areasLabel)
                                                    <span class="mt-1 block text-[11px] text-[var(--text-tertiary)]">Uses the main event schedule</span>
                                                @endif
                                            </span>
                                        </label>
                                        @if ($zv->mapUrl)
                                            <a href="{{ $zv->mapUrl }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-flex pl-7 text-[11px] font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]">Open map</a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            @error('subdivisionId')
                                <p class="mt-2 text-xs text-rose-500">{{ $message }}</p>
                            @enderror
                        </fieldset>
                        </div>
                    @endif

                    <p x-show="choiceError" x-text="choiceError" x-cloak role="alert" class="text-xs font-semibold text-rose-500"></p>
                    @error('ticketTypeId')
                        <p class="text-xs font-semibold text-rose-500">{{ $message }}</p>
                    @enderror

                    <!-- Quantity Controls -->
                    <div class="pt-4 border-t border-[var(--border-hairline)] flex items-center justify-between">
                        <div>
                            <span id="quantity-label" class="text-xs font-semibold text-[var(--text-primary)]">Ticket Quantity</span>
                            <p class="text-[11px] text-[var(--text-secondary)]">Maximum {{ $checkout['maxPerOrder'] }} passes per checkout</p>
                        </div>

                        <div class="flex items-center gap-3" role="group" aria-labelledby="quantity-label">
                            <button
                                type="button"
                                @click="decrement()"
                                :disabled="quantity <= 1"
                                aria-label="Fewer tickets"
                                class="size-8 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-sm font-bold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] flex items-center justify-center cursor-pointer transition press-scale disabled:opacity-40 disabled:cursor-not-allowed"
                            >
                                -
                            </button>
                            <span data-quantity aria-live="polite" class="font-bold text-sm min-w-6 text-center text-[var(--text-primary)] tabular-nums" x-text="quantity">{{ $quantity }}</span>
                            <button
                                type="button"
                                @click="increment()"
                                :disabled="quantity >= maxQuantity"
                                aria-label="More tickets"
                                class="size-8 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-sm font-bold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] flex items-center justify-center cursor-pointer transition press-scale disabled:opacity-40 disabled:cursor-not-allowed"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </div>
                @endunless

                <!-- Speakers & Guests Grid -->
                @if ($speakers->isNotEmpty())
                    <div class="rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-md sm:p-8 space-y-6">
                        <div class="flex items-center justify-between">
                            <h2 class="text-xl font-bold tracking-tight text-[var(--text-primary)]">Featured Speakers</h2>
                            <span class="rounded-full bg-[var(--bg-subtle)] px-3 py-1 text-xs font-semibold text-[var(--text-secondary)]">
                                {{ $speakers->count() }} Profiles
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            @foreach ($speakers as $speaker)
                                <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 p-4 flex flex-col justify-between space-y-3">
                                    <div class="flex items-start gap-3">
                                        <div class="size-12 rounded-full bg-[var(--bg-subtle)] flex items-center justify-center font-bold text-sm text-[var(--text-secondary)] shrink-0 overflow-hidden border border-[var(--border-hairline)]">
                                            @if ($speaker->photoUrl())
                                                <x-media-image :value="$speaker->photo_path" preset="logo" sizes="48px" :alt="$speaker->name" class="size-full object-cover" />
                                            @else
                                                {{ substr($speaker->name, 0, 1) }}
                                            @endif
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <h3 class="text-xs font-bold text-[var(--text-primary)] truncate">{{ $speaker->name }}</h3>
                                            <p class="text-[11px] text-[var(--text-secondary)] truncate">{{ $speaker->title ?? $speaker->title_role }}</p>
                                        </div>
                                    </div>

                                    @if ($speaker->topic)
                                        <div class="rounded-lg bg-[var(--status-warning-bg)] border border-[var(--status-warning)]/20 px-2.5 py-1 text-[11px] font-medium text-[var(--status-warning)]">
                                            Topic: {{ $speaker->topic }}
                                        </div>
                                    @endif

                                    @if ($speaker->bio)
                                        <button
                                            type="button"
                                            wire:click="viewSpeaker({{ $speaker->id }})"
                                            class="text-[11px] font-semibold text-[var(--text-secondary)] hover:text-[var(--text-primary)] text-left cursor-pointer press-scale"
                                        >
                                            Read Full Bio →
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- Program Schedule Timeline -->
                @if ($schedules->isNotEmpty())
                    <div class="rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-md sm:p-8 space-y-5">
                        <div class="flex items-center justify-between">
                            <h2 class="text-xl font-bold tracking-tight text-[var(--text-primary)]">Program Schedule</h2>
                        </div>

                        <div x-data="{ tab: @js($scheduleDays->keys()->first()) }" class="space-y-4">
                            @if ($scheduleDays->count() > 1)
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($scheduleDays as $dayLabel => $daySessions)
                                        <button
                                            type="button"
                                            @click="tab = @js($dayLabel)"
                                            :class="tab === @js($dayLabel) ? 'bg-[var(--color-primary)] text-[var(--color-primary-fg)] font-semibold shadow-xs' : 'border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                                            class="rounded-full px-3 py-1 text-xs transition cursor-pointer press-scale"
                                        >
                                            {{ $dayLabel }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div class="space-y-2.5">
                                @foreach ($scheduleDays as $dayLabel => $daySessions)
                                    <div x-show="tab === @js($dayLabel)" class="space-y-2.5">
                                        @foreach ($daySessions as $session)
                                            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                                <div class="flex items-start gap-3">
                                                    <div class="min-w-20 font-mono text-xs font-bold text-[var(--text-tertiary)] pt-0.5">
                                                        {{ $session->start_time ?? 'TBA' }}
                                                    </div>
                                                    <div>
                                                        <h4 class="text-xs sm:text-sm font-bold text-[var(--text-primary)]">
                                                            {{ $session->session_title ?? $session->title }}
                                                        </h4>
                                                        <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">
                                                            @if ($session->speaker_name)
                                                                <span class="text-[var(--status-warning)] font-medium">Speaker: {{ $session->speaker_name }}</span>
                                                            @endif
                                                            @if ($session->venue_hall ?? $session->location)
                                                                <span>• {{ $session->venue_hall ?? $session->location }}</span>
                                                            @endif
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                <!-- Frequently Asked Questions (FAQs) Accordion -->
                @if ($faqs->isNotEmpty())
                    <div class="rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-md sm:p-8 space-y-5">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div>
                                <h2 class="text-xl font-bold tracking-tight text-[var(--text-primary)]">Frequently Asked Questions</h2>
                            </div>
                            <div class="w-full sm:w-64">
                                <input
                                    type="text"
                                    wire:model.live.debounce.300ms="faqSearch"
                                    placeholder="Search FAQs..."
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3 py-1.5 text-xs text-[var(--text-primary)] placeholder-[var(--text-tertiary)] focus:border-[var(--border-focused)] focus:outline-hidden"
                                />
                            </div>
                        </div>

                        <div class="space-y-3">
                            @foreach ($faqs as $faq)
                                <details class="group rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 p-4 cursor-pointer focus-ring">
                                    <summary class="text-xs sm:text-sm font-bold text-[var(--text-primary)] flex items-center justify-between list-none">
                                        <span>{{ $faq->question }}</span>
                                        <span class="text-xs text-[var(--text-tertiary)] group-open:rotate-180 transition-transform duration-200 ease-out">▼</span>
                                    </summary>
                                    <p class="text-xs text-[var(--text-secondary)] mt-3 leading-relaxed border-t border-[var(--border-hairline)] pt-3">
                                        {{ $faq->answer }}
                                    </p>
                                </details>
                            @endforeach
                        </div>
                    </div>
                @endif


            </section>

            <!-- Order Summary Sticky Card (Right Rail): worked out in the browser from the same fee formula as the server -->
            {{-- On desktop the summary is sticky and changes on every tap; containing its layout and paint keeps those
                 repaints inside it. The padding (offset by the negative margin) leaves room for the card's shadow.
                 It sticks below the fixed navbar: top-20 plus that padding puts the card at 6rem, the same space the
                 page keeps clear at the top (sm:pt-24); the navbar ends at 62-74px. --}}
            @unless ($event->isCancelled())
            <aside class="lg:sticky lg:top-20 lg:self-start lg:-m-4 lg:p-4 lg:[contain:layout_paint]">
                <div class="rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-md space-y-5" data-order-summary>
                    <p class="text-xs font-semibold text-[var(--text-tertiary)] uppercase tracking-wider">Order Summary</p>

                    <div x-show="ticket" @if ($initialTicket === null) x-cloak @endif class="space-y-5">
                        <div class="flex items-start justify-between gap-4 border-b border-[var(--border-hairline)] pb-4">
                            <div class="min-w-0">
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Selected ticket</p>
                                <p class="truncate font-bold text-[var(--text-primary)]" data-summary-tier x-text="ticket?.name">{{ $initialTicket['name'] ?? '' }}</p>
                                <p class="text-xs text-[var(--text-secondary)] mt-0.5">
                                    <span x-text="ticket ? money(ticket.price) : ''">GHS {{ number_format(($initialTicket['price'] ?? 0) / 100, 2) }}</span>
                                    x <span class="font-semibold text-[var(--text-primary)]" data-summary-quantity x-text="quantity">{{ $quantity }}</span>
                                </p>
                            </div>
                            <p class="shrink-0 font-bold text-[var(--text-primary)]" x-text="money(totals.net)">GHS {{ number_format($initialTotals['net'], 2) }}</p>
                        </div>

                        @if ($subdivisions->isNotEmpty())
                            <div class="min-h-16 text-xs" data-selected-zone>
                                <p class="font-semibold text-[var(--text-secondary)]">{{ $organization->subdivision_label }}</p>
                                <template x-if="zone">
                                    <div>
                                        <p class="font-bold text-[var(--text-primary)]" data-zone-name x-text="zone.name"></p>
                                        <p class="text-[var(--text-secondary)]" data-zone-when x-text="zone.when"></p>
                                        <p class="text-[var(--text-secondary)]" data-zone-place x-show="zone.place" x-text="'📍 ' + zone.place"></p>
                                    </div>
                                </template>
                                <p x-show="! zone" class="text-[var(--text-tertiary)]">Choose your {{ strtolower($organization->subdivision_label) }}</p>
                            </div>
                        @endif

                        @if ($hasOffers)
                            <div class="space-y-2" x-data="{ showOffer: @js($appliedOfferId !== null || $errors->has('offerCode')) }">
                                <button
                                    type="button"
                                    x-show="!showOffer"
                                    x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none"
                                    x-transition:enter-start="opacity-0 -translate-y-0.5"
                                    x-transition:enter-end="opacity-100 translate-y-0"
                                    x-transition:leave="transition ease-in duration-100 motion-reduce:transition-none"
                                    x-transition:leave-start="opacity-100"
                                    x-transition:leave-end="opacity-0"
                                    @click="showOffer = true; $nextTick(() => $refs.offerCode?.focus())"
                                    class="text-xs font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]"
                                >
                                    Have a code?
                                </button>
                                <div
                                    x-show="showOffer"
                                    x-cloak
                                    x-transition:enter="transition ease-out duration-200 motion-reduce:transition-none"
                                    x-transition:enter-start="opacity-0 -translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0"
                                    x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
                                    x-transition:leave-start="opacity-100 translate-y-0"
                                    x-transition:leave-end="opacity-0 -translate-y-1"
                                    class="space-y-2 motion-reduce:transform-none"
                                >
                                    <div class="flex gap-2">
                                        <input x-ref="offerCode" type="text" wire:model="offerCode" placeholder="Offer code" class="min-w-0 flex-1 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs" />
                                        <button type="button" wire:click="applyOffer" class="rounded-xl border border-[var(--border-hairline)] px-3 py-2 text-xs font-semibold">Apply</button>
                                        @if ($appliedOfferId !== null)
                                            <button type="button" wire:click="removeOffer" class="rounded-xl border border-rose-500/40 px-3 py-2 text-xs font-semibold text-rose-600">Remove</button>
                                        @endif
                                    </div>
                                    @error('offerCode') <p class="text-xs text-rose-500">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif

                        <dl class="space-y-2 text-xs">
                            <div class="flex justify-between text-[var(--text-secondary)]">
                                <dt>Ticket Subtotal</dt>
                                <dd class="font-medium text-[var(--text-primary)]" data-summary-subtotal x-text="money(totals.subtotal)">GHS {{ number_format((($initialTicket['price'] ?? 0) * $quantity) / 100, 2) }}</dd>
                            </div>
                            <div class="flex justify-between text-[var(--text-secondary)]" data-summary-discount x-show="totals.discount > 0" x-cloak>
                                <dt>Discount <span class="text-[var(--text-tertiary)]" x-text="offer?.code ? '(' + offer.code + ')' : ''"></span></dt>
                                <dd class="font-semibold text-emerald-600 dark:text-emerald-400" x-text="'− ' + money(totals.discount)"></dd>
                            </div>
                            @if ($checkout['fee']['platformFee'] > 0)
                                <div class="flex justify-between text-[var(--text-secondary)]">
                                    <dt>Platform Fee</dt>
                                    <dd class="font-medium text-[var(--text-primary)]" x-text="money(totals.platformFee)">GHS {{ number_format($initialTotals['platform_fee'], 2) }}</dd>
                                </div>
                            @endif
                            <div class="flex justify-between text-[var(--text-secondary)]">
                                <dt>Processing Fee</dt>
                                <dd class="font-medium text-[var(--text-primary)]" data-processing-fee x-text="money(totals.processingFee)">GHS {{ number_format($initialTotals['processing_fee'], 2) }}</dd>
                            </div>
                            <div class="flex justify-between border-t border-[var(--border-hairline)] pt-3 text-sm font-bold text-[var(--text-primary)]">
                                <dt>Total Payable</dt>
                                <dd class="text-base text-[var(--text-primary)]" data-total x-text="money(totals.gross)">GHS {{ number_format($initialTotals['gross'], 2) }}</dd>
                            </div>
                        </dl>

                        <button
                            type="button"
                            @click="proceed()"
                            data-proceed
                            class="w-full cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-3 text-sm font-semibold text-[var(--color-primary-fg)] shadow-xs hover:opacity-90 transition press-scale text-center"
                        >
                            Proceed to Checkout →
                        </button>
                    </div>

                    <div x-show="! ticket" @if ($initialTicket !== null) x-cloak @endif class="py-8 text-center text-[var(--text-tertiary)] text-xs">
                        Select a ticket tier to review checkout pricing.
                    </div>
                </div>
            </aside>
            @endunless
        </div>
    </div>

    <!-- Checkout details: always in the page and opened by Alpine, so "Proceed" needs no round trip -->
    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @keydown.escape.window="open = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs overflow-y-auto"
        data-checkout-modal
    >
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="checkout-title"
            @click.outside="if (! paying) open = false"
            x-trap.noscroll="open"
            data-checkout-modal-panel
            x-show="open"
            x-transition:enter="transition ease-out duration-200 motion-reduce:transition-none"
            x-transition:enter-start="opacity-0 translate-y-2 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-1 scale-95"
            class="w-full max-w-lg rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl sm:p-8 space-y-5 my-8 max-h-[90vh] overflow-y-auto motion-reduce:transform-none"
        >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]" data-step-indicator>
                            Step <span x-text="stepIndex + 1"></span> of <span x-text="stepCount()"></span>
                            <span class="normal-case tracking-normal text-[var(--text-secondary)]">· <span x-text="currentStep().label || currentStep().title"></span></span>
                        </p>
                        <h3 id="checkout-title" class="text-lg font-bold text-[var(--text-primary)]" x-text="currentStep().title">Your details</h3>
                        <p class="text-xs text-[var(--text-secondary)] mt-0.5">
                            <span x-text="ticket?.name"></span> • <span x-text="quantity"></span> ticket(s)<template x-if="zone"><span> • <span x-text="zone.name"></span></span></template>
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="open = false"
                        class="size-8 shrink-0 rounded-full border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] flex items-center justify-center transition cursor-pointer press-scale"
                        aria-label="Close checkout"
                    >
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <div class="space-y-2" aria-hidden="true">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-[var(--bg-subtle)]">
                        <div class="h-full rounded-full bg-[var(--color-primary)] transition-[width] duration-200 ease-out motion-reduce:transition-none" :style="`width:${progressPct()}%`"></div>
                    </div>
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                        <template x-for="(step, index) in steps()" :key="step.key">
                            <button type="button"
                                    @click="index < stepIndex ? goToStep(index) : null"
                                    :disabled="index > stepIndex"
                                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-semibold whitespace-nowrap transition-all duration-200 ease-out motion-reduce:transition-none disabled:cursor-default"
                                    :class="index === stepIndex ? 'border-[var(--border-focused)] bg-[var(--bg-subtle)] text-[var(--text-primary)] scale-[1.01]' : (stepIsComplete(index) ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 cursor-pointer hover:opacity-80' : 'border-[var(--border-hairline)] text-[var(--text-tertiary)]')">
                                <span class="inline-flex size-3 items-center justify-center">
                                    <svg x-show="stepIsComplete(index)" x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0 scale-75" x-transition:enter-end="opacity-100 scale-100" x-cloak class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span x-show="!stepIsComplete(index)" class="size-1.5 rounded-full" :class="index === stepIndex ? 'bg-[var(--text-primary)]' : 'bg-[var(--text-tertiary)]/50'"></span>
                                </span>
                                <span x-text="step.label || (index + 1)"></span>
                            </button>
                        </template>
                    </div>
                </div>

                @if ($flashMessage)
                    <div class="rounded-xl bg-[var(--status-success-bg)] border border-[var(--status-success)]/20 p-3 text-xs text-[var(--status-success)] font-medium">
                        {{ $flashMessage }}
                    </div>
                @endif

                <div x-show="completedFree" x-cloak role="status" class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 p-3 text-xs text-emerald-700 dark:text-emerald-300 font-medium motion-safe:animate-pulse">
                    Registration confirmed — getting your ticket ready…
                </div>

                <p x-show="choiceError && open" x-text="choiceError" x-cloak role="alert" class="rounded-xl bg-[var(--status-danger-bg)] border border-[var(--status-danger)]/20 p-3 text-xs text-[var(--status-danger)] font-medium"></p>

                {{-- Problems with the order itself (price changed, sold out, zone not payable) from the server's re-check. --}}
                @foreach (['payment', 'clientTotalPesewas', 'ticketTypeId', 'quantity', 'subdivisionId'] as $orderError)
                    @error($orderError)
                        <div role="alert" data-order-error class="rounded-xl bg-[var(--status-danger-bg)] border border-[var(--status-danger)]/20 p-3 text-xs text-[var(--status-danger)] font-medium">
                            {{ $message }}
                        </div>
                    @enderror
                @endforeach

                <form @submit.prevent="submit()" @keydown="handleEnter($event)" class="space-y-4" novalidate :data-step-direction="stepDirection">
                    <style>
                        [data-step-direction="forward"] [data-step-panel].step-enter-start { opacity:0; transform: translateX(0.75rem); }
                        [data-step-direction="forward"] [data-step-panel].step-enter-end { opacity:1; transform: translateX(0); }
                        [data-step-direction="forward"] [data-step-panel].step-leave-start { opacity:1; transform: translateX(0); }
                        [data-step-direction="forward"] [data-step-panel].step-leave-end { opacity:0; transform: translateX(-0.75rem); }
                        [data-step-direction="backward"] [data-step-panel].step-enter-start { opacity:0; transform: translateX(-0.75rem); }
                        [data-step-direction="backward"] [data-step-panel].step-enter-end { opacity:1; transform: translateX(0); }
                        [data-step-direction="backward"] [data-step-panel].step-leave-start { opacity:1; transform: translateX(0); }
                        [data-step-direction="backward"] [data-step-panel].step-leave-end { opacity:0; transform: translateX(0.75rem); }
                        @media (prefers-reduced-motion: reduce) {
                            [data-step-direction] [data-step-panel].step-enter-start,
                            [data-step-direction] [data-step-panel].step-enter-end,
                            [data-step-direction] [data-step-panel].step-leave-start,
                            [data-step-direction] [data-step-panel].step-leave-end { transform:none !important; opacity:1 !important; }
                        }
                    </style>
                    <div x-show="currentStep().kind === 'contact'" x-transition:enter="transition ease-out duration-180" x-transition:enter-start="step-enter-start" x-transition:enter-end="step-enter-end" x-transition:leave="transition ease-in duration-140" x-transition:leave-start="step-leave-start" x-transition:leave-end="step-leave-end" class="space-y-4 motion-reduce:transition-none" data-step="contact" data-step-panel>
                        <div>
                            <label for="customerName" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Full Name <span class="text-rose-500">*</span></label>
                            <input
                                id="customerName"
                                type="text"
                                wire:model="customerName"
                                autocomplete="name"
                                maxlength="255"
                                class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
                                placeholder="Kwame Mensah"
                                data-contact-field="customerName"
                            />
                            <p x-show="clientErrorForContact('customerName')" x-text="clientErrorForContact('customerName')" x-cloak class="mt-1 text-xs text-rose-500" aria-live="polite"></p>
                            @error('customerName') <p class="mt-1 text-xs text-rose-500" data-server-error data-error-step="contact">{{ $message }}</p> @enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="customerEmail" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Email Address <span class="text-rose-500">*</span></label>
                                <input
                                    id="customerEmail"
                                    type="email"
                                    wire:model="customerEmail"
                                    autocomplete="email"
                                    inputmode="email"
                                    maxlength="255"
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
                                    placeholder="kwame@example.com"
                                    data-contact-field="customerEmail"
                                />
                                <p x-show="clientErrorForContact('customerEmail')" x-text="clientErrorForContact('customerEmail')" x-cloak class="mt-1 text-xs text-rose-500" aria-live="polite"></p>
                                @error('customerEmail') <p class="mt-1 text-xs text-rose-500" data-server-error data-error-step="contact">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="customerPhone" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Mobile Phone <span class="text-rose-500">*</span></label>
                                <input
                                    id="customerPhone"
                                    type="tel"
                                    wire:model="customerPhone"
                                    autocomplete="tel"
                                    inputmode="tel"
                                    maxlength="50"
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
                                    placeholder="0244123456"
                                    data-contact-field="customerPhone"
                                />
                                <p class="mt-1 text-[11px] text-[var(--text-secondary)]">For SMS updates. Paystack may ask for a MoMo/payment number separately.</p>
                                <p x-show="clientErrorForContact('customerPhone')" x-text="clientErrorForContact('customerPhone')" x-cloak class="mt-1 text-xs text-rose-500" aria-live="polite"></p>
                                @error('customerPhone') <p class="mt-1 text-xs text-rose-500" data-server-error data-error-step="contact">{{ $message }}</p> @enderror
                            </div>

                            <div class="sm:col-start-2">
                                <label for="customerPhoneConfirmation" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Confirm mobile number <span class="text-rose-500">*</span></label>
                                <input
                                    id="customerPhoneConfirmation"
                                    type="tel"
                                    wire:model="customerPhoneConfirmation"
                                    autocomplete="off"
                                    inputmode="tel"
                                    maxlength="50"
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
                                    placeholder="0244123456"
                                    data-contact-field="customerPhoneConfirmation"
                                />
                                <p x-show="clientErrorForContact('customerPhoneConfirmation')" x-text="clientErrorForContact('customerPhoneConfirmation')" x-cloak class="mt-1 text-xs text-rose-500" aria-live="polite"></p>
                                @error('customerPhoneConfirmation') <p class="mt-1 text-xs text-rose-500" data-server-error data-error-step="contact">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <p class="text-[11px] text-[var(--text-secondary)]">Your confirmation and ticket access will be sent to the email/phone above.</p>

                        @if ($subdivisions->isNotEmpty())
                            <div class="rounded-xl border border-[var(--border-hairline)] px-3.5 py-2.5 text-xs bg-[var(--bg-subtle)]/40" data-chosen-zone-venue>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-[var(--text-secondary)]">{{ $organization->subdivision_label }}</span>
                                    <button type="button" @click="open = false; $nextTick(() => document.querySelector('[data-zone-venues] input:checked, [data-zone-venues] input')?.focus())" class="text-[11px] font-semibold underline text-[var(--text-secondary)] cursor-pointer">Change</button>
                                </div>
                                <p class="font-bold text-[var(--text-primary)] mt-0.5" x-text="zone?.name"></p>
                                <p class="text-[11px] text-[var(--text-secondary)]">
                                    <span x-text="zone?.when"></span><span x-show="zone?.place" x-text="' · 📍 ' + zone?.place"></span>
                                </p>
                            </div>
                        @endif
                    </div>

                    @if ($formFields->isNotEmpty())
                        @php
                            $unsectionedOrder = $orderFormFields->whereNull('event_form_section_id')->values();
                            $unsectionedAttendee = $attendeeFormFields->whereNull('event_form_section_id')->values();
                            $sectionBlocks = $formSections->map(function ($section) use ($orderFormFields, $attendeeFormFields) {
                                return [
                                    'section' => $section,
                                    'order' => $orderFormFields->where('event_form_section_id', $section->id)->values(),
                                    'attendee' => $attendeeFormFields->where('event_form_section_id', $section->id)->values(),
                                ];
                            })->filter(fn ($block) => $block['order']->isNotEmpty() || $block['attendee']->isNotEmpty())->values();
                        @endphp

                        @if ($unsectionedOrder->isNotEmpty() || $unsectionedAttendee->isNotEmpty())
                            <section
                                x-show="currentStep().kind === 'unsectioned'"
                                x-transition:enter="transition ease-out duration-180" x-transition:enter-start="step-enter-start" x-transition:enter-end="step-enter-end" x-transition:leave="transition ease-in duration-140" x-transition:leave-start="step-leave-start" x-transition:leave-end="step-leave-end"
                                x-cloak
                                class="space-y-4 motion-reduce:transition-none"
                                data-step="unsectioned"
                                data-question-section="general"
                                data-step-panel
                            >
                                <div>
                                    <p class="text-xs font-bold text-[var(--text-primary)]">Additional information</p>
                                    <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">A few quick details for this registration.</p>
                                </div>

                                @foreach ($unsectionedOrder as $field)
                                    <div x-show="isQuestionVisible({{ $field->id }})" x-cloak>
                                        @include('livewire.public.partials.question-field', [
                                            'field' => $field,
                                            'answerPath' => 'customFieldResponses.' . $field->field_key,
                                            'idPrefix' => 'order',
                                        ])
                                    </div>
                                @endforeach

                                @if ($unsectionedAttendee->isNotEmpty())
                                    <div class="space-y-3 border-t border-[var(--border-hairline)] pt-3">
                                        <p class="text-[11px] font-semibold text-[var(--text-secondary)]" x-text="quantity > 1 ? 'Delegate details' : 'Attendee details'">Delegate details</p>
                                        @for ($ticketIndex = 0; $ticketIndex < $maxPerOrder; $ticketIndex++)
                                            <fieldset wire:key="attendee-general-{{ $ticketIndex }}" x-show="quantity > {{ $ticketIndex }}" x-cloak class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-3" data-delegate-card="{{ $ticketIndex }}">
                                                <legend class="px-2 text-[11px] font-bold text-[var(--text-primary)]">
                                                    <span class="inline-flex items-center gap-1.5">
                                                        <span class="inline-flex size-5 items-center justify-center rounded-full bg-[var(--color-primary)] text-[10px] font-bold text-[var(--color-primary-fg)]">{{ $ticketIndex + 1 }}</span>
                                                        <span x-text="attendeeLabel({{ $ticketIndex }})">Delegate {{ $ticketIndex + 1 }}</span>
                                                    </span>
                                                </legend>
                                                <p class="text-[11px] text-[var(--text-secondary)]">Ticket {{ $ticketIndex + 1 }} details</p>
                                                @foreach ($unsectionedAttendee as $field)
                                                    <div x-show="isQuestionVisible({{ $field->id }})" x-cloak>
                                                        @include('livewire.public.partials.question-field', [
                                                            'field' => $field,
                                                            'answerPath' => 'customFieldResponses.' . $field->field_key . '__per_attendee.' . $ticketIndex,
                                                            'idPrefix' => 'ticket-' . $ticketIndex,
                                                            'attendeeIndex' => $ticketIndex,
                                                        ])
                                                    </div>
                                                @endforeach
                                            </fieldset>
                                        @endfor
                                    </div>
                                @endif
                            </section>
                        @endif

                        @foreach ($sectionBlocks as $block)
                            @php($section = $block['section'])
                            <section
                                wire:key="section-step-{{ $section->id }}"
                                x-show="currentStep().kind === 'section' && currentStep().sectionId === {{ $section->id }}"
                                x-transition:enter="transition ease-out duration-180" x-transition:enter-start="step-enter-start" x-transition:enter-end="step-enter-end" x-transition:leave="transition ease-in duration-140" x-transition:leave-start="step-leave-start" x-transition:leave-end="step-leave-end"
                                x-cloak
                                class="space-y-4 motion-reduce:transition-none"
                                data-step="section-{{ $section->id }}"
                                data-question-section="{{ $section->id }}"
                                data-step-panel
                            >
                                <div>
                                    <p class="text-xs font-bold text-[var(--text-primary)]">{{ $section->title }}</p>
                                    @if (filled($section->description))
                                        <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">{{ $section->description }}</p>
                                    @endif
                                </div>

                                @foreach ($block['order'] as $field)
                                    <div x-show="isQuestionVisible({{ $field->id }})" x-cloak>
                                        @include('livewire.public.partials.question-field', [
                                            'field' => $field,
                                            'answerPath' => 'customFieldResponses.' . $field->field_key,
                                            'idPrefix' => 'order',
                                        ])
                                    </div>
                                @endforeach

                                @if ($block['attendee']->isNotEmpty())
                                    <div class="space-y-3 border-t border-[var(--border-hairline)] pt-3">
                                        <p class="text-[11px] font-semibold text-[var(--text-secondary)]" x-text="quantity > 1 ? 'Delegate details' : 'Attendee details'">Delegate details</p>
                                        @for ($ticketIndex = 0; $ticketIndex < $maxPerOrder; $ticketIndex++)
                                            <fieldset wire:key="section-{{ $section->id }}-attendee-{{ $ticketIndex }}" x-show="quantity > {{ $ticketIndex }}" x-cloak class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-3" data-delegate-card="{{ $ticketIndex }}">
                                                <legend class="px-2 text-[11px] font-bold text-[var(--text-primary)]">
                                                    <span class="inline-flex items-center gap-1.5">
                                                        <span class="inline-flex size-5 items-center justify-center rounded-full bg-[var(--color-primary)] text-[10px] font-bold text-[var(--color-primary-fg)]">{{ $ticketIndex + 1 }}</span>
                                                        <span x-text="attendeeLabel({{ $ticketIndex }})">Delegate {{ $ticketIndex + 1 }}</span>
                                                    </span>
                                                </legend>
                                                <p class="text-[11px] text-[var(--text-secondary)]">Ticket {{ $ticketIndex + 1 }} details</p>
                                                @foreach ($block['attendee'] as $field)
                                                    <div x-show="isQuestionVisible({{ $field->id }})" x-cloak>
                                                        @include('livewire.public.partials.question-field', [
                                                            'field' => $field,
                                                            'answerPath' => 'customFieldResponses.' . $field->field_key . '__per_attendee.' . $ticketIndex,
                                                            'idPrefix' => 'ticket-' . $ticketIndex,
                                                            'attendeeIndex' => $ticketIndex,
                                                        ])
                                                    </div>
                                                @endforeach
                                            </fieldset>
                                        @endfor
                                    </div>
                                @endif
                            </section>
                        @endforeach
                    @endif

                    <section
                        x-show="currentStep().kind === 'review'"
                        x-transition:enter="transition ease-out duration-180" x-transition:enter-start="step-enter-start" x-transition:enter-end="step-enter-end" x-transition:leave="transition ease-in duration-140" x-transition:leave-start="step-leave-start" x-transition:leave-end="step-leave-end"
                        x-cloak
                        class="space-y-4 motion-reduce:transition-none"
                        data-step="review"
                        data-step-panel
                    >
                        <div>
                            <p class="text-xs font-bold text-[var(--text-primary)]">Review your registration</p>
                            <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">Confirm the details below before completing your order.</p>
                        </div>

                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Tickets</p>
                                    <p class="mt-1 text-xs font-bold text-[var(--text-primary)]"><span x-text="ticket?.name"></span> <span class="font-medium text-[var(--text-secondary)]">× <span x-text="quantity"></span></span></p>
                                    <template x-if="zone">
                                        <p class="mt-1 text-[11px] text-[var(--text-secondary)]">
                                            <span class="font-semibold">{{ $organization->subdivision_label }}:</span>
                                            <span x-text="zone.name"></span>
                                            <span x-show="zone.place" x-text="' · 📍 ' + zone.place"></span>
                                        </p>
                                    </template>
                                </div>
                                <button type="button" @click="open = false; $nextTick(() => document.querySelector('#tickets')?.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth' }))" class="shrink-0 text-[11px] font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]">Edit</button>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Booking contact</p>
                                    <p class="mt-1 text-[11px] text-[var(--text-secondary)]">Confirmation and ticket access go here.</p>
                                </div>
                                <button type="button" @click="goTo('contact')" class="shrink-0 text-[11px] font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]">Edit</button>
                            </div>
                            <dl class="grid gap-2 text-xs sm:grid-cols-2">
                                <template x-for="item in reviewItems().filter((entry) => ['Name','Email','Phone'].includes(entry.label))" :key="item.label">
                                    <div class="min-w-0">
                                        <dt class="text-[11px] text-[var(--text-tertiary)]" x-text="item.label"></dt>
                                        <dd class="mt-0.5 break-words font-medium text-[var(--text-primary)]" x-text="item.value"></dd>
                                    </div>
                                </template>
                            </dl>
                        </div>

                        <template x-if="reviewItems().filter((entry) => !['Name','Email','Phone'].includes(entry.label)).length > 0">
                            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-3">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Registration details</p>
                                    <button type="button" @click="goToStep(firstQuestionStepIndex())" class="shrink-0 text-[11px] font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]">Edit</button>
                                </div>
                                <dl class="grid gap-2 text-xs sm:grid-cols-2" data-review-answers>
                                    <template x-for="item in reviewItems().filter((entry) => !['Name','Email','Phone'].includes(entry.label))" :key="item.label + '-' + item.value">
                                        <div class="min-w-0" :data-review-answer="item.label">
                                            <dt class="text-[11px] text-[var(--text-tertiary)]" x-text="item.label"></dt>
                                            <dd class="mt-0.5 break-words font-medium text-[var(--text-primary)]" x-text="item.value"></dd>
                                        </div>
                                    </template>
                                </dl>
                            </div>
                        </template>

                        <template x-if="quantity > 1 && attendeeReviewCards().some((card) => card.answers.length > 0)">
                            <div class="space-y-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Delegates</p>
                                        <p class="mt-1 text-[11px] text-[var(--text-secondary)]">Per-ticket answers for each attendee.</p>
                                    </div>
                                    <button type="button" @click="goToStep(firstQuestionStepIndex())" class="shrink-0 text-[11px] font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]">Edit</button>
                                </div>
                                <template x-for="card in attendeeReviewCards()" :key="card.index">
                                    <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-2">
                                        <p class="text-xs font-bold text-[var(--text-primary)]">
                                            <span class="inline-flex items-center gap-2">
                                                <span class="inline-flex size-5 items-center justify-center rounded-full bg-[var(--color-primary)] text-[10px] font-bold text-[var(--color-primary-fg)]" x-text="card.index + 1"></span>
                                                <span x-text="card.label"></span>
                                            </span>
                                        </p>
                                        <dl class="grid gap-2 text-xs sm:grid-cols-2" x-show="card.answers.length > 0">
                                            <template x-for="answer in card.answers" :key="card.index + '-' + answer.label">
                                                <div class="min-w-0">
                                                    <dt class="text-[11px] text-[var(--text-tertiary)]" x-text="answer.label"></dt>
                                                    <dd class="mt-0.5 break-words font-medium text-[var(--text-primary)]" x-text="answer.value"></dd>
                                                </div>
                                            </template>
                                        </dl>
                                        <p x-show="card.answers.length === 0" class="text-[11px] text-[var(--text-secondary)]">No per-ticket questions for this delegate.</p>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/20 p-4 space-y-2">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Charges</p>
                                <button type="button" @click="open = false; $nextTick(() => document.querySelector('#tickets')?.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth' }))" class="shrink-0 text-[11px] font-semibold text-[var(--text-secondary)] underline decoration-[var(--border-hairline)] underline-offset-2 hover:text-[var(--text-primary)]">Edit tickets</button>
                            </div>
                            <dl class="space-y-2 text-xs">
                                <div class="flex justify-between gap-3 text-[var(--text-secondary)]">
                                    <dt>Ticket subtotal</dt>
                                    <dd class="font-medium text-[var(--text-primary)]" x-text="money(totals.subtotal)"></dd>
                                </div>
                                <div class="flex justify-between gap-3 text-[var(--text-secondary)]" x-show="totals.discount > 0">
                                    <dt>Discount <span class="text-[var(--text-tertiary)]" x-text="offer?.code ? '(' + offer.code + ')' : ''"></span></dt>
                                    <dd class="font-semibold text-emerald-600 dark:text-emerald-400" x-text="'− ' + money(totals.discount)"></dd>
                                </div>
                                <div class="flex justify-between gap-3 text-[var(--text-secondary)]">
                                    <dt>Processing fee</dt>
                                    <dd class="font-medium text-[var(--text-primary)]" x-text="money(totals.processingFee)"></dd>
                                </div>
                                <div class="flex justify-between gap-3 border-t border-[var(--border-hairline)] pt-2 text-sm font-bold text-[var(--text-primary)]">
                                    <dt>Total</dt>
                                    <dd data-review-total x-text="money(totals.gross)"></dd>
                                </div>
                            </dl>
                        </div>
                    </section>

                    <div class="rounded-2xl bg-[var(--bg-subtle)] p-4 border border-[var(--border-hairline)] space-y-3">
                        <div class="flex items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <p class="font-semibold text-[var(--text-primary)] truncate" x-text="ticket?.name"></p>
                                <p class="text-[var(--text-secondary)]"><span x-text="quantity"></span> ticket(s)<template x-if="zone"><span> • <span x-text="zone.name"></span></span></template></p>
                            </div>
                            <div class="text-right">
                                <p class="text-[11px] text-[var(--text-secondary)]">Total</p>
                                <p class="text-sm font-bold text-[var(--text-primary)]">
                                    <span x-show="refreshed" x-cloak class="mr-1 rounded-full bg-[var(--status-warning-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--status-warning)]">Updated</span>
                                    <span data-modal-total x-text="money(totals.gross)"></span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                x-show="stepIndex > 0"
                                x-cloak
                                @click="goBack()"
                                class="inline-flex items-center justify-center rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-4 py-2.5 text-xs font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition press-scale cursor-pointer motion-reduce:transition-none"
                                data-step-back
                            >
                                Back
                            </button>

                            <button
                                type="button"
                                x-show="!isLastStep()"
                                @click="goNext()"
                                class="ml-auto inline-flex items-center justify-center rounded-xl bg-[var(--color-primary)] px-4 py-2.5 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs hover:opacity-90 transition press-scale cursor-pointer motion-reduce:transition-none"
                                data-step-next
                            >
                                Continue
                            </button>

                            <div x-show="isLastStep()" x-cloak class="ml-auto flex w-full flex-col gap-2 sm:w-auto sm:min-w-[16rem]">
                                <button
                                    type="submit"
                                    class="inline-flex w-full items-center justify-center rounded-xl bg-[var(--color-primary)] py-2.5 px-4 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs hover:opacity-90 transition press-scale disabled:cursor-wait disabled:opacity-70 cursor-pointer motion-reduce:transition-none"
                                    :disabled="paying || registering"
                                    :aria-busy="paying"
                                    data-pay
                                >
                                    <span x-text="payLabel()">Reserve Seats & Pay with Paystack →</span>
                                </button>
                                @if ($event->allowsPayLater())
                                    <button
                                        type="button"
                                        x-show="totals.gross > 0"
                                        x-cloak
                                        @click="registerPayLater()"
                                        class="inline-flex w-full items-center justify-center rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] py-2.5 px-4 text-xs font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition press-scale disabled:cursor-wait disabled:opacity-70 cursor-pointer motion-reduce:transition-none"
                                        :disabled="paying || registering"
                                        :aria-busy="registering"
                                        data-register-pay-later
                                    >
                                        <span x-show="! registering">Register now, pay later</span>
                                        <span x-show="registering" x-cloak>Saving registration...</span>
                                    </button>
                                    <p x-show="totals.gross > 0" x-cloak class="text-[10px] leading-4 text-[var(--text-secondary)]">
                                        Pay later saves your registration only. Seats are not reserved and no QR pass/ticket is issued until you complete payment.
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>
                </form>
        </div>
    </div>
    <!-- Speaker Bio Modal Drawer -->
    @if ($viewingSpeaker)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
            <div class="w-full max-w-lg rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl sm:p-8 space-y-5 animate-physical-modal">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="size-14 rounded-full bg-[var(--bg-subtle)] flex items-center justify-center font-bold text-lg text-[var(--text-secondary)] overflow-hidden shrink-0 border border-[var(--border-hairline)]">
                            @if ($viewingSpeaker->photoUrl())
                                <x-media-image :value="$viewingSpeaker->photo_path" preset="logo" sizes="56px" :alt="$viewingSpeaker->name" class="size-full object-cover" />
                            @else
                                {{ substr($viewingSpeaker->name, 0, 1) }}
                            @endif
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-[var(--text-primary)]">{{ $viewingSpeaker->name }}</h3>
                            <p class="text-xs text-[var(--text-secondary)]">{{ $viewingSpeaker->title ?? $viewingSpeaker->title_role }}</p>
                        </div>
                    </div>

                    <button
                        type="button"
                        wire:click="closeSpeakerModal"
                        class="size-8 rounded-full border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] flex items-center justify-center transition press-scale cursor-pointer"
                        aria-label="Close speaker profile"
                    >
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                @if ($viewingSpeaker->topic)
                    <div class="rounded-xl bg-[var(--status-warning-bg)] border border-[var(--status-warning)]/20 p-3 text-xs font-semibold text-[var(--status-warning)]">
                        Featured Session Topic: {{ $viewingSpeaker->topic }}
                    </div>
                @endif

                @if ($viewingSpeaker->bio)
                    <div class="border-t border-[var(--border-hairline)] pt-3">
                        <h4 class="text-xs font-bold text-[var(--text-primary)] mb-2">Biography</h4>
                        <p class="text-xs sm:text-sm text-[var(--text-secondary)] leading-relaxed whitespace-pre-line">
                            {{ $viewingSpeaker->bio }}
                        </p>
                    </div>
                @endif

                <div class="pt-2 text-right">
                    <button
                        type="button"
                        wire:click="closeSpeakerModal"
                        class="px-4 py-2 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-90 transition press-scale cursor-pointer"
                    >
                        Close Profile
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($event->donations_enabled)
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
                aria-labelledby="donation-title"
                @click.outside="donationOpen = false"
                x-trap.noscroll="donationOpen"
                class="w-full max-w-lg rounded-3xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl sm:p-8 space-y-5 my-8 max-h-[90vh] overflow-y-auto motion-reduce:transform-none"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">Support {{ $event->title }}</p>
                        <h3 id="donation-title" class="mt-1 text-lg font-bold text-[var(--text-primary)]">Make a Donation</h3>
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
    @endif
    </div>

    <script>
        // Paystack's popup script is only needed to pay. It used to be a blocking <script src> here, so Livewire and
        // Alpine (and every tap) waited for Paystack's CDN on each visit. Now it loads without blocking once the page
        // is idle, and paying waits for it if it hasn't arrived yet.
        window.loadPaystack ??= () => (window.__paystackLoading ??= new Promise((resolve, reject) => {
            if (typeof PaystackPop !== 'undefined') {
                resolve();

                return;
            }

            const script = document.createElement('script');
            script.src = 'https://js.paystack.co/v2/inline.js';
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () => {
                window.__paystackLoading = null;
                reject(new Error('Paystack could not be loaded.'));
            };
            document.head.appendChild(script);
        }));

        (() => {
            const preload = () => (window.requestIdleCallback ?? setTimeout)(() => window.loadPaystack().catch(() => {}));

            document.readyState === 'complete' ? preload() : window.addEventListener('load', preload, { once: true });
        })();

        document.addEventListener('livewire:init', () => {
            // The transaction (amount, zone payout split) is opened on the server; the popup only resumes it.
            Livewire.on('open-paystack', (event) => {
                const accessCode = event?.accessCode ?? event?.detail?.accessCode;

                if (! accessCode) {
                    return;
                }

                window.loadPaystack()
                    .then(() => new PaystackPop().resumeTransaction(accessCode, {
                        onSuccess: (transaction) => Livewire.dispatch('payment-completed', { reference: transaction.reference }),
                        onCancel: () => Livewire.dispatch('payment-cancelled'),
                        onError: () => Livewire.dispatch('payment-cancelled'),
                    }))
                    .catch(() => Livewire.dispatch('payment-cancelled'));
            });

            // Donations resume a server-initialized transaction fixed to the event's neutral payout account.
            Livewire.on('open-donation-paystack', (event) => {
                const accessCode = event?.accessCode ?? event?.detail?.accessCode;

                if (! accessCode) {
                    return;
                }

                window.loadPaystack()
                    .then(() => new PaystackPop().resumeTransaction(accessCode, {
                        onSuccess: (transaction) => {
                            Livewire.dispatch('donation-payment-completed', { reference: transaction.reference });
                            Livewire.dispatch('donation-completed');
                        },
                        onCancel: () => Livewire.dispatch('donation-payment-cancelled'),
                        onError: () => Livewire.dispatch('donation-payment-cancelled'),
                    }))
                    .catch(() => Livewire.dispatch('donation-payment-cancelled'));
            });
        });
    </script>
</div>
