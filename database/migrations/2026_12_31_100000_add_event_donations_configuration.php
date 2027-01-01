<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->boolean('donations_enabled')->default(false)->after('pay_later_enabled');
            $table->string('donation_paystack_subaccount_code')->nullable()->after('donations_enabled');
            $table->text('donation_sms_template')->nullable()->after('donation_paystack_subaccount_code');
            $table->unsignedInteger('donation_min_amount')->nullable()->after('donation_sms_template');
            $table->json('donation_suggested_amounts')->nullable()->after('donation_min_amount');
            $table->unsignedInteger('donation_goal_amount')->nullable()->after('donation_suggested_amounts');
        });
    }

    public function down(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->dropColumn([
                'donations_enabled',
                'donation_paystack_subaccount_code',
                'donation_sms_template',
                'donation_min_amount',
                'donation_suggested_amounts',
                'donation_goal_amount',
            ]);
        });
    }
};
