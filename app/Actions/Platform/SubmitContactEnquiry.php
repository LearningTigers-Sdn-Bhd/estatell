<?php

namespace App\Actions\Platform;

use App\Enums\ContactEnquirySource;
use App\Enums\ContactEnquiryStatus;
use App\Models\ContactEnquiry;
use App\Notifications\ContactEnquiryReceived;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SubmitContactEnquiry
{
    /**
     * Save an enquiry from a public form, then tell the sales inbox. The enquiry is saved first, so a failed
     * email loses nothing.
     *
     * @param  array<string, mixed>  $data  The validated fields of ContactEnquiryRequest, without the honeypot.
     */
    public function __invoke(array $data, ContactEnquirySource $source): ContactEnquiry
    {
        $enquiry = DB::transaction(function () use ($data, $source): ContactEnquiry {
            $enquiry = ContactEnquiry::query()->create([
                ...Arr::except($data, 'interests'),
                'source' => $source,
                'status' => ContactEnquiryStatus::New,
            ]);

            $enquiry->interests()->createMany(array_map(fn (string $interest): array => ['interest' => $interest], $data['interests']));

            return $enquiry;
        });

        Notification::route('mail', (string) config('estatell.contact_notify_email'))
            ->notify(new ContactEnquiryReceived($enquiry));

        return $enquiry;
    }
}
