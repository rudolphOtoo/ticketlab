<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Enums\DonationStatus;
use App\Jobs\SendPayLaterRegistrationSms;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Reservation;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Services\Offers\OfferService;
use App\Services\Payment\DonationCheckout;
use App\Services\Payment\OrderFulfillmentService;
use App\Services\Payment\PaystackCheckout;
use App\Services\Payment\PaystackCheckoutException;
use App\Services\Payment\PaystackGateway;
use App\Services\Payment\PaystackSubaccountResolver;
use App\Services\Payment\PendingOrderService;
use App\Services\PaystackFeeCalculator;
use App\Services\Reservation\TicketReservationService;
use App\Services\Reservation\TicketSoldOutException;
use App\Services\Reservation\ZoneCapacity;
use App\Services\Sms\OrderSmsNotifier;
use App\Support\OrganizationAvailability;
use App\Support\PhoneNumber;
use App\Support\ZoneVenue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

#[Layout('layouts.public')]
class EventShow extends Component
{
    private const int CHECKOUTS_PER_WINDOW = 15;

    private const int MAX_PER_ORDER = 20;

    /** Shown when Pay is refused because the page was out of date; the browser then gets fresh data. */
    public const string CHANGED_MESSAGE = 'Prices or seats changed. Please review.';

    #[Locked]
    public int $organizationId;

    #[Locked]
    public int $eventId;

    /** The event mount() already loaded, reused by the first render; not persisted to later requests. */
    protected ?Event $mountedEvent = null;

    /** Memoized event instance with eager-loaded relations for the current request lifecycle. */
    protected ?Event $resolvedEvent = null;

    public ?int $ticketTypeId = null;

    public int $quantity = 1;

    public ?int $subdivisionId = null;

    /**
     * The total (in pesewas) the buyer saw in the browser when they pressed Pay. Display only: the server prices the
     * order itself and refuses to continue if the two disagree, so nobody is charged an amount they were not shown.
     */
    public ?int $clientTotalPesewas = null;

    public string $customerName = '';

    public string $customerEmail = '';

    public string $customerPhone = '';

    public string $customerPhoneConfirmation = '';

    public string $offerCode = '';

    public ?int $appliedOfferId = null;

    public ?string $orderReference = null;

    public ?string $flashMessage = null;

    /** @var array<string, mixed> */
    public array $customFieldResponses = [];

    /** @var array<string, mixed> */
    public array $formResponses = [];

    public string $faqSearch = '';

    public ?int $activeFaqId = null;

    public ?int $viewingSpeakerId = null;

    public ?int $donationAmountPesewas = null;

    public string $donorName = '';

    public string $donorEmail = '';

    public string $donorPhone = '';

    public string $donorNote = '';

    public bool $donationAnonymous = false;

    public ?string $donationReference = null;

    public ?string $donationFlashMessage = null;

    public function viewSpeaker(int $speakerId): void
    {
        $this->viewingSpeakerId = $speakerId;
    }

    public function closeSpeakerModal(): void
    {
        $this->viewingSpeakerId = null;
    }

    public function mount(string $org_slug, string $event_slug): void
    {
        $organization = Organization::query()->where('slug', $org_slug)->firstOrFail();
        OrganizationAvailability::ensure($organization);

        $event = Event::query()
            ->with([
                'ticketTypes',
                'formSections' => static fn($query) => $query->with('ticketTypes')->orderBy('sort_order'),
                'formFields' => static fn($query) => $query->with(['section.ticketTypes', 'ticketTypes'])->orderBy(
                    'sort_order',
                ),
            ])
            ->where('organization_id', $organization->id)
            ->where('slug', $event_slug)
            ->where(Event::publiclyVisible(...))
            ->firstOrFail();

        $this->organizationId = $organization->id;
        $this->eventId = $event->id;
        $this->mountedEvent = $event;

        // No ticket is pre-selected: the buyer must choose a tier explicitly.
        $this->ticketTypeId = null;
        // No zone is pre-selected: the buyer must choose the zone they attend (and whose account is paid).
        $this->subdivisionId = null;
    }

    public function startCheckout(
        TicketReservationService $reservations,
        ?PendingOrderService $pendingOrders = null,
    ): void {
        $pendingOrders ??= app(PendingOrderService::class);
        $event = $this->eventOnSale();
        $organization = $event->organization;
        // Only the questions the buyer was shown: a switched-off required field must never block checkout.
        $ticketType = $this->checkoutTicketType($event, (int) ($this->ticketTypeId ?? 0));
        $formFields = $event
            ->formFields
            ->where('is_active', true)
            ->filter(static fn(EventFormField $field): bool => $field->appliesToTicketType($ticketType->id))
            ->values();
        $this->pruneNonApplicableAnswers($event->formFields, $formFields);

        $validated = $this->validate(...$this->checkoutRules($formFields, $organization));
        $this->ensurePhoneConfirmationMatches();

        if ($this->checkoutThrottled()) {
            $this->addError('payment', 'Too many checkout attempts. Please wait a few minutes and try again.');

            return;
        }

        $quantity = (int) $validated['quantity'];
        $subdivision = $this->checkoutSubdivision($organization, $validated['subdivisionId'] ?? null);

        if ($this->pageWasOutOfDate($ticketType, $quantity, $organization)) {
            return;
        }

        if ($this->zoneCannotBePaid($ticketType, $subdivision)) {
            return;
        }

        $reservation = $this->holdSeats($reservations, $ticketType, $quantity, $subdivision);

        if ($reservation === null) {
            return;
        }

        $orderAttributes = $this->orderAttributes($validated, $ticketType, $subdivision, $reservation, $formFields);

        try {
            $order = $pendingOrders->persist($reservation, $orderAttributes);

            // A fully discounted (free) order never touches Paystack: issue tickets directly.
            if ($order->gross_pesewas <= 0) {
                $offer = $this->appliedOffer();
                if ($offer !== null) {
                    $this->offerService()->redeem($offer, $order, $order->customer_email);
                }

                app(OrderFulfillmentService::class)->fulfill($order, [
                    'status' => 'success',
                    'amount' => 0,
                    'currency' => 'GHS',
                    'reference' => $order->reference,
                ]);

                $this->redirect(route('public.tickets.show', ['order' => $order->reference]), navigate: true);

                return;
            }

            $session = app(PaystackCheckout::class)->begin($order, $subdivision, [
                'ticket_type' => $ticketType->name,
                'quantity' => $reservation->quantity,
                'organization_id' => $order->organization_id,
                'subdivision' => $subdivision?->name,
            ]);
        } catch (InvalidArgumentException|PaystackCheckoutException $exception) {
            // These two carry messages written for the buyer.
            $this->addError('payment', $exception->getMessage());

            return;
        } catch (\Throwable $exception) {
            // Anything else may carry a host name, a key or a stack detail: log it, tell the buyer nothing.
            Log::error('Checkout could not start.', [
                'organization_id' => $this->organizationId,
                'event_id' => $this->eventId,
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
            ]);
            $this->addError('payment', 'We could not start this payment. Please try again shortly.');

            return;
        }

        $this->orderReference = $order->reference;
        $this->flashMessage = 'Your seats are held for 15 minutes. Complete payment to receive your QR pass.';

        $this->dispatch('open-paystack', accessCode: $session['access_code'], reference: $session['reference']);
    }

    public function registerWithoutPaying(?PendingOrderService $pendingOrders = null): void
    {
        $pendingOrders ??= app(PendingOrderService::class);
        $event = $this->eventOnSale();
        $organization = $event->organization;

        if (!$event->allowsPayLater()) {
            throw ValidationException::withMessages([
                'payment' => 'Pay later is not available for this event. Please complete payment to register.',
            ]);
        }
        $ticketType = $this->checkoutTicketType($event, (int) ($this->ticketTypeId ?? 0));
        $formFields = $event
            ->formFields
            ->where('is_active', true)
            ->filter(static fn(EventFormField $field): bool => $field->appliesToTicketType($ticketType->id))
            ->values();
        $this->pruneNonApplicableAnswers($event->formFields, $formFields);

        $validated = $this->validate(...$this->payLaterRules($formFields, $organization));
        $this->ensurePhoneConfirmationMatches();

        if ($this->checkoutThrottled()) {
            $this->addError('payment', 'Too many attempts. Please wait a few minutes and try again.');

            return;
        }

        $quantity = (int) $validated['quantity'];
        $subdivision = $this->checkoutSubdivision($organization, $validated['subdivisionId'] ?? null);

        if ($this->pageWasOutOfDate($ticketType, $quantity, $organization)) {
            return;
        }

        $orderAttributes = $this->orderAttributesForPayLater(
            $validated,
            $ticketType,
            $subdivision,
            $quantity,
            $formFields,
        );

        if ((float) $orderAttributes['gross_amount'] <= 0.0) {
            $this->addError('payment', 'This registration is free. Use the normal registration button.');

            return;
        }

        try {
            $order = $pendingOrders->persistAwaitingPayment(
                $organization->id,
                $event->id,
                $this->checkoutSessionId(),
                $orderAttributes,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('payment', $exception->getMessage());

            return;
        } catch (\Throwable $exception) {
            Log::error('Pay-later registration could not be saved.', [
                'organization_id' => $this->organizationId,
                'event_id' => $this->eventId,
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
            ]);
            $this->addError('payment', 'We could not save this registration. Please try again shortly.');

            return;
        }

        $this->queuePayLaterSms($order, $event->title);

        $this->redirect(route('public.tickets.show', ['order' => $order->reference]), navigate: true);
    }

    #[On('payment-completed')]
    public function paymentCompleted(string $reference): void
    {
        $order = Order::findByGatewayReference($reference);

        if ($order === null) {
            $this->addError('payment', 'We could not locate that order.');

            return;
        }

        try {
            $paystack = app(PaystackGateway::class);
            $verification = $paystack->verify($reference, Organization::query()->find($order->organization_id));

            if ($paystack->isSuccessful($verification)) {
                app(OrderFulfillmentService::class)->fulfill($order, $verification);
            }
        } catch (Throwable $exception) {
            Log::warning('Paystack browser callback verification deferred to webhook', [
                'order_reference' => $order->reference,
                'error' => $exception->getMessage(),
            ]);
        }

        $this->redirect(route('public.tickets.show', ['order' => $order->reference]), navigate: true);
    }

    #[On('payment-cancelled')]
    public function paymentCancelled(): void
    {
        $this->flashMessage = 'Payment cancelled. Your seats remain reserved for 15 minutes.';
    }

    public function initializeDonation(DonationCheckout $donations): void
    {
        $event = $this->event();
        $event->loadMissing('organization');

        if (
            !$event->donations_enabled
            || $event->isCancelled()
            || $event->isArchived()
            || !$event->organization->isActive()
        ) {
            throw ValidationException::withMessages([
                'donationAmountPesewas' => 'Donations are not open for this event.',
            ]);
        }

        $validated = $this->validate([
            'donationAmountPesewas' => [
                'required',
                'integer',
                'min:' . $event->minimumDonationPesewas(),
                'max:100000000',
            ],
            'donorName' => ['nullable', 'string', 'max:100'],
            'donorEmail' => ['required', 'email', 'max:150'],
            'donorPhone' => ['required', 'string', 'max:30'],
            'donorNote' => ['nullable', 'string', 'max:300'],
            'donationAnonymous' => ['boolean'],
        ]);

        $phone = PhoneNumber::normalize($validated['donorPhone']);
        if ($phone === null || !PhoneNumber::isValidGhanaMobile($phone)) {
            throw ValidationException::withMessages([
                'donorPhone' => 'Enter a valid Ghanaian mobile number for your appreciation message.',
            ]);
        }

        if ($this->checkoutThrottled()) {
            $this->addError('donationAmountPesewas', 'Too many attempts. Please wait a few minutes and try again.');

            return;
        }

        try {
            $session = $donations->begin($event, [
                'amount_pesewas' => (int) $validated['donationAmountPesewas'],
                'donor_name' => is_string($validated['donorName'] ?? null) ? $validated['donorName'] : null,
                'donor_email' => (string) $validated['donorEmail'],
                'donor_phone' => $phone,
                'note' => is_string($validated['donorNote'] ?? null) ? $validated['donorNote'] : null,
                'is_anonymous' => (bool) ($validated['donationAnonymous'] ?? false),
            ]);
        } catch (PaystackCheckoutException $exception) {
            $this->addError('donationAmountPesewas', $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            Log::error('Donation checkout could not start.', [
                'organization_id' => $this->organizationId,
                'event_id' => $this->eventId,
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
            ]);
            $this->addError('donationAmountPesewas', 'We could not start this donation. Please try again shortly.');

            return;
        }

        $this->donationReference = $session['donation_reference'];
        $this->dispatch(
            'open-donation-paystack',
            accessCode: $session['access_code'],
            reference: $session['reference'],
        );
    }

    #[On('donation-payment-completed')]
    public function donationPaymentCompleted(string $reference): void
    {
        $donation = null;

        try {
            $donation = app(DonationCheckout::class)->settle($reference);
        } catch (Throwable $exception) {
            Log::warning('Paystack donation browser callback verification deferred to webhook', [
                'paystack_reference' => $reference,
                'error' => $exception->getMessage(),
            ]);
        }

        $this->donationFlashMessage = $donation?->status === DonationStatus::Paid
            ? 'Thank you for supporting this event. Your appreciation message is on its way.'
            : 'We could not confirm that donation yet. If your payment went through, we will confirm it shortly.';
    }

    #[On('donation-payment-cancelled')]
    public function donationPaymentCancelled(): void
    {
        $this->donationFlashMessage = 'Donation cancelled. You can try again any time.';
    }

    public function applyOffer(): void
    {
        $event = $this->event();
        $organization = $event->organization;

        $result = $this->offerService()->resolve(
            $this->offerCode,
            $organization,
            $event,
            $this->customerEmail !== '' ? $this->customerEmail : null,
        );

        if ($result['error'] !== null) {
            $this->addError('offerCode', $result['error']);

            return;
        }

        $offer = $result['offer'];
        if ($offer === null) {
            $this->addError('offerCode', 'This code is not valid for this event.');

            return;
        }

        // Enforce applicable ticket type and minimum order value.
        $ticketType = $this->ticketTypeId !== null ? $event->ticketTypes->firstWhere('id', $this->ticketTypeId) : null;

        if ($ticketType !== null) {
            $net = (float) $ticketType->price * max(1, $this->quantity);
            $ticketTypeIds = [$ticketType->id];

            $reason = $this->offerService()->inapplicableReason($offer, $net, $ticketTypeIds);
            if ($reason !== null) {
                $this->addError('offerCode', $reason);

                return;
            }

            $discounted = $this->offerService()->discountedNet($net, $offer, $ticketTypeIds);

            if ($discounted >= ($net - 0.0001)) {
                $this->addError('offerCode', 'This offer does not reduce your order total.');

                return;
            }
        }

        $this->appliedOfferId = $offer->id;
        $this->flashMessage = 'Offer applied.';

        $this->dispatch('checkout-refreshed', config: $this->clientCheckout(
            $event,
            $event->ticketTypes->where('is_active', true)->sortBy('price')->values(),
            $organization->subdivisions->sortBy('name')->values(),
            $organization,
        ));
    }

    public function removeOffer(): void
    {
        $this->appliedOfferId = null;
        $this->offerCode = '';
        $this->flashMessage = 'Offer removed.';

        $event = $this->event();
        $organization = $event->organization;

        $this->dispatch('checkout-refreshed', config: $this->clientCheckout(
            $event,
            $event->ticketTypes->where('is_active', true)->sortBy('price')->values(),
            $organization->subdivisions->sortBy('name')->values(),
            $organization,
        ));
    }

    public function render(): View
    {
        $event = $this->event();
        $organization = $event->organization;

        /** @var Collection<int, TicketType> $ticketTypes */
        // Paused tiers are hidden; tiers outside their sales window stay visible but cannot be selected.
        $ticketTypes = $event->ticketTypes->where('is_active', true)->sortBy('price')->values();

        $subdivisions = $organization->subdivisions->sortBy('name')->values();
        // Each zone meets at its own venue (and possibly date), so buyers see them all before choosing.
        $zoneVenues = $subdivisions->mapWithKeys(static fn(Subdivision $zone): array => [
            $zone->id => ZoneVenue::for($event, $zone),
        ]);

        $checkout = $this->clientCheckout($event, $ticketTypes, $subdivisions, $organization);
        $initialTicket = collect($checkout['tiers'])->firstWhere('id', $this->ticketTypeId);

        $speakers = $event->speakers;
        $schedules = $event->schedules;
        $faqs = $event->faqs;

        if ($this->faqSearch !== '') {
            $search = Str::lower($this->faqSearch);
            $faqs = $faqs->filter(
                static fn($faq): bool => (
                    Str::contains(Str::lower($faq->question), $search)
                    || Str::contains(Str::lower($faq->answer), $search)
                ),
            );
        }

        $scheduleDays = $schedules->groupBy(static fn($schedule): string => $schedule->day_label !== ''
            ? $schedule->day_label
            : 'Day 1');

        $formFields = $event->formFields;
        $activeFormFields = $formFields->where('is_active', true)->values();
        $orderFormFields = $activeFormFields
            ->filter(static fn(EventFormField $field): bool => $field->isPerOrder())
            ->values();
        $attendeeFormFields = $activeFormFields
            ->filter(static fn(EventFormField $field): bool => $field->isPerAttendee())
            ->values();
        $formSections = $event->formSections->where('is_active', true)->sortBy('sort_order')->values();
        $customization = is_array($event->customization) ? $event->customization : [];
        $viewingSpeaker = $this->viewingSpeakerId !== null
            ? $speakers->firstWhere('id', $this->viewingSpeakerId)
            : null;

        return view('livewire.public.event-show', [
            'organization' => $organization,
            'event' => $event,
            'ticketTypes' => $ticketTypes,
            'subdivisions' => $subdivisions,
            // Each zone meets at its own venue (and possibly date), so buyers see them all before choosing.
            'zoneVenues' => $zoneVenues,
            'checkout' => $checkout,
            // First paint before Alpine starts (and for crawlers); Alpine takes over from the same numbers.
            'initialTicket' => $initialTicket,
            'initialTotals' => PaystackFeeCalculator::breakdown(
                $this->discountedNetForInitial($initialTicket, $organization),
                $this->platformFee($organization),
            ),
            'speakers' => $speakers,
            'schedules' => $schedules,
            'scheduleDays' => $scheduleDays,
            'faqs' => $faqs,
            'formFields' => $activeFormFields,
            'formSections' => $formSections,
            'orderFormFields' => $orderFormFields,
            'attendeeFormFields' => $attendeeFormFields,
            'maxPerOrder' => self::MAX_PER_ORDER,
            'customization' => $customization,
            'viewingSpeaker' => $viewingSpeaker,
            'hasOffers' => $this->hasActiveOffers($event, $organization),
            'donationConfig' => [
                'enabled' => $event->donations_enabled,
                'minPesewas' => $event->minimumDonationPesewas(),
                'suggestedPesewas' => $event->suggestedDonationAmountsPesewas(),
                'goalPesewas' => $event->donation_goal_amount,
            ],
        ])->title($event->title);
    }

    /**
     * Everything the browser needs to choose a tier, zone and quantity and show the total without a server round trip:
     * prices in pesewas, seats left per tier per zone, and the fee formula's constants. Display only; startCheckout()
     * re-checks every value.
     *
     * @param Collection<int, TicketType> $ticketTypes
     * @param SupportCollection<int, Subdivision> $zones
     *
     * @return array{
     *     tiers: list<array{id: int, name: string, price: int, onSale: bool, status: ?string, limitedAt: int, seats: array<int, int>}>,
     *     zones: list<array{id: int, name: string, when: string, place: ?string}>,
     *     zoneRequired: bool,
     *     zoneLabel: string,
     *     maxPerOrder: int,
     *     fee: array{basis: int, scale: int, platformFee: int},
     *     initial: array{ticketId: ?int, quantity: int, zoneId: ?int}
     * }
     */
    private function clientCheckout(
        Event $event,
        Collection $ticketTypes,
        SupportCollection $zones,
        Organization $organization,
    ): array {
        $zoneIds = array_values($zones->map(static fn(Subdivision $zone): int => $zone->id)->all());
        $seats = app(ZoneCapacity::class)->sellableGrid($ticketTypes, $zoneIds);

        $activeFormFields = $event->formFields->where('is_active', true)->values();
        $activeSections = $event->formSections->where('is_active', true)->sortBy('sort_order')->values();
        $sectionTicketTypeIds = static fn(\App\Models\EventFormSection $section): array => (
            $section->relationLoaded('ticketTypes')
                ? $section
                    ->ticketTypes
                    ->pluck('id')
                    ->map(static fn($id): int => (int) $id)
                    ->values()
                    ->all()
                : []
        );
        $fieldTicketTypeIds = static fn(EventFormField $field): array => (
            $field->relationLoaded('ticketTypes')
                ? $field
                    ->ticketTypes
                    ->pluck('id')
                    ->map(static fn($id): int => (int) $id)
                    ->values()
                    ->all()
                : []
        );

        return [
            'tiers' => array_values(
                $ticketTypes->map(static fn(TicketType $tier): array => [
                    'id' => $tier->id,
                    'name' => $tier->name,
                    'price' => PaystackFeeCalculator::toPesewas($tier->price),
                    'onSale' => $tier->isOnSale(),
                    // Shown instead of a seat badge while the tier is outside its sales window.
                    'status' => match (true) {
                        $tier->isOnSale() => null,
                        $tier->sales_start_at?->isFuture() === true => 'Coming Soon',
                        default => 'Sales Closed',
                    },
                    'limitedAt' => max(10, (int) ceil($tier->total_capacity * 0.2)),
                    'seats' => $seats[$tier->id] ?? [0 => 0],
                ])->all(),
            ),
            'zones' => array_values(
                $zones->map(static function (Subdivision $zone) use ($event): array {
                    // Reads the event's eager-loaded zone rows; no query per zone.
                    $venue = ZoneVenue::for($event, $zone);

                    return [
                        'id' => $zone->id,
                        'name' => $zone->name,
                        'when' => $venue->when(),
                        'place' => $venue->place(),
                        'areas' => $venue->areasLabel(),
                    ];
                })->all(),
            ),
            'zoneRequired' => $zones->isNotEmpty(),
            'zoneLabel' => strtolower($organization->subdivision_label),
            'maxPerOrder' => self::MAX_PER_ORDER,
            'fee' => [
                'basis' => PaystackFeeCalculator::denominatorBasis(),
                'scale' => PaystackFeeCalculator::SCALE,
                'platformFee' => PaystackFeeCalculator::toPesewas($this->platformFee($organization)),
            ],
            'offer' => $this->offerConfig($organization),
            'questionnaire' => [
                'sections' => array_values(
                    $activeSections->map(static fn(\App\Models\EventFormSection $section): array => [
                        'id' => $section->id,
                        'title' => $section->title,
                        'description' => $section->description,
                        'appliesToAll' => $section->applies_to_all_ticket_types,
                        'ticketTypeIds' => $sectionTicketTypeIds($section),
                    ])->all(),
                ),
                'fields' => array_values(
                    $activeFormFields->map(static fn(EventFormField $field): array => [
                        'id' => $field->id,
                        'key' => $field->field_key,
                        'label' => $field->label,
                        'type' => $field->field_type,
                        'required' => (bool) $field->is_required,
                        'placeholder' => $field->placeholder,
                        'options' => $field->normalizedOptions(),
                        'sectionId' => $field->event_form_section_id,
                        'scope' => $field->scope,
                        'appliesToAll' => $field->applies_to_all_ticket_types,
                        'ticketTypeIds' => $fieldTicketTypeIds($field),
                    ])->all(),
                ),
            ],
            'initial' => [
                'ticketId' => $this->ticketTypeId,
                'quantity' => $this->quantity,
                'zoneId' => $this->subdivisionId,
            ],
        ];
    }

    /**
     * True (and the buyer is sent fresh data) when the tier went off sale or the price changed since the page loaded.
     */
    private function pageWasOutOfDate(TicketType $ticketType, int $quantity, Organization $organization): bool
    {
        if (!$ticketType->isOnSale()) {
            $this->pricesOrSeatsChanged('ticketTypeId', 'This ticket tier is not on sale right now.');

            return true;
        }

        if ($this->shownTotalDiffers($ticketType, $quantity, $organization)) {
            $this->pricesOrSeatsChanged('clientTotalPesewas');

            return true;
        }

        return false;
    }

    /**
     * Refuses when the total the buyer was shown is not what the server would charge (a tampered page, or prices
     * changed since the page loaded). Nothing is held and no transaction is opened.
     */
    private function shownTotalDiffers(TicketType $ticketType, int $quantity, Organization $organization): bool
    {
        $netAmount = round((float) $ticketType->price * $quantity, precision: 2);
        $offer = $this->appliedOffer();
        $discountedNet = $netAmount;

        if ($offer !== null) {
            $discountedNet = $this->offerService()->discountedNet($netAmount, $offer, [$ticketType->id]);
        }

        $expected = PaystackFeeCalculator::grossPesewas($discountedNet, $this->platformFee($organization));

        if ($this->clientTotalPesewas === $expected) {
            return false;
        }

        Log::notice('Checkout refused: the total shown in the browser differs from the server price.', [
            'event_id' => $this->eventId,
            'ticket_type_id' => $ticketType->id,
            'quantity' => $quantity,
            'shown_pesewas' => $this->clientTotalPesewas,
            'expected_pesewas' => $expected,
        ]);

        return true;
    }

    /**
     * Pay was refused because the page was out of date (a price, the seats left or a sales window changed after it
     * loaded). Tells the buyer, and sends the browser the current prices and seats: the page keeps their tier, zone
     * and quantity (trimmed to what is left) and shows the new total, ready to pay again.
     */
    private function pricesOrSeatsChanged(string $field, ?string $reason = null): void
    {
        $this->addError($field, trim(self::CHANGED_MESSAGE . ' ' . ($reason ?? '')));

        $event = $this->event();
        // The tiers loaded at the start of this request may predate the change that caused the refusal.
        $event->load([
            'ticketTypes',
            'formSections' => static fn($query) => $query->with('ticketTypes')->orderBy('sort_order'),
            'formFields' => static fn($query) => $query->with(['section.ticketTypes', 'ticketTypes'])->orderBy(
                'sort_order',
            ),
        ]);
        $organization = $event->organization;

        $this->dispatch('checkout-refreshed', config: $this->clientCheckout(
            $event,
            $event->ticketTypes->where('is_active', true)->sortBy('price')->values(),
            $organization->subdivisions->sortBy('name')->values(),
            $organization,
        ));
    }

    /**
     * Each attempt holds seats and opens a Paystack transaction, so scripted retries are capped per client.
     */
    /**
     * The page may have been open since before the event was archived; nothing is sold after that.
     */
    private function eventOnSale(): Event
    {
        $event = $this->event();
        $closed = $event->salesClosedReason();

        if ($closed !== null) {
            throw ValidationException::withMessages(['payment' => $closed]);
        }

        return $event;
    }

    private function checkoutThrottled(): bool
    {
        $limiterKey = 'checkout:' . (request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($limiterKey, self::CHECKOUTS_PER_WINDOW)) {
            return true;
        }

        RateLimiter::hit($limiterKey, 600);

        return false;
    }

    private function ensurePhoneConfirmationMatches(): void
    {
        $phone = PhoneNumber::normalize($this->customerPhone);
        $confirmation = PhoneNumber::normalize($this->customerPhoneConfirmation);

        // Unparseable numbers can only be compared as typed, so "not-a-phone" matches itself for the SMS-less path.
        $matches =
            $phone !== null && $confirmation !== null
                ? $phone === $confirmation
                : trim($this->customerPhone) === trim($this->customerPhoneConfirmation);

        if (!$matches) {
            throw ValidationException::withMessages([
                'customerPhoneConfirmation' => 'Mobile numbers do not match.',
            ]);
        }
    }

    /**
     * Holds the seats for 15 minutes; null (with the reason shown to the buyer) when the tier or zone is sold out.
     */
    private function holdSeats(
        TicketReservationService $reservations,
        TicketType $ticketType,
        int $quantity,
        ?Subdivision $zone,
    ): ?Reservation {
        try {
            return $reservations->holdOrReuse($ticketType, $quantity, $this->checkoutSessionId(), $zone?->id);
        } catch (TicketSoldOutException $exception) {
            $this->pricesOrSeatsChanged('quantity', $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            $this->addError('subdivisionId', $exception->getMessage());
        }

        return null;
    }

    /**
     * Refuses before any seats are held or an order is created: a zone that cannot be paid must never lock stock,
     * and there is no fallback to the platform's main account.
     */
    private function zoneCannotBePaid(TicketType $ticketType, ?Subdivision $zone): bool
    {
        // A fully discounted (free) order never routes money, so a zone without a payout account is fine.
        $offer = $this->appliedOffer();
        if ($offer !== null && $offer->makes_free) {
            $net = (float) $ticketType->price * max(1, $this->quantity);
            $discounted = $this->offerService()->discountedNet($net, $offer, [$ticketType->id]);
            if ($discounted <= 0.0001) {
                return false;
            }
        }

        if ((float) $ticketType->price <= 0 || app(PaystackSubaccountResolver::class)->forSubdivision($zone) !== null) {
            return false;
        }

        Log::warning('Checkout refused before hold: no verified payout subaccount for the zone.', [
            'organization_id' => $this->organizationId,
            'event_id' => $this->eventId,
            'subdivision_id' => $zone?->id,
        ]);
        $this->addError('payment', PaystackCheckout::unpayableZoneMessage($zone));

        return true;
    }

    /**
     * The tier being bought, which must belong to this event. Whether it is on sale is checked by the caller.
     */
    private function checkoutTicketType(Event $event, int $ticketTypeId): TicketType
    {
        if ($ticketTypeId < 1) {
            throw ValidationException::withMessages([
                'ticketTypeId' => 'Please select a ticket tier to continue.',
            ]);
        }

        return (
            $event->ticketTypes()->whereKey($ticketTypeId)->first() ?? throw ValidationException::withMessages([
                'ticketTypeId' => 'The selected ticket tier is unavailable.',
            ])
        );
    }

    /**
     * The buyer's chosen zone, which must belong to the event's organisation.
     */
    private function checkoutSubdivision(Organization $organization, mixed $subdivisionId): ?Subdivision
    {
        if ($subdivisionId === null) {
            return null;
        }

        return (
            Subdivision::query()
                ->whereKey((int) $subdivisionId)
                ->where('organization_id', $organization->id)
                ->first() ?? throw ValidationException::withMessages([
                'subdivisionId' => 'Please select a valid ' . strtolower($organization->subdivision_label) . '.',
            ])
        );
    }

    /**
     * Drop answers for fields not applicable to the selected ticket/section so hidden stale values are not stored.
     *
     * @param Collection<int, EventFormField> $allFields
     * @param Collection<int, EventFormField> $applicableFields
     */
    private function pruneNonApplicableAnswers(Collection $allFields, Collection $applicableFields): void
    {
        $applicableKeys = $applicableFields->pluck('field_key')->all();
        foreach (['customFieldResponses', 'formResponses'] as $bag) {
            $responses = $this->{$bag};
            if ($responses === []) {
                continue;
            }

            foreach ($allFields as $field) {
                if (in_array($field->field_key, $applicableKeys, true)) {
                    continue;
                }

                if ($field->isPerAttendee()) {
                    foreach (array_keys($responses) as $key) {
                        if (str_starts_with((string) $key, $field->field_key . '__per_attendee.')) {
                            unset($responses[$key]);
                        }
                    }
                    unset($responses[$field->field_key . '__per_attendee']);
                } else {
                    unset($responses[$field->field_key]);
                }
            }

            $this->{$bag} = $responses;
        }
    }

    /**
     * Buyer details plus the organiser's questionnaire, as arguments for validate().
     *
     * @param Collection<int, EventFormField> $formFields
     *
     * @return array{array<string, list<mixed>>, array<string, string>}
     */
    private function checkoutRules(Collection $formFields, Organization $organization): array
    {
        [$baseRules, $messages] = $this->baseCheckoutRules($formFields, $organization);

        return [
            [
                ...$baseRules,
                'clientTotalPesewas' => ['required', 'integer', 'min:0'],
            ],
            $messages,
        ];
    }

    /**
     * @param Collection<int, EventFormField> $formFields
     * @return array{array<string, list<mixed>>, array<string, string>}
     */
    private function payLaterRules(Collection $formFields, Organization $organization): array
    {
        [$baseRules, $messages] = $this->baseCheckoutRules($formFields, $organization);

        return [
            [
                ...$baseRules,
                'clientTotalPesewas' => ['required', 'integer', 'min:0'],
            ],
            $messages,
        ];
    }

    /**
     * @param Collection<int, EventFormField> $formFields
     * @return array{array<string, list<mixed>>, array<string, string>}
     */
    private function baseCheckoutRules(Collection $formFields, Organization $organization): array
    {
        // Support both formResponses and customFieldResponses conventions
        $useFormResponses = count($this->formResponses) > 0 && count($this->customFieldResponses) === 0;

        [$fieldRules, $messages] = $this->customFieldRules(
            $formFields,
            $useFormResponses ? 'formResponses' : 'customFieldResponses',
            $this->quantity,
        );

        return [
            [
                'ticketTypeId' => ['required', 'integer'],
                'quantity' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PER_ORDER],
                // When the organisation has zones, every order belongs to one: it decides the gate and the payout.
                'subdivisionId' => [$organization->subdivisions->isNotEmpty() ? 'required' : 'nullable', 'integer'],
                'customerName' => ['required', 'string', 'max:255'],
                'customerEmail' => ['required', 'string', 'email', 'max:255'],
                'customerPhone' => ['required', 'string', 'max:50'],
                'customerPhoneConfirmation' => ['required', 'string', 'max:50'],
                ...$fieldRules,
            ],
            [
                ...$messages,
                'subdivisionId.required' =>
                    'Choose your ' . strtolower($organization->subdivision_label) . ' to continue.',
                'customerPhoneConfirmation.required' => 'Mobile numbers do not match.',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $validated
     * @param Collection<int, EventFormField> $formFields
     *
     * @return array<string, mixed>
     */
    private function orderAttributes(
        array $validated,
        TicketType $ticketType,
        ?Subdivision $subdivision,
        Reservation $reservation,
        Collection $formFields,
    ): array {
        // The reservation is resized to the requested quantity, so it is the source of truth here.
        $quantity = $reservation->quantity;
        $attributes = $this->buildOrderAttributes($validated, $ticketType, $subdivision, $quantity, $formFields);

        $attributes['reservation_id'] = $reservation->getKey();
        $metadata = is_array($attributes['metadata']) ? $attributes['metadata'] : [];
        $attributes['metadata'] = [
            ...$metadata,
            'reservation_id' => $reservation->getKey(),
            'reservation_expires_at' => $reservation->expires_at->toIso8601String(),
        ];

        return $attributes;
    }

    /**
     * @param array<string, mixed> $validated
     * @param Collection<int, EventFormField> $formFields
     * @return array<string, mixed>
     */
    private function orderAttributesForPayLater(
        array $validated,
        TicketType $ticketType,
        ?Subdivision $subdivision,
        int $quantity,
        Collection $formFields,
    ): array {
        $fingerprint = $this->payLaterFingerprintForCurrentRequest($ticketType, $subdivision, $quantity);
        $attributes = $this->buildOrderAttributes($validated, $ticketType, $subdivision, $quantity, $formFields);
        $metadata = is_array($attributes['metadata']) ? $attributes['metadata'] : [];
        $attributes['pay_later_fingerprint'] = $fingerprint;
        $attributes['metadata'] = [
            ...$metadata,
            'registration_mode' => 'pay_later',
            'pay_later_requested_at' => now()->toIso8601String(),
            'pay_later_fingerprint' => $fingerprint,
        ];

        return $attributes;
    }

    /**
     * @param array<string, mixed> $validated
     * @param Collection<int, EventFormField> $formFields
     * @return array<string, mixed>
     */
    private function buildOrderAttributes(
        array $validated,
        TicketType $ticketType,
        ?Subdivision $subdivision,
        int $quantity,
        Collection $formFields,
    ): array {
        [$customFieldsData, $rawAnswers, $perAttendee] = $this->questionnaireAnswers($formFields, $quantity);

        $organization = $ticketType->event->organization;
        $netAmount = round((float) $ticketType->price * $quantity, precision: 2);
        $offer = $this->appliedOffer();
        $discountedNet = $netAmount;
        $discountAmount = 0.0;

        if ($offer !== null) {
            $discountedNet = $this->offerService()->discountedNet($netAmount, $offer, [$ticketType->id]);
            $discountAmount = max(0.0, $netAmount - $discountedNet);
        }

        $breakdown = PaystackFeeCalculator::breakdown($discountedNet, $this->platformFee($organization));

        return [
            'organization_id' => $organization->id,
            'subdivision_id' => $subdivision?->id,
            'reservation_id' => null,
            'customer_name' => $validated['customerName'],
            'customer_email' => $validated['customerEmail'],
            'customer_phone' => $validated['customerPhone'],
            'net_amount' => $breakdown['net'],
            'fee_amount' => $breakdown['processing_fee'],
            'gross_amount' => $breakdown['gross'],
            'discount_amount' => $discountAmount,
            'original_gross_amount' => PaystackFeeCalculator::gross($netAmount, $this->platformFee($organization)),
            'offer_id' => $offer?->id,
            'currency' => 'GHS',
            'metadata' => [
                'event_id' => $this->eventId,
                'event_title' => $this->event()->title,
                'ticket_type_id' => $ticketType->id,
                'ticket_type_name' => $ticketType->name,
                'quantity' => $quantity,
                'unit_price' => (float) $ticketType->price,
                'subdivision_id' => $subdivision?->id,
                'subdivision_name' => $subdivision?->name,
                'platform_fee' => $breakdown['platform_fee'],
                'discount_amount' => $discountAmount,
                'original_gross' => PaystackFeeCalculator::gross($netAmount, $this->platformFee($organization)),
                'custom_fields' => $customFieldsData,
                'form_responses' => $rawAnswers,
                'attendee_custom_fields' => $perAttendee,
            ],
        ];
    }

    private function payLaterFingerprintForCurrentRequest(
        TicketType $ticketType,
        ?Subdivision $subdivision,
        int $quantity,
    ): string {
        return hash('sha256', implode('|', [
            (string) $this->organizationId,
            (string) $this->eventId,
            $this->checkoutSessionId(),
            mb_strtolower(trim($this->customerEmail)),
            (string) $ticketType->getKey(),
            (string) $quantity,
            (string) ($subdivision?->getKey() ?? ''),
        ]));
    }

    /**
     * Validation rules and messages for the organiser's dynamic questionnaire.
     *
     * @param Collection<int, EventFormField> $formFields
     *
     * @return array{array<string, list<mixed>>, array<string, string>}
     */
    private function customFieldRules(Collection $formFields, string $prefix, int $quantity): array
    {
        $rules = [];
        $messages = [];
        $ticketCount = max(1, min($quantity, self::MAX_PER_ORDER));

        foreach ($formFields as $field) {
            $key = $prefix . '.' . $field->field_key;
            $options = $field->normalizedOptions();
            $hasChoices = $options !== [] && in_array($field->field_type, EventFormField::OPTION_TYPES, true);
            $isMultiSelect = $field->field_type === 'checkbox' && $hasChoices;
            $isBooleanCheckbox = $field->isBooleanCheckbox();

            $presence = match (true) {
                !$field->is_required => 'nullable',
                $isBooleanCheckbox => 'accepted',
                default => 'required',
            };

            $typeRules = match (true) {
                $field->field_type === 'textarea' => ['string', 'max:2000'],
                $field->field_type === 'number' => ['numeric'],
                $field->field_type === 'email' => ['string', 'email:rfc', 'max:255'],
                $field->field_type === 'phone' => ['string', 'max:50', 'regex:/^[0-9+()\-\s]{7,50}$/'],
                $field->field_type === 'date' => ['date'],
                $isMultiSelect => ['array'],
                $hasChoices => ['string', Rule::in($options)],
                in_array($field->field_type, ['select', 'radio'], true) => ['string', 'max:255'],
                $isBooleanCheckbox => ['boolean'],
                default => ['string', 'max:255'],
            };

            if ($field->isPerAttendee()) {
                $groupKey = $key . '__per_attendee';
                $rules[$groupKey] = ['nullable', 'array'];

                for ($index = 0; $index < $ticketCount; $index++) {
                    $ticketKey = $groupKey . '.' . $index;

                    if ($presence !== 'nullable') {
                        $messages["{$ticketKey}.{$presence}"] = $isBooleanCheckbox
                            ? "Please confirm/check {$field->label} for ticket #" . ($index + 1) . '.'
                            : "Please provide an answer for {$field->label} for ticket #" . ($index + 1) . '.';
                    }

                    if ($isMultiSelect) {
                        $rules[$ticketKey] = [$presence, 'array'];
                        $rules[$ticketKey . '.*'] = ['string', Rule::in($options)];
                        $messages["{$ticketKey}.*.in"] =
                            "Please select valid options for {$field->label} on ticket #" . ($index + 1) . '.';

                        continue;
                    }

                    $rules[$ticketKey] = [$presence, ...$typeRules];

                    if ($hasChoices) {
                        $messages["{$ticketKey}.in"] =
                            "Please select a valid option for {$field->label} on ticket #" . ($index + 1) . '.';
                    }
                }

                continue;
            }

            if ($presence !== 'nullable') {
                $messages["{$key}.{$presence}"] = $isBooleanCheckbox
                    ? "Please confirm/check {$field->label}."
                    : "Please provide an answer for {$field->label}.";
            }

            if ($isMultiSelect) {
                $rules[$key] = [$presence, 'array'];
                $rules["{$key}.*"] = ['string', Rule::in($options)];
                $messages["{$key}.*.in"] = "Please select valid options for {$field->label}.";
            } else {
                $rules[$key] = [$presence, ...$typeRules];

                if ($hasChoices) {
                    $messages["{$key}.in"] = "Please select a valid option for {$field->label}.";
                }
            }
        }

        return [$rules, $messages];
    }

    /**
     * Sanitised questionnaire answers, both labelled (for staff exports) and raw (for re-validation).
     *
     * Answers are keyed by the field's `field_key` (the same key the buyer's input is bound to). Each payload also
     * carries the field's id and label, which is how an export tells two questions apart after a key collision.
     * Renaming a question's key in the studio moves the answers already stored under the old key to the new one, but
     * never replaces an answer the new key already holds.
     *
     * @param Collection<int, EventFormField> $formFields
     *
     * @return array{
     *     array<string, array{id: int, key: string, label: string, type: string, value: mixed}>,
     *     array<string, mixed>,
     *     list<array<string, array{id: int, key: string, label: string, type: string, value: mixed}>>
     * }
     */
    private function questionnaireAnswers(Collection $formFields, int $quantity = 1): array
    {
        /** @var array<string, array{id: int, key: string, label: string, type: string, value: mixed}> $customFieldsData */
        $customFieldsData = [];
        /** @var array<string, mixed> $rawAnswers */
        $rawAnswers = [];
        /** @var list<array<string, array{id: int, key: string, label: string, type: string, value: mixed}>> $perAttendee */
        $perAttendee = [];

        for ($index = 0; $index < max(1, $quantity); $index++) {
            $perAttendee[$index] = [];
        }

        $ticketCount = max(1, $quantity);

        foreach ($formFields as $field) {
            $storageKey = (string) $field->field_key;

            if ($field->isPerOrder()) {
                $val = $this->customFieldResponses[$storageKey] ?? $this->formResponses[$storageKey] ?? null;
                $cleanVal = $this->sanitizeAnswerValue($field, $val);

                if ($this->isBlankAnswer($cleanVal)) {
                    continue;
                }

                $payload = $this->answerPayload($field, $cleanVal);
                $customFieldsData[$storageKey] = $payload;
                $rawAnswers[$storageKey] = $cleanVal;

                // Order-scoped answers apply to every pass in the order.
                for ($index = 0; $index < $ticketCount; $index++) {
                    $perAttendee[$index][$storageKey] = $payload;
                }

                continue;
            }

            $perValues =
                $this->customFieldResponses[$storageKey . '__per_attendee']
                ?? $this->formResponses[$storageKey . '__per_attendee']
                ?? [];

            for ($index = 0; $index < $ticketCount; $index++) {
                $val = is_array($perValues) && array_key_exists($index, $perValues) ? $perValues[$index] : null;
                $cleanVal = $this->sanitizeAnswerValue($field, $val);

                if ($this->isBlankAnswer($cleanVal)) {
                    continue;
                }

                $payload = $this->answerPayload($field, $cleanVal);
                $perAttendee[$index][$storageKey] = $payload;

                // Order-level map keeps the first answer so older consumers still see something useful.
                if (!array_key_exists($storageKey, $customFieldsData)) {
                    $customFieldsData[$storageKey] = $payload;
                    $rawAnswers[$storageKey] = $cleanVal;
                }
            }
        }

        return [$customFieldsData, $rawAnswers, $perAttendee];
    }

    /**
     * @return array{id: int, key: string, label: string, type: string, value: mixed}
     */
    private function answerPayload(EventFormField $field, mixed $value): array
    {
        return [
            'id' => (int) $field->id,
            'key' => (string) $field->field_key,
            'label' => (string) $field->label,
            'type' => (string) $field->field_type,
            'value' => $value,
        ];
    }

    private function sanitizeAnswerValue(EventFormField $field, mixed $value): mixed
    {
        $options = $field->normalizedOptions();
        $isMultiSelect = $field->field_type === 'checkbox' && $options !== [];

        if ($isMultiSelect) {
            $values = is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]);
            $allowed = array_fill_keys(array_map(static fn(string $o): string => mb_strtolower($o), $options), true);
            $clean = [];

            foreach ($values as $item) {
                if (!is_scalar($item)) {
                    continue;
                }

                $text = trim(strip_tags((string) $item));

                if ($text === '' || !isset($allowed[mb_strtolower($text)])) {
                    continue;
                }

                $clean[] = $text;
            }

            return array_values(array_unique($clean));
        }

        if ($field->isBooleanCheckbox()) {
            // An untouched optional box is absent from the payload, not a deliberate "no"; only a value the
            // guest actually sent is coerced, so blank questions stay unanswered instead of storing false.
            if ($value === null || $value === '') {
                return null;
            }

            return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === true;
        }

        if (is_array($value)) {
            $value = implode(', ', array_map(static fn(mixed $item): string => is_scalar($item)
                ? (string) $item
                : '', $value));
        }

        if (!is_scalar($value)) {
            return null;
        }

        $text = trim(strip_tags((string) $value));

        if ($text === '') {
            return '';
        }

        // Select/radio answers are stored as typed even when the option list has since changed, so editing a
        // question never drops answers that were already submitted against it.
        return match ($field->field_type) {
            'number' => is_numeric($text) ? $text + 0 : $text,
            'email' => mb_strtolower($text),
            default => $text,
        };
    }

    private function isBlankAnswer(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private function queuePayLaterSms(Order $order, string $eventTitle): void
    {
        try {
            if (!(bool) config('sms.enabled', false)) {
                return;
            }

            $order->loadMissing('organization');

            $notifier = app(OrderSmsNotifier::class);
            if (!$notifier->canSendToOrder($order) || !OrderSmsNotifier::canSendPayLater($order)) {
                return;
            }

            $queued = \Illuminate\Support\Facades\DB::transaction(static function () use ($order, $eventTitle): bool {
                $fresh = Order::query()->whereKey($order->id)->lockForUpdate()->first();
                if ($fresh === null || $fresh->payment_status !== \App\Enums\OrderStatus::AwaitingPayment) {
                    return false;
                }

                $metadata = is_array($fresh->metadata) ? $fresh->metadata : [];
                if (isset($metadata['pay_later_sms_queued_at'])) {
                    return false;
                }

                $fresh->forceFill([
                    'metadata' => [
                        ...$metadata,
                        'event_title' => $metadata['event_title'] ?? $eventTitle,
                        'pay_later_sms_queued_at' => now()->toIso8601String(),
                    ],
                ])->save();

                return true;
            });

            if ($queued) {
                SendPayLaterRegistrationSms::dispatch($order->id)->onQueue('transactional');
            }
        } catch (Throwable $exception) {
            Log::warning('Pay-later confirmation SMS could not be queued.', [
                'order_id' => $order->id,
                'order_reference' => $order->reference,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Reservations are keyed to the browser session; fall back to a one-off id if the session has none yet.
     */
    private function checkoutSessionId(): string
    {
        $sessionId = session()->getId();

        return $sessionId !== '' ? $sessionId : Str::uuid()->toString();
    }

    private function event(): Event
    {
        if ($this->resolvedEvent !== null) {
            return $this->resolvedEvent;
        }

        if ($this->mountedEvent !== null) {
            return $this->resolvedEvent = $this->mountedEvent->loadMissing([
                'organization.subdivisions',
                'ticketTypes',
                'zones',
                'speakers' => static fn($q) => $q->orderBy('sort_order'),
                'schedules' => static fn($q) => $q->orderBy('sort_order'),
                'faqs' => static fn($q) => $q->where('is_published', true)->orderBy('sort_order'),
                'formFields' => static fn($q) => $q
                    ->with(['section.ticketTypes', 'ticketTypes'])
                    ->where('is_active', true)
                    ->orderBy('sort_order'),
            ]);
        }

        return $this->resolvedEvent = Event::query()
            ->where('organization_id', $this->organizationId)
            ->with([
                'organization.subdivisions',
                'ticketTypes',
                'zones',
                'speakers' => static fn($q) => $q->orderBy('sort_order'),
                'schedules' => static fn($q) => $q->orderBy('sort_order'),
                'faqs' => static fn($q) => $q->where('is_published', true)->orderBy('sort_order'),
                'formFields' => static fn($q) => $q
                    ->with(['section.ticketTypes', 'ticketTypes'])
                    ->where('is_active', true)
                    ->orderBy('sort_order'),
            ])
            ->findOrFail($this->eventId);
    }

    /**
     * @return array{code: string, type: string, value: float, applicableTicketTypeIds: list<int>|null, minOrderValuePesewas: int|null}|null
     */
    private function offerConfig(Organization $organization): ?array
    {
        if ($this->appliedOfferId === null) {
            return null;
        }

        $offer = \App\Models\Offer::query()->find($this->appliedOfferId);

        if ($offer === null || $offer->organization_id !== $organization->id) {
            return null;
        }

        $applicableIds = $offer->applicableTicketTypeIdList();

        return [
            'code' => (string) $offer->code,
            'type' => (string) $offer->type,
            'value' => (float) $offer->value,
            'applicableTicketTypeIds' => $applicableIds === [] ? null : $applicableIds,
            'minOrderValuePesewas' => $offer->min_order_value_pesewas !== null
                ? (int) $offer->min_order_value_pesewas
                : null,
        ];
    }

    private function appliedOffer(): ?\App\Models\Offer
    {
        if ($this->appliedOfferId === null) {
            return null;
        }

        return \App\Models\Offer::query()->find($this->appliedOfferId);
    }

    private function hasActiveOffers(Event $event, Organization $organization): bool
    {
        if ($this->appliedOfferId !== null) {
            return true;
        }

        $now = now();

        return \App\Models\Offer::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->where(static function ($query) use ($event): void {
                $query->whereNull('event_id')->orWhere('event_id', $event->id);
            })
            ->where(static function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(static function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->where(static function ($query): void {
                $query->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses');
            })
            ->exists();
    }

    private function offerService(): OfferService
    {
        return app(OfferService::class);
    }

    /**
     * @param array{id?: int|string, price?: int|float|string}|null $initialTicket
     */
    private function discountedNetForInitial(?array $initialTicket, Organization $organization): float
    {
        $net = ((int) ($initialTicket['price'] ?? 0) * $this->quantity) / 100;
        $offer = $this->appliedOffer();

        if ($offer === null) {
            return $net;
        }

        $ticketTypeId = $initialTicket['id'] ?? null;

        return $this->offerService()->discountedNet($net, $offer, $ticketTypeId !== null ? [(int) $ticketTypeId] : []);
    }

    private function platformFee(Organization $organization): float
    {
        // An organisation on its own Paystack account pays no platform service fee.
        if ($organization->usesOwnPaystack()) {
            return 0.0;
        }

        return max(0.0, (float) ($organization->settings['platform_fee'] ?? 0));
    }
}
