<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;

/**
 * Carries stored registration answers from one question key to another.
 *
 * Answers live under the question's field_key in three places on an order (custom_fields, form_responses and one map
 * per pass in attendee_custom_fields) and in each pass's own custom_fields. Without this, renaming the key in the
 * studio leaves every earlier answer under a key nothing reads any more.
 *
 * Where the new key already holds an answer, that answer is left alone and so is the old entry: a rename must never
 * overwrite or discard an answer a buyer actually gave.
 */
final class QuestionKeyRenamer
{
    /**
     * @return int the number of orders and passes whose stored answers moved
     */
    public function rename(Event $event, string $from, string $to): int
    {
        if ($from === '' || $to === '' || $from === $to) {
            return 0;
        }

        $moved = 0;

        Order::query()
            ->where('organization_id', $event->organization_id)
            ->where(static function ($query) use ($event): void {
                $query->whereHas('reservation.ticketType', static fn($type) => $type->where(
                    'event_id',
                    $event->id,
                ))->orWhereHas('attendees.ticketType', static fn($type) => $type->where('event_id', $event->id));
            })
            ->chunkById(200, function ($orders) use ($from, $to, &$moved): void {
                foreach ($orders as $order) {
                    if ($this->renameInOrder($order, $from, $to)) {
                        $moved++;
                    }
                }
            });

        Attendee::query()
            ->whereHas('ticketType', static fn($type) => $type->where('event_id', $event->id))
            ->chunkById(200, function ($attendees) use ($from, $to, &$moved): void {
                foreach ($attendees as $attendee) {
                    $custom = is_array($attendee->custom_fields) ? $attendee->custom_fields : [];
                    $renamed = $this->rekey($custom, $from, $to);

                    if ($renamed === $custom) {
                        continue;
                    }

                    $attendee->update(['custom_fields' => $renamed]);
                    $moved++;
                }
            });

        return $moved;
    }

    private function renameInOrder(Order $order, string $from, string $to): bool
    {
        $metadata = is_array($order->metadata) ? $order->metadata : [];
        $renamed = $metadata;

        foreach (['custom_fields', 'form_responses'] as $section) {
            if (is_array($metadata[$section] ?? null)) {
                $renamed[$section] = $this->rekey($metadata[$section], $from, $to);
            }
        }

        if (is_array($metadata['attendee_custom_fields'] ?? null)) {
            $perAttendee = [];

            foreach ($metadata['attendee_custom_fields'] as $index => $answers) {
                $perAttendee[$index] = is_array($answers) ? $this->rekey($answers, $from, $to) : $answers;
            }

            $renamed['attendee_custom_fields'] = $perAttendee;
        }

        if ($renamed === $metadata) {
            return false;
        }

        $order->update(['metadata' => $renamed]);

        return true;
    }

    /**
     * @param array<array-key, mixed> $answers
     * @return array<array-key, mixed>
     */
    private function rekey(array $answers, string $from, string $to): array
    {
        if (!array_key_exists($from, $answers)) {
            return $answers;
        }

        // The new key already holds an answer, so it stays as it is: overwriting it would replace what was
        // recorded against that key, and discarding the old entry would destroy a real answer.
        if (array_key_exists($to, $answers)) {
            return $answers;
        }

        $answer = $answers[$from];
        unset($answers[$from]);

        // Labelled answers repeat the key inside the payload, so keep that in step with the map key.
        if (is_array($answer) && array_key_exists('key', $answer)) {
            $answer['key'] = $to;
        }

        $answers[$to] = $answer;

        return $answers;
    }
}
