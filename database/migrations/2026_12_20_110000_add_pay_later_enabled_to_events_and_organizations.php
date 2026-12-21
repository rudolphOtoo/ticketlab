<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', static function (Blueprint $table): void {
            // Org-level cap/default: when false, pay-later is disabled for all events in the org.
            $table->boolean('pay_later_enabled')->default(true)->after('sms_daily_limit');
        });

        Schema::table('events', static function (Blueprint $table): void {
            // Per-event toggle. New events default to false (explicit safe state); admins opt in per event.
            $table->boolean('pay_later_enabled')->default(false)->after('sms_paid_template');
        });

        // Existing events keep prior availability (pay-later was previously possible for any paid event).
        // New events created after this migration default to false (explicit safe opt-in).
        DB::table('events')->update(['pay_later_enabled' => true]);
    }

    public function down(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->dropColumn('pay_later_enabled');
        });

        Schema::table('organizations', static function (Blueprint $table): void {
            $table->dropColumn('pay_later_enabled');
        });
    }
};
