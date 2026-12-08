<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', static function (Blueprint $table): void {
            if (!Schema::hasColumn('organizations', 'sms_verified_key')) {
                $table->string('sms_verified_key', 64)->nullable()->after('sms_api_key');
            }

            if (!Schema::hasColumn('organizations', 'sms_verified_at')) {
                $table->timestamp('sms_verified_at')->nullable()->after('sms_verified_key');
            }

            if (!Schema::hasColumn('organizations', 'sms_webhook_secret')) {
                $table->text('sms_webhook_secret')->nullable()->after('sms_verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', static function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['sms_verified_key', 'sms_verified_at', 'sms_webhook_secret'],
                static fn(string $column): bool => Schema::hasColumn('organizations', $column),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
