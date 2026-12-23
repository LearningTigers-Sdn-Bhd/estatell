<?php

namespace App\Http\Controllers\Api;

use App\Actions\Platform\SubmitContactEnquiry;
use App\Enums\ContactEnquirySource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landing\ContactEnquiryRequest;
use Illuminate\Http\JsonResponse;

/**
 * Takes enquiries from the form on noddinggate.com. See docs/01-platform/08-contact-enquiries.md.
 */
class NoddingGateEnquiryController extends Controller
{
    public function __invoke(ContactEnquiryRequest $request, SubmitContactEnquiry $submitContactEnquiry): JsonResponse
    {
        $submitContactEnquiry($request->safe()->except('website'), ContactEnquirySource::NoddingGate);

        return response()->json(['message' => __('Enquiry received.')], 201);
    }
}
