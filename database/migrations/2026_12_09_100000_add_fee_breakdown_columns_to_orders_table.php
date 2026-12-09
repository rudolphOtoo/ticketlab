<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->decimal('subtotal_amount', 10, 2)->nullable()->after('customer_phone');
            $table->decimal('platform_fee_amount', 10, 2)->default(0)->after('subtotal_amount');
            $table->decimal('processing_fee_amount', 10, 2)->default(0)->after('platform_fee_amount');
            $table->decimal('total_charged_amount', 10, 2)->nullable()->after('net_amount');
            $table->string('fee_bearer_mode', 32)->nullable()->after('payout_subaccount_code');
            $table->json('fee_calculation_snapshot')->nullable()->after('fee_bearer_mode');
            $table->unsignedInteger('actual_paystack_fee_pesewas')->nullable()->after('fee_calculation_snapshot');
            $table->decimal('actual_paystack_fee_amount', 10, 2)->nullable()->after('actual_paystack_fee_pesewas');
            $table->unsignedInteger('actual_payout_share_pesewas')->nullable()->after('actual_paystack_fee_amount');
            $table->unsignedInteger('actual_platform_share_pesewas')->nullable()->after('actual_payout_share_pesewas');
        });

        DB::table('orders')
            ->select(['id', 'gross_amount', 'net_amount', 'fee_amount', 'metadata'])
            ->orderBy('id')
            ->chunkById(100, static function ($orders): void {
                foreach ($orders as $order) {
                    $metadata = is_string($order->metadata) ? json_decode($order->metadata, true) : $order->metadata;
                    $metadata = is_array($metadata) ? $metadata : [];
                    $platformFee = is_numeric($metadata['platform_fee'] ?? null)
                        ? (float) $metadata['platform_fee']
                        : 0.0;

                    DB::table('orders')
                        ->where('id', $order->id)
                        ->update([
                            'subtotal_amount' => $order->net_amount,
                            'platform_fee_amount' => $platformFee,
                            'processing_fee_amount' => $order->fee_amount,
                            'total_charged_amount' => $order->gross_amount,
                            'fee_bearer_mode' => $metadata['fee_calculation']['bearer_mode'] ?? 'buyer_grossup',
                            'actual_paystack_fee_pesewas' => is_numeric($metadata['gateway_fee_pesewas'] ?? null)
                                ? (int) $metadata['gateway_fee_pesewas']
                                : null,
                            'actual_paystack_fee_amount' => is_numeric($metadata['gateway_fee_pesewas'] ?? null)
                                ? (int) $metadata['gateway_fee_pesewas'] / 100
                                : null,
                            'actual_payout_share_pesewas' => is_numeric($metadata['payout_share_pesewas'] ?? null)
                                ? (int) $metadata['payout_share_pesewas']
                                : null,
                            'actual_platform_share_pesewas' => is_numeric($metadata['platform_share_pesewas'] ?? null)
                                ? (int) $metadata['platform_share_pesewas']
                                : null,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->dropColumn([
                'subtotal_amount',
                'platform_fee_amount',
                'processing_fee_amount',
                'total_charged_amount',
                'fee_bearer_mode',
                'fee_calculation_snapshot',
                'actual_paystack_fee_pesewas',
                'actual_paystack_fee_amount',
                'actual_payout_share_pesewas',
                'actual_platform_share_pesewas',
            ]);
        });
    }
};
