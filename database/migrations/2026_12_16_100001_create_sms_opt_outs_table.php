<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sms_opt_outs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('phone', 32);
            $table->timestamp('opted_out_at');
            $table->timestamps();

            $table->unique(['organization_id', 'phone'], 'sms_opt_outs_org_phone_unique');
        });

        $driver = DB::connection()->getDriverName();

        if (!in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new \RuntimeException("Unsupported database driver for SMS opt-out partial index: {$driver}");
        }

        DB::statement(
            'CREATE UNIQUE INDEX sms_opt_outs_platform_phone_unique ON sms_opt_outs (phone) WHERE organization_id IS NULL',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_opt_outs');
    }
};
