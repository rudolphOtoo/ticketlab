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

        $eventIdsWithAwaitingPayment = DB::table('orders')
            ->where('payment_status', 'awaiting_payment')
            ->get(['metadata'])
            ->map(static function ($row): mixed {
                $metadata = is_string($row->metadata) ? json_decode($row->metadata, true) : $row->metadata;

                return is_array($metadata) ? $metadata['event_id'] ?? null : null;
            })
            ->filter(static fn($id): bool => is_numeric($id))
            ->map(static fn($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        // Preserve existing behavior for events already using pay-later.
        if ($eventIdsWithAwaitingPayment !== []) {
            DB::table('events')->whereIn('id', $eventIdsWithAwaitingPayment)->update(['pay_later_enabled' => true]);
        }

        DB::table('events')
            ->whereNotNull('sms_pay_later_template')
            ->where('sms_pay_later_template', '!=', '')
            ->update(['pay_later_enabled' => true]);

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
