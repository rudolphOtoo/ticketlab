<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Enums\DonationStatus;
use App\Models\Event;
use App\Services\Payment\DonationCheckout;
use App\Services\Payment\PaystackCheckoutException;
use App\Support\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class SpotlightDonation extends Component
{
    private const int CHECKOUTS_PER_WINDOW = 15;

    #[Locked]
    public int $eventId;

    public ?int $donationAmountPesewas = null;

    public string $donorName = '';

    public string $donorEmail = '';

    public string $donorPhone = '';

    public string $donorNote = '';

    public bool $donationAnonymous = false;

    public ?string $donationReference = null;

    public ?string $donationFlashMessage = null;

    public function mount(int $eventId): void
    {
        $this->eventId = $eventId;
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

    public function render(): View
    {
        $event = $this->event()->loadMissing('organization');

        return view('livewire.public.spotlight-donation', [
            'event' => $event,
            'donationConfig' => [
                'enabled' => $event->donations_enabled,
                'minPesewas' => $event->minimumDonationPesewas(),
                'suggestedPesewas' => $event->suggestedDonationAmountsPesewas(),
                'goalPesewas' => $event->donation_goal_amount,
            ],
        ]);
    }

    private function event(): Event
    {
        return Event::query()->with('organization')->findOrFail($this->eventId);
    }

    private function checkoutThrottled(): bool
    {
        $key = 'checkout:' . (string) request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::CHECKOUTS_PER_WINDOW)) {
            return true;
        }

        RateLimiter::hit($key, 600);

        return false;
    }
}
