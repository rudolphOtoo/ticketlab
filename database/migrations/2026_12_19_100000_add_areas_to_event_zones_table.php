<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_zones', static function (Blueprint $table): void {
            $table->text('areas')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('event_zones', static function (Blueprint $table): void {
            $table->dropColumn('areas');
        });
    }
};
