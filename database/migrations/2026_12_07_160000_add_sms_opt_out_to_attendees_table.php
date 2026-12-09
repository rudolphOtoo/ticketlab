<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attendees', static function (Blueprint $table): void {
            $table->timestamp('sms_opted_out_at')->nullable()->after('phone')->index();
        });
    }

    public function down(): void
    {
        Schema::table('attendees', static function (Blueprint $table): void {
            $table->dropColumn('sms_opted_out_at');
        });
    }
};
