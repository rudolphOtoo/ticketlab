<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('verification_code', 16)->nullable()->after('reference');
        });

        DB::table('orders')
            ->select(['id', 'reference'])
            ->whereNull('verification_code')
            ->orderBy('id')
            ->chunkById(100, static function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('orders')
                        ->where('id', $order->id)
                        ->whereNull('verification_code')
                        ->update(['verification_code' => self::generateUniqueCode()]);
                }
            });

        Schema::table('orders', static function (Blueprint $table): void {
            $table->unique('verification_code', 'orders_verification_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->dropUnique('orders_verification_code_unique');
            $table->dropColumn('verification_code');
        });
    }

    private static function generateUniqueCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DB::table('orders')->where('verification_code', $code)->exists());

        return $code;
    }
};
