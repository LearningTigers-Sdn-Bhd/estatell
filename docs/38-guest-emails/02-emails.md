# Emails

## Purpose

One place for every email a property sends to guests: the built-in ones, in the property's own words, and the custom ones it writes itself.

The editor, preview, placeholders and storage of built-in emails are already built. See [Guest emails](../04-notifications/04-guest-emails.md). This page adds custom emails and the new built-in emails.

## Settings › Emails

Settings › Guest experience › Emails gets three link tabs: **Emails**, **Automatic** ([Automatic emails](05-automatic-emails.md)) and **Sending** ([Sending](06-sending.md)). With `GuestEmailPlan` off, only the Emails tab shows, with today's built-in emails.

```
Settings / Guest experience / Emails
┌──────────────────────────────────────────────────────────────────────────┐
│ Emails                                                   [+ New email]   │
│ [✉ Emails] [⚡ Automatic] [@ Sending]                                     │
├──────────────────────────────────────────────────────────────────────────┤
│ This month  ████████░░░░░░░░░░░  1,240 of 5,000 emails                   │
├──────────────────────────────────────────────────────────────────────────┤
│ Email                     Sent when                      Used by    Text  │
│ BOOKINGS ─────────────────────────────────────────────────────────────── │
│ Booking confirmation      Booking is confirmed           1 rule   Default│
│ Payment reminder          By rule                        1 rule   Edited │
│ Pre-arrival information   By rule                        –        Default│
│ Thank you                 After check-out                1 rule   Default│
│ BILLING ──────────────────────────────────────────────────────────────── │
│ E-invoice for the guest   Staff press Email to guest     –        Default│
│ CUSTOM ───────────────────────────────────────────────────────────────── │
│ Cut-off reminder          By rule                        1 rule   Custom │
│ Boat transfer details     Staff send it                  –        Custom │
└──────────────────────────────────────────────────────────────────────────┘
```

- The usage bar shows only with `GuestEmailPlan` on. See [Usage and billing](07-usage-and-billing.md).
- **Used by** counts the rules that send the email. It links to the Automatic tab.
- **+ New email** opens the editor for a new custom email. It needs `GuestEmailPlan`.

## Editor

The existing editor (a fixed-height `Workspace`, the preview in the right rail). A custom email adds a **Name** field above Subject.

```
Settings / Emails / Cut-off reminder                          [⋯ More ▾]
┌───────────────────────────────────────────┬──────────────────────────────┐
│ ✉ Email                                   │ Preview          [Fit|Fill]  │
│ Name      [Cut-off reminder            ]  │ Subject: Payment due for …   │
│ Subject   [Payment due for {short_code}]  │ Replies go to: resv@sandbay… │
│ Message                                   │ ┌──────────────────────────┐ │
│ ┌───────────────────────────────────────┐ │ │  SAND BAY RESORT         │ │
│ │Hi {guest_name},                       │ │ │  Hi Ali,                 │ │
│ │                                       │ │ │  Your balance of RM 1,2… │ │
│ │Your balance of {balance} is due by    │ │ │  is due by 11 Dec 2026.  │ │
│ │{due_date}. Pay here: {payment_link}   │ │ │  [ Pay now ]             │ │
│ └───────────────────────────────────────┘ │ │  ─ booking details ─     │ │
│ Placeholders (press to add)               │ │  Ref ABC123 · 12–14 Dec  │ │
│ {guest_name} {booker_name} {short_code}   │ └──────────────────────────┘ │
│ {arrival} {departure} {balance} {total}   │                              │
│ {due_date} {manage_link} {hotel_name}     │                              │
└───────────────────────────────────────────┴──────────────────────────────┘
```

**⋯ More**: **Send a test to me** (to the signed-in user, counts nothing), **Reset to default** (built-in emails only), **Delete** (custom emails only, an AlertDialog; refused while a rule uses it: "Turn off or change the rules that send this email first.").

## Kinds of email

| Kind     | Text                                          | Deleted                 | Fixed parts under the message                      |
| -------- | --------------------------------------------- | ----------------------- | -------------------------------------------------- |
| Built-in | Default, the property can change and reset it | Never                   | Set by each email (for example the e-invoice link) |
| Custom   | Written by the property                       | Yes, if no rule uses it | The booking details table                          |

Every email to a guest about a booking ends with the booking details table (reference, code, dates, room types) and, when the booking engine is on, the **Manage booking** button. The property cannot remove them, so the guest always knows which booking the email is about.

## Placeholders

Booking emails share one set. Each built-in email may add its own (the e-invoice email keeps `{invoice_number}`).

| Placeholder     | Value                                                                              |
| --------------- | ---------------------------------------------------------------------------------- |
| `{guest_name}`  | The recipient's name: the booker, or the guest the email goes to                   |
| `{booker_name}` | The booker's name                                                                  |
| `{short_code}`  | The reservation short code                                                         |
| `{reference}`   | The reservation reference                                                          |
| `{arrival}`     | First arrival date, in the property's date format                                  |
| `{departure}`   | Last departure date                                                                |
| `{nights}`      | Number of nights                                                                   |
| `{total}`       | The booking total, with currency                                                   |
| `{balance}`     | The balance due, with currency                                                     |
| `{due_date}`    | The rule's target date (for example arrival minus 7 days). Empty when sent by hand |
| `{manage_link}` | The Manage booking link (booking engine only; empty otherwise)                     |
| `{hotel_name}`  | The property's name                                                                |
| `{hotel_phone}` | The property's phone                                                               |

An unknown placeholder is refused on save, as today.

## Built-in emails

| Email                   | Sent when                              | Replaces                                                 |
| ----------------------- | -------------------------------------- | -------------------------------------------------------- |
| Booking confirmation    | Rule: booking confirmed                | `OnlineBookingConfirmed` text (booking engine bookings)  |
| Payment reminder        | Rule: days before arrival, balance due | New                                                      |
| Pre-arrival information | Rule: days before arrival              | New                                                      |
| Thank you               | Rule: after check-out                  | `StayCheckedOutThanks` text                              |
| Concierge stay link     | After check-in, door PIN ready         | Stays as today (needs the PIN), listed for its text only |
| E-invoice for the guest | Staff press Email to guest             | Already built                                            |

## Storage

`property_guest_emails` gets:

| Column  | Type                  | Note                                                        |
| ------- | --------------------- | ----------------------------------------------------------- |
| `kind`  | string(20)            | `built_in` or `custom` (`GuestEmailKind`, CHECK constraint) |
| `email` | string, nullable      | The `GuestEmail` case for built-in rows; empty for custom   |
| `name`  | string(100), nullable | Custom rows only                                            |

CHECK: a built-in row has `email` and no `name`; a custom row has `name` and no `email`. Unique (`property_id`, `email`) for built-in rows and (`property_id`, `name`) for custom rows (partial indexes).

## Audit

`guest_email.created`, `guest_email.updated` (old and new text), `guest_email.reset` and `guest_email.deleted`.
