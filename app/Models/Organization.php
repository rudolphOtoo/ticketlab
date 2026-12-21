<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrganizationStatus;
use App\Services\Media\ImagePreset;
use App\Support\MediaUrl;
use Carbon\CarbonImmutable;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo_url
 * @property string $subdivision_label
 * @property array<string, mixed>|null $settings
 * @property bool $paystack_uses_platform
 * @property string|null $paystack_secret_key
 * @property string|null $paystack_public_key
 * @property string|null $paystack_mode
 * @property bool $paystack_locked
 * @property CarbonImmutable|null $paystack_locked_at
 * @property int|null $paystack_locked_by
 * @property CarbonImmutable|null $paystack_verified_at
 * @property bool $sms_uses_platform
 * @property string|null $sms_sender_id
 * @property string|null $sms_api_key
 * @property string|null $sms_verified_key
 * @property CarbonImmutable|null $sms_verified_at
 * @property string|null $sms_webhook_secret
 * @property bool $sms_locked
 * @property CarbonImmutable|null $sms_locked_at
 * @property int|null $sms_locked_by
 * @property int|null $sms_daily_limit
 * @property OrganizationStatus $status
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $paystackLocker
 * @property-read User|null $smsLocker
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    protected static function newFactory(): OrganizationFactory
    {
        return OrganizationFactory::new();
    }

    /**
     * First URL segments the platform itself uses. An organisation slug can never be one of these, or its public
     * site at /{slug} would be unreachable; routes/public.php builds its pattern from this list.
     */
    public const array RESERVED_SLUGS = [
        'ops',
        'admin',
        'api',
        'livewire',
        'up',
        'dashboard',
        'settings',
        'tickets',
        'events',
        'platform',
        'login',
        'logout',
        'register',
        'invitations',
        'forgot-password',
        'reset-password',
        'two-factor-challenge',
        'user',
        'email',
        'storage',
        'build',
        'about-us',
        'speakers',
        'conference-packages',
        'highlights',
        'gallery',
        'partnership',
        'faq',
        'contact',
    ];

    protected $fillable = [
        'name',
        'slug',
        'status',
        'status_changed_at',
        'logo_url',
        'subdivision_label',
        'settings',
        'paystack_uses_platform',
        'paystack_public_key',
        'paystack_mode',
        'paystack_locked',
        'paystack_locked_at',
        'paystack_locked_by',
        'paystack_verified_at',
        'sms_uses_platform',
        'sms_sender_id',
        'sms_locked',
        'sms_locked_at',
        'sms_locked_by',
        'sms_daily_limit',
        'pay_later_enabled',
    ];

    /**
     * Never expose an organisation's secret key through JSON, Livewire snapshots after save, or audit details.
     */
    protected $hidden = [
        'paystack_secret_key',
        'sms_api_key',
        'sms_webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => OrganizationStatus::class,
            'status_changed_at' => 'datetime',
            'paystack_uses_platform' => 'boolean',
            'paystack_secret_key' => 'encrypted',
            'paystack_locked' => 'boolean',
            'paystack_locked_at' => 'datetime',
            'paystack_verified_at' => 'datetime',
            'sms_uses_platform' => 'boolean',
            'sms_api_key' => 'encrypted',
            'sms_verified_at' => 'datetime',
            'sms_webhook_secret' => 'encrypted',
            'sms_locked' => 'boolean',
            'sms_locked_at' => 'datetime',
            'sms_daily_limit' => 'integer',
            'pay_later_enabled' => 'boolean',
        ];
    }

    /**
     * New organisations start active (the column's default); set here too so a model that was just created knows it.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'paystack_uses_platform' => true,
        'paystack_locked' => false,
        'sms_uses_platform' => true,
        'sms_locked' => false,
        'pay_later_enabled' => true,
    ];

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    /**
     * True when this organisation pays into its own Paystack account rather than the platform's.
     */
    public function usesOwnPaystack(): bool
    {
        return !$this->paystack_uses_platform && filled($this->paystack_secret_key);
    }

    public function isPaystackLocked(): bool
    {
        return $this->paystack_locked;
    }

    /**
     * Superadmins may always change Paystack settings. An organisation-wide admin may do so only while the platform
     * has not locked them. Zone-scoped staff never may: redirecting revenue is an owner decision.
     */
    public function canManagePaystackConfig(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return (
            $user->organization_id === $this->id
            && $user->subdivision_id === null
            && in_array($user->role, User::ADMIN_ROLES, true)
            && !$this->isPaystackLocked()
        );
    }

    /**
     * A safe, display-only representation of the secret key: prefix plus last four characters.
     */
    public function maskedPaystackSecretKey(): ?string
    {
        $key = trim((string) $this->paystack_secret_key);

        if ($key === '') {
            return null;
        }

        $prefix = match (true) {
            str_starts_with($key, 'sk_live_') => 'sk_live_',
            str_starts_with($key, 'sk_test_') => 'sk_test_',
            default => '',
        };

        $body = Str::substr($key, Str::length($prefix));

        if (Str::length($body) <= 8) {
            return $prefix . str_repeat('•', 12);
        }

        return $prefix . str_repeat('•', Str::length($body) - 4) . Str::substr($body, -4);
    }

    /**
     * True when this organisation sends SMS through its own Arkesel account rather than the platform's.
     */
    public function usesOwnArkesel(): bool
    {
        return !$this->sms_uses_platform && filled($this->sms_api_key);
    }

    public function isSmsLocked(): bool
    {
        return (bool) $this->sms_locked;
    }

    public function effectiveSmsApiKey(): string
    {
        if ($this->usesOwnArkesel()) {
            return trim((string) $this->sms_api_key);
        }

        return trim((string) config('sms.arkesel.api_key', ''));
    }

    public function effectiveSmsSenderId(): string
    {
        $sender = is_string($this->sms_sender_id) ? trim($this->sms_sender_id) : '';

        if ($sender !== '') {
            return $sender;
        }

        if (!$this->sms_uses_platform) {
            return '';
        }

        return trim((string) config('sms.arkesel.sender_id', config('sms.sender_id', 'TicketLab')));
    }

    public function effectiveSmsWebhookSecret(): string
    {
        if (!$this->sms_uses_platform) {
            return trim((string) $this->sms_webhook_secret);
        }

        return trim((string) config('sms.arkesel.webhook_secret', ''));
    }

    public function maskedSmsApiKey(): ?string
    {
        return self::maskSecret((string) $this->sms_api_key);
    }

    public function maskedSmsWebhookSecret(): ?string
    {
        return self::maskSecret((string) $this->sms_webhook_secret);
    }

    /**
     * Stable SHA-256 fingerprint of the organisation's Arkesel API key and Sender ID.
     * Editing either value invalidates prior verification until re-verified.
     */
    public function computeSmsKeyFingerprint(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        ?string $senderId = null,
    ): ?string {
        $key = trim($apiKey ?? (string) $this->sms_api_key);
        $sender = trim($senderId ?? (string) $this->sms_sender_id);

        if ($key === '' || $sender === '') {
            return null;
        }

        return hash('sha256', $key . '|' . $sender);
    }

    public function isSmsVerified(): bool
    {
        if ($this->sms_uses_platform) {
            return false;
        }

        $fingerprint = $this->computeSmsKeyFingerprint();

        return (
            $fingerprint !== null
            && is_string($this->sms_verified_key)
            && hash_equals($this->sms_verified_key, $fingerprint)
        );
    }

    public function smsWebhookUrl(): string
    {
        return $this->sms_uses_platform
            ? url('/api/sms/arkesel/callback')
            : url('/api/sms/arkesel/callback/' . $this->slug);
    }

    private static function maskSecret(string $raw): ?string
    {
        $secret = trim($raw);
        if ($secret === '') {
            return null;
        }

        if (Str::length($secret) <= 8) {
            return str_repeat('•', 12);
        }

        return str_repeat('•', Str::length($secret) - 4) . Str::substr($secret, -4);
    }

    public function canManageSmsConfig(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return (
            $user->organization_id === $this->id
            && $user->subdivision_id === null
            && in_array($user->role, User::ADMIN_ROLES, true)
            && !$this->isSmsLocked()
        );
    }

    /**
     * Paystack posts signed events here: the scoped URL when the organisation uses its own account, else the
     * platform URL.
     */
    public function paystackWebhookUrl(): string
    {
        return $this->paystack_uses_platform
            ? url('/api/paystack/webhook')
            : url('/api/paystack/webhook/' . $this->slug);
    }

    /**
     * Ids of active organisations, for whereIn('organization_id', …): what the public sees and the scheduler works on.
     *
     * @return Builder<self>
     */
    public static function activeIds(): Builder
    {
        return self::query()->select('id')->where('status', OrganizationStatus::Active->value);
    }

    /**
     * @return HasMany<Subdivision, $this>
     */
    public function subdivisions(): HasMany
    {
        return $this->hasMany(Subdivision::class);
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Attendee, $this>
     */
    public function attendees(): HasMany
    {
        return $this->hasMany(Attendee::class);
    }

    /**
     * @return HasMany<SessionLedger, $this>
     */
    public function sessionLedgers(): HasMany
    {
        return $this->hasMany(SessionLedger::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function paystackLocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paystack_locked_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function smsLocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sms_locked_by');
    }

    /**
     * The logo's URL: an uploaded logo (Cloudinary, at the preset's width), or a pasted https or same-site link.
     * Anything else (javascript:, data:, protocol-relative) is never rendered.
     */
    public function logoUrl(ImagePreset|string $size = ImagePreset::Logo): ?string
    {
        $logo = $this->logo_url;

        if (!is_string($logo) || trim($logo) === '') {
            return null;
        }

        if (MediaUrl::isExternal($logo)) {
            return preg_match('#^(https://|/(?!/))#i', $logo) === 1 ? $logo : null;
        }

        return MediaUrl::resolve($logo, $size);
    }

    /**
     * Badge letters for the organisation: the first letter of its first two words ("Perez Dome & …" → "PD").
     * Words that start with a symbol, such as "&", are skipped.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY);
        $letters = array_filter(
            is_array($words) ? $words : [],
            static fn(string $word): bool => preg_match('/^\p{L}/u', $word) === 1,
        );

        return Str::upper(implode('', array_map(
            static fn(string $word): string => Str::substr($word, 0, 1),
            array_slice(array_values($letters), 0, 2),
        )));
    }

    /**
     * Inbox for dedicated-site enquiries: the organisation's configured address, else the platform sender.
     */
    public function contactEmail(): string
    {
        $configured = $this->settings['bespoke']['contact']['email'] ?? $this->settings['contact_email'] ?? null;

        return is_string($configured) && filter_var($configured, FILTER_VALIDATE_EMAIL)
            ? $configured
            : (string) config('mail.from.address');
    }

    /**
     * Bespoke marketing portal configuration and CMS copy with robust fallbacks.
     *
     * @return array<string, mixed>
     */
    public function bespokeSettings(): array
    {
        $defaults = [
            'nav' => [
                'about' => ['enabled' => true, 'label' => 'About'],
                'speakers' => ['enabled' => true, 'label' => 'Speakers'],
                'packages' => ['enabled' => true, 'label' => 'Packages'],
                'highlights' => ['enabled' => true, 'label' => 'Highlights'],
                'gallery' => ['enabled' => true, 'label' => 'Gallery'],
                'partnership' => ['enabled' => false, 'label' => 'Partnership'],
                'faq' => ['enabled' => true, 'label' => 'FAQs'],
                'contact' => ['enabled' => true, 'label' => 'Contact'],
            ],
            'about' => [
                'heading' => 'About ' . $this->name,
                'lead' => 'A Purposefully Curated Experience',
                'story' => '',
            ],
            'highlights' => [
                'heading' => 'Highlights',
                'lead' => 'The program at a glance: the people, the sessions and the moments that make this gathering.',
                'stats' => [],
            ],
            'gallery' => [
                'enabled' => true,
                'heading' => 'Moments & Gallery',
                'lead' => 'Capturing the vibrant energy, keynote sessions, and electric connections.',
                'images' => [],
            ],
            'partnership' => [
                'enabled' => false,
                'heading' => 'Partner With Us',
                'lead' => 'Put your brand in front of a purposeful, engaged audience and help shape the experience.',
                'tiers' => [],
            ],
            'contact' => [
                'heading' => 'Get in Touch',
                'lead' => 'Questions about passes, partnerships or the program? Send us a message and our team will reply.',
                'email' => '',
                'phone' => '',
                'address' => '',
            ],
        ];

        $configured = (array) ($this->settings['bespoke'] ?? []);

        return array_replace_recursive($defaults, $configured);
    }

    /**
     * True only for the one organisation the dedicated site serves at "/". Every other organisation keeps its
     * own /{org_slug} URLs even in dedicated mode, so its pages never link into the home organisation's site.
     */
    public function isDedicatedHome(): bool
    {
        return PlatformSetting::isDedicatedMode() && PlatformSetting::getHomeOrgSlug() === $this->slug;
    }

    /**
     * This organisation's public home page.
     */
    public function homeUrl(): string
    {
        return $this->isDedicatedHome() ? url('/') : route('public.tenant.home', ['org_slug' => $this->slug]);
    }

    /**
     * One of this organisation's marketing sub-pages (about, speakers, packages, highlights, gallery, partnership,
     * faq, contact).
     */
    public function pageUrl(string $page): string
    {
        return (
            $this->isDedicatedHome() && Route::has('dedicated.' . $page)
                ? route('dedicated.' . $page)
                : route('public.tenant.page', ['org_slug' => $this->slug, 'page' => $page])
        );
    }

    /**
     * Resolves the navigation links based on bespoke CMS configuration.
     *
     * @return list<array{key: string, label: string, url: string, active: bool}>
     */
    public function bespokeNavLinks(): array
    {
        $settings = $this->bespokeSettings();
        $navConfig = (array) ($settings['nav'] ?? []);
        $links = [];

        foreach ($navConfig as $key => $item) {
            if (!($item['enabled'] ?? true)) {
                continue;
            }

            $label = (string) ($item['label'] ?? ucfirst($key));
            $url = $this->pageUrl((string) $key);

            $links[] = [
                'key' => $key,
                'label' => $label,
                'url' => $url,
                'active' => request()->is('*/page/' . $key) || request()->routeIs('dedicated.' . $key),
            ];
        }

        return $links;
    }
}
