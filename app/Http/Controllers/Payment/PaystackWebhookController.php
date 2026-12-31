<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Payment\DonationCheckout;
use App\Services\Payment\OrderFulfillmentException;
use App\Services\Payment\PaystackGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaystackWebhookController extends Controller
{
    public function handle(Request $request, PaystackGateway $paystack): JsonResponse
    {
        return $this->process($request, $paystack);
    }

    /**
     * A webhook configured on the organisation's own Paystack account. Its signature is verified with that
     * organisation's resolved key (falling back to the platform key when it uses the platform account).
     */
    public function handleForOrganization(
        Request $request,
        Organization $organization,
        PaystackGateway $paystack,
    ): JsonResponse {
        return $this->process($request, $paystack, $organization);
    }

    private function process(
        Request $request,
        PaystackGateway $paystack,
        ?Organization $organization = null,
    ): JsonResponse {
        $header = $request->header('x-paystack-signature');
        $signature = is_string($header) ? $header : null;

        if (!$paystack->verifySignature($request->getContent(), $signature, $organization)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        $event = $request->input('event');

        if ($event !== 'charge.success') {
            return response()->json([
                'status' => 'ignored',
                'event' => $event,
            ]);
        }

        $data = $request->input('data', []);

        if (!is_array($data) || ($data['reference'] ?? null) === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Missing transaction reference.',
            ], 422);
        }

        /** @var array<string, mixed> $data */
        if (DonationCheckout::isDonationPayload($data)) {
            $donation = app(DonationCheckout::class)->handleChargeSuccess($data, $organization);

            return response()->json([
                'status' => $donation === null ? 'ignored' : 'donation',
                'donation' => $donation?->reference,
            ]);
        }

        try {
            $order = $paystack->handleChargeSuccess($data, $organization);
        } catch (OrderFulfillmentException) {
            return response()->json([
                'status' => 'requires_review',
                'message' => 'The payment was received but fulfilment requires manual review.',
            ], 409);
        }

        return response()->json([
            'status' => $order === null ? 'ignored' : 'success',
            'order' => $order?->reference,
        ]);
    }
}
