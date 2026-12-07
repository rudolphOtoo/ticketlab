<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_form_fields', static function (Blueprint $table) {
            $table->string('scope')->default('order')->after('input_type');
        });
    }

    public function down(): void
    {
        Schema::table('event_form_fields', static function (Blueprint $table) {
            $table->dropColumn('scope');
        });
    }
};
