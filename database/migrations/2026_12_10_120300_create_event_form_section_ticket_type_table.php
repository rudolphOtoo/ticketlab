<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('event_form_section_ticket_type', static function (Blueprint $table): void {
            $table->foreignId('event_form_section_id')->constrained('event_form_sections')->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained('ticket_types')->cascadeOnDelete();
            $table->unique(['event_form_section_id', 'ticket_type_id'], 'event_form_section_ticket_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_form_section_ticket_type');
    }
};
