<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_form_fields', static function (Blueprint $table): void {
            $table
                ->foreignId('event_form_section_id')
                ->nullable()
                ->after('event_id')
                ->constrained('event_form_sections')
                ->nullOnDelete();
            $table->boolean('applies_to_all_ticket_types')->default(true)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('event_form_fields', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('event_form_section_id');
            $table->dropColumn('applies_to_all_ticket_types');
        });
    }
};
