@php
    $fieldKey = $field->field_key;
    $fieldId = $idPrefix . '-' . $field->id . '-' . $fieldKey;
    $options = $field->normalizedOptions();
    $isMultiSelect = $field->field_type === 'checkbox' && $options !== [];
    $isChoiceCard = in_array($field->field_type, ['radio', 'select'], true) && count($options) >= 2 && count($options) <= 4;
    $attendeeIndex = $attendeeIndex ?? null;
    $clientErrorKey = $field->scope === 'attendee'
        ? "customFieldResponses.{$fieldKey}__per_attendee.{$attendeeIndex}"
        : "customFieldResponses.{$fieldKey}";
    $inputType = match ($field->field_type) {
        'number' => 'number',
        'email' => 'email',
        'phone' => 'tel',
        'date' => 'date',
        default => 'text',
    };
@endphp

<div
    wire:key="{{ $fieldId }}"
    data-question-id="{{ $field->id }}"
    data-question-key="{{ $field->field_key }}"
    data-field-key="{{ $field->field_key }}"
    @if($attendeeIndex !== null) data-attendee-index="{{ $attendeeIndex }}" @endif
    class="space-y-1.5"
>
    @if (!($field->field_type === 'checkbox' && $options === []))
        <label for="{{ $fieldId }}" class="block text-xs font-semibold text-[var(--text-secondary)]">
            {{ $field->label }}
            @if ($field->is_required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    @if ($field->field_type === 'textarea')
        <textarea
            id="{{ $fieldId }}"
            wire:model="{{ $answerPath }}"
            rows="3"
            placeholder="{{ $field->placeholder ?: 'Type your response here...' }}"
            @if($field->is_required) required @endif
            class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
        ></textarea>
    @elseif ($isChoiceCard && $field->field_type === 'radio')
        <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ $field->label }}" id="{{ $fieldId }}">
            @foreach ($options as $optIndex => $opt)
                @php $optId = $fieldId . '-opt-' . $optIndex; @endphp
                <label for="{{ $optId }}" class="group/opt relative flex cursor-pointer items-center gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-2.5 text-xs text-[var(--text-primary)] shadow-xs transition hover:bg-[var(--bg-subtle)] has-[:checked]:border-[var(--border-focused)] has-[:checked]:bg-[var(--bg-subtle)] has-[:checked]:ring-1 has-[:checked]:ring-[var(--border-focused)] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[var(--border-focused)] motion-reduce:transition-none">
                    <input
                        id="{{ $optId }}"
                        type="radio"
                        wire:model="{{ $answerPath }}"
                        value="{{ $opt }}"
                        name="{{ $fieldId }}"
                        @if($field->is_required) required @endif
                        class="sr-only"
                    />
                    <span class="flex size-4 shrink-0 items-center justify-center rounded-full border border-[var(--border-hairline)] bg-[var(--bg-input)] text-[var(--color-primary-fg)] group-has-[:checked]/opt:border-[var(--color-primary)] group-has-[:checked]/opt:bg-[var(--color-primary)]">
                        <svg class="size-2.5 opacity-0 group-has-[:checked]/opt:opacity-100" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.5 7.5a1 1 0 01-1.42 0l-3-3a1 1 0 111.42-1.42l2.29 2.29 6.79-6.79a1 1 0 011.42 0z" clip-rule="evenodd"/></svg>
                    </span>
                    <span class="min-w-0 font-medium">{{ $opt }}</span>
                </label>
            @endforeach
        </div>
    @elseif ($isChoiceCard && $field->field_type === 'select')
        <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ $field->label }}" id="{{ $fieldId }}">
            @foreach ($options as $optIndex => $opt)
                @php $optId = $fieldId . '-opt-' . $optIndex; @endphp
                <label for="{{ $optId }}" class="group/opt relative flex cursor-pointer items-center gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-2.5 text-xs text-[var(--text-primary)] shadow-xs transition hover:bg-[var(--bg-subtle)] has-[:checked]:border-[var(--border-focused)] has-[:checked]:bg-[var(--bg-subtle)] has-[:checked]:ring-1 has-[:checked]:ring-[var(--border-focused)] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[var(--border-focused)] motion-reduce:transition-none">
                    <input
                        id="{{ $optId }}"
                        type="radio"
                        wire:model="{{ $answerPath }}"
                        value="{{ $opt }}"
                        name="{{ $fieldId }}"
                        @if($field->is_required) required @endif
                        class="sr-only"
                    />
                    <span class="flex size-4 shrink-0 items-center justify-center rounded-full border border-[var(--border-hairline)] bg-[var(--bg-input)] text-[var(--color-primary-fg)] group-has-[:checked]/opt:border-[var(--color-primary)] group-has-[:checked]/opt:bg-[var(--color-primary)]">
                        <svg class="size-2.5 opacity-0 group-has-[:checked]/opt:opacity-100" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.5 7.5a1 1 0 01-1.42 0l-3-3a1 1 0 111.42-1.42l2.29 2.29 6.79-6.79a1 1 0 011.42 0z" clip-rule="evenodd"/></svg>
                    </span>
                    <span class="min-w-0 font-medium">{{ $opt }}</span>
                </label>
            @endforeach
        </div>
    @elseif ($field->field_type === 'select')
        <select
            id="{{ $fieldId }}"
            wire:model="{{ $answerPath }}"
            @if($field->is_required) required @endif
            class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
        >
            <option value="">{{ $field->placeholder ?: '-- Select an option --' }}</option>
            @foreach ($options as $opt)
                <option value="{{ $opt }}">{{ $opt }}</option>
            @endforeach
        </select>
    @elseif ($field->field_type === 'radio')
        <div class="space-y-2 pt-0.5" role="radiogroup" aria-label="{{ $field->label }}">
            @foreach ($options as $optIndex => $opt)
                @php $optId = $fieldId . '-opt-' . $optIndex; @endphp
                <label for="{{ $optId }}" class="flex items-center gap-2.5 text-xs text-[var(--text-secondary)] cursor-pointer">
                    <input
                        id="{{ $optId }}"
                        type="radio"
                        wire:model="{{ $answerPath }}"
                        value="{{ $opt }}"
                        name="{{ $fieldId }}"
                        @if($field->is_required) required @endif
                        class="text-[var(--color-primary)] focus:ring-[var(--border-focused)]"
                    />
                    <span>{{ $opt }}</span>
                </label>
            @endforeach
        </div>
    @elseif ($isMultiSelect)
        <div class="space-y-2 pt-0.5" role="group" aria-label="{{ $field->label }}">
            @foreach ($options as $optIndex => $opt)
                @php $optId = $fieldId . '-opt-' . $optIndex; @endphp
                <label for="{{ $optId }}" class="flex items-center gap-2.5 text-xs text-[var(--text-secondary)] cursor-pointer rounded-lg px-1 py-0.5 hover:bg-[var(--bg-subtle)] motion-reduce:transition-none">
                    <input
                        id="{{ $optId }}"
                        type="checkbox"
                        wire:model="{{ $answerPath }}"
                        value="{{ $opt }}"
                        class="size-4 rounded text-[var(--color-primary)] focus:ring-[var(--border-focused)] cursor-pointer"
                    />
                    <span>{{ $opt }}</span>
                </label>
            @endforeach
        </div>
    @elseif ($field->field_type === 'checkbox')
        <label class="flex items-start gap-2.5 text-xs text-[var(--text-secondary)] cursor-pointer rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-2.5">
            <input
                id="{{ $fieldId }}"
                type="checkbox"
                wire:model="{{ $answerPath }}"
                @if($field->is_required) required @endif
                class="mt-0.5 size-4 rounded text-[var(--color-primary)] focus:ring-[var(--border-focused)] cursor-pointer"
            />
            <span>{{ $field->placeholder ?: $field->label }}@if($field->is_required) <span class="text-rose-500">*</span>@endif</span>
        </label>
    @else
        <input
            id="{{ $fieldId }}"
            type="{{ $inputType }}"
            wire:model="{{ $answerPath }}"
            placeholder="{{ $field->placeholder ?: ($inputType === 'email' ? 'name@example.com' : ($inputType === 'tel' ? '0244123456' : 'Type your response...')) }}"
            @if($field->field_type === 'phone') inputmode="tel" autocomplete="tel" @endif
            @if($field->field_type === 'email') inputmode="email" autocomplete="email" @endif
            @if($field->field_type === 'number') inputmode="decimal" step="any" @endif
            @if($field->is_required) required @endif
            class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2.5 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
        />
    @endif

    <p x-show="clientErrors['{{ $clientErrorKey }}']" x-text="clientErrors['{{ $clientErrorKey }}']" x-cloak class="text-xs text-rose-500" aria-live="polite"></p>
    @error($answerPath)
        <p class="text-xs text-rose-500" data-server-error data-error-step="question" data-question-key="{{ $field->field_key }}" @if($attendeeIndex !== null) data-attendee-index="{{ $attendeeIndex }}" @endif>{{ $message }}</p>
    @enderror
    @error($answerPath . '.*')
        <p class="text-xs text-rose-500" data-server-error data-error-step="question" data-question-key="{{ $field->field_key }}" @if($attendeeIndex !== null) data-attendee-index="{{ $attendeeIndex }}" @endif>{{ $message }}</p>
    @enderror
</div>
