<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('subdivisions', static function (Blueprint $table): void {
            $table->string('payout_verified_key', 64)->nullable()->after('payout_verified_mode');
        });

        // Existing verifications were made under the platform key. Backfill its fingerprint so a deploy does not
        // pause every zone that was already taking payments.
        $secretKey = trim((string) config('services.paystack.secret_key', ''));

        if ($secretKey === '') {
            return;
        }

        $mode = match (true) {
            str_starts_with($secretKey, 'sk_test_') => 'test',
            str_starts_with($secretKey, 'sk_live_') => 'live',
            default => null,
        };

        if ($mode === null) {
            return;
        }

        DB::table('subdivisions')
            ->whereNotNull('payout_verified_code')
            ->where('payout_verified_mode', $mode)
            ->update(['payout_verified_key' => hash('sha256', $secretKey)]);
    }

    public function down(): void
    {
        Schema::table('subdivisions', static function (Blueprint $table): void {
            $table->dropColumn('payout_verified_key');
        });
    }
};
