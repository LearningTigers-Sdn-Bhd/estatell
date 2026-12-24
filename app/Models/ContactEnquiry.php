<?php

namespace App\Models;

use App\Enums\ContactEnquiryDepartment;
use App\Enums\ContactEnquiryPropertyType;
use App\Enums\ContactEnquirySource;
use App\Enums\ContactEnquiryStatus;
use App\Enums\ContactEnquiryTimeline;
use Carbon\CarbonImmutable;
use Database\Factories\ContactEnquiryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One enquiry from the Estatell or NoddingGate website. See docs/01-platform/08-contact-enquiries.md.
 *
 * @property int $id
 * @property string $hotel_name
 * @property string|null $location
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property int $room_count
 * @property string|null $message
 * @property ContactEnquirySource $source
 * @property ContactEnquiryDepartment|null $department
 * @property string|null $job_title
 * @property ContactEnquiryPropertyType|null $property_type
 * @property int|null $location_count
 * @property string|null $country_code
 * @property ContactEnquiryTimeline|null $timeline
 * @property string|null $current_system
 * @property ContactEnquiryStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['hotel_name', 'location', 'name', 'email', 'phone', 'room_count', 'message', 'status', 'source', 'department', 'job_title', 'property_type', 'location_count', 'country_code', 'timeline', 'current_system'])]
class ContactEnquiry extends Model
{
    /** @use HasFactory<ContactEnquiryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContactEnquiryStatus::class,
            'room_count' => 'integer',
            'source' => ContactEnquirySource::class,
            'department' => ContactEnquiryDepartment::class,
            'property_type' => ContactEnquiryPropertyType::class,
            'location_count' => 'integer',
            'timeline' => ContactEnquiryTimeline::class,
        ];
    }

    /**
     * @return HasMany<ContactEnquiryInterest, $this>
     */
    public function interests(): HasMany
    {
        return $this->hasMany(ContactEnquiryInterest::class);
    }
}
