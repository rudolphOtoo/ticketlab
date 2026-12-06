<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash offerings, seeds and other offline collections recorded by a zone (or organisation-wide) against an event
 * day. Kept apart from orders so Paystack settlement reconciliation is never mixed with offline money.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('zone_offerings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subdivision_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('collection_date');
            $table->string('program_day_label', 120)->nullable();
            $table->string('category', 16)->default('offering')->index();
            $table->decimal('amount', 12, 2)->default(0.00);
            $table->char('currency', 3)->default('GHS');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'event_id', 'collection_date']);
            $table->index(['organization_id', 'subdivision_id', 'collection_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zone_offerings');
    }
};
