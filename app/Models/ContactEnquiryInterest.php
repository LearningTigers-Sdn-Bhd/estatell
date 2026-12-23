<?php

namespace App\Models;

use App\Enums\ContactEnquiryInterest as Interest;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing an enquiry asks a quote for. See docs/01-platform/08-contact-enquiries.md.
 *
 * @property int $id
 * @property int $contact_enquiry_id
 * @property Interest $interest
 */
#[Fillable(['interest'])]
class ContactEnquiryInterest extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['interest' => Interest::class];
    }
}
