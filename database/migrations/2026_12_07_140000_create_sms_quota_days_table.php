<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sms_quota_days', static function (Blueprint $table): void {
            $table->date('day');
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->timestamps();

            $table->primary(['day', 'organization_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_quota_days');
    }
};
