<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->text('sms_pay_later_template')->nullable()->after('customization');
            $table->text('sms_paid_template')->nullable()->after('sms_pay_later_template');
        });
    }

    public function down(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->dropColumn(['sms_pay_later_template', 'sms_paid_template']);
        });
    }
};
