# Sent emails

## Purpose

Answer "what did we send this guest, and did it arrive?" for staff, on the booking and for the whole property. Every property has it; no flag.

## Emails tab

A new tab on the reservation page, after Folio and before Activity logs: **Emails** (icon `mail`). The table, with the booking summary beside it like the other tabs. Shown while the reservation has a sent email (`hasGuestEmails`).

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Sent        Email                 To              Status                 │
├──────────────────────────────────────────────────────────────────────────┤
│ 03 Dec 09:00   Payment reminder      ali@gmail.com   ● Delivered         │
│ 28 Nov 14:31   Booking confirmation  ali@gmail.com   ● Delivered         │
│ 27 Nov 17:01   Booking confirmation  ali@gmial.com   ● Bounced           │
│ 27 Nov 17:00   Payment reminder      –               Skipped · Refused   │
└──────────────────────────────────────────────────────────────────────────┘
```

- `guest_email_sends` rows, newest first. Status comes from the linked `mail_events` row (`MailStatus`); before it is linked, from the row's own status (Queued, Skipped). A send skipped by the [address check](08-deliverability.md#address-check) shows **Skipped** and its reason.
- **To** shows the first recipient, then "+2" when there are more.
- A row opens a Sheet with the copy as the guest got it: subject, From, recipients, status, when, and the rendered body. The page reads it through an optional prop (`guestEmailCopy`, `?copy=` the id).
- No Resend and no Upcoming rows. Both need [custom emails](#on-hold-upcoming-and-resend).

## Log › Sent emails

All guest emails of the property, at `reports.sent-emails` (`/p/{code}/reports/sent-emails`, Log context). In the Log area, group **Property**, after Changelogs (`ActivityLogNavigation`). Shown with `reports.view` and `reservations.view`.

```
Log / Sent emails
┌──────────────────────────────────────────────────────────────────────────┐
│ [Search…]  Status [All ▾]  Email [All ▾]  [1–9 Dec ▾]                    │
├──────────────────────────────────────────────────────────────────────────┤
│ Sent            Booking  To              Email             Status        │
│ 9 Dec 09:00     ABC123   ali@gmail.com   Payment reminder  ● Delivered   │
│ 9 Dec 08:12     XYZ789   tan@yahoo.com   Thank you         ● Sent        │
│ 8 Dec 16:27     QWE456   bob@hotmal.com  E-invoice         ● Bounced     │
└──────────────────────────────────────────────────────────────────────────┘
```

- Index archetype, server-paginated (25 a page), filters in the URL: `filter[search]`, `filter[status]` (a `MailStatus`, `queued` or `skipped`), `filter[email]` (a `GuestEmail`), `filter[from]` and `filter[to]` (the property's days). Sort by Sent.
- Search by an exact address (blind index) or by part of the subject.
- A row opens the same copy Sheet. **Booking** links to the reservation.

## Sending

`SendGuestEmail` (Action) sends every guest email about a booking: the [built-in list](02-emails.md#built-in-emails) and the fixed-text ones. Each has a `GuestEmail` case, and its notification extends `GuestEmailNotification`. The events and the reminder scheduler call it; nothing else sends guest mail about a booking. In order, it:

1. Runs the address check on every recipient. A refused address is written as `skipped` with `address_refused`.
2. Renders the subject and body with the booking's real values and the property's own wording.
3. Writes the `guest_email_sends` row with the copy, then queues the mail on the guest mailer.
4. Logs `guest_email.sent` on the reservation (shows on the History tab).

A `X-Estatell-Guest-Email-Send` header carries the row's id. When the mail leaves, `LinkGuestEmailSend` links the `mail_events` row and moves the row to `sent`, or to `failed` with `sending_paused` when MillionSend refused it (403). Any other failure that will not be retried (the queue gave up, or a mail sent at once threw) moves a row still `queued` to `failed` with `send_failed` (`MarkGuestEmailSendFailed`). After the row is linked, `FetchEmailInsights` (queued, a minute later) saves the content score. See [Deliverability](08-deliverability.md#the-score).

Guest mail that is not about a booking (`PosDigitalReceipt`) keeps its own path and is not in this log.

## Storage

### `guest_email_sends`

| Column            | Type                         | Note                                                                                                  |
| ----------------- | ---------------------------- | ----------------------------------------------------------------------------------------------------- |
| `id`              | bigint                       |                                                                                                       |
| `property_id`     | foreign key                  |                                                                                                       |
| `reservation_id`  | foreign key, nullable        | Empty for an email not about a booking (the e-invoice of a walk-in folio)                             |
| `email`           | string(40)                   | The `GuestEmail` case, for example `payment_reminder`                                                 |
| `recipients`      | text, encrypted              | JSON of `to`, `cc`, `bcc`                                                                             |
| `recipient`       | text, encrypted, blind index | The first `to` address, for search                                                                    |
| `recipient_count` | smallint                     | To + Cc + Bcc. Used by [email counts](07-email-counts.md)                                             |
| `from_address`    | string(254)                  | The From address used, for example `sandbay@guests.estatell.com`                                      |
| `subject`         | string(200)                  |                                                                                                       |
| `body_html`       | text                         | The rendered email, as sent                                                                           |
| `mail_event_id`   | foreign key, nullable        | Linked when `RecordMailEvent` writes the row                                                          |
| `status`          | string(20)                   | `queued`, `skipped`, `failed` (before MillionSend took it), `sent`. Delivery comes from `mail_events` |
| `error`           | string, nullable             | `address_refused`, `sending_paused` or `send_failed`                                                  |
| `content_score`   | decimal(3,1), nullable       | MillionSend's score for this email, 0–10                                                              |
| `marketing`       | boolean, nullable            | MillionSend thinks the email is a promotion                                                           |
| `sent_at`         | timestamp                    |                                                                                                       |

Indexes: (`property_id`, `sent_at`), (`reservation_id`), (`property_id`, `email`, `sent_at`).

### Retention

The copy stays as long as the reservation. Archiving a guest ([guest data erasure](../11-guests/04-privacy.md)) deletes the property's copies sent to the guest's address, and every copy about a booking the guest made, whatever address it went to (`ForgetGuestEmailSends`). `mail_events` keeps its own 90 days; after that the send has no delivery status, only `sent`.

## Privacy

Addresses are encrypted at rest, as in the mail log. Only staff with `reservations.view` see copies. Subjects and bodies can hold the guest's name and amounts, never card or ID numbers (no placeholder gives them). The door PIN is in the Concierge stay link copy, so that copy's body shows the PIN as `••••`.

## On hold: Upcoming and Resend

Kept for later behind `CustomGuestEmails`. With rules and Send email, the Emails tab gets an **Upcoming** group (rules that will send, worked out on page load), a **Skipped** group from `guest_email_rule_runs`, **Resend** on a Sent row, and a **By** column (staff member or ⚡ Rule). `guest_email_sends` then gets `property_guest_email_id`, `guest_email_rule_id` and `sent_by`. See [Send from a reservation](03-send-from-reservation.md) and [Automatic emails](05-automatic-emails.md).
