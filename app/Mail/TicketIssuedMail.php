<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use App\Support\WhatsAppGroupLink;
use App\Support\ZoneVenue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TicketIssuedMail extends Mailable
{
    public function __construct(
        public Order $order,
        private readonly string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your passes for {$this->eventTitle()} · {$this->order->reference}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket-issued', with: [
            'order' => $this->order,
            'eventTitle' => $this->eventTitle(),
            'venue' => $this->venue(),
            'whatsappLinks' => $this->whatsappLinks(),
            'ticketUrl' => route('public.tickets.show', ['order' => $this->order->reference]),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn(): string => $this->pdf, "tickets-{$this->order->reference}.pdf")->withMime(
                'application/pdf',
            ),
        ];
    }

    /**
     * The buyer's zone venue and time, so a Cape Coast buyer is never sent to the Kumasi hall.
     */
    private function venue(): ?ZoneVenue
    {
        $event = $this->order->attendees->first()?->ticketType->event;

        return $event === null ? null : ZoneVenue::for($event, $this->order->subdivision);
    }

    private function eventTitle(): string
    {
        $firstPass = $this->order->attendees->first();

        return $firstPass === null ? 'your event' : $firstPass->ticketType->event->title;
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function whatsappLinks(): array
    {
        $event = $this->order->attendees->first()?->ticketType->event;

        if ($event === null) {
            return [];
        }

        $zonesBySubdivision = $event->zones->keyBy('subdivision_id');
        $links = [];
        $seen = [];

        foreach ($this->order->attendees as $attendee) {
            $zoneId = $attendee->subdivision_id ?? $this->order->subdivision_id;

            if ($zoneId === null || isset($seen[$zoneId])) {
                continue;
            }

            $seen[$zoneId] = true;
            $eventZone = $zonesBySubdivision->get($zoneId);

            if ($eventZone !== null) {
                $url = WhatsAppGroupLink::sanitize($eventZone->whatsapp_group_link);

                if ($url !== null) {
                    $links[] = [
                        'name' => $attendee->subdivision->name ?? $this->order->subdivision->name ?? 'your zone',
                        'url' => $url,
                    ];
                }
            }
        }

        if ($seen === [] && $this->order->subdivision_id !== null) {
            $eventZone = $zonesBySubdivision->get($this->order->subdivision_id);

            if ($eventZone !== null) {
                $url = WhatsAppGroupLink::sanitize($eventZone->whatsapp_group_link);

                if ($url !== null) {
                    $links[] = [
                        'name' => $this->order->subdivision->name ?? 'your zone',
                        'url' => $url,
                    ];
                }
            }
        }

        return $links;
    }
}
