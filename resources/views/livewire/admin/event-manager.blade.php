@php
    $inputClass = 'w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2 text-xs font-medium text-[var(--text-primary)] shadow-xs focus:border-[var(--text-primary)] focus:outline-hidden [color-scheme:light] dark:[color-scheme:dark]';
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold tracking-tight sm:text-2xl">Events</h1>
            <p class="mt-0.5 text-xs text-[var(--text-secondary)] sm:text-sm">Create, publish and schedule events. The active event scopes every admin screen.</p>
        </div>

        <button type="button" wire:click="openCreateModal" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs transition hover:opacity-95 press-scale">
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4" /></svg>
            <span>New Event</span>
        </button>
    </div>

    @if ($flashMessage)
        <div class="flex items-center justify-between rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-800 dark:text-emerald-300">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="cursor-pointer">&times;</button>
        </div>
    @endif

    @if ($events->isEmpty())
        <div class="rounded-3xl border border-dashed border-[var(--border-hairline)] bg-[var(--bg-surface)] p-12 text-center">
            <h3 class="text-sm font-semibold">No events yet</h3>
            <p class="mx-auto mt-1 max-w-sm text-xs text-[var(--text-secondary)]">Create your first event to unlock ticket tiers, the customizer, the roster and broadcasts.</p>
            <button type="button" wire:click="openCreateModal" class="mt-5 inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs press-scale">+ Create First Event</button>
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3 items-start">
            @foreach ($events as $event)
                @php $isActive = $event->id === $activeEventId; @endphp
                <article wire:key="event-{{ $event->id }}" x-data="{ showBanner: false }" @class([
                    'flex flex-col overflow-hidden rounded-xl border bg-[var(--bg-surface)] p-4 shadow-xs transition hover:border-[var(--border-focused)]',
                    'border-[var(--text-primary)] ring-1 ring-[var(--text-primary)]' => $isActive,
                    'border-[var(--border-hairline)]' => !$isActive,
                ])>
                    <!-- Header Badges & Banner Toggle -->
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <x-ui.badge :color="$event->status === 'published' ? 'emerald' : 'amber'" pill size="sm">
                                {{ ucfirst($event->status) }}
                            </x-ui.badge>
                            @unless ($event->is_public)
                                <x-ui.badge color="zinc" pill size="sm">Unlisted</x-ui.badge>
                            @endunless
                            @if ($event->isCancelled())
                                <x-ui.badge color="rose" pill size="sm">Cancelled</x-ui.badge>
                            @endif
                            @if ($event->isArchived())
                                <x-ui.badge color="zinc" pill size="sm">Archived</x-ui.badge>
                            @endif
                        </div>

                        @if ($event->bannerUrl())
                            <button
                                type="button"
                                @click="showBanner = !showBanner"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition cursor-pointer"
                                :title="showBanner ? 'Hide banner flyer' : 'Preview banner flyer'"
                            >
                                <span x-text="showBanner ? 'Hide banner' : 'View banner'"></span>
                                <svg class="size-3.5 transition-transform duration-200" :class="{ 'rotate-180': showBanner }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                        @endif
                    </div>

                    <!-- Expandable Banner Preview -->
                    @if ($event->bannerUrl())
                        <div x-show="showBanner" x-collapse x-cloak class="mt-3 overflow-hidden rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]">
                            <x-media-image :value="$event->banner_path" preset="card" alt="" class="aspect-[16/7] w-full object-cover" />
                        </div>
                    @endif

                    <!-- Core Event Info -->
                    <div class="mt-3 flex flex-1 flex-col justify-between gap-2.5">
                        <div>
                            <h3 class="text-sm font-bold tracking-tight text-[var(--text-primary)] leading-snug">{{ $event->title }}</h3>
                            <p class="mt-1 flex items-center gap-1.5 text-xs text-[var(--text-secondary)]">
                                <svg class="size-3.5 shrink-0 text-[var(--text-tertiary)]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <span>{{ $event->start_at->format('D, M j Y · g:i A') }}{{ $event->venue ? ' · ' . $event->venue : '' }}</span>
                            </p>
                            <p class="mt-1 font-mono text-[10px] text-[var(--text-tertiary)]">/{{ $event->slug }}</p>
                        </div>

                        <div class="flex items-center justify-between text-[11px] text-[var(--text-secondary)]">
                            <span class="tabular-nums">
                                {{ $event->ticket_types_count }} {{ \Illuminate\Support\Str::plural('tier', $event->ticket_types_count) }} · {{ number_format((int) $event->capacity_total) }} capacity
                            </span>
                        </div>

                        <!-- Action Bar -->
                        <div class="flex flex-wrap items-center gap-1.5 border-t border-[var(--border-hairline)] pt-3 text-[11px] font-semibold">
                            @if ($isActive)
                                <span class="rounded-lg bg-[var(--text-primary)] px-2.5 py-1 text-[var(--bg-canvas)]">Active</span>
                            @else
                                <button type="button" wire:click="activate({{ $event->id }})" class="cursor-pointer rounded-lg border border-[var(--border-hairline)] px-2.5 py-1 hover:bg-[var(--bg-subtle)] text-[var(--text-primary)] transition">Set Active</button>
                            @endif
                            <button type="button" wire:click="editEvent({{ $event->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] transition">Edit</button>
                            @if ($event->isArchived())
                                <button type="button" wire:click="unarchiveEvent({{ $event->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] transition">Unarchive</button>
                            @else
                                @if ($event->id === $featuredEventId)
                                    <span class="rounded-lg bg-amber-500/10 px-2.5 py-1 text-amber-700 dark:text-amber-400">Featured on site</span>
                                @elseif ($event->status === 'published')
                                    <button type="button" wire:click="featureEvent({{ $event->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] transition">Feature on site</button>
                                @endif
                                <button type="button" wire:click="togglePublished({{ $event->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] transition">
                                    {{ $event->status === 'published' ? 'Unpublish' : 'Publish' }}
                                </button>
                                <button type="button" wire:click="archiveEvent({{ $event->id }})" wire:confirm="Archive '{{ $event->title }}'? It leaves the public site and stops selling. Passes, ticket pages and reports keep working, and you can unarchive it." class="cursor-pointer rounded-lg px-2.5 py-1 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] transition">Archive</button>
                            @endif
                            @if ($event->isCancelled())
                                <a href="{{ route('admin.events.refunds', ['event' => $event->id]) }}" wire:navigate class="rounded-lg px-2.5 py-1 text-rose-700 hover:bg-rose-500/10 dark:text-rose-300 transition">Refund list</a>
                            @else
                                <button type="button" wire:click="confirmCancel({{ $event->id }})" class="cursor-pointer rounded-lg px-2.5 py-1 text-rose-600 hover:bg-rose-500/10 transition">Cancel event</button>
                            @endif
                            <a href="{{ route('admin.events.reset', ['event' => $event->id]) }}" wire:navigate class="rounded-lg px-2.5 py-1 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] transition">Reset history</a>
                            <button type="button" wire:click="confirmDelete({{ $event->id }})" class="ml-auto cursor-pointer rounded-lg px-2.5 py-1 text-rose-600 hover:bg-rose-500/10 transition">Delete</button>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    @if ($cancellingEventId !== null && ($cancelling = $events->firstWhere('id', $cancellingEventId)))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs" @keydown.window.escape="$wire.closeCancel()">
            <form wire:submit="cancelEvent({{ $cancelling->id }})" role="dialog" aria-modal="true" aria-labelledby="cancel-event-title" data-cancel-event class="w-full max-w-lg space-y-4 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl">
                <div>
                    <h2 id="cancel-event-title" class="text-base font-bold">Cancel '{{ $cancelling->title }}'?</h2>
                    <p class="mt-1 text-xs text-[var(--text-secondary)]">For an event that won't take place. Sales stop at once, the public page says it has been cancelled with your message, and its passes are refused at the gate. This can't be undone.</p>
                </div>
                <div>
                    <label for="cancellation-message" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Message to buyers <span class="text-rose-500">*</span></label>
                    <textarea id="cancellation-message" wire:model="cancellationMessage" rows="4" maxlength="1000" placeholder="Why it is cancelled, and how refunds will be made." class="{{ $inputClass }}"></textarea>
                    @error('cancellationMessage') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-start gap-2 text-xs">
                    <input type="checkbox" wire:model="emailBuyers" class="mt-0.5" @disabled($cancellingBuyers === 0) />
                    <span>
                        Email this message to {{ $cancellingBuyers }} {{ \Illuminate\Support\Str::plural('buyer', $cancellingBuyers) }}.
                        <span class="block text-[var(--text-tertiary)]">Sent within the daily email limit; a large list is spread over the next days.</span>
                    </span>
                </label>
                <p class="rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-900 dark:text-amber-200">Refunds are not automatic. Afterwards, the event's refund list shows every paid order and amount per {{ strtolower(auth()->user()?->zoneLabel() ?? 'zone') }}.</p>
                <div class="flex justify-end gap-2 text-xs font-semibold">
                    <button type="button" wire:click="closeCancel" class="cursor-pointer rounded-xl px-4 py-2 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]">Keep the event</button>
                    <button type="submit" class="cursor-pointer rounded-xl bg-rose-600 px-4 py-2 text-white hover:bg-rose-700">Cancel the event</button>
                </div>
            </form>
        </div>
    @endif

    @if ($deletingEventId !== null && ($deleting = $events->firstWhere('id', $deletingEventId)))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs" @keydown.window.escape="$wire.cancelDelete()">
            <form wire:submit="deleteEvent({{ $deleting->id }})" role="dialog" aria-modal="true" aria-labelledby="delete-event-title" data-delete-event class="w-full max-w-md space-y-4 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl">
                <div>
                    <h2 id="delete-event-title" class="text-base font-bold">Delete '{{ $deleting->title }}'?</h2>
                    <p class="mt-1 text-xs text-[var(--text-secondary)]">It has no orders, seat holds or passes. Its tiers, programme and banner are deleted too. This can't be undone.</p>
                </div>
                <div>
                    <label for="delete-event-name" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Type <strong class="select-all text-[var(--text-primary)]">{{ $deleting->title }}</strong> to confirm</label>
                    <input id="delete-event-name" type="text" wire:model="deleteConfirmation" autocomplete="off" autofocus class="{{ $inputClass }}" />
                    @error('deleteConfirmation') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2 text-xs font-semibold">
                    <button type="button" wire:click="cancelDelete" class="cursor-pointer rounded-xl px-4 py-2 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]">Keep it</button>
                    <button type="submit" class="cursor-pointer rounded-xl bg-rose-600 px-4 py-2 text-white hover:bg-rose-700">Delete event</button>
                </div>
            </form>
        </div>
    @endif

    @if ($isModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4 backdrop-blur-xs sm:p-6" @keydown.window.escape="$wire.closeModal()">
            <div class="my-auto w-full max-w-2xl space-y-5 rounded-2xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-6 shadow-2xl animate-physical-modal sm:p-7">
                <div class="flex items-center justify-between border-b border-[var(--border-hairline)] pb-3">
                    <div>
                        <h2 class="text-base font-bold sm:text-lg">{{ $editingEventId ? 'Edit Event' : 'Create Event' }}</h2>
                        <p class="mt-0.5 text-xs text-[var(--text-secondary)]">Published + listed events appear in the public directory.</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="cursor-pointer rounded-lg p-1.5 text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)]" aria-label="Close modal">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <form wire:submit="save" class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="event-title" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Title <span class="text-rose-500">*</span></label>
                            <input id="event-title" type="text" wire:model.live.debounce.300ms="title" class="{{ $inputClass }}" />
                            @error('title') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="event-slug" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">URL Slug <span class="text-rose-500">*</span></label>
                            <input id="event-slug" type="text" wire:model.blur="slug" class="{{ $inputClass }} font-mono" />
                            @error('slug') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="event-venue" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Venue</label>
                        <input id="event-venue" type="text" wire:model="venue" placeholder="e.g. Perez Dome, Dzorwulu, Accra" class="{{ $inputClass }}" />
                        @error('venue') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="event-description" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Description</label>
                        <textarea id="event-description" rows="3" wire:model="description" class="{{ $inputClass }}"></textarea>
                        @error('description') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="event-start" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Starts <span class="text-rose-500">*</span></label>
                            <input id="event-start" type="datetime-local" wire:model="start_at" class="{{ $inputClass }}" />
                            @error('start_at') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="event-end" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Ends <span class="text-rose-500">*</span></label>
                            <input id="event-end" type="datetime-local" wire:model="end_at" class="{{ $inputClass }}" />
                            @error('end_at') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="event-banner" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Banner Image</label>
                        <div class="flex items-center gap-3">
                            <div class="aspect-[16/7] w-40 shrink-0 overflow-hidden rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] flex items-center justify-center relative" data-banner-preview>
                                @php $previewBanner = $this->pendingImage('banner') ?? (\App\Support\MediaUrl::isAcceptableLink($bannerUrlInput) ? $bannerUrlInput : null); @endphp
                                @if ($previewBanner !== null)
                                    <x-media-image :value="$previewBanner" preset="card" sizes="160px" class="absolute inset-0 size-full object-cover" />
                                @elseif ($existingBannerUrl)
                                    <img src="{{ $existingBannerUrl }}" alt="" class="absolute inset-0 size-full object-cover" onerror="this.remove();" />
                                @else
                                    <span class="text-[10px] text-[var(--text-tertiary)] font-medium">No banner</span>
                                @endif
                            </div>
                            <div class="flex-1 space-y-2">
                                <x-image-upload field="banner" id="event-banner" label="Upload banner image" />
                                <div class="flex items-center gap-2 text-[11px] text-[var(--text-tertiary)]">
                                    <span>or</span>
                                    <input type="url" wire:model.live.debounce.300ms="bannerUrlInput" placeholder="…paste an https image link" class="flex-1 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1 text-xs text-[var(--text-primary)] focus:border-[var(--color-primary)] focus:outline-none" />
                                </div>
                            </div>
                        </div>
                        @error('bannerUrlInput') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="event-status" class="mb-1 block text-xs font-semibold text-[var(--text-secondary)]">Status</label>
                            <select id="event-status" wire:model="status" class="{{ $inputClass }} cursor-pointer">
                                <option value="draft">Draft (hidden)</option>
                                <option value="published">Published</option>
                            </select>
                            @error('status') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-[var(--border-hairline)] p-3">
                            <input type="checkbox" wire:model="is_public" class="mt-0.5 size-4 rounded-md" />
                            <span class="text-xs">
                                <span class="font-semibold">List in public directory</span>
                                <span class="block text-[11px] text-[var(--text-secondary)]">Unlisted events stay reachable by direct link.</span>
                            </span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-[var(--border-hairline)] pt-4">
                        <button type="button" wire:click="closeModal" class="cursor-pointer rounded-xl border border-[var(--border-hairline)] px-4 py-2 text-xs font-semibold text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] press-scale">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="cursor-pointer rounded-xl bg-[var(--color-primary)] px-4 py-2 text-xs font-semibold text-[var(--color-primary-fg)] shadow-xs press-scale disabled:opacity-60">
                            {{ $editingEventId ? 'Save Changes' : 'Create Event' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
