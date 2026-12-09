<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', static function (Blueprint $table): void {
            $table->boolean('sms_uses_platform')->default(true)->after('paystack_verified_at');
            $table->string('sms_sender_id', 11)->nullable()->after('sms_uses_platform');
            $table->text('sms_api_key')->nullable()->after('sms_sender_id');
            $table->boolean('sms_locked')->default(false)->after('sms_api_key');
            $table->timestamp('sms_locked_at')->nullable()->after('sms_locked');
            $table
                ->foreignId('sms_locked_by')
                ->nullable()
                ->after('sms_locked_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedInteger('sms_daily_limit')->nullable()->after('sms_locked_by');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sms_locked_by');
            $table->dropColumn([
                'sms_uses_platform',
                'sms_sender_id',
                'sms_api_key',
                'sms_locked',
                'sms_locked_at',
                'sms_daily_limit',
            ]);
        });
    }
};
