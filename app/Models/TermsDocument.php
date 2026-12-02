<?php

namespace App\Models;

use App\Enums\TermsDocumentKind;
use Carbon\CarbonImmutable;
use Database\Factories\TermsDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of registration terms or a confirmation letter. Its text lives in versions, one line per language.
 *
 * @property int $id
 * @property int $property_id
 * @property TermsDocumentKind $kind
 * @property string $name
 * @property bool $is_default
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int $room_types_count Set by withCount() on the kind's room types relation.
 */
#[Fillable(['kind', 'name', 'is_default'])]
class TermsDocument extends Model
{
    /** @use HasFactory<TermsDocumentFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => TermsDocumentKind::class,
            'is_default' => 'boolean',
        ];
    }

    /** @param  Builder<TermsDocument>  $query */
    public function scopeOfKind(Builder $query, TermsDocumentKind $kind): void
    {
        $query->where('kind', $kind->value);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<RegistrationCardTerms, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(RegistrationCardTerms::class);
    }

    /**
     * The room types that sign these terms.
     *
     * @return HasMany<RoomType, $this>
     */
    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    /**
     * The room types that print this confirmation letter.
     *
     * @return HasMany<RoomType, $this>
     */
    public function letterRoomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class, 'letter_document_id');
    }
}
