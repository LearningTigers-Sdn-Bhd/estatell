<?php

namespace App\Notifications;

use App\Models\ContactEnquiry;
use App\Models\ContactEnquiryInterest;
use App\Services\Guests\CountryOptions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContactEnquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ContactEnquiry $enquiry)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $enquiry = $this->enquiry;

        return (new MailMessage)
            ->markdown('notifications::email', ['mailTitle' => __('New enquiry from :source', ['source' => $enquiry->source->label()]), 'mailDetails' => array_filter([
                __('Source') => $enquiry->source->label(),
                __('Property') => $enquiry->hotel_name,
                __('Property type') => $enquiry->property_type?->label(),
                __('State / city') => $enquiry->location,
                __('Country') => app(CountryOptions::class)->name($enquiry->country_code),
                __('Name') => $enquiry->name,
                __('Email') => $enquiry->email,
                __('Mobile') => $enquiry->phone,
                __('Department') => $enquiry->department?->label(),
                __('Job title') => $enquiry->job_title,
                __('Rooms / units') => (string) $enquiry->room_count,
                __('Locations') => $enquiry->location_count === null ? null : (string) $enquiry->location_count,
                __('Interested in') => $enquiry->interests->map(fn (ContactEnquiryInterest $row): string => $row->interest->label())->implode(', '),
                __('Go live') => $enquiry->timeline?->label(),
                __('Current system') => $enquiry->current_system,
            ])])
            ->subject(__('New enquiry from :hotel', ['hotel' => $enquiry->hotel_name]))
            ->replyTo($enquiry->email, $enquiry->name)
            ->greeting(__('Hello,'))
            ->line(__(':name sent an enquiry through the :source website.', ['name' => $enquiry->name, 'source' => $enquiry->source->label()]))
            ->lineIf($enquiry->message !== null, $enquiry->message)
            ->action(__('Open in admin'), route('admin.enquiries.show', $enquiry));
    }
}
