<?php

namespace App\Data\Platform;

use App\Data\Shared\BadgeData;
use App\Models\ContactEnquiry;
use App\Models\ContactEnquiryInterest;
use App\Services\Guests\CountryOptions;
use Spatie\LaravelData\Data;

class AdminContactEnquiryRowData extends Data
{
    /**
     * @param  list<string>  $interests
     */
    public function __construct(
        public int $id,
        public string $receivedAt,
        public string $hotelName,
        public ?string $location,
        public string $name,
        public string $email,
        public string $phone,
        public int $roomCount,
        public ?string $message,
        public BadgeData $status,
        public BadgeData $source,
        public ?string $department,
        public ?string $jobTitle,
        public ?string $propertyType,
        public ?int $locationCount,
        public ?string $country,
        public ?string $timeline,
        public ?string $currentSystem,
        public array $interests,
    ) {}

    public static function fromModel(ContactEnquiry $enquiry): self
    {
        return new self(
            id: $enquiry->id,
            receivedAt: $enquiry->created_at?->format('Y-m-d H:i') ?? '',
            hotelName: $enquiry->hotel_name,
            location: $enquiry->location,
            name: $enquiry->name,
            email: $enquiry->email,
            phone: $enquiry->phone,
            roomCount: $enquiry->room_count,
            message: $enquiry->message,
            status: BadgeData::fromContactEnquiryStatus($enquiry->status),
            source: BadgeData::fromContactEnquirySource($enquiry->source),
            department: $enquiry->department?->label(),
            jobTitle: $enquiry->job_title,
            propertyType: $enquiry->property_type?->label(),
            locationCount: $enquiry->location_count,
            country: app(CountryOptions::class)->name($enquiry->country_code),
            timeline: $enquiry->timeline?->label(),
            currentSystem: $enquiry->current_system,
            interests: array_values($enquiry->interests->map(fn (ContactEnquiryInterest $row): string => $row->interest->label())->all()),
        );
    }
}
