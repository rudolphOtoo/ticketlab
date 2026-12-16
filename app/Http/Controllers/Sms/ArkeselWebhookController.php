<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\Attendee;
use App\Models\BroadcastDelivery;
use App\Models\Organization;
use App\Services\Sms\SmsOptOutService;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ArkeselWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        return $this->process($request);
    }

    /**
     * An org-scoped delivery callback URL. Verifies signatures against that organization's
     * sms_webhook_secret (or the platform ARKESEL_WEBHOOK_SECRET when sms_uses_platform is true)
     * and scopes broadcast_deliveries lookups to that organization.
     */
    public function handleForOrganization(Request $request, Organization $organization): JsonResponse
    {
        return $this->process($request, $organization);
    }

    private function headerString(Request $request, string $name): string
    {
        return (string) ($request->headers->get($name) ?? '');
    }

    private function process(Request $request, ?Organization $organization = null): JsonResponse
    {
        $secret = $organization !== null
            ? $organization->effectiveSmsWebhookSecret()
            : trim((string) config('sms.arkesel.webhook_secret', ''));
        $timestamp = $this->headerString($request, 'X-Arkesel-Webhook-Timestamp');
        $signatureHeader = $this->headerString($request, 'X-Arkesel-Webhook-Signature');
        $webhookId = $this->headerString($request, 'X-Arkesel-Webhook-Id');

        if ($secret === '') {
            if ($signatureHeader !== '' || !app()->environment('local', 'testing')) {
                Log::warning('Rejected Arkesel webhook: webhook secret is not configured.', [
                    'organization_id' => $organization?->id,
                ]);

                return response()->json(['status' => 'error', 'message' => 'Webhook not configured.'], 503);
            }
        } else {
            /** @var array<string, mixed> $payloadParams */
            $payloadParams = $request->query();
            if ($request->isMethod('post') && $payloadParams === []) {
                $payloadParams = $request->all();
            }

            if (!$this->validSignature($payloadParams, $timestamp, $signatureHeader, $secret)) {
                return response()->json(['status' => 'error', 'message' => 'Invalid signature.'], 401);
            }
        }

        $sender = $this->extractSender($request);
        $message = $this->extractMessage($request);

        if ($sender !== '' && $message !== '' && preg_match('/^\s*STOP\b/i', $message) === 1) {
            return $this->handleStopOptOut($request, $organization, $sender);
        }

        $smsId = $request->query('sms_id') ?? ($request->isMethod('post') ? $request->input('sms_id') : null);
        $status = strtoupper(
            (string) ($request->query('status') ?? ($request->isMethod('post') ? $request->input('status') : '')),
        );
        $smsId = is_string($smsId) ? trim($smsId) : '';

        if ($smsId === '' || $status === '') {
            return response()->json(['status' => 'ignored']);
        }

        $baseEventKey = $webhookId !== '' ? $webhookId : hash('sha256', $smsId . '|' . $status . '|' . $timestamp);
        $eventKey = $organization !== null ? 'org:' . $organization->id . ':' . $baseEventKey : $baseEventKey;
        $inserted = DB::table('webhook_events')->insertOrIgnore([
            'provider' => 'arkesel',
            'event_key' => $eventKey,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 0) {
            return response()->json(['status' => 'duplicate']);
        }

        $deliveryQuery = BroadcastDelivery::query()->where('provider_message_id', $smsId);
        if ($organization !== null) {
            $deliveryQuery->where('organization_id', $organization->id);
        } else {
            $deliveryQuery->whereHas('organization', static fn(Builder $query) => $query->where(
                'sms_uses_platform',
                true,
            ));
        }

        $delivery = $deliveryQuery->first();
        if ($delivery === null) {
            return response()->json(['status' => 'ignored']);
        }

        $mapped = $this->mapStatus($status);
        $attributes = [
            'provider_status' => $status,
            'updated_at' => now(),
        ];

        if ($mapped !== null) {
            $attributes['status'] = $mapped;
            if ($mapped === BroadcastDelivery::STATUS_DELIVERED) {
                $attributes['delivered_at'] = now();
            }
            if ($mapped === BroadcastDelivery::STATUS_FAILED) {
                $attributes['error'] = 'Provider status: ' . $status;
            }
        }

        $delivery->forceFill($attributes)->save();

        return response()->json(['status' => 'ok']);
    }

    private function extractSender(Request $request): string
    {
        foreach (['from', 'from_number', 'msisdn', 'sender', 'phone', 'mobile'] as $key) {
            $value = $request->input($key);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    private function extractMessage(Request $request): string
    {
        foreach (['message', 'text', 'body', 'content', 'sms', 'msg'] as $key) {
            $value = $request->input($key);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    private function handleStopOptOut(Request $request, ?Organization $organization, string $sender): JsonResponse
    {
        $normalized = PhoneNumber::normalize($sender);
        if ($normalized === null) {
            return response()->json(['status' => 'ignored']);
        }

        $recorded = app(SmsOptOutService::class)->record($organization?->id, $normalized);

        $query = Attendee::query()->whereNotNull('phone');
        if ($organization !== null) {
            $query->where('organization_id', $organization->id);
        } else {
            // Platform callback only touches attendees of organisations that use the
            // platform Arkesel account, mirroring the delivery-status lookup above.
            $query->whereHas('organization', static fn(Builder $q) => $q->where('sms_uses_platform', true));
        }

        $optedOut = 0;
        foreach ($query->get() as $attendee) {
            if (PhoneNumber::normalize((string) $attendee->phone) !== $normalized) {
                continue;
            }

            if ($attendee->sms_opted_out_at === null) {
                $attendee->forceFill(['sms_opted_out_at' => now()])->save();
            }
            $optedOut++;
        }

        Log::info('Arkesel STOP opt-out processed.', [
            'organization_id' => $organization?->id,
            'sender' => $normalized,
            'opt_out_recorded' => $recorded,
            'attendees_opted_out' => $optedOut,
        ]);

        return response()->json(['status' => 'ok', 'opted_out' => $optedOut]);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function validSignature(
        array $query,
        string $timestamp,
        string $signatureHeader,
        #[\SensitiveParameter]
        string $secret,
    ): bool {
        if ($timestamp === '' || !ctype_digit($timestamp)) {
            return false;
        }

        $now = time();
        $ts = (int) $timestamp;
        if (abs($now - $ts) > 300) {
            return false;
        }

        $payload = $this->canonicalJson($this->sortRecursively($query));
        $signed = $timestamp . '.' . $payload;
        $computed = hash_hmac('sha256', $signed, $secret);
        $signatures = $this->extractSignatures($signatureHeader);

        foreach ($signatures as $candidate) {
            if (hash_equals($computed, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function extractSignatures(string $header): array
    {
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if (str_starts_with($part, 'v1=')) {
                $signatures[] = substr($part, 3);
            }
        }

        return $signatures;
    }

    private function mapStatus(string $status): ?string
    {
        return match (strtoupper($status)) {
            'DELIVERED' => BroadcastDelivery::STATUS_DELIVERED,
            'SUBMITTED', 'QUEUED' => BroadcastDelivery::STATUS_SENT,
            'NOT_DELIVERED', 'PROHIBITED', 'EXPIRED', 'FAILED', 'REJECTED' => BroadcastDelivery::STATUS_FAILED,
            default => null,
        };
    }

    /** @param mixed $value */
    private function sortRecursively(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->sortRecursively(...), $value);
        }

        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = $this->sortRecursively($item);
        }

        return $value;
    }

    /** @param mixed $payload */
    private function canonicalJson(mixed $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
