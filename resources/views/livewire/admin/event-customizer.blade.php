<div class="space-y-6">
    <!-- Header & Event Switcher -->
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-[var(--text-primary)]">
                Visual Customizer Studio
            </h1>
            <p class="text-xs sm:text-sm text-[var(--text-secondary)] mt-0.5">
                Style your event landing page, configure speakers, multi-day schedules, dynamic questionnaires, and FAQs.
            </p>
        </div>

        <div class="flex items-center gap-3">
            @if ($events->count() > 1)
                <select
                    wire:model.live="selectedEventId"
                    class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-2 text-xs font-semibold text-[var(--text-primary)] shadow-xs focus:outline-hidden [color-scheme:light] dark:[color-scheme:dark] cursor-pointer"
                >
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}">{{ $ev->title }}</option>
                    @endforeach
                </select>
            @endif

            @if ($currentEvent)
                <a
                    href="{{ route('public.event.show', ['org_slug' => $currentEvent->organization->slug, 'event_slug' => $currentEvent->slug]) }}"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-xs font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition shadow-xs press-scale cursor-pointer"
                >
                    <span>Live Preview</span>
                    <svg class="size-3.5 text-[var(--text-tertiary)]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                    </svg>
                </a>
            @endif
        </div>
    </div>

    <!-- Flash Alert -->
    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-800 dark:text-emerald-300">
            <div class="flex items-center gap-2">
                <svg class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <span>{{ $flashMessage }}</span>
            </div>
            <button type="button" wire:click="$set('flashMessage', null)" class="text-emerald-700 hover:text-emerald-900 dark:hover:text-emerald-100 cursor-pointer">
                &times;
            </button>
        </div>
    @endif

    @if ($currentEvent === null)
        <div class="rounded-3xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-12 text-center">
            <div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[var(--bg-subtle)] text-[var(--text-tertiary)]">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
            </div>
            <h3 class="mt-4 text-sm font-semibold text-[var(--text-primary)]">No events created yet</h3>
            <p class="mt-1 text-xs text-[var(--text-secondary)] max-w-sm mx-auto">
                Create an event to begin customizing visual presentation, program rosters, and custom fields.
            </p>
            <a href="{{ route('admin.events') }}" wire:navigate class="mt-5 inline-flex items-center gap-1.5 rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs press-scale">+ Create Event</a>
        </div>
    @else
        <!-- Studio Tab Rail -->
        <div class="flex items-center gap-1.5 border-b border-[var(--border-hairline)] pb-2 overflow-x-auto">
            <button
                type="button"
                wire:click="$set('activeTab', 'brand')"
                @class([
                    'px-3.5 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer press-scale shrink-0 flex items-center gap-1.5',
                    'bg-[var(--text-primary)] text-[var(--bg-canvas)] shadow-xs' => $activeTab === 'brand',
                    'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]' => $activeTab !== 'brand',
                ])
            >
                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4 4 4 0 014-4h4a4 4 0 014 4 4 4 0 01-4 4H7zm0 0l9.5-9.5a2.121 2.121 0 013 3L10 24" /></svg>
                <span>Brand & Palette</span>
            </button>

            <button
                type="button"
                wire:click="$set('activeTab', 'speakers')"
                @class([
                    'px-3.5 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer press-scale shrink-0 flex items-center gap-1.5',
                    'bg-[var(--text-primary)] text-[var(--bg-canvas)] shadow-xs' => $activeTab === 'speakers',
                    'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]' => $activeTab !== 'speakers',
                ])
            >
                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z" /></svg>
                <span>Speakers ({{ $speakers->count() }})</span>
            </button>

            <button
                type="button"
                wire:click="$set('activeTab', 'schedule')"
                @class([
                    'px-3.5 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer press-scale shrink-0 flex items-center gap-1.5',
                    'bg-[var(--text-primary)] text-[var(--bg-canvas)] shadow-xs' => $activeTab === 'schedule',
                    'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]' => $activeTab !== 'schedule',
                ])
            >
                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                <span>Schedule ({{ $schedules->count() }})</span>
            </button>

            <button
                type="button"
                wire:click="$set('activeTab', 'form_fields')"
                @class([
                    'px-3.5 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer press-scale shrink-0 flex items-center gap-1.5',
                    'bg-[var(--text-primary)] text-[var(--bg-canvas)] shadow-xs' => $activeTab === 'form_fields',
                    'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]' => $activeTab !== 'form_fields',
                ])
            >
                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                <span>Questionnaire ({{ $formFields->count() }})</span>
            </button>

            <button
                type="button"
                wire:click="$set('activeTab', 'faqs')"
                @class([
                    'px-3.5 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer press-scale shrink-0 flex items-center gap-1.5',
                    'bg-[var(--text-primary)] text-[var(--bg-canvas)] shadow-xs' => $activeTab === 'faqs',
                    'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]' => $activeTab !== 'faqs',
                ])
            >
                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span>FAQs ({{ $faqs->count() }})</span>
            </button>

            <button
                type="button"
                wire:click="$set('activeTab', 'donations')"
                @class([
                    'px-3.5 py-1.5 rounded-full text-xs font-semibold transition-colors cursor-pointer press-scale shrink-0 flex items-center gap-1.5',
                    'bg-[var(--text-primary)] text-[var(--bg-canvas)] shadow-xs' => $activeTab === 'donations',
                    'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]' => $activeTab !== 'donations',
                ])
            >
                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span>Donations</span>
            </button>
        </div>

        <!-- Tab 1: Brand & Palette -->
        @if ($activeTab === 'brand')
            <form wire:submit="saveBrandAndHero" class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Left: Form Controls -->
                    <div class="lg:col-span-2 space-y-5">
                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-4">
                            <h3 class="text-sm font-bold text-[var(--text-primary)]">Core Event Identity</h3>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                        Event Title <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        wire:model.live.debounce.300ms="title"
                                        class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden"
                                    />
                                    @error('title') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                        Venue Location
                                    </label>
                                    <input
                                        type="text"
                                        wire:model.live.debounce.300ms="venue"
                                        placeholder="e.g. Perez Dome, Dzorwulu, Accra"
                                        class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden"
                                    />
                                    @error('venue') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                        Start Date & Time
                                    </label>
                                    <input
                                        type="datetime-local"
                                        wire:model.live.debounce.300ms="start_at"
                                        class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden [color-scheme:light] dark:[color-scheme:dark]"
                                    />
                                    @error('start_at') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                        End Date & Time
                                    </label>
                                    <input
                                        type="datetime-local"
                                        wire:model="end_at"
                                        class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden [color-scheme:light] dark:[color-scheme:dark]"
                                    />
                                    @error('end_at') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Hero Copy & Visual Media -->
                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-4">
                            <h3 class="text-sm font-bold text-[var(--text-primary)]">Hero Presentation</h3>

                            <div>
                                <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                    Hero Headline <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    wire:model.live.debounce.300ms="headline"
                                    placeholder="e.g. Unlocking Africa's Tech & Creative Vanguard"
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden"
                                />
                                @error('headline') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                    Hero Tagline
                                </label>
                                <textarea
                                    wire:model.live.debounce.300ms="tagline"
                                    rows="2"
                                    placeholder="Brief summary shown directly below the headline on public tickets page..."
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden"
                                ></textarea>
                                @error('tagline') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
                                    Banner Image URL
                                </label>
                                <input
                                    type="url"
                                    wire:model.live.blur="banner_path"
                                    placeholder="https://images.unsplash.com/... or /images/banner.jpg"
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden"
                                />
                                @error('banner_path') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <!-- Theme Presets & Palette -->
                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-4">
                            <h3 class="text-sm font-bold text-[var(--text-primary)]">Color Palette & Mood</h3>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <label
                                    wire:click="$set('accent_hex', '#18181b')"
                                    class="flex flex-col gap-2 p-3 rounded-xl border cursor-pointer transition {{ $theme_preset === 'serene' ? 'border-[var(--text-primary)] bg-[var(--bg-subtle)] ring-1 ring-[var(--text-primary)]' : 'border-[var(--border-hairline)] bg-[var(--bg-canvas)]' }}"
                                >
                                    <input type="radio" value="serene" wire:model.live="theme_preset" class="sr-only" />
                                    <div class="flex items-center gap-1.5">
                                        <div class="size-4 rounded-full bg-zinc-900 border border-zinc-700"></div>
                                        <div class="size-4 rounded-full bg-zinc-100 border border-zinc-300"></div>
                                    </div>
                                    <span class="text-xs font-bold text-[var(--text-primary)]">Serene Studio</span>
                                    <span class="text-[10px] text-[var(--text-secondary)]">Warm Linen / Basalt</span>
                                </label>

                                <label
                                    wire:click="$set('accent_hex', '#6366f1')"
                                    class="flex flex-col gap-2 p-3 rounded-xl border cursor-pointer transition {{ $theme_preset === 'royal' ? 'border-[var(--text-primary)] bg-[var(--bg-subtle)] ring-1 ring-[var(--text-primary)]' : 'border-[var(--border-hairline)] bg-[var(--bg-canvas)]' }}"
                                >
                                    <input type="radio" value="royal" wire:model.live="theme_preset" class="sr-only" />
                                    <div class="flex items-center gap-1.5">
                                        <div class="size-4 rounded-full bg-indigo-600"></div>
                                        <div class="size-4 rounded-full bg-amber-400"></div>
                                    </div>
                                    <span class="text-xs font-bold text-[var(--text-primary)]">Royal Indigo</span>
                                    <span class="text-[10px] text-[var(--text-secondary)]">Amethyst & Gold</span>
                                </label>

                                <label
                                    wire:click="$set('accent_hex', '#059669')"
                                    class="flex flex-col gap-2 p-3 rounded-xl border cursor-pointer transition {{ $theme_preset === 'emerald' ? 'border-[var(--text-primary)] bg-[var(--bg-subtle)] ring-1 ring-[var(--text-primary)]' : 'border-[var(--border-hairline)] bg-[var(--bg-canvas)]' }}"
                                >
                                    <input type="radio" value="emerald" wire:model.live="theme_preset" class="sr-only" />
                                    <div class="flex items-center gap-1.5">
                                        <div class="size-4 rounded-full bg-emerald-600"></div>
                                        <div class="size-4 rounded-full bg-teal-300"></div>
                                    </div>
                                    <span class="text-xs font-bold text-[var(--text-primary)]">Nordic Pine</span>
                                    <span class="text-[10px] text-[var(--text-secondary)]">Forest & Bronze</span>
                                </label>

                                <label
                                    wire:click="$set('accent_hex', '#d97706')"
                                    class="flex flex-col gap-2 p-3 rounded-xl border cursor-pointer transition {{ $theme_preset === 'amber' ? 'border-[var(--text-primary)] bg-[var(--bg-subtle)] ring-1 ring-[var(--text-primary)]' : 'border-[var(--border-hairline)] bg-[var(--bg-canvas)]' }}"
                                >
                                    <input type="radio" value="amber" wire:model.live="theme_preset" class="sr-only" />
                                    <div class="flex items-center gap-1.5">
                                        <div class="size-4 rounded-full bg-amber-600"></div>
                                        <div class="size-4 rounded-full bg-orange-400"></div>
                                    </div>
                                    <span class="text-xs font-bold text-[var(--text-primary)]">Warm Ochre</span>
                                    <span class="text-[10px] text-[var(--text-secondary)]">Savannah Amber</span>
                                </label>
                            </div>

                            <div class="flex items-center gap-3 pt-2">
                                <label for="accent_hex" class="text-xs font-semibold text-[var(--text-secondary)]">
                                    Custom Accent Hex:
                                </label>
                                <div class="flex items-center gap-2">
                                    <input
                                        type="color"
                                        id="accent_hex"
                                        wire:model.live="accent_hex"
                                        class="size-8 rounded-lg border border-[var(--border-hairline)] cursor-pointer bg-transparent"
                                    />
                                    <input
                                        type="text"
                                        wire:model.live="accent_hex"
                                        class="w-24 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2.5 py-1 text-xs font-mono font-bold uppercase text-[var(--text-primary)]"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Section Visibility Toggles & Live Preview Box -->
                    <div class="space-y-5">
                        <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-4">
                            <h3 class="text-sm font-bold text-[var(--text-primary)]">Feature Sections Visibility</h3>
                            <div class="space-y-3">
                                <label class="flex items-center justify-between text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                    <span>Live Countdown Timer</span>
                                    <input type="checkbox" wire:model.live="show_countdown" class="size-4 rounded-md text-[var(--color-primary)] cursor-pointer" />
                                </label>

                                <label class="flex items-center justify-between text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                    <span>Speakers & Guests Grid</span>
                                    <input type="checkbox" wire:model.live="show_speakers" class="size-4 rounded-md text-[var(--color-primary)] cursor-pointer" />
                                </label>

                                <label class="flex items-center justify-between text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                    <span>Day-by-Day Schedule</span>
                                    <input type="checkbox" wire:model.live="show_schedule" class="size-4 rounded-md text-[var(--color-primary)] cursor-pointer" />
                                </label>

                                <label class="flex items-center justify-between text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                    <span>FAQ Accordion</span>
                                    <input type="checkbox" wire:model.live="show_faqs" class="size-4 rounded-md text-[var(--color-primary)] cursor-pointer" />
                                </label>

                                @if (!$isDedicatedMode)
                                    <div class="border-t border-[var(--border-hairline)] pt-3">
                                        <label class="flex items-start justify-between gap-3 text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                            <div>
                                                <span class="font-bold">Public Directory Listing</span>
                                                <p class="text-[10px] text-[var(--text-secondary)] font-normal mt-0.5">
                                                    When enabled, event is listed on public <code class="font-mono text-[10px]">/events</code>. When uncheck, event is private (direct link only).
                                                </p>
                                            </div>
                                            <input type="checkbox" wire:model="is_public" class="size-4 rounded-md text-[var(--color-primary)] cursor-pointer mt-0.5" />
                                        </label>
                                    </div>
                                @endif

                                <div class="border-t border-[var(--border-hairline)] pt-3">
                                    <label class="flex items-start justify-between gap-3 text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                        <div>
                                            <span class="font-bold">Allow Pay Later (Reserve Ticket)</span>
                                            <p class="text-[10px] text-[var(--text-secondary)] font-normal mt-0.5">
                                                When off, delegates must complete payment during checkout and no unpaid reservation SMS is sent.
                                            </p>
                                        </div>
                                        <input type="checkbox" wire:model="pay_later_enabled" class="size-4 rounded-md text-[var(--color-primary)] cursor-pointer mt-0.5" />
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Live Landing Preview: mirrors the public hero as palette and copy change -->
                        <div class="lg:sticky lg:top-4 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 shadow-xs space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[10px] font-mono uppercase tracking-wider text-[var(--text-tertiary)]">Live Preview</span>
                                <span wire:loading.delay class="text-[10px] text-[var(--text-tertiary)]">Updating…</span>
                            </div>
                            @php
                                $previewAccent = preg_match('/^#[0-9a-fA-F]{6}$/', $accent_hex) === 1 ? $accent_hex : '#18181b';
                                $previewBanner = \App\Support\MediaUrl::resolve($banner_path, 'card') ?? $currentEvent?->bannerUrl('card');
                                $previewStart = filled($start_at) ? rescue(static fn() => \Illuminate\Support\Carbon::parse($start_at), null, false) : null;
                            @endphp
                            <div class="relative overflow-hidden rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)]" style="--preview-accent: {{ $previewAccent }}">
                                @if ($previewBanner)
                                    <img src="{{ $previewBanner }}" alt="" class="absolute inset-0 size-full object-cover opacity-20" loading="lazy" />
                                @endif
                                <div class="pointer-events-none absolute -right-10 -top-10 size-40 rounded-full opacity-25 blur-xl" style="background-color: var(--preview-accent)"></div>
                                <div class="relative space-y-3 p-5">
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2 py-0.5 text-[9px] font-semibold text-[var(--text-secondary)]">
                                        <span class="size-1 rounded-full" style="background-color: var(--preview-accent)"></span>
                                        {{ $currentEvent?->organization?->name ?? 'Your Organization' }} Presents
                                    </span>
                                    <h4 class="font-serif text-lg font-bold leading-tight text-[var(--text-primary)]">{{ $headline ?: ($title ?: 'Your headline') }}</h4>
                                    <p class="line-clamp-3 text-[11px] text-[var(--text-secondary)]">{{ $tagline ?: 'Your tagline appears here.' }}</p>
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-lg px-3 py-1.5 text-[10px] font-bold text-white" style="background-color: var(--preview-accent)">Reserve Your Seat →</span>
                                        <span class="text-[10px] text-[var(--text-secondary)]">{{ $venue ?: 'Venue TBA' }}</span>
                                    </div>
                                    @if ($show_countdown && $previewStart)
                                        <div class="grid grid-cols-4 gap-1.5 pt-1 text-center">
                                            @foreach (['Days' => max(0, (int) now()->diffInDays($previewStart, false)), 'Hours' => '00', 'Mins' => '00', 'Secs' => '00'] as $unit => $value)
                                                <div class="rounded-md bg-[var(--bg-subtle)] py-1">
                                                    <div class="font-mono text-xs font-black">{{ is_int($value) ? str_pad((string) $value, 2, '0', STR_PAD_LEFT) : $value }}</div>
                                                    <div class="text-[8px] uppercase text-[var(--text-tertiary)]">{{ $unit }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <div class="flex flex-wrap gap-1 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)] px-5 py-2 text-[9px] font-semibold text-[var(--text-tertiary)]">
                                    @foreach (['Speakers' => $show_speakers, 'Schedule' => $show_schedule, 'FAQs' => $show_faqs] as $sectionName => $visible)
                                        <span @class(['rounded-full px-2 py-0.5', 'bg-[var(--bg-subtle)] text-[var(--text-primary)]' => $visible, 'line-through opacity-50' => !$visible])>{{ $sectionName }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="w-full px-5 py-3 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                        >
                            Save Branding & Styles
                        </button>
                    </div>
                </div>
            </form>

            @php
                $sampleCurrency = strtoupper((string) ($currentEvent?->organization?->currency ?? 'GHS'));
                $sampleFeeAmount = $currentEvent?->ticketTypes?->sortBy('price')->first()?->price;
                $sampleFee = number_format((float) ($sampleFeeAmount ?? 51), 2, '.', '');
                $sampleLink = rtrim((string) config('app.url'), '/') . '/tickets/TKT-SAMPLE-001';
                $sampleSenderId = trim((string) ($currentEvent?->organization?->sms_sender_id ?? config('sms.arkesel.sender_id', 'GHAMSU')));
                $smsPreviewValues = [
                    'event_title' => (string) ($currentEvent?->title ?: 'Event'),
                    'reg_no' => '42KYW2SR',
                    'reference' => 'TKT-SAMPLE-001',
                    'currency' => $sampleCurrency !== '' ? $sampleCurrency : 'GHS',
                    'fee' => $sampleFee,
                    'pay_deadline' => '1 Jan 2027',
                    'link' => $sampleLink,
                    'passes' => '2 pass(es)',
                ];
                $smsPreviewConfig = [
                    'payLater' => $sms_pay_later_template,
                    'paid' => $sms_paid_template,
                    'values' => $smsPreviewValues,
                    'defaults' => [
                        'payLater' => \App\Services\Sms\OrderSmsNotifier::DEFAULT_PAY_LATER_TEMPLATE,
                        'paid' => \App\Services\Sms\OrderSmsNotifier::DEFAULT_PAID_TEMPLATE,
                    ],
                    'allowed' => [
                        'payLater' => ['event_title', 'reg_no', 'reference', 'currency', 'fee', 'pay_deadline', 'link'],
                        'paid' => ['event_title', 'reg_no', 'reference', 'currency', 'fee', 'link', 'passes'],
                    ],
                    'senderId' => $sampleSenderId !== '' ? $sampleSenderId : 'GHAMSU',
                ];
            @endphp
            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-4" data-sms-template-studio>
                <div>
                    <h3 class="text-sm font-bold text-[var(--text-primary)]">SMS Templates</h3>
                    <p class="mt-0.5 text-xs text-[var(--text-secondary)]">Per-event messages for pay-later registration and paid ticket confirmation. Leave blank to use the system default.</p>
                </div>

                <form wire:submit="saveSmsTemplates" class="space-y-4">
                    <div
                        x-data="smsTemplatePreview(@js($smsPreviewConfig))"
                        class="grid grid-cols-1 xl:grid-cols-2 gap-5"
                    >
                        <div class="space-y-2" data-sms-preview="pay_later">
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label class="block text-xs font-semibold text-[var(--text-secondary)]">Reservation (Unpaid / Pay-Later) SMS</label>
                                <div class="text-[10px] text-[var(--text-tertiary)]">
                                    <span x-text="summary('payLater').encoding"></span> · <span x-text="summary('payLater').length"></span> chars · <span x-text="summary('payLater').segments"></span> segment(s) · <span x-text="summary('payLater').remaining"></span> left
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2" data-sms-chip-group="pay_later">
                                @foreach (['event_title', 'reg_no', 'reference', 'currency', 'fee', 'pay_deadline', 'link'] as $key)
                                    @php($token = '{' . '{' . $key . '}' . '}')
                                    <button
                                        type="button"
                                        data-sms-token="{{ $token }}"
                                        @click="insert(@js($token), 'payLaterTemplate')"
                                        class="inline-flex items-center rounded-full border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1 font-mono text-[10px] leading-none text-[var(--text-secondary)] shadow-xs hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)] transition cursor-pointer"
                                    >{{ $token }}</button>
                                @endforeach
                            </div>
                            <textarea
                                x-ref="payLaterTemplate"
                                wire:model="sms_pay_later_template"
                                @input="sync('payLaterTemplate')"
                                rows="8"
                                data-sms-textarea="pay_later"
                                class="block w-full min-h-44 resize-y rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-3 text-sm font-mono leading-6 text-[var(--text-primary)] placeholder:text-[var(--text-tertiary)] shadow-xs focus:outline-hidden focus:border-[var(--color-primary)]"
                                placeholder="{{ \App\Services\Sms\OrderSmsNotifier::DEFAULT_PAY_LATER_TEMPLATE }}"
                            ></textarea>
                            <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">GSM-7: 160 chars/segment. Unicode/emoji: 70 chars/segment.</p>
                            @error('sms_pay_later_template') <p class="text-[11px] text-rose-600">{{ $message }}</p> @enderror

                            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3">
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <p class="text-[11px] font-semibold text-[var(--text-secondary)]">Live SMS Preview</p>
                                        <span x-show="preview('payLater').usingDefault" class="inline-flex items-center rounded-full border border-amber-500/20 bg-amber-500/10 px-2 py-0.5 text-[9px] font-semibold text-amber-700 dark:text-amber-300">Using system default</span>
                                    </div>
                                    <p class="text-[10px] text-[var(--text-tertiary)]">Rendered: <span x-text="preview('payLater').sms.encoding"></span> · <span x-text="preview('payLater').sms.length"></span> chars · <span x-text="preview('payLater').sms.segments"></span> segment(s) · <span x-text="preview('payLater').sms.remaining"></span> left</p>
                                </div>
                                <div class="mx-auto max-w-sm rounded-[1.25rem] border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs">
                                    <p class="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--text-tertiary)]">From: <span x-text="senderId"></span></p>
                                    <div class="min-h-16 whitespace-pre-wrap break-words rounded-2xl rounded-tl-md bg-[var(--bg-canvas)] px-3 py-2 text-[12px] leading-5 text-[var(--text-primary)]" x-text="preview('payLater').text || 'Your SMS preview will appear here.'" data-sms-preview-text="pay_later"></div>
                                </div>
                                <p class="mt-2 text-[10px] text-[var(--text-tertiary)]">Preview sample: {{ $smsPreviewValues['event_title'] }} · {{ $smsPreviewValues['reg_no'] }} · {{ $smsPreviewValues['currency'] }} {{ $smsPreviewValues['fee'] }} · {{ $smsPreviewValues['pay_deadline'] }}</p>
                                <p class="mt-1 text-[10px] text-[var(--text-tertiary)]">Sender ID is added by the SMS gateway and is not counted in the body length.</p>
                                <template x-if="preview('payLater').unknownTokens.length > 0">
                                    <p class="mt-2 rounded-lg border border-rose-500/20 bg-rose-500/10 px-2.5 py-2 text-[10px] leading-4 text-rose-700 dark:text-rose-300" data-sms-warning="pay_later">
                                        Unknown placeholder<span x-show="preview('payLater').unknownTokens.length > 1">s</span>:
                                        <span class="font-mono" x-text="preview('payLater').unknownTokens.map(t => '{' + '{' + t + '}' + '}').join(', ')"></span>.
                                        They will be sent unchanged.
                                    </p>
                                </template>
                            </div>
                            <div class="flex justify-end">
                                <button type="button" @click="reset('payLater')" class="text-[10px] font-medium text-[var(--text-tertiary)] hover:text-[var(--text-primary)] underline underline-offset-2 cursor-pointer">Clear to use default</button>
                            </div>
                        </div>

                        <div class="space-y-2" data-sms-preview="paid">
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label class="block text-xs font-semibold text-[var(--text-secondary)]">Paid Ticket Confirmation SMS</label>
                                <div class="text-[10px] text-[var(--text-tertiary)]">
                                    <span x-text="summary('paid').encoding"></span> · <span x-text="summary('paid').length"></span> chars · <span x-text="summary('paid').segments"></span> segment(s) · <span x-text="summary('paid').remaining"></span> left
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2" data-sms-chip-group="paid">
                                @foreach (['event_title', 'reg_no', 'reference', 'currency', 'fee', 'link', 'passes'] as $key)
                                    @php($token = '{' . '{' . $key . '}' . '}')
                                    <button
                                        type="button"
                                        data-sms-token="{{ $token }}"
                                        @click="insert(@js($token), 'paidTemplate')"
                                        class="inline-flex items-center gap-1 rounded-full border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1 font-mono text-[10px] leading-none text-[var(--text-secondary)] shadow-xs hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)] transition cursor-pointer"
                                    >{{ $token }}@if ($key === 'passes')<span class="font-sans text-[9px] text-[var(--text-tertiary)]">(paid only)</span>@endif</button>
                                @endforeach
                            </div>
                            <textarea
                                x-ref="paidTemplate"
                                wire:model="sms_paid_template"
                                @input="sync('paidTemplate')"
                                rows="8"
                                data-sms-textarea="paid"
                                class="block w-full min-h-44 resize-y rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-3 text-sm font-mono leading-6 text-[var(--text-primary)] placeholder:text-[var(--text-tertiary)] shadow-xs focus:outline-hidden focus:border-[var(--color-primary)]"
                                placeholder="{{ \App\Services\Sms\OrderSmsNotifier::DEFAULT_PAID_TEMPLATE }}"
                            ></textarea>
                            <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">GSM-7: 160 chars/segment. Unicode/emoji: 70 chars/segment.</p>
                            @error('sms_paid_template') <p class="text-[11px] text-rose-600">{{ $message }}</p> @enderror

                            <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3">
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <p class="text-[11px] font-semibold text-[var(--text-secondary)]">Live SMS Preview</p>
                                        <span x-show="preview('paid').usingDefault" class="inline-flex items-center rounded-full border border-amber-500/20 bg-amber-500/10 px-2 py-0.5 text-[9px] font-semibold text-amber-700 dark:text-amber-300">Using system default</span>
                                    </div>
                                    <p class="text-[10px] text-[var(--text-tertiary)]">Rendered: <span x-text="preview('paid').sms.encoding"></span> · <span x-text="preview('paid').sms.length"></span> chars · <span x-text="preview('paid').sms.segments"></span> segment(s) · <span x-text="preview('paid').sms.remaining"></span> left</p>
                                </div>
                                <div class="mx-auto max-w-sm rounded-[1.25rem] border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs">
                                    <p class="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--text-tertiary)]">From: <span x-text="senderId"></span></p>
                                    <div class="min-h-16 whitespace-pre-wrap break-words rounded-2xl rounded-tl-md bg-[var(--bg-canvas)] px-3 py-2 text-[12px] leading-5 text-[var(--text-primary)]" x-text="preview('paid').text || 'Your SMS preview will appear here.'" data-sms-preview-text="paid"></div>
                                </div>
                                <p class="mt-2 text-[10px] text-[var(--text-tertiary)]">Preview sample: {{ $smsPreviewValues['event_title'] }} · {{ $smsPreviewValues['reg_no'] }} · {{ $smsPreviewValues['currency'] }} {{ $smsPreviewValues['fee'] }} · {{ $smsPreviewValues['passes'] }}</p>
                                <p class="mt-1 text-[10px] text-[var(--text-tertiary)]">Sender ID is added by the SMS gateway and is not counted in the body length.</p>
                                <template x-if="preview('paid').unknownTokens.length > 0">
                                    <p class="mt-2 rounded-lg border border-rose-500/20 bg-rose-500/10 px-2.5 py-2 text-[10px] leading-4 text-rose-700 dark:text-rose-300" data-sms-warning="paid">
                                        Unknown placeholder<span x-show="preview('paid').unknownTokens.length > 1">s</span>:
                                        <span class="font-mono" x-text="preview('paid').unknownTokens.map(t => '{' + '{' + t + '}' + '}').join(', ')"></span>.
                                        They will be sent unchanged.
                                    </p>
                                </template>
                            </div>
                            <div class="flex justify-end">
                                <button type="button" @click="reset('paid')" class="text-[10px] font-medium text-[var(--text-tertiary)] hover:text-[var(--text-primary)] underline underline-offset-2 cursor-pointer">Clear to use default</button>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl bg-[var(--bg-subtle)] px-3 py-2 text-[10px] text-[var(--text-secondary)]">
                        Click a placeholder to insert it at the cursor. Preview uses sample event data and updates instantly with no server round-trip.
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="px-5 py-2.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                        >
                            Save SMS Templates
                        </button>
                    </div>
                </form>
            </div>
        @endif

        <!-- Tab 6: Event Donations -->
        @if ($activeTab === 'donations')
            <form wire:submit="saveDonations" class="space-y-6">
                <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--text-primary)]">Event Donations</h3>
                            <p class="mt-0.5 text-xs text-[var(--text-secondary)]">Let visitors support this event financially through Paystack. Donations are kept in a standalone ledger, separate from ticket orders, seats and QR passes.</p>
                        </div>
                        <label class="flex items-center gap-2 text-xs font-semibold text-[var(--text-secondary)]">
                            <input type="checkbox" wire:model="donations_enabled" data-donations-enabled class="size-4 accent-[var(--color-primary)]" />
                            Enable Donations
                        </label>
                    </div>
                    @error('donations_enabled') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Neutral Paystack Subaccount / Payout Account</label>
                            <input
                                type="text"
                                wire:model="donation_paystack_subaccount_code"
                                placeholder="ACCT_xxxxxxxxxxxx"
                                data-donation-subaccount
                                class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 font-mono text-xs text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden"
                            />
                            <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">All donations for this event route to this neutral account regardless of event zones. Leave blank to settle into the organiser's main Paystack account (its own account if configured, otherwise the platform account). Zone and subdivision subaccounts are never used for donations.</p>
                            @error('donation_paystack_subaccount_code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Minimum Donation (GHS)</label>
                            <input
                                type="number"
                                inputmode="decimal"
                                step="0.01"
                                min="0"
                                wire:model="donation_min_amount_ghs"
                                placeholder="1.00"
                                data-donation-min-amount
                                class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden"
                            />
                            @error('donation_min_amount_ghs') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Donation Goal (GHS, optional)</label>
                            <input
                                type="number"
                                inputmode="decimal"
                                step="0.01"
                                min="0"
                                wire:model="donation_goal_amount_ghs"
                                placeholder="1000.00"
                                data-donation-goal-amount
                                class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden"
                            />
                            @error('donation_goal_amount_ghs') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Suggested Amounts (GHS, comma separated)</label>
                            <input
                                type="text"
                                wire:model="donation_suggested_amounts_ghs"
                                placeholder="20, 50, 100, 200"
                                data-donation-suggested-amounts
                                class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs text-[var(--text-primary)] shadow-xs focus:border-[var(--color-primary)] focus:outline-hidden"
                            />
                            @error('donation_suggested_amounts_ghs') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                <div
                    x-data="smsTemplatePreview(@js($donationSmsPreviewConfig))"
                    class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-5 sm:p-6 shadow-xs space-y-4"
                    data-donation-sms-studio
                >
                    <div>
                        <h3 class="text-sm font-bold text-[var(--text-primary)]">Appreciation SMS Template</h3>
                        <p class="mt-0.5 text-xs text-[var(--text-secondary)]">Sent once after a verified donation. Leave blank to use the safe system default.</p>
                    </div>

                    <div class="flex items-center justify-between gap-2 text-[10px] text-[var(--text-tertiary)]">
                        <span><span x-text="summary('donation').encoding"></span> · <span x-text="summary('donation').length"></span> chars · <span x-text="summary('donation').segments"></span> segment(s) · <span x-text="summary('donation').remaining"></span> left</span>
                        <span>From: <span x-text="senderId"></span></span>
                    </div>

                    <div class="flex flex-wrap gap-2" data-sms-chip-group="donation">
                        @foreach (['event_title', 'donor_name', 'amount', 'currency', 'reference'] as $key)
                            @php($token = '{' . '{' . $key . '}' . '}')
                            <button
                                type="button"
                                data-sms-token="{{ $token }}"
                                @click="insert(@js($token), 'donationTemplate')"
                                class="inline-flex items-center rounded-full border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1 font-mono text-[10px] leading-none text-[var(--text-secondary)] shadow-xs hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)] transition cursor-pointer"
                            >{{ $token }}</button>
                        @endforeach
                    </div>

                    <textarea
                        x-ref="donationTemplate"
                        wire:model="donation_sms_template"
                        @input="sync('donationTemplate')"
                        rows="4"
                        data-sms-textarea="donation"
                        placeholder="{{ \App\Services\Sms\DonationSmsNotifier::DEFAULT_TEMPLATE }}"
                        class="block w-full min-h-28 resize-y rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-3 text-sm font-mono leading-6 text-[var(--text-primary)] placeholder:text-[var(--text-tertiary)] shadow-xs focus:outline-hidden focus:border-[var(--color-primary)]"
                    ></textarea>
                    <p class="mt-1 text-[11px] text-[var(--text-tertiary)]">GSM-7: 160 chars/segment. Unicode/emoji: 70 chars/segment.</p>
                    @error('donation_sms_template') <p class="text-[11px] text-rose-600">{{ $message }}</p> @enderror

                    <div class="rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3" data-sms-preview="donation">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <p class="text-[11px] font-semibold text-[var(--text-secondary)]">Live SMS Preview</p>
                                <span x-show="preview('donation').usingDefault" class="inline-flex items-center rounded-full border border-amber-500/20 bg-amber-500/10 px-2 py-0.5 text-[9px] font-semibold text-amber-700 dark:text-amber-300">Using system default</span>
                            </div>
                            <p class="text-[10px] text-[var(--text-tertiary)]">Rendered: <span x-text="preview('donation').sms.encoding"></span> · <span x-text="preview('donation').sms.length"></span> chars · <span x-text="preview('donation').sms.segments"></span> segment(s) · <span x-text="preview('donation').sms.remaining"></span> left</p>
                        </div>
                        <div class="mx-auto max-w-sm rounded-[1.25rem] border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs">
                            <p class="mb-2 text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--text-tertiary)]">From: <span x-text="senderId"></span></p>
                            <div class="min-h-16 whitespace-pre-wrap break-words rounded-2xl rounded-tl-md bg-[var(--bg-canvas)] px-3 py-2 text-[12px] leading-5 text-[var(--text-primary)]" x-text="preview('donation').text || 'Your SMS preview will appear here.'" data-sms-preview-text="donation"></div>
                        </div>
                        <p class="mt-2 text-[10px] text-[var(--text-tertiary)]">Preview sample: {{ $donationSmsPreviewConfig['values']['event_title'] }} · {{ $donationSmsPreviewConfig['values']['donor_name'] }} · {{ $donationSmsPreviewConfig['values']['currency'] }} {{ $donationSmsPreviewConfig['values']['amount'] }} · {{ $donationSmsPreviewConfig['values']['reference'] }}</p>
                        <template x-if="preview('donation').unknownTokens.length > 0">
                            <p class="mt-2 rounded-lg border border-rose-500/20 bg-rose-500/10 px-2.5 py-2 text-[10px] leading-4 text-rose-700 dark:text-rose-300" data-sms-warning="donation">
                                Unknown placeholder<span x-show="preview('donation').unknownTokens.length > 1">s</span>:
                                <span class="font-mono" x-text="preview('donation').unknownTokens.map(t => '{' + '{' + t + '}' + '}').join(', ')"></span>.
                                They will be sent unchanged.
                            </p>
                        </template>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <button type="button" @click="reset('donation')" class="text-[10px] font-medium text-[var(--text-tertiary)] hover:text-[var(--text-primary)] underline underline-offset-2 cursor-pointer">Clear to use default</button>
                        <button
                            type="submit"
                            class="px-5 py-2.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                        >
                            Save Donations
                        </button>
                    </div>
                </div>
            </form>
        @endif

        <!-- Tab 2: Speakers & Guests -->
        @if ($activeTab === 'speakers')
            <div class="space-y-5">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-[var(--text-primary)]">Keynote Speakers & Special Guests</h3>
                        <p class="text-xs text-[var(--text-secondary)] mt-0.5">Manage photo rosters, talk topics, and roles.</p>
                    </div>

                    <button
                        type="button"
                        wire:click="openCreateSpeakerModal"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                    >
                        + Add Speaker
                    </button>
                </div>

                @if ($speakers->isEmpty())
                    <div class="rounded-2xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-8 text-center">
                        <p class="text-xs text-[var(--text-secondary)]">No speakers added yet. Click above to introduce your keynote roster.</p>
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach ($speakers as $spk)
                            <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs flex items-start justify-between gap-2.5 subtle-hover-glow transition">
                                <div class="flex items-start gap-2.5">
                                    @if ($spk->photoUrl())
                                        <img src="{{ $spk->photoUrl('logo') }}" alt="{{ $spk->name }}" class="size-9 rounded-lg object-cover border border-[var(--border-hairline)]" />
                                    @else
                                        <div class="size-9 rounded-lg bg-[var(--bg-subtle)] border border-[var(--border-hairline)] flex items-center justify-center font-bold text-[11px] text-[var(--text-primary)]">
                                            {{ substr($spk->name, 0, 2) }}
                                        </div>
                                    @endif

                                    <div class="space-y-0.5">
                                        <div class="flex items-center gap-1.5">
                                            <h4 class="text-xs font-bold text-[var(--text-primary)] leading-tight">{{ $spk->name }}</h4>
                                            @if ($spk->is_featured)
                                                <span class="px-1.5 py-0.2 rounded-sm bg-amber-500/10 text-amber-600 dark:text-amber-400 font-semibold text-[9px]">Featured</span>
                                            @endif
                                        </div>
                                        <p class="text-[10px] font-medium text-[var(--text-secondary)]">{{ $spk->title_role }}</p>
                                        @if ($spk->topic)
                                            <p class="text-[9px] text-[var(--text-tertiary)] italic line-clamp-1">"{{ $spk->topic }}"</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        wire:click="editSpeaker({{ $spk->id }})"
                                        class="p-1 rounded-md border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition cursor-pointer press-scale"
                                    >
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="deleteSpeaker({{ $spk->id }})"
                                        wire:confirm="Remove speaker?"
                                        class="p-1 rounded-md border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition cursor-pointer press-scale"
                                    >
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <!-- Tab 3: Program Schedule -->
        @if ($activeTab === 'schedule')
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-[var(--text-primary)]">Day-by-Day Program Schedule</h3>
                        <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">Sessions, timings, halls, and speakers.</p>
                    </div>

                    <button
                        type="button"
                        wire:click="openCreateScheduleModal"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                    >
                        + Add Session
                    </button>
                </div>

                @if ($schedules->isEmpty())
                    <div class="rounded-xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 text-center">
                        <p class="text-xs text-[var(--text-secondary)]">No program sessions added. Map out day-by-day itineraries.</p>
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($schedules as $item)
                            <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 subtle-hover-glow transition">
                                <div class="flex items-start sm:items-center gap-2.5">
                                    <span class="px-2 py-0.5 rounded-md bg-[var(--bg-subtle)] text-[10px] font-mono font-bold text-[var(--text-secondary)] shrink-0">
                                        {{ $item->day_label }}
                                    </span>
                                    <div class="space-y-0.5">
                                        <h4 class="text-xs font-bold text-[var(--text-primary)]">{{ $item->session_title }}</h4>
                                        <div class="flex flex-wrap items-center gap-2 text-[10px] text-[var(--text-secondary)]">
                                            <span>⏱ {{ $item->start_time }} - {{ $item->end_time }}</span>
                                            @if ($item->venue_hall)
                                                <span>· 📍 {{ $item->venue_hall }}</span>
                                            @endif
                                            @if ($item->speaker_name)
                                                <span>· 🎙 {{ $item->speaker_name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1 shrink-0 self-end sm:self-center">
                                    <button
                                        type="button"
                                        wire:click="editSchedule({{ $item->id }})"
                                        class="p-1 rounded-md border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition cursor-pointer press-scale"
                                    >
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="deleteSchedule({{ $item->id }})"
                                        wire:confirm="Delete this session?"
                                        class="p-1 rounded-md border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition cursor-pointer press-scale"
                                    >
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <!-- Tab 4: Dynamic Questionnaire Builder -->
        @if ($activeTab === 'form_fields')
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div>
                        <h3 class="text-sm font-bold text-[var(--text-primary)]">Custom Registration Questionnaire</h3>
                        <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">Build Google-Forms-style sections. Show general questions to everyone, or specific sections only for selected ticket tiers.</p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="openCreateSectionModal"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-xs font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition shadow-xs press-scale cursor-pointer"
                        >
                            + Add Section
                        </button>
                        <button
                            type="button"
                            wire:click="openCreateFieldModal"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                        >
                            + Add Question
                        </button>
                    </div>
                </div>

                <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4 shadow-xs space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="text-xs font-bold text-[var(--text-primary)]">Sections</p>
                            <p class="text-[11px] text-[var(--text-secondary)]">Group questions like Personal Information or School Information.</p>
                        </div>
                    </div>
                    @if ($formSections->isEmpty())
                        <p class="text-[11px] text-[var(--text-secondary)]">No sections yet. Questions without a section still show as general questions.</p>
                    @else
                        <div class="space-y-2">
                            @foreach ($formSections as $section)
                                <div wire:key="section-admin-{{ $section->id }}" class="flex items-start justify-between gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/30 p-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <p class="text-xs font-bold text-[var(--text-primary)]">{{ $section->title }}</p>
                                            <span class="rounded-full px-2 py-0.5 text-[9px] font-semibold {{ $section->is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-zinc-500/10 text-zinc-600 dark:text-zinc-300' }}">{{ $section->is_active ? 'Active' : 'Hidden' }}</span>
                                            <span class="rounded-full px-2 py-0.5 text-[9px] font-semibold bg-[var(--bg-surface)] border border-[var(--border-hairline)] text-[var(--text-secondary)]">
                                                {{ $section->applies_to_all_ticket_types ? 'All tickets' : ($section->ticketTypes->pluck('name')->implode(', ') ?: 'Specific tickets') }}
                                            </span>
                                        </div>
                                        @if (filled($section->description))
                                            <p class="mt-0.5 text-[11px] text-[var(--text-secondary)]">{{ $section->description }}</p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <button type="button" wire:click="moveSectionUp({{ $section->id }})" class="px-1.5 py-0.5 rounded border border-[var(--border-hairline)] text-[10px] cursor-pointer">↑</button>
                                        <button type="button" wire:click="moveSectionDown({{ $section->id }})" class="px-1.5 py-0.5 rounded border border-[var(--border-hairline)] text-[10px] cursor-pointer">↓</button>
                                        <button type="button" wire:click="editSection({{ $section->id }})" class="px-2 py-1 rounded border border-[var(--border-hairline)] text-[10px] font-semibold cursor-pointer">Edit</button>
                                        <button type="button" wire:click="deleteSection({{ $section->id }})" wire:confirm="Delete this section? Questions inside it will remain but become unsectioned." class="px-2 py-1 rounded border border-[var(--border-hairline)] text-[10px] font-semibold text-rose-600 cursor-pointer">Delete</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if ($formFields->isEmpty())
                    <div class="rounded-xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 text-center">
                        <p class="text-xs text-[var(--text-secondary)]">No custom questions yet. Checkout currently collects only buyer name, email, and phone.</p>
                    </div>
                @else
                    <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] overflow-hidden shadow-xs">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] font-semibold text-[11px]">
                                <tr>
                                    <th class="px-3.5 py-2.5 w-20">Order</th>
                                    <th class="px-3.5 py-2.5">Question</th>
                                    <th class="px-3.5 py-2.5">Section / Applies to</th>
                                    <th class="px-3.5 py-2.5">Type</th>
                                    <th class="px-3.5 py-2.5">Ask</th>
                                    <th class="px-3.5 py-2.5">Required</th>
                                    <th class="px-3.5 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--border-hairline)] text-[11px]">
                                @foreach ($formFields as $f)
                                    <tr class="hover:bg-[var(--bg-subtle)]/50 transition">
                                        <td class="px-3.5 py-2">
                                            <div class="inline-flex items-center gap-1">
                                                <button type="button" wire:click="moveFieldUp({{ $f->id }})" class="px-1.5 py-0.5 rounded border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] cursor-pointer" title="Move up">↑</button>
                                                <button type="button" wire:click="moveFieldDown({{ $f->id }})" class="px-1.5 py-0.5 rounded border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] cursor-pointer" title="Move down">↓</button>
                                                <span class="ml-1 text-[10px] text-[var(--text-tertiary)] tabular-nums">{{ $f->sort_order }}</span>
                                            </div>
                                        </td>
                                        <td class="px-3.5 py-2">
                                            <p class="font-bold text-[var(--text-primary)]">{{ $f->label }}</p>
                                            @if (is_array($f->options) && $f->options !== [])
                                                <p class="mt-0.5 text-[10px] text-[var(--text-tertiary)] truncate max-w-xs">{{ implode(', ', array_slice($f->options, 0, 4)) }}@if(count($f->options) > 4)…@endif</p>
                                            @endif
                                        </td>
                                        <td class="px-3.5 py-2">
                                            <p class="font-medium text-[var(--text-primary)]">{{ $f->section?->title ?? 'General (no section)' }}</p>
                                            <p class="mt-0.5 text-[10px] text-[var(--text-tertiary)]">
                                                {{ $f->applies_to_all_ticket_types ? 'All ticket types' : ($f->ticketTypes->pluck('name')->implode(', ') ?: 'Specific tickets') }}
                                            </p>
                                        </td>
                                        <td class="px-3.5 py-2">
                                            <span class="px-1.5 py-0.5 rounded bg-[var(--bg-subtle)] border border-[var(--border-hairline)] font-medium text-[9px]">
                                                {{ strtoupper($f->input_type) }}
                                            </span>
                                        </td>
                                        <td class="px-3.5 py-2">
                                            <select
                                                x-on:change="$wire.updateFieldScope({{ $f->id }}, $event.target.value)"
                                                class="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2 py-1 text-[10px] text-[var(--text-primary)] cursor-pointer"
                                                aria-label="Ask scope for {{ $f->label }}"
                                            >
                                                <option value="order" @selected($f->scope === 'order')>Once per order</option>
                                                <option value="attendee" @selected($f->scope === 'attendee')>Per ticket</option>
                                            </select>
                                        </td>
                                        <td class="px-3.5 py-2">
                                            <span class="font-medium {{ $f->is_required ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-[var(--text-tertiary)]' }}">
                                                {{ $f->is_required ? 'Required' : 'Optional' }}
                                            </span>
                                        </td>
                                        <td class="px-3.5 py-2 text-right space-x-1">
                                            <button
                                                type="button"
                                                wire:click="editField({{ $f->id }})"
                                                class="p-1 rounded border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition cursor-pointer press-scale"
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="deleteField({{ $f->id }})"
                                                wire:confirm="Delete this question? Existing attendee answers remain stored."
                                                class="p-1 rounded border border-[var(--border-hairline)] text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition cursor-pointer press-scale"
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        <!-- Tab 5: FAQs -->
        @if ($activeTab === 'faqs')
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-[var(--text-primary)]">Frequently Asked Questions</h3>
                        <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">Provide answers regarding tickets, parking, and passes.</p>
                    </div>

                    <button
                        type="button"
                        wire:click="openCreateFaqModal"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold hover:opacity-95 transition shadow-xs press-scale cursor-pointer"
                    >
                        + Add FAQ
                    </button>
                </div>

                @if ($faqs->isEmpty())
                    <div class="rounded-xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 text-center">
                        <p class="text-xs text-[var(--text-secondary)]">No FAQs added yet.</p>
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($faqs as $faq)
                            <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 shadow-xs space-y-1.5 subtle-hover-glow transition">
                                <div class="flex items-start justify-between gap-2.5">
                                    <div class="flex items-center gap-2">
                                        <span class="px-1.5 py-0.5 rounded bg-[var(--bg-subtle)] text-[9px] font-semibold text-[var(--text-secondary)]">
                                            {{ $faq->category }}
                                        </span>
                                        <h4 class="text-xs font-bold text-[var(--text-primary)]">{{ $faq->question }}</h4>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            wire:click="editFaq({{ $faq->id }})"
                                            class="px-2 py-0.5 rounded text-[11px] border border-[var(--border-hairline)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition cursor-pointer press-scale"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="deleteFaq({{ $faq->id }})"
                                            wire:confirm="Delete FAQ?"
                                            class="px-2 py-0.5 rounded text-[11px] border border-[var(--border-hairline)] text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition cursor-pointer press-scale"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>
                                <p class="text-[11px] text-[var(--text-secondary)] leading-relaxed pl-1">{{ $faq->answer }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    @endif

    <!-- Speaker Modal -->
    @if ($isSpeakerModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/50 backdrop-blur-xs" @keydown.window.escape="$wire.closeSpeakerModal()">
            <div class="w-full max-w-md rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl p-6 space-y-4 animate-physical-modal">
                <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ $editingSpeakerId ? 'Edit Speaker' : 'Add New Speaker' }}</h3>
                <form wire:submit="saveSpeaker" class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Full Name *</label>
                        <input type="text" wire:model="speaker_name" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        @error('speaker_name') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Title / Organization</label>
                        <input type="text" wire:model="speaker_title_role" placeholder="e.g. Founder at TechStudio" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Topic / Keynote Subject</label>
                        <input type="text" wire:model="speaker_topic" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                    </div>
                    <div>
                        <label for="speaker_photo" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Photo</label>
                        <div class="flex items-center gap-3">
                            <div class="size-14 shrink-0 overflow-hidden rounded-full border border-[var(--border-hairline)] bg-[var(--bg-subtle)]" data-speaker-photo-preview>
                                <x-media-image :value="$this->pendingImage('speaker_photo') ?? $speaker_photo_path" preset="logo" sizes="56px" class="size-full object-cover" />
                            </div>
                            <x-image-upload field="speaker_photo" id="speaker_photo" label="Upload speaker photo" class="flex-1" />
                        </div>
                        @error('speaker_photo_path') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        <input type="url" wire:model="speaker_photo_path" placeholder="…or paste an https image link" class="mt-2 w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Bio</label>
                        <textarea wire:model="speaker_bio" rows="2" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]"></textarea>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" id="speaker_featured" wire:model="speaker_is_featured" class="size-4 rounded-md text-[var(--color-primary)]" />
                        <label for="speaker_featured" class="text-xs font-medium text-[var(--text-primary)] cursor-pointer">Highlight as Featured Speaker</label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-[var(--border-hairline)]">
                        <button type="button" wire:click="closeSpeakerModal" class="px-3.5 py-1.5 rounded-xl border border-[var(--border-hairline)] text-xs text-[var(--text-secondary)]">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold">Save Speaker</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Schedule Modal -->
    @if ($isScheduleModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/50 backdrop-blur-xs" @keydown.window.escape="$wire.set('isScheduleModalOpen', false)">
            <div class="w-full max-w-md rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl p-6 space-y-4 animate-physical-modal">
                <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ $editingScheduleId ? 'Edit Session' : 'Add Program Session' }}</h3>
                <form wire:submit="saveSchedule" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Day Label *</label>
                            <input type="text" wire:model="schedule_day_label" placeholder="e.g. Day 1, Saturday" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                            @error('schedule_day_label') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Venue Hall</label>
                            <input type="text" wire:model="schedule_venue_hall" placeholder="Main Auditorium" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Session Title *</label>
                        <input type="text" wire:model="schedule_session_title" placeholder="e.g. Keynote Address" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        @error('schedule_session_title') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Assigned Speaker</label>
                        <input type="text" wire:model="schedule_speaker_name" placeholder="Speaker Name" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Start Time *</label>
                            <input type="text" wire:model="schedule_start_time" placeholder="09:00 AM" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">End Time</label>
                            <input type="text" wire:model="schedule_end_time" placeholder="10:30 AM" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-[var(--border-hairline)]">
                        <button type="button" wire:click="$set('isScheduleModalOpen', false)" class="px-3.5 py-1.5 rounded-xl border border-[var(--border-hairline)] text-xs text-[var(--text-secondary)]">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold">Save Session</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Form Field Modal -->
    @if ($isFieldModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/50 backdrop-blur-xs" @keydown.window.escape="$wire.set('isFieldModalOpen', false)">
            <div class="w-full max-w-lg rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl p-6 space-y-4 animate-physical-modal">
                <div>
                    <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ $editingFieldId ? 'Edit Checkout Question' : 'Add Checkout Question' }}</h3>
                    <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">Define a structured question. The saved field key keeps historical answers linked even if the label changes.</p>
                </div>
                <form wire:submit="saveField" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Question Label *</label>
                            <input type="text" wire:model.live="field_label" placeholder="e.g. Dietary Preferences" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                            @error('field_label') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Field Key *</label>
                            <input type="text" wire:model="field_key" placeholder="dietary_preferences" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs font-mono text-[var(--text-primary)]" />
                            <p class="mt-0.5 text-[10px] text-[var(--text-tertiary)]">Stable identifier used for stored answers/exports.</p>
                            @error('field_key') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Display Order</label>
                            <input type="number" min="0" wire:model="field_sort_order" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                            @error('field_sort_order') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Section</label>
                            <select wire:model="field_section_id" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] [color-scheme:light] dark:[color-scheme:dark]">
                                <option value="">General (no section)</option>
                                @foreach ($formSections as $section)
                                    <option value="{{ $section->id }}">{{ $section->title }}</option>
                                @endforeach
                            </select>
                            @error('field_section_id') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Ask *</label>
                            <select wire:model="field_scope" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] [color-scheme:light] dark:[color-scheme:dark]">
                                <option value="order">Once per order</option>
                                <option value="attendee">Per ticket (each attendee)</option>
                            </select>
                            <p class="mt-0.5 text-[10px] text-[var(--text-tertiary)]">Per-ticket questions repeat for every pass in the order.</p>
                            @error('field_scope') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/30 p-3 space-y-2">
                            <label class="flex items-center gap-2 text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                                <input type="checkbox" wire:model.live="field_applies_to_all_ticket_types" class="size-4 rounded-md text-[var(--color-primary)]" />
                                <span>Applies to all ticket types</span>
                            </label>
                            @if (! $field_applies_to_all_ticket_types)
                                <div class="space-y-1.5">
                                    <p class="text-[10px] text-[var(--text-secondary)]">Show this question only for selected ticket types.</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                        @foreach ($ticketTypes as $ticketType)
                                            <label class="flex items-center gap-2 text-[11px] text-[var(--text-primary)] cursor-pointer">
                                                <input type="checkbox" wire:model="field_ticket_type_ids" value="{{ $ticketType->id }}" class="size-4 rounded-md text-[var(--color-primary)]" />
                                                <span>{{ $ticketType->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('field_ticket_type_ids') <p class="text-xs text-rose-500">{{ $message }}</p> @enderror
                                    @error('field_ticket_type_ids.*') <p class="text-xs text-rose-500">{{ $message }}</p> @enderror
                                </div>
                            @endif
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Input Type *</label>
                            <select wire:model.live="field_input_type" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] [color-scheme:light] dark:[color-scheme:dark]">
                                <option value="text">Short Text</option>
                                <option value="textarea">Long Text</option>
                                <option value="select">Dropdown (select)</option>
                                <option value="radio">Single Choice (radio)</option>
                                <option value="checkbox">Checkbox (acknowledgement / multi-select)</option>
                                <option value="number">Number</option>
                                <option value="email">Email</option>
                                <option value="phone">Phone</option>
                                <option value="date">Date</option>
                            </select>
                            @error('field_input_type') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Placeholder / helper text</label>
                            <input type="text" wire:model="field_placeholder" placeholder="Hint for attendee..." class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                            @error('field_placeholder') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    @if (in_array($field_input_type, ['select', 'radio', 'checkbox'], true))
                        <div class="space-y-2 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/40 p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <label class="block text-xs font-semibold text-[var(--text-secondary)]">Choice Options</label>
                                    <p class="text-[10px] text-[var(--text-tertiary)] mt-0.5">
                                        @if($field_input_type === 'checkbox')
                                            Add options for a multi-select checkbox group. Leave empty for a single yes/no acknowledgement checkbox.
                                        @else
                                            Add the allowed choices. Blank/duplicate options are removed automatically.
                                        @endif
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <input
                                    type="text"
                                    wire:model="newOptionInput"
                                    wire:keydown.enter.prevent="addOption"
                                    placeholder="Add option and press Enter..."
                                    class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)] focus:border-[var(--color-primary)] focus:outline-hidden"
                                />
                                <button
                                    type="button"
                                    wire:click="addOption"
                                    class="shrink-0 px-3 py-2 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-xs font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-subtle)] transition active:scale-[0.97] cursor-pointer"
                                >
                                    + Add
                                </button>
                            </div>
                            @error('field_options') <p class="text-xs text-rose-500">{{ $message }}</p> @enderror
                            @error('field_options.*') <p class="text-xs text-rose-500">{{ $message }}</p> @enderror

                            @if (!empty($field_options))
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    @foreach ($field_options as $index => $opt)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[var(--bg-surface)] border border-[var(--border-hairline)] text-xs font-medium text-[var(--text-primary)] transition">
                                            <span>{{ $opt }}</span>
                                            <button
                                                type="button"
                                                wire:click="removeOption({{ $index }})"
                                                class="text-[var(--text-tertiary)] hover:text-rose-500 transition cursor-pointer text-sm leading-none"
                                                title="Remove option"
                                            >
                                                &times;
                                            </button>
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    <label class="flex items-center gap-2">
                        <input type="checkbox" id="field_req" wire:model="field_is_required" class="size-4 rounded-md text-[var(--color-primary)]" />
                        <span class="text-xs font-medium text-[var(--text-primary)] cursor-pointer">Required at checkout</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-3 border-t border-[var(--border-hairline)]">
                        <button type="button" wire:click="$set('isFieldModalOpen', false)" class="px-3.5 py-1.5 rounded-xl border border-[var(--border-hairline)] text-xs text-[var(--text-secondary)]">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold">Save Question</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Section Modal -->
    @if ($isSectionModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/50 backdrop-blur-xs" @keydown.window.escape="$wire.set('isSectionModalOpen', false)">
            <div class="w-full max-w-lg rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl p-6 space-y-4 animate-physical-modal">
                <div>
                    <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ $editingSectionId ? 'Edit Section' : 'Add Section' }}</h3>
                    <p class="text-[11px] text-[var(--text-secondary)] mt-0.5">Sections group checkout questions, like Google Forms sections.</p>
                </div>
                <form wire:submit="saveSection" class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Section title *</label>
                        <input type="text" wire:model="section_title" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" placeholder="e.g. School Information" />
                        @error('section_title') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Description</label>
                        <textarea wire:model="section_description" rows="2" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" placeholder="Optional helper text for buyers"></textarea>
                        @error('section_description') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Display order</label>
                            <input type="number" min="0" wire:model="section_sort_order" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        </div>
                        <label class="flex items-center gap-2 pt-6 text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                            <input type="checkbox" wire:model="section_is_active" class="size-4 rounded-md text-[var(--color-primary)]" />
                            <span>Section active</span>
                        </label>
                    </div>
                    <div class="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/30 p-3 space-y-2">
                        <label class="flex items-center gap-2 text-xs font-medium text-[var(--text-primary)] cursor-pointer">
                            <input type="checkbox" wire:model.live="section_applies_to_all_ticket_types" class="size-4 rounded-md text-[var(--color-primary)]" />
                            <span>Applies to all ticket types</span>
                        </label>
                        @if (! $section_applies_to_all_ticket_types)
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                @foreach ($ticketTypes as $ticketType)
                                    <label class="flex items-center gap-2 text-[11px] text-[var(--text-primary)] cursor-pointer">
                                        <input type="checkbox" wire:model="section_ticket_type_ids" value="{{ $ticketType->id }}" class="size-4 rounded-md text-[var(--color-primary)]" />
                                        <span>{{ $ticketType->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('section_ticket_type_ids') <p class="text-xs text-rose-500">{{ $message }}</p> @enderror
                        @endif
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-[var(--border-hairline)]">
                        <button type="button" wire:click="$set('isSectionModalOpen', false)" class="px-3.5 py-1.5 rounded-xl border border-[var(--border-hairline)] text-xs text-[var(--text-secondary)]">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold">Save Section</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- FAQ Modal -->
    @if ($isFaqModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/50 backdrop-blur-xs" @keydown.window.escape="$wire.set('isFaqModalOpen', false)">
            <div class="w-full max-w-md rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] shadow-2xl p-6 space-y-4 animate-physical-modal">
                <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ $editingFaqId ? 'Edit FAQ Item' : 'Add FAQ Item' }}</h3>
                <form wire:submit="saveFaq" class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Category</label>
                        <input type="text" wire:model="faq_category" placeholder="General, Tickets, Venue" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Question *</label>
                        <input type="text" wire:model="faq_question" placeholder="e.g. Can I transfer my ticket?" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]" />
                        @error('faq_question') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Answer *</label>
                        <textarea wire:model="faq_answer" rows="3" class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3 py-2 text-xs text-[var(--text-primary)]"></textarea>
                        @error('faq_answer') <p class="text-xs text-rose-500 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" id="faq_pub" wire:model="faq_is_published" class="size-4 rounded-md text-[var(--color-primary)]" />
                        <label for="faq_pub" class="text-xs font-medium text-[var(--text-primary)] cursor-pointer">Published and visible to public</label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-[var(--border-hairline)]">
                        <button type="button" wire:click="$set('isFaqModalOpen', false)" class="px-3.5 py-1.5 rounded-xl border border-[var(--border-hairline)] text-xs text-[var(--text-secondary)]">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-[var(--color-primary)] text-[var(--color-primary-fg)] text-xs font-semibold">Save FAQ</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
