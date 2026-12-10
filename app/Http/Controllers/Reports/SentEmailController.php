<?php

namespace App\Http\Controllers\Reports;

use App\Data\Notifications\GuestEmailCopyData;
use App\Data\Notifications\GuestEmailSendRowData;
use App\Enums\GuestEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SentEmailRequest;
use App\Models\Property;
use App\Services\Notifications\SentGuestEmails;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class SentEmailController extends Controller
{
    /**
     * Log › Sent emails: every guest email of the property, newest first, with search and filters in the URL.
     * `copy` is an optional prop with one email as the guest got it (`?copy=` its id), read when its Sheet opens.
     * See docs/38-guest-emails/04-sent-emails.md#log--sent-emails.
     */
    public function __invoke(SentEmailRequest $request, Property $property, SentGuestEmails $sentEmails): Response
    {
        return Inertia::render('reports/sent-emails', [
            'emails' => GuestEmailSendRowData::collect($sentEmails->paginate($property, $request), PaginatedDataCollection::class),
            'filters' => [
                'search' => $request->string('filter.search')->toString(),
                'status' => $request->string('filter.status')->toString(),
                'email' => $request->string('filter.email')->toString(),
                'from' => $request->string('filter.from')->toString(),
                'to' => $request->string('filter.to')->toString(),
            ],
            'sort' => $request->string('sort', '-sent_at')->toString(),
            'statuses' => $sentEmails->statusOptions(),
            'emailOptions' => GuestEmail::options(),
            'copy' => Inertia::optional(fn (): ?GuestEmailCopyData => $sentEmails->copy($property, $request->integer('copy'))),
        ]);
    }
}
