<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A deleted organisation's web address (slug) can be used again by a new organisation, so the list that kept those
 * addresses reserved is no longer used. The platform audit log still records which address belonged to the deleted
 * organisation.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('retired_organization_slugs');
    }

    public function down(): void
    {
        Schema::create('retired_organization_slugs', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('organization_name');
            $table->timestamp('retired_at')->useCurrent();
        });
    }
};
