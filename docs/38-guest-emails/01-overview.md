# Guest emails overview

> **Planned on 2026-12-09.** Branch `feat/guest-emails`, one branch and one PR. The build order is in the [build plan](09-build-plan.md) and in [checklist.md](../checklist.md#38-guest-emails).

## Purpose

Let a property email its guests in its own words: write emails, send them from a booking, see what was sent, and let emails go out on their own (for example "7 days before arrival, if a balance is due"). NLT Tanini asked for it, coming from Bookinglayer, mainly for cut-off date reminders and a record of sent emails.

Guest addresses are typed by hotels, so some bounce. Bounces must never stop Estatell's own mail (password resets, night audit). The work has two parts:

| Part                   | Covers                                                                                                                                 |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| **A. The feature**     | Custom emails, Send email on a reservation, the Emails tab, Log › Sent emails, automatic emails, sender settings, white label, billing |
| **B. Delivery safety** | Guest mail on its own MillionSend team and subdomain, the address check, the auto-pause per property, handling MillionSend pauses      |

## Decisions

| Area                 | Decision                                                                                                                                    |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Who turns it on      | A platform admin, with the `GuestEmailPlan` feature flag. White label is a second flag, `CustomMailDomain`                                  |
| Emails               | Built-in emails (default text, can be reset) and custom emails the property writes. Both use the same editor and placeholders               |
| Sending by hand      | **Send email** on the reservation, in a preview sheet. Text can be changed for that one send                                                |
| Sending by rule      | A rule ties a trigger (an event or a number of days before or after a date) and conditions to an email. Default rules come filled in        |
| Today's guest emails | Booking confirmation, concierge link and thank you become built-in rules, on by default. Guests never get the same email twice              |
| Sent copy            | Each guest email keeps a copy of the subject and body, with the reservation. The mail log still never stores bodies                         |
| Sender               | The property's name as the display name, `bookings@guests.estatell.com`, replies to the property's contact email                            |
| White label          | The hotel's own subdomain only (`mail.hotel.com`). MillionSend does not take a main domain                                                  |
| Quota                | RM 25 for 5,000 emails a month, RM 5 for each 1,000 more. Only emails the property chose to send count. Over the quota, emails still go out |
| Billing              | A monthly `service_fee` entry on the [commission ledger](../30-commission-fees/03-ledger.md), paid from the payout or by bank transfer      |
| Delivery safety      | See [Deliverability](08-deliverability.md)                                                                                                  |

## How it fits together

```
 Staff (Send email)      Scheduler (rules)       Events (confirmed, cancelled, checked out)
        │                       │                          │
        └───────────────────────┴──────────────────────────┘
                                │
                                ▼
                       SendGuestEmail (Action)
                 address check · property paused? · render
                                │
                                ▼
               guest mailer (MillionSend team "Estatell Guests")
                                │
              ┌─────────────────┼──────────────────┐
              ▼                 ▼                  ▼
      guest_email_sends     mail_events        mail_usage
      (copy, reservation)   (status, webhooks) (monthly count)
                                                    │
                                     on the 1st     ▼
                                       commission_entries (service_fee)
```

## Features

| #   | Feature                 | Doc                                                    |
| --- | ----------------------- | ------------------------------------------------------ |
| 1   | Emails and the editor   | [Emails](02-emails.md)                                 |
| 2   | Send from a reservation | [Send from a reservation](03-send-from-reservation.md) |
| 3   | Sent emails             | [Sent emails](04-sent-emails.md)                       |
| 4   | Automatic emails        | [Automatic emails](05-automatic-emails.md)             |
| 5   | Sender and white label  | [Sending](06-sending.md)                               |
| 6   | Usage and billing       | [Usage and billing](07-usage-and-billing.md)           |
| 7   | Delivery safety         | [Deliverability](08-deliverability.md)                 |

## What goes where

The module reads other modules through their Actions, Services and events. It never writes to their tables.

| Need                        | Used from                                                                                       |
| --------------------------- | ----------------------------------------------------------------------------------------------- |
| Email text and placeholders | `property_guest_emails`, `GuestEmail` ([Notifications](../04-notifications/04-guest-emails.md)) |
| Send status                 | `mail_events` ([Mail log](../04-notifications/03-mail-log.md))                                  |
| Balance due                 | Folio balance, as on the [reservation page](../12-reservations/06-reservation-page.md)          |
| Booking source              | `booking_sources` ([Booking sources](../12-reservations/11-booking-sources.md))                 |
| Billing                     | `PostCommissionEntry` ([Ledger](../30-commission-fees/03-ledger.md))                            |

## To verify

- Whether `SES_TENANTS=true` is set on our MillionSend instance. Not a blocker. See [Deliverability](08-deliverability.md#ses-tenants).
