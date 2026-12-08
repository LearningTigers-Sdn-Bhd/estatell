<?php

namespace App\Models;

use App\Enums\BuiltinReservationView;
use App\Enums\PageOrientation;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationViewIcon;
use App\Enums\ReservationViewRule;
use Carbon\CarbonImmutable;
use Database\Factories\ReservationViewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A saved view of the reservations list, shared by every user of the property: a tab with a rule, filters, relative
 * dates, a sort and a grouping. A built-in view (`builtin_key`) has a row only once the property edits or hides it. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 *
 * @property int $id
 * @property int $property_id
 * @property BuiltinReservationView|null $builtin_key Null for a custom view.
 * @property string $name
 * @property ReservationViewIcon $icon
 * @property int $position
 * @property bool $is_hidden
 * @property ReservationViewRule $rule
 * @property int|null $date_offset_days Days after the business date the dates start. Null means all dates.
 * @property int|null $date_span_days How many days the dates cover. Null means open-ended.
 * @property bool $shows_everyone Everyone instead of To do, for the Arrivals and Departures rules.
 * @property string $sort A list sort name, with a leading `-` for descending.
 * @property ReservationGrouping $group_by The field that heads the list.
 * @property PageOrientation|null $orientation The paper orientation of the view's own fields. Null means it has none and follows the property's.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['builtin_key', 'name', 'icon', 'position', 'is_hidden', 'rule', 'date_offset_days', 'date_span_days', 'shows_everyone', 'sort', 'group_by', 'orientation'])]
class ReservationView extends Model
{
    /** @use HasFactory<ReservationViewFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'builtin_key' => BuiltinReservationView::class,
            'icon' => ReservationViewIcon::class,
            'position' => 'integer',
            'is_hidden' => 'boolean',
            'rule' => ReservationViewRule::class,
            'date_offset_days' => 'integer',
            'date_span_days' => 'integer',
            'shows_everyone' => 'boolean',
            'group_by' => ReservationGrouping::class,
            'orientation' => PageOrientation::class,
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
     * The booking sources the view keeps: a reservation from any of them. None keeps every source. Deleted sources
     * count, so a view never widens when one is deleted.
     *
     * @return BelongsToMany<BookingSource, $this>
     */
    public function bookingSources(): BelongsToMany
    {
        return $this->belongsToMany(BookingSource::class, 'reservation_view_booking_sources')->withTrashed();
    }

    /**
     * The statuses the view keeps. None keeps every status.
     *
     * @return HasMany<ReservationViewStatus, $this>
     */
    public function statuses(): HasMany
    {
        return $this->hasMany(ReservationViewStatus::class);
    }

    /**
     * The companies the view keeps. None keeps every reservation.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'reservation_view_companies');
    }

    /**
     * The sales people the view keeps. None keeps every reservation.
     *
     * @return BelongsToMany<User, $this>
     */
    public function salesPeople(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'reservation_view_sales_people', relatedPivotKey: 'sales_person_id');
    }

    /**
     * The market segments the view keeps, deleted ones included. None keeps every reservation.
     *
     * @return BelongsToMany<MarketSegment, $this>
     */
    public function marketSegments(): BelongsToMany
    {
        return $this->belongsToMany(MarketSegment::class, 'reservation_view_market_segments')->withTrashed();
    }

    /**
     * The remark kinds the view keeps: a reservation with any of them. None keeps every reservation.
     *
     * @return HasMany<ReservationViewRemarkKind, $this>
     */
    public function remarkKinds(): HasMany
    {
        return $this->hasMany(ReservationViewRemarkKind::class);
    }

    /**
     * The view's own fields in order. None means it follows the property's.
     *
     * @return HasMany<ReservationViewColumn, $this>
     */
    public function columns(): HasMany
    {
        return $this->hasMany(ReservationViewColumn::class)->orderBy('position');
    }
}
