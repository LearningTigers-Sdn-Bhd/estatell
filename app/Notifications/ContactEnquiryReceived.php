<?php

namespace App\Notifications;

use App\Models\ContactEnquiry;
use App\Models\ContactEnquiryInterest;
use App\Services\Guests\CountryOptions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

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
                __('Property') => $this->plain($enquiry->hotel_name),
                __('Property type') => $enquiry->property_type?->label(),
                __('State / city') => $this->plain($enquiry->location),
                __('Country') => app(CountryOptions::class)->name($enquiry->country_code),
                __('Name') => $this->plain($enquiry->name),
                __('Email') => $this->plain($enquiry->email),
                __('Mobile') => $this->plain($enquiry->phone),
                __('Department') => $enquiry->department?->label(),
                __('Job title') => $this->plain($enquiry->job_title),
                __('Rooms / units') => (string) $enquiry->room_count,
                __('Locations') => $enquiry->location_count === null ? null : (string) $enquiry->location_count,
                __('Interested in') => $enquiry->interests->map(fn (ContactEnquiryInterest $row): string => $row->interest->label())->implode(', '),
                __('Go live') => $enquiry->timeline?->label(),
                __('Current system') => $this->plain($enquiry->current_system),
            ])])
            ->subject(__('New enquiry from :hotel', ['hotel' => $enquiry->hotel_name]))
            ->replyTo($enquiry->email, $enquiry->name)
            ->greeting(__('Hello,'))
            ->line(new HtmlString(__(':name sent an enquiry through the :source website.', ['name' => $this->plain($enquiry->name), 'source' => $enquiry->source->label()])))
            ->lineIf($enquiry->message !== null, $this->plain($enquiry->message))
            ->action(__('Open in admin'), route('admin.enquiries.show', $enquiry));
    }

    /**
     * Anyone can send this form, so its text must not become a link or formatting in the Markdown email.
     */
    private function plain(?string $text): ?HtmlString
    {
        return $text === null ? null : new HtmlString(strtr(e(Str::squish($text)), [
            '\\' => '&#92;',
            '[' => '&#91;',
            ']' => '&#93;',
            '*' => '&#42;',
            '_' => '&#95;',
            '`' => '&#96;',
            '|' => '&#124;',
        ]));
    }
}
