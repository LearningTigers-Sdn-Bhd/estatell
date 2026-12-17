<?php

namespace App\Models;

use App\Enums\RunJobType;
use App\Enums\RunKind;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Database\Factories\TransportRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What runs on one date: one boat, its crew and its time. A departure sailing (`transport_departure_id` set) is the departure
 * on that date; null times use the timetable. The main sailing is the departure's sailing on the date with the lowest id.
 * See docs/24-transportation/07-runs.md.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode Boat for a sailing, Road for a van run.
 * @property CarbonImmutable $date
 * @property RunKind $kind
 * @property int|null $facility_id The activity of an activity trip (kind Activity), else null.
 * @property string|null $slot_starts_at The activity session's start, HH:MM:SS, on an activity trip.
 * @property string|null $slot_ends_at The activity session's end, HH:MM:SS, on an activity trip.
 * @property TransportDirection|null $direction
 * @property int|null $transport_departure_id
 * @property string|null $leaves_at Time of day, HH:MM:SS.
 * @property string|null $arrives_at Time of day, HH:MM:SS.
 * @property string|null $pickup_point
 * @property int|null $vehicle_id
 * @property RunJobType|null $job_type
 * @property string|null $note
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'mode', 'date', 'kind', 'facility_id', 'slot_starts_at', 'slot_ends_at', 'direction', 'transport_departure_id', 'leaves_at', 'arrives_at', 'pickup_point', 'vehicle_id', 'job_type', 'note', 'cancelled_at', 'cancelled_by', 'done_at', 'done_by'])]
class TransportRun extends Model
{
    /** @use HasFactory<TransportRunFactory> */
    use HasFactory;

    protected $table = 'transport_runs';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'date' => 'immutable_date',
            'kind' => RunKind::class,
            'direction' => TransportDirection::class,
            'job_type' => RunJobType::class,
            'cancelled_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** @return BelongsTo<TransportDeparture, $this> */
    public function boatDeparture(): BelongsTo
    {
        return $this->belongsTo(TransportDeparture::class, 'transport_departure_id');
    }

    /** @return BelongsTo<TransportVehicle, $this> */
    public function boat(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'vehicle_id');
    }

    /** @return BelongsTo<TransportVehicle, $this> The same vehicle as `boat()`, named for van runs. */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'vehicle_id');
    }

    /** @return HasMany<UnitTransportLeg, $this> The road legs on this van run. */
    public function transfers(): HasMany
    {
        return $this->hasMany(UnitTransportLeg::class)->where('unit_transport_legs.mode', TransportMode::Road->value);
    }

    /**
     * The crew of this sailing: one member is in charge (`pivot->in_charge`), the rest are assistants.
     *
     * @return BelongsToMany<TransportCrewMember, $this>
     */
    public function crew(): BelongsToMany
    {
        // Deleted crew stay on the trips they worked.
        return $this->belongsToMany(TransportCrewMember::class, 'transport_run_crew', 'transport_run_id', 'transport_crew_id')
            ->withTrashed()
            ->withPivot('in_charge')
            ->withTimestamps()
            ->orderByDesc('transport_run_crew.in_charge')
            ->orderBy('transport_crew.name');
    }

    /** @return HasMany<UnitTransportLeg, $this> The boat legs moved to this sailing. Legs with no sailing are not in it. */
    public function trips(): HasMany
    {
        return $this->hasMany(UnitTransportLeg::class)->where('unit_transport_legs.mode', TransportMode::Boat->value);
    }

    /**
     * Runs of one mode. Boat screens must use it: a van run is also a guest run with no departure, like an extra trip.
     *
     * @param  Builder<TransportRun>  $query
     */
    public function scopeOfMode(Builder $query, TransportMode $mode): void
    {
        $query->where('transport_runs.mode', $mode->value);
    }

    /** @param Builder<TransportRun> $query */
    public function scopeNotCancelled(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }
}
