<?php

namespace App\Actions\Pos;

use App\Models\PosSupplier;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Create or update an ingredient supplier for a property. Names are unique per property (case-insensitive).
 */
class SavePosSupplier
{
    public function __invoke(
        User $actor,
        Property $property,
        string $name,
        ?string $contactName = null,
        ?string $email = null,
        ?string $phone = null,
        ?string $notes = null,
        bool $active = true,
        ?PosSupplier $supplier = null,
    ): PosActionResult {
        return DB::transaction(function () use ($actor, $property, $name, $contactName, $email, $phone, $notes, $active, $supplier): PosActionResult {
            if ($supplier !== null && $supplier->property_id !== $property->id) {
                return PosActionResult::refused('supplier_invalid');
            }

            $cleanName = trim($name);

            if ($cleanName === '') {
                return PosActionResult::refused('supplier_invalid');
            }

            $duplicate = PosSupplier::query()
                ->where('property_id', $property->id)
                ->whereRaw('lower(name) = lower(?)', [$cleanName])
                ->when($supplier !== null, fn ($query) => $query->whereKeyNot($supplier->id))
                ->exists();

            if ($duplicate) {
                return PosActionResult::refused('supplier_name_taken');
            }

            $model = $supplier ?? new PosSupplier;
            $model->property_id = $property->id;
            $model->fill([
                'name' => $cleanName,
                'contact_name' => $contactName === null || trim($contactName) === '' ? null : trim($contactName),
                'email' => $email === null || trim($email) === '' ? null : trim($email),
                'phone' => $phone === null || trim($phone) === '' ? null : trim($phone),
                'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
                'active' => $active,
            ])->save();

            activity()->performedOn($model)->causedBy($actor)
                ->event($supplier === null ? 'pos.supplier_created' : 'pos.supplier_updated')
                ->withProperties(['property_id' => $property->id, 'name' => $model->name])
                ->log('POS supplier saved');

            return PosActionResult::saved($model);
        });
    }
}
