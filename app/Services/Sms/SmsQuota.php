<?php

declare(strict_types=1);

namespace App\Services\Sms;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SmsQuota
{
    public function limit(int $organizationId): int
    {
        $orgLimit = DB::table('organizations')->where('id', $organizationId)->value('sms_daily_limit');

        if (is_numeric($orgLimit) && (int) $orgLimit > 0) {
            return (int) $orgLimit;
        }

        return max(0, (int) config('sms.arkesel.daily_limit', 500));
    }

    public function remaining(int $organizationId): int
    {
        return max(0, $this->limit($organizationId) - $this->sentToday($organizationId));
    }

    public function sentToday(int $organizationId): int
    {
        return (int) (
            DB::table('sms_quota_days')
                ->where('day', $this->today())
                ->where('organization_id', $organizationId)
                ->value('sent') ?? 0
        );
    }

    public function reserve(int $organizationId): bool
    {
        $day = $this->today();
        DB::table('sms_quota_days')->insertOrIgnore([
            'day' => $day,
            'organization_id' => $organizationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $limit = $this->limit($organizationId);

        return DB::table('sms_quota_days')
            ->where('day', $day)
            ->where('organization_id', $organizationId)
            ->where('sent', '<', $limit)
            ->update([
                'sent' => DB::raw('sent + 1'),
                'updated_at' => now(),
            ]) === 1;
    }

    public function release(int $organizationId): void
    {
        DB::table('sms_quota_days')
            ->where('day', $this->today())
            ->where('organization_id', $organizationId)
            ->where('sent', '>', 0)
            ->update([
                'sent' => DB::raw('sent - 1'),
                'updated_at' => now(),
            ]);
    }

    public function recordFailure(int $organizationId): void
    {
        $day = $this->today();
        DB::table('sms_quota_days')->insertOrIgnore([
            'day' => $day,
            'organization_id' => $organizationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sms_quota_days')
            ->where('day', $day)
            ->where('organization_id', $organizationId)
            ->update([
                'failed' => DB::raw('failed + 1'),
                'updated_at' => now(),
            ]);
    }

    public function today(): string
    {
        return CarbonImmutable::now((string) config('mail.quota.timezone', 'UTC'))->toDateString();
    }
}
