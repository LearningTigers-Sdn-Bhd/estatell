<?php

namespace App\Models;

use App\Enums\CompanyAccess;
use App\Enums\CompanyRateMarket;
use App\Enums\EarlyDeparturePolicy;
use App\Enums\PackageDropOutPricing;
use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Enums\RateDerivation;
use Carbon\CarbonImmutable;
use Database\Factories\RatePlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How room types are priced and sold, such as Basic Rate or Breakfast. It holds no prices; those live in daily rates.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string|null $description
 * @property PricingBasis $pricing_basis
 * @property int|null $fixed_nights
 * @property PackageUnit|null $package_unit
 * @property int|null $extra_night_rate_plan_id A package's plan for nights added beyond the package to a room.
 * @property int|null $extra_bed_night_rate_plan_id A package's plan for nights added beyond the package to a dorm bed.
 * @property int|null $tour_facility_id A day package's facility: the boat or van whose places a tour takes.
 * @property PackageDropOutPricing|null $drop_out_pricing A package's price when guests drop out; null keeps the price.
 * @property string $extra_adult_amount
 * @property string $extra_child_amount
 * @property string $single_supplement
 * @property string|null $single_supplement_percent A per-guest package's single supplement as a percent of the adult price; replaces `single_supplement` when set.
 * @property string|null $bed_single_supplement_percent A per-guest package's supplement for one guest alone in a dorm bed, as a percent of the bed price.
 * @property bool $child_with_one_adult_pays_adult A per-guest package: one adult with a child, the child pays the adult price.
 * @property bool $split_policy_fees A package with price parts: its cancellation, no-show and early departure fees split as its price does. Off taxes the whole fee on the policy's code.
 * @property int|null $parent_rate_plan_id
 * @property RateDerivation|null $derivation
 * @property string|null $derivation_value
 * @property int|null $day_use_min_hours
 * @property int|null $day_use_max_hours
 * @property string|null $day_use_from
 * @property string|null $day_use_until
 * @property EarlyDeparturePolicy $early_departure_policy
 * @property CompanyAccess $company_access
 * @property bool $company_at_desk
 * @property bool $company_in_portal
 * @property bool $bookable_online
 * @property bool $is_complimentary The room is given free; see docs/22-reports/04-history-and-forecast.md.
 * @property CompanyRateMarket $company_market
 * @property int|null $min_rooms The fewest rooms a booking needs to use this plan (FIT/GROUP rates). Null: no limit.
 * @property int|null $max_rooms The most rooms a booking can have to use this plan. Null: no limit.
 * @property int|null $group_rate_plan_id The plan a booking with more than `max_rooms` rooms switches to (a FIT rate's group rate).
 * @property bool $needs_child_price_review
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read RatePlan|null $parent
 */
#[Fillable([
    'name', 'description', 'is_complimentary', 'pricing_basis', 'fixed_nights', 'package_unit', 'extra_night_rate_plan_id', 'extra_bed_night_rate_plan_id', 'drop_out_pricing', 'tour_facility_id', 'day_use_min_hours', 'day_use_max_hours', 'day_use_from', 'day_use_until', 'extra_adult_amount', 'extra_child_amount', 'single_supplement', 'single_supplement_percent', 'bed_single_supplement_percent', 'child_with_one_adult_pays_adult', 'split_policy_fees', 'min_rooms', 'max_rooms', 'group_rate_plan_id',
    'parent_rate_plan_id', 'derivation', 'derivation_value', 'early_departure_policy', 'needs_child_price_review', 'position', 'archived_at',
])]
class RatePlan extends Model
{
    /** @use HasFactory<RatePlanFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'pricing_basis' => PricingBasis::class,
            'fixed_nights' => 'integer',
            'package_unit' => PackageUnit::class,
            'drop_out_pricing' => PackageDropOutPricing::class,
            'day_use_min_hours' => 'integer',
            'day_use_max_hours' => 'integer',
            'derivation' => RateDerivation::class,
            'derivation_value' => 'decimal:2',
            'early_departure_policy' => EarlyDeparturePolicy::class,
            'company_access' => CompanyAccess::class,
            'company_at_desk' => 'boolean',
            'company_in_portal' => 'boolean',
            'bookable_online' => 'boolean',
            'is_complimentary' => 'boolean',
            'company_market' => CompanyRateMarket::class,
            'min_rooms' => 'integer',
            'max_rooms' => 'integer',
            'group_rate_plan_id' => 'integer',
            'extra_adult_amount' => 'decimal:2',
            'extra_child_amount' => 'decimal:2',
            'single_supplement' => 'decimal:2',
            'single_supplement_percent' => 'decimal:2',
            'bed_single_supplement_percent' => 'decimal:2',
            'child_with_one_adult_pays_adult' => 'boolean',
            'split_policy_fees' => 'boolean',
            'needs_child_price_review' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * A day package's facility, whose places a tour booking takes.
     *
     * @return BelongsTo<Facility, $this>
     */
    public function tourFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'tour_facility_id');
    }

    /**
     * A package's plan for nights added beyond the package.
     *
     * @return BelongsTo<RatePlan, $this>
     */
    public function extraNightRatePlan(): BelongsTo
    {
        return $this->belongsTo(self::class, 'extra_night_rate_plan_id');
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_rate_plan_id');
    }

    /**
     * @return HasMany<RatePlan, $this>
     */
    public function derivedPlans(): HasMany
    {
        return $this->hasMany(self::class, 'parent_rate_plan_id');
    }

    /**
     * The companies listed on the plan, with their Front desk (`at_desk`) and Portal (`in_portal`) switches. They apply
     * when `company_access` is Selected.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_rate_plans')->withPivot(['at_desk', 'in_portal'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<RoomType, $this>
     */
    public function roomTypes(): BelongsToMany
    {
        return $this->belongsToMany(RoomType::class, 'rate_plan_room_types')->withTimestamps();
    }

    /**
     * @return HasMany<RatePlanChildPrice, $this>
     */
    public function childPrices(): HasMany
    {
        return $this->hasMany(RatePlanChildPrice::class);
    }

    /**
     * @return HasMany<RatePlanStayDiscount, $this>
     */
    public function stayDiscounts(): HasMany
    {
        return $this->hasMany(RatePlanStayDiscount::class);
    }

    /**
     * A package's suggested itinerary across lodges, in order. See docs/09-packages/04-cross-property-packages.md.
     *
     * @return HasMany<RatePlanPackageLeg, $this>
     */
    public function packageLegs(): HasMany
    {
        return $this->hasMany(RatePlanPackageLeg::class)->orderBy('leg_order');
    }

    /**
     * The activities the plan suggests on the booking form. See docs/09-packages/03-package-activities.md.
     *
     * @return HasMany<RatePlanActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(RatePlanActivity::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<RatePlanInclusion, $this>
     */
    public function inclusions(): HasMany
    {
        return $this->hasMany(RatePlanInclusion::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The parts of a package's price that are charged on their own item.
     *
     * @return HasMany<RatePlanPart, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(RatePlanPart::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<PackagePrice, $this>
     */
    public function packagePrices(): HasMany
    {
        return $this->hasMany(PackagePrice::class)->orderBy('room_type_id')->orderBy('arrival_from');
    }

    /**
     * @return HasMany<RatePlanArrivalWeekday, $this>
     */
    public function arrivalWeekdays(): HasMany
    {
        return $this->hasMany(RatePlanArrivalWeekday::class);
    }

    /**
     * @return HasMany<Rate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(Rate::class);
    }

    /**
     * @param  Builder<RatePlan>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Plans that price children by age group: per-guest plans and per-guest packages.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeUsingChildPrices(Builder $query): void
    {
        $query->where(fn (Builder $plans) => $plans
            ->where('pricing_basis', PricingBasis::PerGuest)
            ->orWhere(fn (Builder $packages) => $packages
                ->where('pricing_basis', PricingBasis::Package)
                ->where('package_unit', PackageUnit::PerGuest)));
    }

    /**
     * Plans that sell nights. A Day use plan sells hours and a day package (a tour) sells a day, so both are left out.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeNightly(Builder $query): void
    {
        $query->where('pricing_basis', '<>', PricingBasis::DayUse)->forStays();
    }

    /**
     * Plans that can be sold on the booking website: active, nightly and open to everyone.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeOfferableOnline(Builder $query): void
    {
        $query->active()->nightly()->where('company_access', CompanyAccess::Everyone);
    }

    /**
     * Plans guests can book on the booking website now: offerable and switched on.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeBookableOnline(Builder $query): void
    {
        $query->offerableOnline()->where('bookable_online', true);
    }

    /**
     * Plans that sell stays: every plan but a day package (a package of 0 nights, a day tour). The booking form, the
     * package page, the website, the agent portal and the channels offer only these.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeForStays(Builder $query): void
    {
        $query->where(fn (Builder $plans) => $plans->whereNull('fixed_nights')->orWhere('fixed_nights', '>', 0));
    }

    /**
     * Day packages: packages of 0 nights, sold as tours on a non-room reservation or a guest's reservation.
     *
     * @param  Builder<RatePlan>  $query
     */
    public function scopeDayPackages(Builder $query): void
    {
        $query->where('pricing_basis', PricingBasis::Package)->where('fixed_nights', 0);
    }

    /**
     * @param  Builder<RatePlan>  $query
     */
    public function scopeDayUse(Builder $query): void
    {
        $query->where('pricing_basis', PricingBasis::DayUse);
    }

    /**
     * @param  Builder<RatePlan>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
