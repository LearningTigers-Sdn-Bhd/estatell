# Sent emails

## Purpose

Answer "what did we send this guest, and did it arrive?" for staff, on the booking and for the whole property.

## Emails tab

A new tab on the reservation page, after Requests: **Emails** (icon `mail`). Two panels: the table and the summary card, like Add-ons and Requests. Shown while `GuestEmailPlan` is on, or while the reservation has a sent email.

One table, with group header rows like the [Add-ons tab](../12-reservations/06-reservation-page.md). Empty groups are hidden.

```
┌──────────────────────────────────────────────────────────────────────────┐
│ When           Email                 To              Status       By     │
├──────────────────────────────────────────────────────────────────────────┤
│ Upcoming · 2                                                             │
│ 05 Dec 09:00   Cut-off reminder      ali@gmail.com   Scheduled    ⚡ Rule │
│ 15 Dec 10:00   Thank you             ali@gmail.com   Scheduled    ⚡ Rule │
│ Sent · 3                                                                 │
│ 03 Dec 09:02   Payment reminder      ali@gmail.com   ● Delivered  Nurul  │
│ 28 Nov 14:31   Booking confirmation  ali@gmail.com   ● Delivered  ⚡ Rule │
│ 27 Nov 17:01   Boat transfer         ali@gmial.com   ● Bounced    Nurul  │
│ Skipped · 1                                                              │
│ 01 Dec 09:00   Payment reminder      –               Paid in full ⚡ Rule │
└──────────────────────────────────────────────────────────────────────────┘
```

| Group    | Rows                                                                                            |
| -------- | ----------------------------------------------------------------------------------------------- |
| Upcoming | Rules that will send for this booking, worked out on page load (not stored). Oldest first       |
| Sent     | `guest_email_sends` rows, newest first. Status from the linked `mail_events` row (`MailStatus`) |
| Skipped  | `guest_email_rule_runs` rows with a skip reason, newest first                                   |

- **To** shows the first recipient, then "+2" when there are more.
- **By** is the staff member, or **⚡ Rule** with the rule name in a tooltip.
- A Sent row opens a Sheet with the copy as the guest got it: subject, recipients, status, when, by whom, and the rendered body. **Resend** in its footer opens the [send sheet](03-send-from-reservation.md).
- An Upcoming row's **⋯** menu: **Send now** (runs the rule for this booking now) and **Skip** (writes a skip with reason "Skipped by {name}").

## Log › Sent emails

All guest emails of the property. In the Log area, group **Property**, after Changelogs (`ActivityLogNavigation`). Shown with `reports.view` and `reservations.view`.

```
Log / Sent emails
┌──────────────────────────────────────────────────────────────────────────┐
│ [Search…]  Status [All ▾]  Email [All ▾]  Sent by [All ▾]  [1–9 Dec ▾]   │
├──────────────────────────────────────────────────────────────────────────┤
│ Sent            Booking  To              Email             Status   By   │
│ 9 Dec 09:02     ABC123   ali@gmail.com   Payment reminder  ●Deliv.  Nurul│
│ 9 Dec 09:00     XYZ789   tan@yahoo.com   Cut-off reminder  ●Sent    ⚡Rule│
│ 8 Dec 16:27     QWE456   bob@hotmal.com  Boat transfer     ●Bounced Nurul│
└──────────────────────────────────────────────────────────────────────────┘
```

- Index archetype, server-paginated, filters in the URL.
- Search by an exact address (blind index) or by part of the subject.
- A row opens the same copy Sheet. **Booking** links to the reservation.

## Storage

### `guest_email_sends`

| Column                    | Type                          | Note                                                                                              |
| ------------------------- | ----------------------------- | ------------------------------------------------------------------------------------------------- |
| `id`                      | bigint                        |                                                                                                   |
| `property_id`             | foreign key                   |                                                                                                   |
| `reservation_id`          | foreign key, nullable         | Empty for an email not about a booking (none yet)                                                 |
| `property_guest_email_id` | foreign key, nullable         | The email it started from; empty for "No email"                                                   |
| `guest_email_rule_id`     | foreign key, nullable         | Set when a rule sent it                                                                           |
| `sent_by`                 | foreign key `users`, nullable | Empty when a rule sent it                                                                         |
| `recipients`              | text, encrypted               | JSON of `to`, `cc`, `bcc`                                                                         |
| `recipient`               | text, encrypted, blind index  | The first `to` address, for search                                                                |
| `recipient_count`         | smallint                      | To + Cc + Bcc                                                                                     |
| `subject`                 | string(200)                   |                                                                                                   |
| `body_html`               | text                          | The rendered email, as sent                                                                       |
| `mail_event_id`           | foreign key, nullable         | Linked when `RecordMailEvent` writes the row                                                      |
| `status`                  | string(20)                    | `queued`, `failed` (before MillionSend took it), `sent`. Delivery status comes from `mail_events` |
| `error`                   | string, nullable              | For example `sending_paused`                                                                      |
| `sent_at`                 | timestamp                     |                                                                                                   |

A `X-Estatell-Guest-Email-Send` header carries the id, so `RecordMailEvent` can link the `mail_events` row.

### Retention

The copy stays as long as the reservation. It goes with the reservation's [guest data erasure](../11-guests/04-privacy.md). `mail_events` keeps its own 90 days; after that the Sent row shows the last known status.

## Privacy

Addresses are encrypted at rest, as in the mail log. Only staff with `reservations.view` see copies. Subjects and bodies can hold the guest's name and amounts, never card or ID numbers (no placeholder gives them).
