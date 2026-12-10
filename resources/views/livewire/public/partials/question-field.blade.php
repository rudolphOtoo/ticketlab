@php
    $fieldKey = $field->field_key;
    $fieldId = $idPrefix . '-' . $field->id . '-' . $fieldKey;
    $options = $field->normalizedOptions();
    $isMultiSelect = $field->field_type === 'checkbox' && $options !== [];
    $inputType = match ($field->field_type) {
        'number' => 'number',
        'email' => 'email',
        'phone' => 'tel',
        'date' => 'date',
        default => 'text',
    };
@endphp

<div wire:key="{{ $fieldId }}" data-question-id="{{ $field->id }}" data-question-key="{{ $field->field_key }}">
    @if (!($field->field_type === 'checkbox' && $options === []))
        <label for="{{ $fieldId }}" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">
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
            class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
        ></textarea>
    @elseif ($field->field_type === 'select')
        <select
            id="{{ $fieldId }}"
            wire:model="{{ $answerPath }}"
            class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
        >
            <option value="">{{ $field->placeholder ?: '-- Select an option --' }}</option>
            @foreach ($options as $opt)
                <option value="{{ $opt }}">{{ $opt }}</option>
            @endforeach
        </select>
    @elseif ($field->field_type === 'radio')
        <div class="space-y-1.5 pt-0.5" role="radiogroup" aria-labelledby="{{ $fieldId }}-label">
            <span id="{{ $fieldId }}-label" class="sr-only">{{ $field->label }}</span>
            @foreach ($options as $opt)
                <label class="flex items-center gap-2 text-xs text-[var(--text-secondary)] cursor-pointer">
                    <input
                        type="radio"
                        wire:model="{{ $answerPath }}"
                        value="{{ $opt }}"
                        name="{{ $fieldId }}"
                        class="text-[var(--color-primary)] focus:ring-[var(--border-focused)]"
                    />
                    <span>{{ $opt }}</span>
                </label>
            @endforeach
        </div>
    @elseif ($isMultiSelect)
        <div class="space-y-1.5 pt-0.5">
            @foreach ($options as $opt)
                <label class="flex items-center gap-2 text-xs text-[var(--text-secondary)] cursor-pointer">
                    <input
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
        <label class="flex items-start gap-2 text-xs text-[var(--text-secondary)] cursor-pointer">
            <input
                id="{{ $fieldId }}"
                type="checkbox"
                wire:model="{{ $answerPath }}"
                class="size-4 rounded text-[var(--color-primary)] focus:ring-[var(--border-focused)] mt-0.5 cursor-pointer"
            />
            <span>{{ $field->placeholder ?: $field->label }}@if($field->is_required) <span class="text-rose-500">*</span>@endif</span>
        </label>
    @else
        <input
            id="{{ $fieldId }}"
            type="{{ $inputType }}"
            wire:model="{{ $answerPath }}"
            placeholder="{{ $field->placeholder ?: 'Type your response...' }}"
            @if($field->field_type === 'phone') inputmode="tel" autocomplete="tel" @endif
            @if($field->field_type === 'email') autocomplete="email" @endif
            @if($field->field_type === 'number') step="any" @endif
            class="w-full rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-input)] px-3.5 py-2 text-xs shadow-xs focus:border-[var(--border-focused)] focus:outline-hidden"
        />
    @endif

    @error($answerPath)
        <p class="mt-1 text-xs text-rose-500">{{ $message }}</p>
    @enderror
    @error($answerPath . '.*')
        <p class="mt-1 text-xs text-rose-500">{{ $message }}</p>
    @enderror
</div>
