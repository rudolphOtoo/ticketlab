<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\DonationStatus;
use App\Models\Donation;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Services\Sms\DonationSmsNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendDonationAppreciationSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public int $donationId,
    ) {}

    public function handle(SmsGatewayInterface $sms, ?DonationSmsNotifier $notifier = null): void
    {
        $notifier ??= app(DonationSmsNotifier::class);

        $donation = Donation::query()->with(['event', 'organization'])->find($this->donationId);

        if ($donation === null || $donation->status !== DonationStatus::Paid || $donation->sms_sent_at !== null) {
            return;
        }

        if (!$notifier->canSend($donation)) {
            return;
        }

        $message = DonationSmsNotifier::message($donation, $donation->event);

        $claimed = DB::transaction(static function () use ($donation): bool {
            $locked = Donation::query()->whereKey($donation->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== DonationStatus::Paid || $locked->sms_sent_at !== null) {
                return false;
            }

            $locked->forceFill(['sms_sent_at' => now()])->save();

            return true;
        });

        if (!$claimed) {
            return;
        }

        if ($notifier->send($donation, $message, $sms)) {
            return;
        }

        Log::info('Donation appreciation SMS skipped after claim.', [
            'donation_id' => $donation->id,
            'donation_reference' => $donation->reference,
        ]);
    }
}
