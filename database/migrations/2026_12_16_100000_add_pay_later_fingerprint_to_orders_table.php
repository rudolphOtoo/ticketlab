<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('pay_later_fingerprint', 64)->nullable();
        });

        $driver = DB::connection()->getDriverName();

        if (!in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new \RuntimeException("Unsupported database driver for pay-later partial index: {$driver}");
        }

        DB::statement(
            "CREATE UNIQUE INDEX orders_pay_later_fingerprint_active_unique ON orders (pay_later_fingerprint) WHERE pay_later_fingerprint IS NOT NULL AND payment_status IN ('awaiting_payment', 'pending')",
        );
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS orders_pay_later_fingerprint_active_unique');
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('pay_later_fingerprint');
        });
    }
};
