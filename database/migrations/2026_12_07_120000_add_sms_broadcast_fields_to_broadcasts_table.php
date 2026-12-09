<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('broadcasts', static function (Blueprint $table): void {
            $table->string('channel', 20)->default('email')->after('audience');
            $table->text('sms_body')->nullable()->after('body');
            $table->foreignId('subdivision_id')->nullable()->after('event_id')->constrained()->nullOnDelete();
            $table->string('email_batch_id')->nullable()->after('batch_id')->index();
            $table->string('sms_batch_id')->nullable()->after('email_batch_id')->index();
            $table->unsignedInteger('sms_recipients_count')->default(0)->after('recipients_count');
            $table->unsignedInteger('sms_skipped_count')->default(0)->after('sms_recipients_count');
        });

        DB::table('broadcasts')
            ->whereNull('email_batch_id')
            ->update([
                'email_batch_id' => DB::raw('batch_id'),
            ]);
    }

    public function down(): void
    {
        Schema::table('broadcasts', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subdivision_id');
            $table->dropColumn([
                'channel',
                'sms_body',
                'email_batch_id',
                'sms_batch_id',
                'sms_recipients_count',
                'sms_skipped_count',
            ]);
        });
    }
};
