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
            $table->boolean('paystack_uses_platform')->default(true)->after('settings');
            $table->text('paystack_secret_key')->nullable()->after('paystack_uses_platform');
            $table->string('paystack_public_key')->nullable()->after('paystack_secret_key');
            $table->string('paystack_mode', 8)->nullable()->after('paystack_public_key');
            $table->boolean('paystack_locked')->default(false)->after('paystack_mode');
            $table->timestamp('paystack_locked_at')->nullable()->after('paystack_locked');
            $table->unsignedBigInteger('paystack_locked_by')->nullable()->index()->after('paystack_locked_at');
            $table->timestamp('paystack_verified_at')->nullable()->after('paystack_locked_by');

            if (DB::connection()->getDriverName() !== 'sqlite') {
                $table->foreign('paystack_locked_by')->references('id')->on('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', static function (Blueprint $table): void {
            if (DB::connection()->getDriverName() !== 'sqlite') {
                $table->dropForeign(['paystack_locked_by']);
            }

            $table->dropIndex(['paystack_locked_by']);
            $table->dropColumn([
                'paystack_uses_platform',
                'paystack_secret_key',
                'paystack_public_key',
                'paystack_mode',
                'paystack_locked',
                'paystack_locked_at',
                'paystack_locked_by',
                'paystack_verified_at',
            ]);
        });
    }
};
