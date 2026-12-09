<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', static function (Blueprint $table) {
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->decimal('discount_amount', 10, 2)->default(0.00);
            $table->decimal('original_gross_amount', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', static function (Blueprint $table) {
            $table->dropForeign(['offer_id']);
            $table->dropColumn(['offer_id', 'discount_amount', 'original_gross_amount']);
        });
    }
};
