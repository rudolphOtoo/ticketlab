<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\SmsOptOut;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;

final class SmsOptOutService
{
    public function record(?int $organizationId, string $normalizedPhone): bool
    {
        try {
            $existing = SmsOptOut::query()
                ->where('organization_id', $organizationId)
                ->where('phone', $normalizedPhone)
                ->first();

            if ($existing !== null) {
                return false;
            }

            SmsOptOut::query()->create([
                'organization_id' => $organizationId,
                'phone' => $normalizedPhone,
                'opted_out_at' => now(),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public function isOptedOut(string $phone, ?int $organizationId, bool $organizationUsesPlatformSms = true): bool
    {
        $normalized = PhoneNumber::normalize($phone);
        if ($normalized === null) {
            return false;
        }

        return SmsOptOut::query()
            ->where('phone', $normalized)
            ->where(static function ($query) use ($organizationId, $organizationUsesPlatformSms): void {
                if ($organizationId === null) {
                    $query->whereNull('organization_id');

                    return;
                }

                $query->where('organization_id', $organizationId);
                if ($organizationUsesPlatformSms) {
                    $query->orWhereNull('organization_id');
                }
            })
            ->exists();
    }
}
