<?php

declare(strict_types=1);

namespace App\Services\Offerings;

use App\Enums\OfferingCategory;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\SessionLedger;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\ZoneOffering;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records, edits and removes offline offerings/seeds for a zone and event day.
 *
 * Every write re-checks the actor's organisation and zone on the server (never trusting the form), refuses entries
 * for a session that has already been locked, and appends an audit-log row inside the same transaction.
 */
final class OfferingRecorder
{
    /**
     * @param array{
     *     event_id: int,
     *     subdivision_id?: int|null,
     *     collection_date: string,
     *     program_day_label?: string|null,
     *     category: OfferingCategory|string,
     *     amount: float|int|string,
     *     currency?: string|null,
     *     notes?: string|null
     * } $data
     */
    public function record(User $actor, array $data): ZoneOffering
    {
        $this->authorizeActor($actor);
        $event = $this->activeEvent($actor, (int) $data['event_id']);
        $zoneId = $this->resolveZone($actor, $data['subdivision_id'] ?? null);
        $date = $this->date($data['collection_date']);
        $category = $this->category($data['category']);
        $amount = $this->amount($data['amount']);
        $currency = $this->currency($data['currency'] ?? null);
        $label = self::label($data['program_day_label'] ?? null);
        $notes = self::notes($data['notes'] ?? null);

        return DB::transaction(function () use (
            $actor,
            $event,
            $zoneId,
            $date,
            $category,
            $amount,
            $currency,
            $label,
            $notes,
        ): ZoneOffering {
            $this->assertUnlocked($actor, $zoneId, $date, 'collectionDate');

            $offering = new ZoneOffering([
                'organization_id' => $actor->organization_id,
                'event_id' => $event->id,
                'subdivision_id' => $zoneId,
                'recorded_by' => $actor->id,
                'updated_by' => null,
                'collection_date' => $date->format('Y-m-d'),
                'program_day_label' => $label,
                'category' => $category,
                'amount' => $amount,
                'currency' => $currency,
                'notes' => $notes,
            ]);

            $this->assertNotDoubleSubmitted($actor, $offering);
            $offering->save();

            $this->audit($actor, $offering, 'offering.recorded', ['after' => self::summary($offering)]);

            return $offering;
        });
    }

    /**
     * @param array{
     *     subdivision_id?: int|null,
     *     collection_date?: string,
     *     program_day_label?: string|null,
     *     category?: OfferingCategory|string,
     *     amount?: float|int|string,
     *     currency?: string|null,
     *     notes?: string|null
     * } $data
     */
    public function update(User $actor, ZoneOffering $offering, array $data): ZoneOffering
    {
        $this->authorizeOffering($actor, $offering);

        $event = $this->activeEvent($actor, $offering->event_id);
        $oldZoneId = $offering->subdivision_id;
        $oldDate = self::storedDate($offering);

        $changes = $this->changes($actor, $offering, $data);

        return DB::transaction(function () use (
            $actor,
            $offering,
            $event,
            $oldZoneId,
            $oldDate,
            $changes,
        ): ZoneOffering {
            $newDate = $this->date($changes['collection_date']);

            // Moving a row in or out of a locked day is still an edit of that day's takings.
            $this->assertUnlocked($actor, $oldZoneId, $oldDate, 'collectionDate');

            if ($oldZoneId !== $changes['subdivision_id'] || !$oldDate->equalTo($newDate)) {
                $this->assertUnlocked($actor, $changes['subdivision_id'], $newDate, 'collectionDate');
            }

            $before = self::summary($offering);

            $offering->forceFill($changes);
            $offering->event_id = $event->id;

            $offering->save();

            $this->audit($actor, $offering, 'offering.updated', [
                'before' => $before,
                'after' => self::summary($offering),
            ]);

            return $offering;
        });
    }

    /**
     * @param array{
     *     subdivision_id?: int|null,
     *     collection_date?: string,
     *     program_day_label?: string|null,
     *     category?: OfferingCategory|string,
     *     amount?: float|int|string,
     *     currency?: string|null,
     *     notes?: string|null
     * } $data
     *
     * @return array{
     *     subdivision_id: int|null,
     *     updated_by: int,
     *     collection_date: string,
     *     program_day_label: string|null,
     *     category: OfferingCategory,
     *     amount: string,
     *     currency: string,
     *     notes: string|null
     * }
     */
    private function changes(User $actor, ZoneOffering $offering, array $data): array
    {
        $oldDate = self::storedDate($offering);

        return [
            'subdivision_id' => $this->resolveZone(
                $actor,
                array_key_exists('subdivision_id', $data) ? $data['subdivision_id'] : $offering->subdivision_id,
            ),
            'updated_by' => $actor->id,
            'collection_date' => array_key_exists('collection_date', $data)
                ? (string) $this->date($data['collection_date'])->format('Y-m-d')
                : (string) $oldDate->format('Y-m-d'),
            'program_day_label' => array_key_exists('program_day_label', $data)
                ? self::label($data['program_day_label'])
                : $offering->program_day_label,
            'category' => array_key_exists('category', $data)
                ? $this->category($data['category'])
                : $offering->category,
            'amount' => array_key_exists('amount', $data) ? $this->amount($data['amount']) : $offering->amount,
            'currency' => array_key_exists('currency', $data)
                ? $this->currency($data['currency'])
                : $offering->currency,
            'notes' => array_key_exists('notes', $data) ? self::notes($data['notes']) : $offering->notes,
        ];
    }

    public function delete(User $actor, ZoneOffering $offering): void
    {
        $this->authorizeOffering($actor, $offering);

        DB::transaction(function () use ($actor, $offering): void {
            $this->assertUnlocked($actor, $offering->subdivision_id, self::storedDate($offering), 'offering');

            $before = self::summary($offering);
            $offering->delete();

            $this->audit($actor, $offering, 'offering.deleted', ['before' => $before]);
        });
    }

    private function authorizeActor(User $actor): void
    {
        if ($actor->organization_id === null || !$actor->isAdmin()) {
            abort(403, 'Only organisation admins can record offerings.');
        }
    }

    private function authorizeOffering(User $actor, ZoneOffering $offering): void
    {
        $this->authorizeActor($actor);

        if ($offering->organization_id !== $actor->organization_id) {
            abort(403);
        }

        // A zone admin may only touch their own zone's money; organisation-wide admins may touch any zone.
        if ($actor->subdivision_id !== null && $offering->subdivision_id !== $actor->subdivision_id) {
            abort(403, 'You can only change offerings for your own zone.');
        }
    }

    private function activeEvent(User $actor, int $eventId): Event
    {
        $event = Event::query()->where('organization_id', $actor->organization_id)->whereKey($eventId)->first();

        if ($event === null) {
            throw ValidationException::withMessages([
                'eventId' => 'Choose an event that belongs to your organisation.',
            ]);
        }

        if ($event->isArchived() || $event->isCancelled()) {
            throw ValidationException::withMessages([
                'eventId' => 'Offerings cannot be recorded for an archived or cancelled event.',
            ]);
        }

        return $event;
    }

    /**
     * Zone staff are always pinned to their own zone. Organisation admins may pick any zone of their organisation,
     * or leave it blank for organisation-wide money.
     */
    private function resolveZone(User $actor, mixed $requested): ?int
    {
        if ($actor->subdivision_id !== null) {
            return $actor->subdivision_id;
        }

        if ($requested === null || $requested === '') {
            return null;
        }

        $zoneId = (int) $requested;

        $exists = Subdivision::query()->where('organization_id', $actor->organization_id)->whereKey($zoneId)->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'subdivisionId' => 'That zone does not belong to this organisation.',
            ]);
        }

        return $zoneId;
    }

    private function date(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === null) {
            throw ValidationException::withMessages([
                'collectionDate' => 'Choose a valid collection date.',
            ]);
        }

        return $date;
    }

    private function category(OfferingCategory|string $value): OfferingCategory
    {
        if ($value instanceof OfferingCategory) {
            return $value;
        }

        return (
            OfferingCategory::tryFrom($value) ?? throw ValidationException::withMessages([
                'category' => 'Choose a valid category.',
            ])
        );
    }

    private function amount(float|int|string $value): string
    {
        $amount = round((float) $value, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The amount must be greater than zero.',
            ]);
        }

        return number_format($amount, 2, '.', '');
    }

    private function currency(?string $value): string
    {
        $currency = strtoupper(trim($value ?? 'GHS'));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'Use a three-letter currency code such as GHS.',
            ]);
        }

        return $currency;
    }

    private static function label(?string $value): ?string
    {
        $label = trim((string) $value);

        return $label === '' ? null : $label;
    }

    private static function notes(?string $value): ?string
    {
        $notes = trim((string) $value);

        return $notes === '' ? null : $notes;
    }

    /**
     * The session closeout for a zone (or the organisation) and day freezes that day's offerings too.
     */
    private function assertUnlocked(User $actor, ?int $zoneId, CarbonImmutable $date, string $field): void
    {
        $locked = SessionLedger::query()
            ->where('organization_id', $actor->organization_id)
            ->whereNotNull('locked_at')
            ->whereDate('opened_at', $date->format('Y-m-d'))
            ->when(
                $zoneId === null,
                static fn(Builder $query) => $query->whereNull('subdivision_id'),
                static fn(Builder $query) => $query->where('subdivision_id', $zoneId),
            )
            ->exists();

        if (!$locked) {
            return;
        }

        throw ValidationException::withMessages([
            $field => 'The session for this zone and date is locked, so its offerings cannot be changed.',
        ]);
    }

    /**
     * Two collectors can legitimately hand in the same amount for the same service, so this is deliberately not a
     * uniqueness rule: it only refuses the same collector re-submitting the same entry within a couple of minutes
     * (a retried POST or a second tab), which is the shape an accidental double entry actually takes.
     */
    private const DOUBLE_SUBMIT_WINDOW_SECONDS = 120;

    /**
     * @param ZoneOffering $probe A model carrying the values to check; it does not need to exist yet.
     */
    private function assertNotDoubleSubmitted(User $actor, ZoneOffering $probe): void
    {
        $recent = ZoneOffering::query()
            ->where('organization_id', $probe->organization_id)
            ->where('event_id', $probe->event_id)
            ->where('recorded_by', $actor->id)
            ->whereDate('collection_date', $probe->collection_date->format('Y-m-d'))
            ->where('category', $probe->category->value)
            ->where('currency', $probe->currency)
            ->where('amount', $probe->amount)
            ->when(
                $probe->subdivision_id === null,
                static fn(Builder $query) => $query->whereNull('subdivision_id'),
                static fn(Builder $query) => $query->where('subdivision_id', $probe->subdivision_id),
            )
            ->when(
                $probe->program_day_label === null,
                static fn(Builder $query) => $query->whereNull('program_day_label'),
                static fn(Builder $query) => $query->where('program_day_label', $probe->program_day_label),
            )
            ->where('created_at', '>=', now()->subSeconds(self::DOUBLE_SUBMIT_WINDOW_SECONDS))
            ->exists();

        if ($recent) {
            throw ValidationException::withMessages([
                'amount' => 'This entry was just recorded by you. Check the register before adding it again.',
            ]);
        }
    }

    /**
     * @param array<string, mixed> $details
     */
    private function audit(User $actor, ZoneOffering $offering, string $action, array $details): void
    {
        AuditLog::query()->create([
            'organization_id' => $offering->organization_id,
            'user_id' => $actor->id,
            'action' => $action,
            'subject_type' => 'zone_offering',
            'subject_id' => $offering->id,
            'details' => $details,
        ]);
    }

    /**
     * @return array{
     *     event_id: int,
     *     subdivision_id: int|null,
     *     collection_date: string,
     *     program_day_label: string|null,
     *     category: string,
     *     amount: string,
     *     currency: string,
     *     notes: string|null
     * }
     */
    private static function summary(ZoneOffering $offering): array
    {
        return [
            'event_id' => $offering->event_id,
            'subdivision_id' => $offering->subdivision_id,
            'collection_date' => (string) self::storedDate($offering)->format('Y-m-d'),
            'program_day_label' => $offering->program_day_label,
            'category' => $offering->category->value,
            'amount' => $offering->amount,
            'currency' => $offering->currency,
            'notes' => $offering->notes,
        ];
    }

    /**
     * The cast makes the date attribute mixed to static analysis, so normalise it to a known immutable date.
     */
    private static function storedDate(ZoneOffering $offering): CarbonImmutable
    {
        $value = $offering->getAttribute('collection_date');
        $date = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value;

        return CarbonImmutable::parse($date)->startOfDay();
    }
}
