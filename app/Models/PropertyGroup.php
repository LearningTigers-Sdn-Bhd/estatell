<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PropertyGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Properties run by one business (Tanini: Sepilok and Kinabatangan). Staff can be given access to the other properties
 * of their home property's group. Companies stay per property. Platform admins create groups.
 * See docs/03-staff/04-property-groups.md.
 *
 * @property int $id
 * @property string $name
 * @property bool $share_guest_profiles Linked guests of the group's properties keep the same details. See docs/11-guests/06-shared-profiles.md.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'share_guest_profiles'])]
class PropertyGroup extends Model
{
    /** @use HasFactory<PropertyGroupFactory> */
    use HasFactory;

    /**
     * As the column default, so a group just created has it without a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'share_guest_profiles' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'share_guest_profiles' => 'boolean',
        ];
    }

    /** @return HasMany<Property, $this> */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }
}
