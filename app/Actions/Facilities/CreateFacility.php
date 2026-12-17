<?php

namespace App\Actions\Facilities;

use App\Actions\Catalogues\CreateChargeItem;
use App\Enums\ChargingUnit;
use App\Enums\FacilityBookedBy;
use App\Enums\FacilityKind;
use App\Enums\TransactionCategory;
use App\Models\Facility;
use App\Models\Property;
use App\Models\User;
use App\Services\Onboarding\DerivedTransactionCode;
use Illuminate\Support\Facades\DB;

class CreateFacility
{
    public function __construct(
        private CreateChargeItem $createChargeItem,
        private DerivedTransactionCode $derivedCode,
    ) {}

    /**
     * Add a facility and its own charge item in one transaction, at the end of the list. The charge item takes the
     * facility's name, a code derived from it and the Facility category. It is priced per item, staff can change the
     * price, and it is never added to bookings on its own. A null `default_amount` is "Charge by hand". Logs
     * `facility.created`. Without a `kind`, one booked by person is an activity and one booked by item a facility.
     * Only an activity takes `needs_guide`, `needs_boat` and `needs_van`; a facility always starts without them.
     * See docs/33-facilities/02-facility-settings.md and docs/33-facilities/07-activities.md.
     *
     * @param  array{name: string, booked_by: string, kind?: ?string, capacity: int, default_amount: ?string, rate_basis: string, active: bool, tax_ids?: ?list<int>, private_amount?: ?string, needs_guide?: bool, needs_boat?: bool, needs_van?: bool}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): Facility
    {
        return DB::transaction(function () use ($property, $actor, $attributes): Facility {
            $chargeItem = ($this->createChargeItem)($property, $actor, [
                'name' => $attributes['name'],
                'code' => $this->derivedCode->forName($property, $attributes['name'], 'FACILITY'),
                'category' => TransactionCategory::Facility,
                'default_amount' => $attributes['default_amount'],
                'charging_unit' => ChargingUnit::PerItem,
                'allow_override' => true,
                'auto_add' => false,
                'active' => $attributes['active'],
                'tax_ids' => $attributes['tax_ids'] ?? [],
            ]);

            $kind = $attributes['kind'] ?? FacilityKind::forBookedBy(FacilityBookedBy::from($attributes['booked_by']))->value;
            $isActivity = $kind === FacilityKind::Activity->value;

            $facility = new Facility([
                'name' => $attributes['name'],
                'booked_by' => $attributes['booked_by'],
                'kind' => $kind,
                'needs_guide' => $isActivity && ($attributes['needs_guide'] ?? false),
                'needs_boat' => $isActivity && ($attributes['needs_boat'] ?? false),
                'needs_van' => $isActivity && ($attributes['needs_van'] ?? false),
                'capacity' => $attributes['capacity'],
                'rate_basis' => $attributes['rate_basis'],
                'private_amount' => $attributes['booked_by'] === FacilityBookedBy::Person->value ? ($attributes['private_amount'] ?? null) : null,
                'active' => $attributes['active'],
            ]);
            $facility->property_id = $property->id;
            $facility->charge_item_id = $chargeItem->id;
            $facility->position = ((int) $property->facilities()->max('position')) + 1;
            $facility->save();

            activity()
                ->performedOn($facility)
                ->causedBy($actor)
                ->event('facility.created')
                ->withProperties(['property_id' => $property->id, 'name' => $facility->name])
                ->log('Facility created');

            return $facility;
        });
    }
}
