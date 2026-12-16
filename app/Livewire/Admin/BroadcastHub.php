<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Livewire\Admin\Concerns\ManagesSmsSettings;
use App\Models\Attendee;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\Event;
use App\Models\EventZone;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Broadcast\BroadcastDispatcher;
use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\Arkesel\ArkeselConfig;
use App\Services\Sms\MessageTemplate;
use App\Services\Sms\SmsOptOutService;
use App\Services\Sms\SmsSegmenter;
use App\Support\ActiveEvent;
use App\Support\PhoneNumber;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Broadcast Hub')]
class BroadcastHub extends Component
{
    use ManagesSmsSettings;

    public const int HOURLY_LIMIT = 10;
    public const int TEST_SMS_HOURLY_LIMIT = 5;

    public string $channel = 'email';

    public string $subject = '';

    public string $body = '';

    public string $smsBody = '';

    public string $audience = 'all';

    /** @var list<int> */
    public array $ticketTypeIds = [];

    /** @var list<int> */
    public array $targetZoneIds = [];

    public string $testPhone = '';

    public ?string $flashMessage = null;

    /** Server-owned disclosure state so Livewire morphs and polls cannot clobber a user-opened card. */
    #[Locked]
    public bool $smsSettingsExpanded = false;

    public function mount(): void
    {
        $actor = $this->actor();
        $this->initializeSmsSettings();
        $this->smsSettingsExpanded = $this->smsSettingsShouldAutoOpen($this->organization(), $actor);
    }

    public function toggleSmsSettings(): void
    {
        $this->smsSettingsExpanded = !$this->smsSettingsExpanded;
    }

    public function send(): void
    {
        $actor = $this->actor();
        $event = $this->event($actor);

        $this->validate($this->rules($actor));

        if ($event === null) {
            throw ValidationException::withMessages(['subject' => 'Select an active event before broadcasting.']);
        }

        $limiterKey = "broadcasts:{$event->organization_id}";
        if (RateLimiter::tooManyAttempts($limiterKey, self::HOURLY_LIMIT)) {
            throw ValidationException::withMessages([
                'subject' =>
                    'Broadcast limit reached. Try again in ' . RateLimiter::availableIn($limiterKey) . ' seconds.',
            ]);
        }

        $targets = $this->targetRecipients($actor, $event);
        $emailCount = $targets['email']->count();
        $smsCount = $targets['sms']->count();

        if ($this->wantsEmail() && $emailCount === 0) {
            throw ValidationException::withMessages([
                'audience' => 'No matching recipients with a valid email address for this audience.',
            ]);
        }

        if ($this->wantsSms()) {
            if ($smsCount === 0) {
                throw ValidationException::withMessages([
                    'smsBody' => 'No matching recipients with a valid Ghana mobile number for this audience.',
                ]);
            }

            $smsConfig = ArkeselConfig::forOrganization($actor->organization);
            if ($smsConfig->configurationError !== null || !$smsConfig->isPlatform && !$smsConfig->isConfigured()) {
                throw ValidationException::withMessages([
                    'smsBody' => $smsConfig->configurationError ?? 'Custom Arkesel SMS credentials are incomplete.',
                ]);
            }
        }

        RateLimiter::hit($limiterKey, 3600);

        $broadcast = Broadcast::query()->create([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'subdivision_id' => $this->resolvedTargetZoneId($actor),
            'user_id' => $actor->id,
            'subject' => $this->wantsEmail() ? $this->subject : 'SMS Broadcast',
            'body' => $this->wantsEmail() ? $this->body : ($this->smsBody !== '' ? $this->smsBody : 'SMS broadcast'),
            'sms_body' => $this->wantsSms() ? $this->smsBody : null,
            'audience' => $this->audience,
            'channel' => $this->channel,
            'recipients_count' => $emailCount,
            'sms_recipients_count' => $smsCount,
            'sms_skipped_count' => $targets['smsSkipped'],
        ]);

        $result = app(BroadcastDispatcher::class)->queue($broadcast, $targets['all']);

        $summary = collect([
            $result['email']?->summary(),
            $result['sms']?->summary(),
        ])
            ->filter()
            ->implode(' ');

        $this->reset(['subject', 'body', 'smsBody', 'testPhone']);
        $this->flashMessage = "Broadcast queued. {$summary}";
    }

    private function isUnpaidRegistrationAudience(): bool
    {
        return $this->audience === 'unpaid_registered';
    }

    public function sendTestSms(ArkeselClient $client): void
    {
        $actor = $this->actor();
        $event = $this->event($actor);
        $this->validate([
            'smsBody' => ['required', 'string', 'max:1000'],
            'testPhone' => ['required', 'string', 'max:30'],
        ]);

        $phone = PhoneNumber::normalize($this->testPhone);
        if ($phone === null || !PhoneNumber::isValidGhanaMobile($phone)) {
            throw ValidationException::withMessages([
                'testPhone' => 'Enter a valid Ghana mobile number (e.g. 0244123456).',
            ]);
        }

        $limiterKey = "broadcast-test-sms:{$actor->id}";
        if (RateLimiter::tooManyAttempts($limiterKey, self::TEST_SMS_HOURLY_LIMIT)) {
            throw ValidationException::withMessages([
                'testPhone' =>
                    'Too many test SMS attempts. Try again in ' . RateLimiter::availableIn($limiterKey) . ' seconds.',
            ]);
        }

        $config = ArkeselConfig::forOrganization($actor->organization);
        if ($config->configurationError !== null || !$config->isPlatform && !$config->isConfigured()) {
            throw ValidationException::withMessages([
                'testPhone' => $config->configurationError ?? 'Custom Arkesel SMS credentials are incomplete.',
            ]);
        }

        $message = MessageTemplate::render($this->smsBody, $this->smsPreviewValues($actor, $event));
        $result = $client->send($config, $message, [$phone]);

        RateLimiter::hit($limiterKey, 3600);

        if (!$result->successful) {
            throw ValidationException::withMessages([
                'testPhone' => $result->message !== '' ? $result->message : 'The test SMS could not be sent.',
            ]);
        }

        AuditLog::query()->create([
            'organization_id' => $actor->organization_id,
            'user_id' => $actor->id,
            'action' => 'broadcast.sms_test_sent',
            'subject_type' => Event::class,
            'subject_id' => $event !== null ? $event->id : 0,
            'details' => [
                'phone_masked' => substr($phone, 0, 5) . '****' . substr($phone, -2),
                'sender_id' => $config->senderId !== ''
                    ? $config->senderId
                    : $actor->organization?->effectiveSmsSenderId(),
            ],
        ]);

        $this->flashMessage = 'Test SMS sent to ' . (PhoneNumber::display($phone) ?? $phone) . '.';
    }

    public function cancelBroadcast(int $broadcastId): void
    {
        $broadcast = $this->broadcasts($this->actor())->whereKey($broadcastId)->first();
        foreach ([$broadcast?->emailBatch(), $broadcast?->smsBatch()] as $batch) {
            if ($batch !== null && !$batch->finished()) {
                $batch->cancel();
            }
        }

        $this->flashMessage = "Broadcast '{$broadcast?->subject}' was cancelled.";
    }

    public function updatedChannel(): void
    {
        $this->resetValidation();
    }

    public function appendSmsTag(string $tag): void
    {
        $allowed = [
            '{first_name}',
            '{event_title}',
            '{zone_name}',
            '{ticket_code}',
            '{amount_due}',
            '{pay_link}',
            '{organization_name}',
        ];
        if (!in_array($tag, $allowed, true)) {
            return;
        }

        $prefix = trim($this->smsBody) === '' ? '' : ' ';
        $this->smsBody = $this->smsBody . $prefix . $tag;
    }

    /**
     * @return array<string, string|null>
     */
    private function smsPreviewValues(User $actor, ?Event $event): array
    {
        $sampleName = 'Kwame';
        $sampleTicketCode = 'TCK-8492';
        $sampleAmountDue = '0.00';
        $samplePayLink = route('public.events.index');

        if ($event !== null) {
            if ($this->isUnpaidRegistrationAudience()) {
                $sample = $this->unpaidOrdersQuery($actor, $event)->orderBy('id')->first();
                if ($sample !== null) {
                    if (trim((string) $sample->customer_name) !== '') {
                        $sampleName = (string) $sample->customer_name;
                    }
                    $sampleAmountDue = number_format((float) $sample->gross_amount, 2);
                    $samplePayLink = route('public.tickets.show', ['order' => $sample->reference]);
                } else {
                    $sampleAmountDue = '150.00';
                }
            } else {
                $sample = $this
                    ->baseRecipientsQuery($actor, $event)
                    ->whereNotNull('name')
                    ->where('name', '!=', '')
                    ->orderBy('id')
                    ->first();
                if ($sample !== null && trim((string) $sample->name) !== '') {
                    $sampleName = (string) $sample->name;
                }
            }
        }

        $zone = $this->resolvedTargetZone($actor, $event);
        $zoneName = $zone?->name;
        if (($zoneName === null || $zoneName === '') && $event !== null) {
            $zoneIds = $this->resolvedTargetZoneIds($actor, $event);
            if (count($zoneIds) === 1) {
                $zoneName = Subdivision::query()->whereKey($zoneIds[0])->value('name');
                $zoneName = is_string($zoneName) ? $zoneName : null;
            }
        }

        $broadcast = new Broadcast([
            'organization_id' => $actor->organization_id,
            'event_id' => $event !== null ? $event->id : 0,
            'sms_body' => $this->smsBody,
            'channel' => 'sms',
            'audience' => $this->audience,
        ]);
        $broadcast->setRelation('event', $event);
        $broadcast->setRelation('organization', $actor->organization);
        $broadcast->setRelation('subdivision', $zone);

        return MessageTemplate::valuesForRecipient(
            $broadcast,
            $sampleName,
            $sampleTicketCode,
            $sampleAmountDue,
            $samplePayLink,
        );
    }

    /**
     * @return Builder<Order>
     */
    private function unpaidOrdersQuery(User $actor, Event $event): Builder
    {
        $zoneIds = $this->resolvedTargetZoneIds($actor, $event);
        $ticketTypeIds = TicketType::query()
            ->where('event_id', $event->id)
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        return Order::query()
            ->select([
                'id',
                'reference',
                'customer_name',
                'customer_email',
                'customer_phone',
                'subdivision_id',
                'metadata',
                'gross_amount',
            ])
            ->where('organization_id', $event->organization_id)
            ->where('payment_status', OrderStatus::AwaitingPayment->value)
            ->where(static function (Builder $query) use ($ticketTypeIds): void {
                $query->whereIn(
                    \Illuminate\Support\Facades\DB::raw("CAST(metadata->>'ticket_type_id' AS INTEGER)"),
                    $ticketTypeIds,
                )->orWhereIn('reservation_id', function ($sub) use ($ticketTypeIds): void {
                    $sub->from('reservations')->select('id')->whereIn('ticket_type_id', $ticketTypeIds);
                });
            })
            ->when($this->ticketTypeIds !== [], fn(Builder $query) => $query->whereIn(
                \Illuminate\Support\Facades\DB::raw("CAST(metadata->>'ticket_type_id' AS INTEGER)"),
                $this->ticketTypeIds,
            ))
            ->when($actor->subdivision_id !== null, static fn(Builder $query) => $query->where(
                'subdivision_id',
                $actor->subdivision_id,
            ))
            ->when($actor->subdivision_id === null && $zoneIds !== [], static fn(Builder $query) => $query->whereIn(
                'subdivision_id',
                $zoneIds,
            ));
    }

    private function wantsEmail(): bool
    {
        return in_array($this->channel, ['email', 'both'], true);
    }

    private function wantsSms(): bool
    {
        return in_array($this->channel, ['sms', 'both'], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(User $actor): array
    {
        $rules = [
            'channel' => ['required', Rule::in(Broadcast::CHANNELS)],
            'audience' => ['required', Rule::in(Broadcast::AUDIENCES)],
            'ticketTypeIds' => ['array'],
            'ticketTypeIds.*' => ['integer'],
        ];

        if ($actor->subdivision_id === null) {
            $rules['targetZoneIds'] = ['array'];
            $rules['targetZoneIds.*'] = [
                'integer',
                Rule::exists('subdivisions', 'id')->where('organization_id', $actor->organization_id),
            ];
        }

        if ($this->wantsEmail()) {
            $rules['subject'] = ['required', 'string', 'max:150'];
            $rules['body'] = ['required', 'string', 'max:5000'];
        } else {
            $rules['subject'] = ['nullable', 'string', 'max:150'];
            $rules['body'] = ['nullable', 'string', 'max:5000'];
        }

        if ($this->wantsSms()) {
            $rules['smsBody'] = ['required', 'string', 'max:1000'];
        } else {
            $rules['smsBody'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    private function actor(): User
    {
        $user = Auth::user();

        if (!$user instanceof User || $user->organization_id === null) {
            abort(403, 'Broadcasts are sent from inside an organization.');
        }

        return $user;
    }

    private function organization(): Organization
    {
        return Organization::query()->findOrFail((int) $this->actor()->organization_id);
    }

    protected function smsSettingsOrganization(): Organization
    {
        return $this->organization();
    }

    protected function smsSettingsActor(): User
    {
        return $this->actor();
    }

    private function event(User $actor): ?Event
    {
        return ActiveEvent::resolve($actor->organization_id);
    }

    /**
     * @return Builder<Attendee>
     */
    private function baseRecipientsQuery(User $actor, Event $event): Builder
    {
        $zoneIds = $this->resolvedTargetZoneIds($actor, $event);

        return Attendee::query()
            ->select(['id', 'order_id', 'name', 'email', 'phone', 'sms_opted_out_at', 'subdivision_id'])
            ->where('organization_id', $event->organization_id)
            ->whereIn('ticket_type_id', TicketType::query()->select('id')->where('event_id', $event->id))
            ->when($this->ticketTypeIds !== [], fn(Builder $query) => $query->whereIn(
                'ticket_type_id',
                $this->ticketTypeIds,
            ))
            ->when($actor->subdivision_id !== null, static fn(Builder $query) => $query->where(
                'subdivision_id',
                $actor->subdivision_id,
            ))
            ->when($actor->subdivision_id === null && $zoneIds !== [], static fn(Builder $query) => $query->whereIn(
                'subdivision_id',
                $zoneIds,
            ))
            ->when($this->audience === 'checked_in', static fn(Builder $query) => $query->whereNotNull('checked_in_at'))
            ->when($this->audience === 'pending', static fn(Builder $query) => $query->whereNull('checked_in_at'))
            ->where(static function (Builder $query): void {
                $query
                    ->where(static fn(Builder $q) => $q->whereNotNull('email')->where('email', '!=', ''))
                    ->orWhere(static fn(Builder $q) => $q->whereNotNull('phone')->where('phone', '!=', ''));
            });
    }

    /**
     * @return array{all: Collection<int, array{email: string, name: string, phone: ?string, attendee_id: ?int, order_id: ?int, sms_opted_out?: bool}>, email: Collection<int, array{email: string, name: string}>, sms: Collection<int, array{phone: string, name: string, attendee_id: ?int, order_id: ?int}>, smsSkipped: int, invalidPhones: int}
     */
    private function targetRecipients(User $actor, Event $event): array
    {
        if ($this->isUnpaidRegistrationAudience()) {
            return $this->targetUnpaidRegistrationRecipients($actor, $event);
        }

        $rows = $this->baseRecipientsQuery($actor, $event)->get();
        $suppressed = $this->suppressedPhones($event);
        $seenEmails = [];
        $seenPhones = [];
        $all = collect();
        $email = collect();
        $sms = collect();
        $smsSkipped = 0;
        $invalidPhones = 0;

        foreach ($rows as $row) {
            $emailValue = trim((string) $row->email);
            $normalizedEmail = $emailValue !== '' ? mb_strtolower($emailValue) : null;
            $phoneValue = trim((string) $row->phone);
            $normalizedPhone = PhoneNumber::normalize($phoneValue !== '' ? $phoneValue : null);
            $optedOut =
                $row->sms_opted_out_at !== null || $normalizedPhone !== null && isset($suppressed[$normalizedPhone]);

            $emailIncluded = false;
            if ($normalizedEmail !== null && !isset($seenEmails[$normalizedEmail])) {
                $seenEmails[$normalizedEmail] = true;
                $email->push(['email' => $normalizedEmail, 'name' => (string) $row->name]);
                $emailIncluded = true;
            }

            $smsIncluded = false;
            if ($this->wantsSms()) {
                if ($optedOut) {
                    $smsSkipped++;
                } elseif ($normalizedPhone !== null && PhoneNumber::isValidGhanaMobile($normalizedPhone)) {
                    if (!isset($seenPhones[$normalizedPhone])) {
                        $seenPhones[$normalizedPhone] = true;
                        $sms->push([
                            'phone' => $normalizedPhone,
                            'name' => (string) $row->name,
                            'attendee_id' => (int) $row->id,
                            'order_id' => (int) $row->order_id,
                            'email' => $normalizedEmail ?? '',
                        ]);
                        $smsIncluded = true;
                    } else {
                        $smsSkipped++;
                    }
                } else {
                    if ($phoneValue !== '') {
                        $invalidPhones++;
                    }
                    $smsSkipped++;
                }
            }

            if ($emailIncluded || $smsIncluded) {
                $all->push([
                    'email' => $normalizedEmail ?? '',
                    'name' => (string) $row->name,
                    'phone' => $normalizedPhone,
                    'attendee_id' => (int) $row->id,
                    'order_id' => (int) $row->order_id,
                    'sms_opted_out' => $optedOut,
                ]);
            }
        }

        return [
            'all' => $all,
            'email' => $email,
            'sms' => $sms,
            'smsSkipped' => $smsSkipped,
            'invalidPhones' => $invalidPhones,
        ];
    }

    /**
     * @return array{all: Collection<int, array{email: string, name: string, phone: ?string, attendee_id: ?int, order_id: ?int, sms_opted_out?: bool}>, email: Collection<int, array{email: string, name: string}>, sms: Collection<int, array{phone: string, name: string, attendee_id: ?int, order_id: ?int}>, smsSkipped: int, invalidPhones: int}
     */
    private function targetUnpaidRegistrationRecipients(User $actor, Event $event): array
    {
        $rows = $this->unpaidOrdersQuery($actor, $event)->get();
        $suppressed = $this->suppressedPhones($event);

        $seenEmails = [];
        $seenPhones = [];
        $all = collect();
        $email = collect();
        $sms = collect();
        $smsSkipped = 0;
        $invalidPhones = 0;

        foreach ($rows as $row) {
            $name = trim((string) $row->customer_name) !== '' ? (string) $row->customer_name : 'there';
            $emailValue = trim((string) $row->customer_email);
            $normalizedEmail = $emailValue !== '' ? mb_strtolower($emailValue) : null;
            $phoneValue = trim((string) $row->customer_phone);
            $normalizedPhone = PhoneNumber::normalize($phoneValue !== '' ? $phoneValue : null);
            $optedOut = $normalizedPhone !== null && isset($suppressed[$normalizedPhone]);

            $emailIncluded = false;
            if ($normalizedEmail !== null && !isset($seenEmails[$normalizedEmail])) {
                $seenEmails[$normalizedEmail] = true;
                $email->push(['email' => $normalizedEmail, 'name' => $name]);
                $emailIncluded = true;
            }

            $smsIncluded = false;
            if ($this->wantsSms()) {
                if ($optedOut) {
                    $smsSkipped++;
                } elseif ($normalizedPhone !== null && PhoneNumber::isValidGhanaMobile($normalizedPhone)) {
                    if (!isset($seenPhones[$normalizedPhone])) {
                        $seenPhones[$normalizedPhone] = true;
                        $sms->push([
                            'phone' => $normalizedPhone,
                            'name' => $name,
                            'attendee_id' => null,
                            'order_id' => (int) $row->id,
                            'email' => $normalizedEmail ?? '',
                        ]);
                        $smsIncluded = true;
                    } else {
                        $smsSkipped++;
                    }
                } else {
                    if ($phoneValue !== '') {
                        $invalidPhones++;
                    }
                    $smsSkipped++;
                }
            }

            if ($emailIncluded || $smsIncluded) {
                $all->push([
                    'email' => $normalizedEmail ?? '',
                    'name' => $name,
                    'phone' => $normalizedPhone,
                    'attendee_id' => null,
                    'order_id' => (int) $row->id,
                    'sms_opted_out' => $optedOut,
                ]);
            }
        }

        return [
            'all' => $all,
            'email' => $email,
            'sms' => $sms,
            'smsSkipped' => $smsSkipped,
            'invalidPhones' => $invalidPhones,
        ];
    }

    /**
     * @return array<string, true>
     */
    private function suppressedPhones(Event $event): array
    {
        $usesPlatformSms = (bool) Organization::query()->whereKey($event->organization_id)->value('sms_uses_platform');

        return app(SmsOptOutService::class)->suppressedPhoneLookup($event->organization_id, $usesPlatformSms);
    }

    /**
     * @return list<int>
     */
    private function resolvedTargetZoneIds(User $actor, Event $event): array
    {
        if ($actor->subdivision_id !== null) {
            return [$actor->subdivision_id];
        }

        $ids = collect($this->targetZoneIds)
            ->map(static fn(int|string $id): int => (int) $id)
            ->filter(static fn(int $id): bool => $id > 0)
            ->unique()
            ->values();

        $valid = Subdivision::query()
            ->where('organization_id', $event->organization_id)
            ->whereIn('id', $ids->all())
            ->pluck('id')
            ->map(static fn(int|string $id): int => (int) $id)
            ->all();

        if ($valid !== []) {
            $eventZoneIds = EventZone::query()
                ->where('event_id', $event->id)
                ->pluck('subdivision_id')
                ->map(static function (mixed $id): int {
                    return is_numeric($id) ? (int) $id : 0;
                })
                ->all();
            if ($eventZoneIds !== []) {
                $valid = array_values(array_intersect($valid, $eventZoneIds));
            }
        }

        return array_values($valid);
    }

    private function resolvedTargetZoneId(User $actor): ?int
    {
        $ids = $actor->subdivision_id !== null
            ? [$actor->subdivision_id]
            : array_values(array_filter(array_map('intval', $this->targetZoneIds)));
        return count($ids) === 1 ? $ids[0] : null;
    }

    private function resolvedTargetZone(User $actor, ?Event $event): ?Subdivision
    {
        $id = $this->resolvedTargetZoneId($actor);
        if ($id === null || $actor->organization_id === null) {
            return null;
        }

        return Subdivision::query()->where('organization_id', $actor->organization_id)->find($id);
    }

    /**
     * @return Builder<Broadcast>
     */
    private function broadcasts(User $actor): Builder
    {
        return Broadcast::query()
            ->where('organization_id', $actor->organization_id)
            ->when($actor->subdivision_id, static fn(
                Builder $query,
                int $zoneId,
            ) => $query->where(static fn(Builder $inner) => $inner->where(
                'subdivision_id',
                $zoneId,
            )->orWhereHas('sender', static fn(Builder $sender) => $sender->where('subdivision_id', $zoneId))));
    }

    /**
     * Whether the provider card is shown at all: org-wide admins see it read-only while locked; zone staff never do.
     */
    private function smsSettingsVisibleFor(?Organization $organization, User $actor): bool
    {
        if ($organization === null) {
            return false;
        }

        return (
            $organization->canManageSmsConfig($actor)
            || $actor->subdivision_id === null
            && $actor->organization_id === $organization->id
            && in_array($actor->role, User::ADMIN_ROLES, true)
        );
    }

    /**
     * Auto-expand only on first render while a custom account is incomplete or unverified.
     */
    private function smsSettingsShouldAutoOpen(?Organization $organization, User $actor): bool
    {
        if (
            $organization === null
            || !$this->smsSettingsVisibleFor($organization, $actor)
            || $organization->sms_uses_platform
        ) {
            return false;
        }

        $config = ArkeselConfig::forOrganization($organization);

        return !$organization->isSmsVerified() || $config->configurationError !== null;
    }

    /**
     * A successful Save & Verify folds the card away; failed verification keeps it open for the error.
     */
    protected function afterSmsSettingsVerified(): void
    {
        $this->smsSettingsExpanded = false;
    }

    /**
     * One-line provider status for the settings card header: [label, badge tone].
     *
     * @return array{0: string, 1: string}
     */
    private function smsSettingsBadge(?Organization $organization, ArkeselConfig $config, bool $visible): array
    {
        if ($organization === null || !$visible) {
            return ['', 'zinc'];
        }

        if ($organization->isSmsLocked()) {
            return ['Locked by Platform', 'zinc'];
        }

        if ($organization->sms_uses_platform) {
            if ($config->configurationError !== null) {
                return ['Action Needed: Incomplete', 'amber'];
            }

            $sender = $config->senderId !== '' ? $config->senderId : 'not set';

            return ["Platform SMS: {$sender}", 'emerald'];
        }

        $sender = $config->senderId !== '' ? $config->senderId : 'No sender ID';

        if ($config->configurationError === null && $organization->isSmsVerified()) {
            return ["Own Arkesel: {$sender} · Verified", 'emerald'];
        }

        return ['Action Needed: ' . ($config->configurationError !== null ? 'Incomplete' : 'Unverified'), 'amber'];
    }

    public function render(): View
    {
        $actor = $this->actor();
        $event = $this->event($actor);

        $history = $this->broadcasts($actor)->with(['event', 'sender', 'subdivision'])->latest('id')->limit(15)->get();
        $emailBatches = $history
            ->mapWithKeys(static fn(Broadcast $broadcast): array => [$broadcast->id => $broadcast->emailBatch()])
            ->filter(static fn(?Batch $batch): bool => $batch !== null);
        $smsBatches = $history
            ->mapWithKeys(static fn(Broadcast $broadcast): array => [$broadcast->id => $broadcast->smsBatch()])
            ->filter(static fn(?Batch $batch): bool => $batch !== null);

        $preview = $event === null
            ? ['email' => collect(), 'sms' => collect(), 'smsSkipped' => 0, 'invalidPhones' => 0, 'all' => collect()]
            : $this->targetRecipients($actor, $event);
        $organization = Organization::query()->find((int) $actor->organization_id);
        $canManageSms = $organization?->canManageSmsConfig($actor) ?? false;
        $smsSettingsVisible = $this->smsSettingsVisibleFor($organization, $actor);

        $smsConfig = ArkeselConfig::forOrganization($organization);
        [$smsSettingsStatus, $smsStatusTone] = $this->smsSettingsBadge($organization, $smsConfig, $smsSettingsVisible);
        $smsSummary = SmsSegmenter::summarize($this->smsBody);
        $smsPreviewValues = $this->smsPreviewValues($actor, $event);
        $smsPreviewMessage = MessageTemplate::render($this->smsBody, $smsPreviewValues);
        $smsRenderedSummary = SmsSegmenter::summarize($smsPreviewMessage);

        $ticketTypes = $event === null
            ? collect()
            : TicketType::query()->where('event_id', $event->id)->orderBy('name')->get(['id', 'name']);
        $zones = $actor->subdivision_id !== null
            ? Subdivision::query()->whereKey($actor->subdivision_id)->get(['id', 'name'])
            : Subdivision::query()
                ->where('organization_id', $actor->organization_id)
                ->orderBy('name')
                ->get(['id', 'name']);

        return view('livewire.admin.broadcast-hub', [
            'event' => $event,
            'recipientCount' => $preview['email']->count(),
            'smsRecipientCount' => $preview['sms']->count(),
            'smsSkippedCount' => $preview['smsSkipped'],
            'smsInvalidCount' => $preview['invalidPhones'],
            'history' => $history,
            'emailBatches' => $emailBatches,
            'smsBatches' => $smsBatches,
            'smsSummary' => $smsSummary,
            'smsPreviewMessage' => $smsPreviewMessage,
            'smsPreviewValues' => $smsPreviewValues,
            'smsRenderedSummary' => $smsRenderedSummary,
            'senderId' => $smsConfig->senderId !== '' ? $smsConfig->senderId : '—',
            'smsConfigured' => $smsConfig->isConfigured(),
            'smsIsPlatform' => $smsConfig->isPlatform,
            'smsIsVerified' => $smsConfig->isVerified,
            'smsConfigError' => $smsConfig->configurationError,
            'organization' => $organization,
            'canManageSms' => $canManageSms,
            'smsSettingsVisible' => $smsSettingsVisible,
            'smsSettingsStatus' => $smsSettingsStatus,
            'smsStatusTone' => $smsStatusTone,
            'ticketTypes' => $ticketTypes,
            'zones' => $zones,
            'isZoneBound' => $actor->subdivision_id !== null,
        ]);
    }
}
