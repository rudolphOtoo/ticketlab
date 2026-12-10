<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Concerns;

use App\Models\Event;
use App\Models\EventFormSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

trait ManagesEventFormSections
{
    public ?int $organizationId = null;

    public ?int $selectedEventId = null;

    public ?string $flashMessage = null;

    public bool $isSectionModalOpen = false;

    public ?int $editingSectionId = null;

    public string $section_title = '';

    public string $section_description = '';

    public int $section_sort_order = 0;

    public bool $section_is_active = true;

    public bool $section_applies_to_all_ticket_types = true;

    /** @var list<int> */
    public array $section_ticket_type_ids = [];

    public function openCreateSectionModal(): void
    {
        $this->resetValidation();
        $this->editingSectionId = null;
        $this->section_title = '';
        $this->section_description = '';
        $this->section_sort_order = $this->nextSectionSortOrder();
        $this->section_is_active = true;
        $this->section_applies_to_all_ticket_types = true;
        $this->section_ticket_type_ids = [];
        $this->isSectionModalOpen = true;
    }

    public function editSection(int $id): void
    {
        $this->resetValidation();
        $section = $this->findScopedSection($id);

        if ($section === null) {
            return;
        }

        $this->editingSectionId = $section->id;
        $this->section_title = $section->title;
        $this->section_description = (string) ($section->description ?? '');
        $this->section_sort_order = $section->sort_order;
        $this->section_is_active = $section->is_active;
        $this->section_applies_to_all_ticket_types = $section->applies_to_all_ticket_types;
        /** @var list<int> $sectionTicketTypeIds */
        $sectionTicketTypeIds = $section
            ->ticketTypes()
            ->pluck('ticket_types.id')
            ->map(static fn(mixed $id): int => (int) $id)
            ->values()
            ->all();
        $this->section_ticket_type_ids = $sectionTicketTypeIds;
        $this->isSectionModalOpen = true;
    }

    public function saveSection(): void
    {
        $this->validate($this->sectionRules());
        $event = $this->getCurrentEvent();

        if ($event === null || $this->organizationId === null) {
            return;
        }

        /** @var list<int> $ids */
        $ids = array_values(array_unique(array_filter(
            array_map(static fn(mixed $id): int => (int) $id, $this->section_ticket_type_ids),
            static fn(int $id): bool => $id > 0,
        )));
        $this->section_ticket_type_ids = $ids;
        if ($this->section_applies_to_all_ticket_types) {
            $this->section_ticket_type_ids = [];
        }

        $attributes = [
            'title' => trim($this->section_title),
            'description' => trim($this->section_description) !== '' ? trim($this->section_description) : null,
            'sort_order' => max(0, $this->section_sort_order),
            'is_active' => $this->section_is_active,
            'applies_to_all_ticket_types' => $this->section_applies_to_all_ticket_types,
        ];

        DB::transaction(function () use ($event, $attributes): void {
            if ($this->editingSectionId === null) {
                $section = EventFormSection::create([
                    'organization_id' => $this->organizationId,
                    'event_id' => $event->id,
                    ...$attributes,
                ]);
                $section
                    ->ticketTypes()
                    ->sync($this->section_applies_to_all_ticket_types ? [] : $this->section_ticket_type_ids);
                $this->flashMessage = "Section '{$section->title}' created.";

                return;
            }

            $section = $this->findScopedSection($this->editingSectionId);
            if ($section === null) {
                return;
            }

            $section->update($attributes);
            $section
                ->ticketTypes()
                ->sync($this->section_applies_to_all_ticket_types ? [] : $this->section_ticket_type_ids);
            $this->flashMessage = "Section '{$section->title}' updated.";
        });

        $this->isSectionModalOpen = false;
        $this->editingSectionId = null;
    }

    public function deleteSection(int $id): void
    {
        $section = $this->findScopedSection($id);
        if ($section === null) {
            return;
        }

        $title = $section->title;
        $section->delete();
        $this->flashMessage = "Section '{$title}' was deleted. Its questions are now unsectioned.";
    }

    public function moveSectionUp(int $id): void
    {
        $this->moveSection($id, -1);
    }

    public function moveSectionDown(int $id): void
    {
        $this->moveSection($id, 1);
    }

    protected function moveSection(int $id, int $direction): void
    {
        $event = $this->getCurrentEvent();
        if ($event === null || $this->organizationId === null) {
            return;
        }

        $sections = EventFormSection::query()
            ->where('organization_id', $this->organizationId)
            ->where('event_id', $event->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $index = $sections->search(static fn(EventFormSection $s): bool => $s->id === $id);
        if ($index === false) {
            return;
        }
        $swapIndex = $index + $direction;
        if (!$sections->has($swapIndex)) {
            return;
        }

        /** @var EventFormSection $current */
        $current = $sections->get($index);
        /** @var EventFormSection $swap */
        $swap = $sections->get($swapIndex);
        $currentOrder = $current->sort_order;
        $swapOrder = $swap->sort_order;
        if ($currentOrder === $swapOrder) {
            $currentOrder = (int) $index;
            $swapOrder = (int) $swapIndex;
        }
        $current->update(['sort_order' => $swapOrder]);
        $swap->update(['sort_order' => $currentOrder]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function sectionRules(): array
    {
        return [
            'section_title' => ['required', 'string', 'max:120'],
            'section_description' => ['nullable', 'string', 'max:500'],
            'section_sort_order' => ['required', 'integer', 'min:0'],
            'section_is_active' => ['boolean'],
            'section_applies_to_all_ticket_types' => ['boolean'],
            'section_ticket_type_ids' => [
                $this->section_applies_to_all_ticket_types ? 'nullable' : 'required',
                'array',
            ],
            'section_ticket_type_ids.*' => [
                'integer',
                Rule::exists('ticket_types', 'id')->where(fn($q) => $q->where('event_id', $this->selectedEventId)),
            ],
        ];
    }

    private function nextSectionSortOrder(): int
    {
        $event = $this->getCurrentEvent();
        if ($event === null || $this->organizationId === null) {
            return 0;
        }

        $max = EventFormSection::query()
            ->where('organization_id', $this->organizationId)
            ->where('event_id', $event->id)
            ->max('sort_order');

        return is_numeric($max) ? (int) $max + 1 : 0;
    }

    private function findScopedSection(int $id): ?EventFormSection
    {
        $event = $this->getCurrentEvent();
        if ($event === null || $this->organizationId === null) {
            return null;
        }

        return EventFormSection::query()
            ->where('organization_id', $this->organizationId)
            ->where('event_id', $event->id)
            ->whereKey($id)
            ->first();
    }
}
