<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Services\Media\ImagePreset;
use App\Support\MediaUrl;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property string|null $banner_path
 * @property string|null $venue
 * @property CarbonImmutable $start_at
 * @property CarbonImmutable $end_at
 * @property string $status
 * @property bool $is_public
 * @property array<string, mixed>|null $customization
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_message
 * @property bool $donations_enabled
 * @property string|null $donation_paystack_subaccount_code
 * @property string|null $donation_sms_template
 * @property int|null $donation_min_amount
 * @property array<int, mixed>|null $donation_suggested_amounts
 * @property int|null $donation_goal_amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Organization $organization
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TicketType> $ticketTypes
 */
class Event extends Model
{
    use BelongsToOrganization;
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected static function newFactory(): EventFactory
    {
        return EventFactory::new();
    }

    protected $fillable = [
        'organization_id',
        'title',
        'slug',
        'description',
        'banner_path',
        'venue',
        'start_at',
        'end_at',
        'status',
        'is_public',
        'customization',
        'sms_pay_later_template',
        'sms_paid_template',
        'pay_later_enabled',
        'donations_enabled',
        'donation_paystack_subaccount_code',
        'donation_sms_template',
        'donation_min_amount',
        'donation_suggested_amounts',
        'donation_goal_amount',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'is_public' => 'boolean',
            'customization' => 'array',
            'pay_later_enabled' => 'boolean',
            'donations_enabled' => 'boolean',
            'donation_min_amount' => 'integer',
            'donation_suggested_amounts' => 'array',
            'donation_goal_amount' => 'integer',
            'archived_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Why no pass may be sold now, online or at the cash desk, or null when sales are open.
     */
    public function salesClosedReason(): ?string
    {
        return match (true) {
            !$this->organization->isActive() => 'Sales are closed because this organisation is unavailable.',
            $this->isCancelled() => 'This event has been cancelled, so sales are closed.',
            $this->isArchived() => 'This event is archived, so sales are closed.',
            default => null,
        };
    }

    public function allowsPayLater(): bool
    {
        $this->loadMissing('organization');

        return (bool) $this->pay_later_enabled && (bool) $this->organization->pay_later_enabled;
    }

    public function minimumDonationPesewas(): int
    {
        return $this->donation_min_amount !== null ? max(1, $this->donation_min_amount) : 100;
    }

    /**
     * Suggested chip amounts in pesewas, converted from the admin's GHS presets.
     *
     * @return list<int>
     */
    public function suggestedDonationAmountsPesewas(): array
    {
        $amounts = is_array($this->donation_suggested_amounts) && $this->donation_suggested_amounts !== []
            ? $this->donation_suggested_amounts
            : [20, 50, 100, 200];

        return array_values(array_map(static fn(mixed $amount): int => max(
            1,
            (int) round((float) $amount * 100),
        ), $amounts));
    }

    /**
     * @return HasMany<Donation, $this>
     */
    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * Events the public may see: published and not archived. Use as ->where(Event::publiclyVisible(...)).
     *
     * @param Builder<self> $query
     */
    public static function publiclyVisible(Builder $query): void
    {
        $query->where('status', 'published')->whereNull('archived_at');
    }

    /**
     * Events listed on the public site and in the directory: publicly visible, not cancelled, of an active
     * organisation. A cancelled event's own page stays reachable, to tell buyers it was cancelled. Use as ->where(Event::listedPublicly(...)).
     *
     * @param Builder<self> $query
     */
    public static function listedPublicly(Builder $query): void
    {
        self::publiclyVisible($query);
        $query->whereNull('cancelled_at')->whereIn('organization_id', Organization::activeIds());
    }

    /**
     * @return HasMany<TicketType, $this>
     */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    /**
     * @return HasMany<EventSpeaker, $this>
     */
    public function speakers(): HasMany
    {
        return $this->hasMany(EventSpeaker::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<EventSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(EventSchedule::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<EventFaq, $this>
     */
    public function faqs(): HasMany
    {
        return $this->hasMany(EventFaq::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<EventFormField, $this>
     */
    public function formFields(): HasMany
    {
        return $this->hasMany(EventFormField::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<EventFormSection, $this>
     */
    public function formSections(): HasMany
    {
        return $this->hasMany(EventFormSection::class)->orderBy('sort_order');
    }

    /**
     * Per-zone venue and schedule for this event.
     *
     * @return HasMany<EventZone, $this>
     */
    public function zones(): HasMany
    {
        return $this->hasMany(EventZone::class);
    }

    /**
     * The banner's URL at a preset size ("hero" or "card"; Cloudinary scales it, never up). For a srcset, render
     * <x-media-image :value="$event->banner_path"> instead.
     */
    public function bannerUrl(ImagePreset|string $size = ImagePreset::Hero): ?string
    {
        return MediaUrl::resolve($this->banner_path, $size);
    }
}
