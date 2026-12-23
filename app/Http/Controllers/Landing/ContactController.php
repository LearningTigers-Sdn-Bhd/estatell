<?php

namespace App\Http\Controllers\Landing;

use App\Actions\Platform\SubmitContactEnquiry;
use App\Enums\ContactEnquiryDepartment;
use App\Enums\ContactEnquiryInterest;
use App\Enums\ContactEnquiryPropertyType;
use App\Enums\ContactEnquirySource;
use App\Enums\ContactEnquiryTimeline;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landing\ContactEnquiryRequest;
use App\Services\Guests\CountryOptions;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function show(CountryOptions $countries): Response
    {
        return Inertia::render('contact', [
            'sent' => (bool) session()->pull('contact_sent', false),
            'departments' => ContactEnquiryDepartment::options(),
            'interests' => ContactEnquiryInterest::options(),
            'propertyTypes' => ContactEnquiryPropertyType::options(),
            'timelines' => ContactEnquiryTimeline::options(),
            'countries' => $countries->optionsWithMalaysiaFirst(),
        ]);
    }

    public function store(ContactEnquiryRequest $request, SubmitContactEnquiry $submitContactEnquiry): RedirectResponse
    {
        $submitContactEnquiry($request->safe()->except('website'), ContactEnquirySource::Estatell);

        return to_route('contact')->with('contact_sent', true);
    }
}
