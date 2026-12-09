<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

/**
 * Per-zone WhatsApp group link for buyers (nullable, admin-set).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_zones', static function (Blueprint $table): void {
            $table->string('whatsapp_group_link', 500)->nullable()->after('map_url');
        });
    }

    public function down(): void
    {
        Schema::table('event_zones', static function (Blueprint $table): void {
            $table->dropColumn('whatsapp_group_link');
        });
    }
};
