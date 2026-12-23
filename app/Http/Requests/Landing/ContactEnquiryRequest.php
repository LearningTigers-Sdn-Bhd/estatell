<?php

namespace App\Http\Requests\Landing;

use App\Enums\ContactEnquiryDepartment;
use App\Enums\ContactEnquiryInterest;
use App\Enums\ContactEnquiryPropertyType;
use App\Enums\ContactEnquiryTimeline;
use App\Services\Guests\CountryOptions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The enquiry form on the Estatell contact page and on the NoddingGate website. `website` is a honeypot: people never see it, bots fill it.
 */
class ContactEnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'hotel_name' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s\-()]{5,}$/'],
            'department' => ['required', Rule::enum(ContactEnquiryDepartment::class)],
            'job_title' => ['required', 'string', 'max:120'],
            'interests' => ['required', 'array', 'list'],
            'interests.*' => ['distinct', Rule::enum(ContactEnquiryInterest::class)],
            'property_type' => ['required', Rule::enum(ContactEnquiryPropertyType::class)],
            'room_count' => ['required', 'integer', 'min:1', 'max:9999'],
            'location_count' => ['required', 'integer', 'min:1', 'max:9999'],
            'country_code' => ['required', Rule::in(app(CountryOptions::class)->codes())],
            'location' => ['nullable', 'string', 'max:255'],
            'timeline' => ['nullable', Rule::enum(ContactEnquiryTimeline::class)],
            'current_system' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'website' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'hotel_name' => __('property name'),
            'country_code' => __('country'),
            'room_count' => __('number of rooms / units'),
            'location_count' => __('number of locations'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'interests.required' => __('Pick at least one.'),
            'phone.regex' => __('Enter a valid mobile number, for example +6012 345 6789.'),
            'website.prohibited' => __('We could not send your enquiry. Please try again.'),
        ];
    }
}
