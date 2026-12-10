# Guest emails overview

> **Planned on 2026-12-09, trimmed on 2026-12-10.** Branch `feat/guest-emails`, one branch and one PR. The build order is in the [build plan](09-build-plan.md) and in [checklist.md](../checklist.md#38-guest-emails).

## Purpose

Send every property's event emails reliably, in the property's own words, and keep a record of what each guest got. NLT Tanini asked for Bookinglayer-style emails, mainly for cut-off date reminders and a record of sent emails.

Guest addresses are typed by hotels, so some bounce. Bounces must never stop Estatell's own mail (password resets, night audit), and one careless hotel must not stop every hotel's guest mail.

## Scope change (2026-12-10)

The first plan sold custom emails as a paid plan (RM 25 for 5,000 emails a month). Management decided:

- No custom emails for now. Hotels do not write new emails or send by hand.
- No quota, no billing, no on/off switch. Every property gets its event emails (booking, confirmation, reminders, check-in, check-out) with no limit.

What stays: delivery safety, the sent emails record, editable wording of the built-in emails, and two new reminders. Custom emails and white label are kept as on-hold plans behind feature flags. Billing is dropped.

## Decisions

| Area            | Decision                                                                                                                                                |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Who gets it     | Every property. No feature flag, no quota, no billing                                                                                                   |
| Mail setup      | Guest mail on its own MillionSend team, **Estatell Guests**, from `guests.estatell.com`. App mail stays on `notifications.estatell.com`                 |
| Sender          | `Sand Bay Resort <sandbay@guests.estatell.com>`: the property's name and its slug. Replies go to the property. One domain, no subdomain per hotel       |
| Built-in emails | Booking confirmation, Payment reminder, Pre-arrival information, Thank you, Concierge stay link and E-invoice. The property can change subject and text |
| Fixed parts     | Booking details, amounts, buttons and the door PIN are always added under the message                                                                   |
| Wording guards  | URL shorteners are refused, at most 2 links. A **Writing tips** sheet explains why                                                                      |
| Reminders       | Payment reminder and Pre-arrival information, with fixed timing. On by default; the property can turn each off                                          |
| Sent copy       | Each guest email keeps a copy of the subject and body, with the reservation. The mail log still never stores bodies                                     |
| Sending health  | Bounces, complaints and a content score for each property. The owner is warned. No auto-pause                                                           |
| Email counts    | Per property and month, for platform admins only                                                                                                        |
| On hold         | `CustomGuestEmails` (custom emails, Send email, rules), with `CustomMailDomain` (white label) as its child flag. Both off for everyone                  |
| Dropped         | The email plan, quota, usage bar, `service_fee` billing and the auto-pause per property                                                                 |
| Delivery safety | See [Deliverability](08-deliverability.md)                                                                                                              |

## How it fits together

```
 Events (confirmed, checked in, checked out)     Scheduler (reminders)
        │                                               │
        └───────────────────────┬───────────────────────┘
                                ▼
                       SendGuestEmail (Action)
                    address check · render · copy
                                │
                                ▼
               guest mailer (MillionSend team "Estatell Guests")
                                │
              ┌─────────────────┼─────────────────────┐
              ▼                 ▼                     ▼
      guest_email_sends     mail_events          email insights
      (copy, reservation)   (status, webhooks)   (content score)
                                │                     │
                                └──────────┬──────────┘
                                           ▼
                     Sending health · owner warning · admin counts
```

## Features

| #   | Feature                        | Doc                                                    | State   |
| --- | ------------------------------ | ------------------------------------------------------ | ------- |
| 1   | Emails, the editor, the tips   | [Emails](02-emails.md)                                 | Planned |
| 2   | Send from a reservation        | [Send from a reservation](03-send-from-reservation.md) | On hold |
| 3   | Sent emails                    | [Sent emails](04-sent-emails.md)                       | Planned |
| 4   | Reminders and automatic emails | [Automatic emails](05-automatic-emails.md)             | Partly  |
| 5   | Sender, health and white label | [Sending](06-sending.md)                               | Partly  |
| 6   | Email counts                   | [Email counts](07-email-counts.md)                     | Planned |
| 7   | Delivery safety                | [Deliverability](08-deliverability.md)                 | Partly  |

## What goes where

The module reads other modules through their Actions, Services and events. It never writes to their tables.

| Need                        | Used from                                                                                       |
| --------------------------- | ----------------------------------------------------------------------------------------------- |
| Email text and placeholders | `property_guest_emails`, `GuestEmail` ([Notifications](../04-notifications/04-guest-emails.md)) |
| Send status                 | `mail_events` ([Mail log](../04-notifications/03-mail-log.md))                                  |
| Balance due                 | Folio balance, as on the [reservation page](../12-reservations/06-reservation-page.md)          |
| Booking source              | `booking_sources` ([Booking sources](../12-reservations/11-booking-sources.md))                 |
| Property slug               | `properties.slug` ([Booking website](../29-booking-engine/01-overview.md))                      |

## To verify

- Whether `SES_TENANTS=true` is set on our MillionSend instance. Not a blocker. See [Deliverability](08-deliverability.md#ses-tenants).
