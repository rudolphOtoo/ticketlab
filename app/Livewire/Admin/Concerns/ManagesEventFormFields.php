<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Concerns;

use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventFormSection;
use App\Models\TicketType;
use App\Services\Registration\QuestionKeyRenamer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

trait ManagesEventFormFields
{
    public ?int $organizationId = null;

    public ?int $selectedEventId = null;

    public ?string $flashMessage = null;

    public bool $isFieldModalOpen = false;

    public ?int $editingFieldId = null;

    public string $field_label = '';

    public string $field_key = '';

    public string $field_input_type = 'text';

    public string $field_scope = 'order';

    public ?int $field_section_id = null;

    public bool $field_applies_to_all_ticket_types = true;

    /** @var list<int> */
    public array $field_ticket_type_ids = [];

    public string $field_placeholder = '';

    public string $field_options_raw = '';

    /** @var list<string> */
    public array $field_options = [];

    public string $newOptionInput = '';

    public bool $field_is_required = false;

    public int $field_sort_order = 0;

    public function openCreateFieldModal(): void
    {
        $this->resetValidation();
        $this->editingFieldId = null;
        $this->field_label = '';
        $this->field_key = '';
        $this->field_input_type = 'text';
        $this->field_scope = 'order';
        $this->field_section_id = null;
        $this->field_applies_to_all_ticket_types = true;
        $this->field_ticket_type_ids = [];
        $this->field_placeholder = '';
        $this->field_options_raw = '';
        $this->field_options = [];
        $this->newOptionInput = '';
        $this->field_is_required = false;
        $this->field_sort_order = $this->nextFieldSortOrder();
        $this->isFieldModalOpen = true;
    }

    public function addOption(): void
    {
        $trimmed = trim($this->newOptionInput);

        if ($trimmed === '') {
            return;
        }

        $existing = array_map(static fn(string $o): string => mb_strtolower($o), $this->field_options);

        if (!in_array(mb_strtolower($trimmed), $existing, true)) {
            $this->field_options[] = $trimmed;
        }

        $this->newOptionInput = '';
    }

    public function removeOption(int $index): void
    {
        if (array_key_exists($index, $this->field_options)) {
            $this->field_options = array_values(array_filter(
                $this->field_options,
                static fn(int $k): bool => $k !== $index,
                ARRAY_FILTER_USE_KEY,
            ));
        }
    }

    public function editField(int $id): void
    {
        $this->resetValidation();
        $field = $this->findScopedField($id);

        if ($field === null) {
            return;
        }

        $this->fill([
            'editingFieldId' => $field->id,
            'field_label' => $field->label,
            'field_key' => $field->field_key,
            'field_input_type' => $field->input_type,
            'field_scope' => $field->scope,
            'field_section_id' => $field->event_form_section_id,
            'field_applies_to_all_ticket_types' => $field->applies_to_all_ticket_types,
            'field_ticket_type_ids' => $field
                ->ticketTypes()
                ->pluck('ticket_types.id')
                ->map(static fn($id): int => (int) $id)
                ->all(),
            'field_placeholder' => $field->placeholder ?? '',
            'field_options_raw' => '',
            'field_options' => $field->normalizedOptions(),
            'newOptionInput' => '',
            'field_is_required' => $field->is_required,
            'field_sort_order' => $field->sort_order,
            'isFieldModalOpen' => true,
        ]);
    }

    public function updatedFieldLabel(string $label): void
    {
        if ($this->editingFieldId === null && $this->field_key === '') {
            $this->field_key = $this->suggestFieldKey($label);
        }
    }

    public function updatedFieldInputType(string $type): void
    {
        if (!in_array($type, EventFormField::OPTION_TYPES, true)) {
            $this->field_options = [];
            $this->field_options_raw = '';
            $this->newOptionInput = '';
        }
    }

    public function updatedFieldOptionsRaw(string $value): void
    {
        if (trim($value) !== '' && $this->field_options === []) {
            $this->field_options = EventFormField::normalizeOptions(explode(',', $value));
        }
    }

    public function saveField(): void
    {
        $keySource = trim($this->field_key) === '' ? $this->field_label : $this->field_key;
        $suggested = $this->suggestFieldKey($keySource);

        // Preserve an existing stable key (including legacy keys with hyphens/case) when editing.
        if ($this->editingFieldId === null) {
            $this->field_key = $suggested;
        } elseif (trim($this->field_key) === '') {
            $this->field_key = $suggested;
        } else {
            $this->field_key = trim($this->field_key);
        }

        $this->normalizeFieldApplicability();
        $this->validate($this->fieldRules());

        $event = $this->getCurrentEvent();

        if ($event === null) {
            return;
        }

        $options = in_array($this->field_input_type, EventFormField::OPTION_TYPES, true)
            ? $this->normalizedFieldOptions()
            : null;

        $this->flashMessage = $this->persistField($event, $options) ?? $this->flashMessage;

        $this->isFieldModalOpen = false;
        $this->editingFieldId = null;
    }

    private function normalizeFieldApplicability(): void
    {
        /** @var list<int> $ids */
        $ids = array_values(array_unique(array_filter(
            array_map(static fn(mixed $id): int => (int) $id, $this->field_ticket_type_ids),
            static fn(int $id): bool => $id > 0,
        )));
        $this->field_ticket_type_ids = $ids;
        if ($this->field_applies_to_all_ticket_types) {
            $this->field_ticket_type_ids = [];
        }
        if ($this->field_section_id !== null && $this->field_section_id <= 0) {
            $this->field_section_id = null;
        }
    }

    /**
     * Create or update the questionnaire field behind the modal and return the confirmation to flash.
     *
     * @param list<string>|null $options
     */
    private function persistField(Event $event, ?array $options): ?string
    {
        $attributes = [
            'event_form_section_id' => $this->field_section_id,
            'field_key' => $this->field_key,
            'label' => trim($this->field_label),
            'input_type' => $this->field_input_type,
            'scope' => $this->field_scope,
            'placeholder' => trim($this->field_placeholder) !== '' ? trim($this->field_placeholder) : null,
            'options' => $options,
            'is_required' => $this->field_is_required,
            'sort_order' => max(0, $this->field_sort_order),
            'applies_to_all_ticket_types' => $this->field_applies_to_all_ticket_types,
        ];

        if ($this->editingFieldId === null) {
            $field = DB::transaction(function () use ($event, $attributes): EventFormField {
                $field = EventFormField::create([
                    'organization_id' => $this->organizationId,
                    'event_id' => $event->id,
                    ...$attributes,
                    'is_active' => true,
                ]);
                $field
                    ->ticketTypes()
                    ->sync($this->field_applies_to_all_ticket_types ? [] : $this->field_ticket_type_ids);

                return $field;
            });

            return "Custom field '{$field->label}' added to checkout form.";
        }

        $field = $this->findScopedField($this->editingFieldId);

        if ($field === null) {
            return null;
        }

        $previousKey = $field->field_key;

        // A renamed key is a new storage key, so the answers already recorded have to move with it.
        $moved = DB::transaction(function () use ($field, $attributes, $event, $previousKey): int {
            $field->update($attributes);
            $field->ticketTypes()->sync($this->field_applies_to_all_ticket_types ? [] : $this->field_ticket_type_ids);

            return $previousKey === $field->field_key
                ? 0
                : app(QuestionKeyRenamer::class)->rename($event, $previousKey, $field->field_key);
        });

        return $moved > 0
            ? "Questionnaire field '{$field->label}' updated, and {$moved} stored answer set(s) now follow its new key."
            : "Questionnaire field '{$field->label}' updated.";
    }

    public function updateFieldScope(int $id, string $scope): void
    {
        if (!in_array($scope, EventFormField::SCOPES, true)) {
            return;
        }

        $field = $this->findScopedField($id);

        if ($field === null) {
            return;
        }

        $field->update(['scope' => $scope]);
        $this->flashMessage = $scope === 'attendee'
            ? "'{$field->label}' is now asked per ticket."
            : "'{$field->label}' is now asked once per order.";
    }

    public function deleteField(int $id): void
    {
        $field = $this->findScopedField($id);

        if ($field !== null) {
            $label = $field->label;
            $field->delete();
            $this->flashMessage = "Field '{$label}' was deleted.";
        }
    }

    public function moveFieldUp(int $id): void
    {
        $this->moveField($id, -1);
    }

    public function moveFieldDown(int $id): void
    {
        $this->moveField($id, 1);
    }

    protected function moveField(int $id, int $direction): void
    {
        $field = $this->findScopedField($id);
        $event = $this->getCurrentEvent();

        if ($field === null || $event === null) {
            return;
        }

        $fields = EventFormField::query()
            ->where('organization_id', $this->organizationId)
            ->where('event_id', $event->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $index = $fields->search(static fn(EventFormField $candidate): bool => $candidate->id === $field->id);

        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;

        if (!$fields->has($swapIndex)) {
            return;
        }

        /** @var EventFormField $swap */
        $swap = $fields->get($swapIndex);

        $currentOrder = $field->sort_order;
        $swapOrder = $swap->sort_order;

        if ($currentOrder === $swapOrder) {
            $currentOrder = (int) $index;
            $swapOrder = (int) $swapIndex;
        }

        $field->update(['sort_order' => $swapOrder]);
        $swap->update(['sort_order' => $currentOrder]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function fieldRules(): array
    {
        $rules = [
            'field_label' => ['required', 'string', 'max:100'],
            'field_key' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_\\-]+$/'],
            'field_input_type' => ['required', 'string', Rule::in(EventFormField::INPUT_TYPES)],
            'field_scope' => ['required', 'string', Rule::in(EventFormField::SCOPES)],
            'field_section_id' => [
                'nullable',
                'integer',
                Rule::exists('event_form_sections', 'id')->where(fn($q) => $q->where(
                    'event_id',
                    $this->selectedEventId,
                )->where('organization_id', $this->organizationId)),
            ],
            'field_applies_to_all_ticket_types' => ['boolean'],
            'field_ticket_type_ids' => [$this->field_applies_to_all_ticket_types ? 'nullable' : 'required', 'array'],
            'field_ticket_type_ids.*' => [
                'integer',
                Rule::exists('ticket_types', 'id')->where(fn($q) => $q->where('event_id', $this->selectedEventId)),
            ],
            'field_placeholder' => ['nullable', 'string', 'max:120'],
            'field_options_raw' => ['nullable', 'string', 'max:1000'],
            'field_is_required' => ['boolean'],
            'field_sort_order' => ['required', 'integer', 'min:0'],
        ];

        $options = $this->normalizedFieldOptions();

        if (in_array($this->field_input_type, ['select', 'radio'], true)) {
            if ($options === []) {
                $rules['field_options'] = ['required', 'array', 'min:1'];
            }
            $rules['field_options.*'] = ['required', 'string', 'max:120'];
        } elseif ($this->field_input_type === 'checkbox') {
            $rules['field_options'] = ['nullable', 'array'];
            $rules['field_options.*'] = ['required', 'string', 'max:120'];
        } else {
            $rules['field_options'] = ['nullable', 'array'];
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    private function normalizedFieldOptions(): array
    {
        $raw = $this->field_options !== [] ? $this->field_options : explode(',', $this->field_options_raw);

        return EventFormField::normalizeOptions($raw);
    }

    private function suggestFieldKey(string $label): string
    {
        $key = str_replace('-', '_', Str::slug($label));

        return $key !== '' ? $key : 'field';
    }

    private function nextFieldSortOrder(): int
    {
        $event = $this->getCurrentEvent();

        if ($event === null || $this->organizationId === null) {
            return 0;
        }

        $max = EventFormField::query()
            ->where('organization_id', $this->organizationId)
            ->where('event_id', $event->id)
            ->max('sort_order');

        return is_numeric($max) ? (int) $max + 1 : 0;
    }

    protected function findScopedField(int $id): ?EventFormField
    {
        if ($this->organizationId === null) {
            return null;
        }

        return EventFormField::query()->where('organization_id', $this->organizationId)->whereKey($id)->first();
    }
}
