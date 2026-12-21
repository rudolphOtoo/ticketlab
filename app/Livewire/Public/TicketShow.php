<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Services\Mail\TicketEmailer;
use App\Services\Payment\OrderFulfillmentService;
use App\Services\Payment\OrderPricingService;
use App\Services\Payment\PaystackCheckout;
use App\Services\Payment\PaystackCheckoutException;
use App\Services\Payment\PaystackGateway;
use App\Services\Payment\PendingOrderService;
use App\Services\Payment\QrCodeService;
use App\Services\Reservation\TicketReservationService;
use App\Services\Reservation\TicketSoldOutException;
use App\Services\Zones\ZoneAssignment;
use App\Support\WhatsAppGroupLink;
use App\Support\ZoneVenue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts.public')]
#[Title('Your Ticket Pass')]
class TicketShow extends Component
{
    #[Locked]
    public int $orderId;

    public ?string $zoneMessage = null;

    public ?string $resendMessage = null;

    public ?string $paymentMessage = null;

    /** "Resend my ticket": at most this many per order per hour, and never twice within RESEND_GAP_SECONDS. */
    public const int RESEND_PER_HOUR = 3;

    public const int RESEND_GAP_SECONDS = 120;

    private const string PAYMENT_PROCESSING_MESSAGE = 'Your payment is still in progress. Do not pay again yet. Wait for Paystack to confirm it.';

    public function mount(Order $order): void
    {
        $this->orderId = $order->id;
    }

    /**
     * Passes sold before a zone was required: the buyer picks their zone once, for every pass on the order.
     * The service refuses a second pick, so the choice is locked even against a replayed request.
     */
    public function chooseZone(int $zoneId, ZoneAssignment $assignment): void
    {
        $order = Order::query()->findOrFail($this->orderId);

        $this->zoneMessage = $assignment->chooseByBuyer($order, $zoneId)
            ? 'Saved. Your passes now work at this gate.'
            : 'Your passes already have a zone. Contact the organisers to change it.';
    }

    /**
     * Emails the passes again to the address on the order (never another one). The page itself stays the ticket; the
     * email is the backup copy, so this is limited per order.
     */
    public function resendTicket(TicketEmailer $emailer): void
    {
        $order = Order::query()->withCount('attendees')->findOrFail($this->orderId);

        if (
            $order->payment_status !== OrderStatus::Paid
            || $order->attendees_count === 0
            || !filter_var($order->customer_email, FILTER_VALIDATE_EMAIL)
        ) {
            $this->resendMessage = 'There is no ticket email to send for this order.';

            return;
        }

        $hourly = "ticket-resend:{$order->id}";
        $gap = "ticket-resend-gap:{$order->id}";

        if (RateLimiter::tooManyAttempts($gap, 1) || RateLimiter::tooManyAttempts($hourly, self::RESEND_PER_HOUR)) {
            $wait = max(RateLimiter::availableIn($gap), RateLimiter::availableIn($hourly));
            $this->resendMessage =
                'We just sent it. You can ask again in '
                . self::waitText($wait)
                . '; your ticket is on this page meanwhile.';

            return;
        }

        RateLimiter::hit($gap, self::RESEND_GAP_SECONDS);
        RateLimiter::hit($hourly, 3600);

        $emailer->sendSoon($order);
        $this->resendMessage = 'Sending your ticket again. Check your inbox (and spam folder) in a few minutes.';
    }

    public function payNow(
        TicketReservationService $reservations,
        PendingOrderService $pendingOrders,
        OrderPricingService $pricing,
    ): void {
        $order = Order::query()->with('organization.subdivisions')->findOrFail($this->orderId);

        if ($order->payment_status === OrderStatus::Paid) {
            $this->paymentMessage = 'This registration is already paid.';

            return;
        }

        if (
            $order->payment_status !== OrderStatus::AwaitingPayment
            && $order->payment_status !== OrderStatus::Pending
        ) {
            $this->paymentMessage = 'This registration cannot be paid right now.';

            return;
        }

        $event = $this->orderEvent($order);
        $ticketType = $this->orderTicketType($order, $event);
        $quantity = $this->orderQuantity($order);
        $subdivision = $order->subdivision_id !== null
            ? $order->organization->subdivisions->firstWhere('id', $order->subdivision_id)
            : null;

        if (
            $ticketType === null
            || $event === null
            || $event->salesClosedReason() !== null
            || !$ticketType->isOnSale()
        ) {
            $this->paymentMessage = 'This event is not accepting payments for this registration right now.';

            return;
        }

        $quote = $pricing->revalidatePayLaterOrder($order, $ticketType, $order->organization, $quantity);

        if ($quote['changed']) {
            $this->paymentMessage = sprintf(
                'The total changed from GHS %s to GHS %s. Review the new total, then click Pay now again.',
                number_format($quote['old_gross_amount'], 2),
                number_format($quote['gross_amount'], 2),
            );

            return;
        }

        $reservation = $this->liveHoldFor($order, $ticketType, $quantity);

        if ($order->payment_status === OrderStatus::Pending) {
            if ($reservation === null) {
                $verification = $this->verifyStaleAttempt($order);

                if ($verification['outcome'] === 'processing') {
                    $this->paymentMessage = $verification['message'];

                    return;
                }

                if ($verification['outcome'] === 'success') {
                    $this->completeVerifiedPayment($order, $verification['data']);

                    return;
                }

                try {
                    $order = $pendingOrders->clearStalePendingAttempt($order);
                } catch (InvalidArgumentException $exception) {
                    $this->paymentMessage = $exception->getMessage();

                    return;
                }
            }
        }

        try {
            $reservation ??= $reservations->holdForOrder(
                $order,
                $ticketType,
                $quantity,
                $this->checkoutSessionId(),
                $subdivision?->id,
            );
            $pending = $pendingOrders->beginPendingPayment($order, $reservation, [
                'organization_id' => $order->organization_id,
                'subdivision_id' => $subdivision?->id,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'gross_amount' => $order->gross_amount,
                'net_amount' => $order->net_amount,
                'fee_amount' => $order->fee_amount,
                'discount_amount' => $order->discount_amount,
                'original_gross_amount' => $order->original_gross_amount,
                'offer_id' => $order->offer_id,
                'currency' => $order->currency,
                'metadata' => [
                    ...($order->metadata ?? []),
                    'reservation_id' => $reservation->getKey(),
                    'ticket_type_id' => $ticketType->id,
                    'ticket_type_name' => $ticketType->name,
                    'quantity' => $reservation->quantity,
                    'subdivision_id' => $subdivision?->id,
                    'subdivision_name' => $subdivision?->name,
                    'registration_mode' => $order->metadata['registration_mode'] ?? 'pay_later',
                    'payment_started_at' => now()->toIso8601String(),
                ],
            ]);

            $session = app(PaystackCheckout::class)->begin($pending, $subdivision, [
                'ticket_type' => $ticketType->name,
                'quantity' => $reservation->quantity,
                'organization_id' => $pending->organization_id,
                'subdivision' => $subdivision?->name,
            ]);
        } catch (TicketSoldOutException|PaystackCheckoutException|InvalidArgumentException $exception) {
            $this->paymentMessage = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            Log::error('Pay-later checkout could not start.', [
                'order_id' => $order->id,
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
            ]);
            $this->paymentMessage = 'We could not start this payment. Please try again shortly.';

            return;
        }

        $this->paymentMessage = null;
        $this->dispatch('open-paystack', accessCode: $session['access_code'], reference: $session['reference']);
    }

    private function liveHoldFor(Order $order, TicketType $ticketType, int $quantity): ?Reservation
    {
        if ($order->reservation_id === null) {
            return null;
        }

        $hold = Reservation::query()->find($order->reservation_id);

        if (
            $hold === null
            || $hold->status !== ReservationStatus::Active
            || !$hold->expires_at->isFuture()
            || (int) $hold->organization_id !== (int) $order->organization_id
            || (int) $hold->ticket_type_id !== (int) $ticketType->id
            || (int) ($hold->subdivision_id ?? 0) !== (int) ($order->subdivision_id ?? 0)
            || (int) $hold->quantity !== $quantity
        ) {
            return null;
        }

        return $hold;
    }

    /**
     * @return array{outcome: 'success'|'retry'|'processing', message: string|null, data: array<string, mixed>}
     */
    private function verifyStaleAttempt(Order $order): array
    {
        $reference = $order->gatewayReference();

        try {
            $data = app(PaystackGateway::class)->verify($reference, $order->organization);
        } catch (RequestException $exception) {
            if ($exception->response->status() === 404) {
                return ['outcome' => 'retry', 'message' => null, 'data' => []];
            }

            Log::warning('Could not check the previous pay-later payment attempt before retrying.', [
                'order_reference' => $order->reference,
                'error' => $exception->getMessage(),
            ]);

            return ['outcome' => 'processing', 'message' => self::PAYMENT_PROCESSING_MESSAGE, 'data' => []];
        } catch (Throwable $exception) {
            Log::warning('Could not check the previous pay-later payment attempt before retrying.', [
                'order_reference' => $order->reference,
                'error' => $exception->getMessage(),
            ]);

            return ['outcome' => 'processing', 'message' => self::PAYMENT_PROCESSING_MESSAGE, 'data' => []];
        }

        $status = is_string($data['status'] ?? null) ? $data['status'] : 'unknown';

        if ($status === 'success') {
            return ['outcome' => 'success', 'message' => null, 'data' => $data];
        }

        if (in_array($status, ['failed', 'abandoned', 'reversed', 'timeout'], true)) {
            return ['outcome' => 'retry', 'message' => null, 'data' => []];
        }

        return ['outcome' => 'processing', 'message' => self::PAYMENT_PROCESSING_MESSAGE, 'data' => []];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function completeVerifiedPayment(Order $order, array $data): void
    {
        try {
            app(OrderFulfillmentService::class)->fulfill($order, $data);
        } catch (Throwable $exception) {
            Log::warning('Verified pay-later payment could not be fulfilled immediately.', [
                'order_reference' => $order->reference,
                'error' => $exception->getMessage(),
            ]);
            $this->paymentMessage = 'We received your payment. We must check it before we issue your pass. Contact the organisers for help.';

            return;
        }

        $this->redirect(route('public.tickets.show', ['order' => $order->reference]), navigate: true);
    }

    #[On('payment-completed')]
    public function paymentCompleted(string $reference): void
    {
        $order = Order::findByGatewayReference($reference);

        if ($order === null) {
            $this->paymentMessage = 'We could not locate that payment.';

            return;
        }

        try {
            $paystack = app(PaystackGateway::class);
            $verification = $paystack->verify($reference, $order->organization);
            if ($paystack->isSuccessful($verification)) {
                app(OrderFulfillmentService::class)->fulfill($order, $verification);
            }
        } catch (Throwable $exception) {
            Log::warning('Pay-later Paystack callback verification deferred to webhook', [
                'order_reference' => $order->reference,
                'error' => $exception->getMessage(),
            ]);
        }

        $this->redirect(route('public.tickets.show', ['order' => $order->reference]), navigate: true);
    }

    #[On('payment-cancelled')]
    public function paymentCancelled(): void
    {
        $order = Order::query()->findOrFail($this->orderId);

        $this->paymentMessage = match ($order->payment_status) {
            OrderStatus::Paid => 'Your payment is already confirmed. No further payment is needed.',
            OrderStatus::RequiresReview
                => 'We must check your payment before we issue your pass. Contact the organisers for help.',
            OrderStatus::AwaitingPayment,
            OrderStatus::Pending,
                => 'Payment cancelled. Your registration is still saved. You can pay when ready.',
            default => 'Payment cancelled. This registration is closed and cannot be paid on this page.',
        };
    }

    public function render(): View
    {
        $order = Order::query()
            ->with([
                'organization.subdivisions',
                'attendees.ticketType.event.zones',
                'attendees.subdivision',
                'subdivision',
            ])
            ->findOrFail($this->orderId);

        $organization = $order->organization;
        $attendees = $order->attendees;

        $qrCode = app(QrCodeService::class);

        $qrCodes = $attendees->mapWithKeys(static fn(Attendee $attendee): array => [
            (int) $attendee->id => $qrCode->svg($attendee->qr_code_hash, 240, 1),
        ]);

        $event = $this->orderEvent($order);
        $orderTicketType = $this->orderTicketType($order, $event);

        $whatsappLinks = [];
        if (
            in_array($order->payment_status, [OrderStatus::Paid, OrderStatus::AwaitingPayment], true)
            && $event !== null
        ) {
            $zonesBySubdivision = $event->zones->keyBy('subdivision_id');
            $seen = [];
            $zoneNames = [];
            /** @var Collection<int, Subdivision> $subdivisions */
            $subdivisions = $organization->subdivisions;
            foreach ($subdivisions as $subdivision) {
                $zoneNames[$subdivision->id] = $subdivision->name;
            }
            $orderZoneId = $this->orderZoneId($order);

            foreach ($attendees as $attendee) {
                $zoneId = $attendee->subdivision_id ?? $orderZoneId;
                if ($zoneId === null || isset($seen[$zoneId])) {
                    continue;
                }
                $seen[$zoneId] = true;
                $eventZone = $zonesBySubdivision->get($zoneId);
                $url = WhatsAppGroupLink::sanitize($eventZone?->whatsapp_group_link);
                if ($eventZone !== null && $url !== null) {
                    $whatsappLinks[] = [
                        'name' => $zoneNames[$zoneId] ?? 'your zone',
                        'url' => $url,
                    ];
                }
            }
            if ($seen === [] && $orderZoneId !== null) {
                $eventZone = $zonesBySubdivision->get($orderZoneId);
                $url = WhatsAppGroupLink::sanitize($eventZone?->whatsapp_group_link);
                if ($eventZone !== null && $url !== null) {
                    $whatsappLinks[] = [
                        'name' => $zoneNames[$orderZoneId] ?? 'your zone',
                        'url' => $url,
                    ];
                }
            }
        }

        return view('livewire.public.ticket-show', [
            'order' => $order,
            'organization' => $organization,
            'attendees' => $attendees,
            'qrCodes' => $qrCodes,
            'isPaid' => $order->payment_status === OrderStatus::Paid,
            'isAwaitingPayment' => $order->payment_status === OrderStatus::AwaitingPayment,
            'venue' => $event === null ? null : ZoneVenue::for($event, $order->subdivision),
            'zoneChoices' => $this->zoneChoices($order, $event),
            'whatsappLinks' => $whatsappLinks,
            'ticketUrl' => route('public.tickets.show', ['order' => $order->reference]),
            'emailStatus' => self::emailStatus($order),
            'event' => $event,
            'ticketTypeName' => $orderTicketType !== null
                ? $orderTicketType->name
                : (
                    is_string($order->metadata['ticket_type_name'] ?? null)
                        ? $order->metadata['ticket_type_name']
                        : null
                ),
            'isPending' => $order->payment_status === OrderStatus::Pending,
            'canPayNow' =>
                in_array($order->payment_status, [OrderStatus::AwaitingPayment, OrderStatus::Pending], true)
                    && (float) $order->gross_amount > 0
                    && $event !== null
                    && $orderTicketType !== null
                    && $event->salesClosedReason() === null
                    && $orderTicketType->isOnSale(),
        ]);
    }

    /**
     * The organisation's zones with their venues, offered only while every pass on a paid order still has no zone.
     *
     * @return list<array{id: int, name: string, venue: ZoneVenue}>
     */
    private function zoneChoices(Order $order, ?Event $event): array
    {
        $needsZone =
            $event !== null
            && $order->payment_status === OrderStatus::Paid
            && $order->attendees->isNotEmpty()
            && $order->attendees->every(static fn(Attendee $pass): bool => $pass->subdivision_id === null);

        if (!$needsZone) {
            return [];
        }

        return array_values(
            Subdivision::query()
                ->where('organization_id', $order->organization_id)
                ->orderBy('name')
                ->get()
                ->map(static fn(Subdivision $zone): array => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'venue' => ZoneVenue::for($event, $zone),
                ])
                ->all(),
        );
    }

    /**
     * Where the backup email stands, in the buyer's words.
     *
     * @return array{state: 'sent'|'sending'|'tomorrow'|'failed'|'none', at: \Carbon\CarbonImmutable|null}
     */
    private static function emailStatus(Order $order): array
    {
        $state = match (true) {
            $order->ticket_email_due_at !== null
                && str_contains((string) $order->ticket_email_error, 'Daily email limit')
                => 'tomorrow',
            $order->ticket_email_due_at !== null => 'sending',
            $order->ticket_emailed_at !== null => 'sent',
            $order->ticket_email_attempts > 0 => 'failed',
            default => 'none',
        };

        return ['state' => $state, 'at' => $order->ticket_emailed_at];
    }

    private static function waitText(int $seconds): string
    {
        return $seconds < 90 ? max(1, $seconds) . ' seconds' : (int) ceil($seconds / 60) . ' minutes';
    }

    private function orderZoneId(Order $order): ?int
    {
        if ($order->subdivision_id !== null) {
            return $order->subdivision_id;
        }

        $metadataZoneId = $order->metadata['subdivision_id'] ?? null;

        return is_numeric($metadataZoneId) ? (int) $metadataZoneId : null;
    }

    private function orderEvent(Order $order): ?Event
    {
        $event = $order->attendees->first()?->ticketType?->event;
        if ($event !== null) {
            return $event;
        }

        $ticketTypeId = $order->metadata['ticket_type_id'] ?? null;
        if (!is_numeric($ticketTypeId)) {
            return null;
        }

        $ticketType = TicketType::query()
            ->with(['event.zones'])
            ->find((int) $ticketTypeId);
        $event = $ticketType?->event;
        if ($event === null || (int) $event->organization_id !== (int) $order->organization_id) {
            return null;
        }

        return $event;
    }

    private function orderTicketType(Order $order, ?Event $event): ?TicketType
    {
        $ticketType = $order->attendees->first()?->ticketType;
        if ($ticketType !== null) {
            return $ticketType;
        }

        $ticketTypeId = $order->metadata['ticket_type_id'] ?? null;
        if (!is_numeric($ticketTypeId)) {
            return null;
        }

        $query = TicketType::query()->whereKey((int) $ticketTypeId);
        if ($event !== null) {
            $query->where('event_id', $event->id);
        }

        return $query->first();
    }

    private function orderQuantity(Order $order): int
    {
        $quantity = $order->metadata['quantity'] ?? $order->attendees->count();

        return max(1, is_numeric($quantity) ? (int) $quantity : 1);
    }

    private function checkoutSessionId(): string
    {
        $sessionId = session()->getId();

        return $sessionId !== '' ? $sessionId : (string) \Illuminate\Support\Str::uuid();
    }
}
