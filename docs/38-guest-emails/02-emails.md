# Emails

## Purpose

One place for every email a property sends to guests, in the property's own words.

The editor, preview, placeholders and storage are already built for the e-invoice email. See [Guest emails](../04-notifications/04-guest-emails.md). This page adds the other built-in emails, the tabs, the link guard and the Writing tips sheet.

## Settings › Emails

Settings › Guest experience › Emails gets two link tabs, like Settings › Transportation (`withTabCrumb`):

| Tab         | Shows                                                                          |
| ----------- | ------------------------------------------------------------------------------ |
| **Emails**  | Today's list of built-in emails, grouped by module, with the reminder switches |
| **General** | Sender. See [Sending](06-sending.md)                                           |

Both tabs show **Sending health** in the default 20rem right rail, like the Status rail of Settings › E-invoicing. See [Sending health](06-sending.md#sending-health).

```
Settings / Guest experience / Emails
┌──────────────────────────────────────────────────────────────┐
│ Emails                                                       │
│ The wording of the emails your property sends to guests.     │
│ [✉ Emails] [⚙ General]                                        │
├──────────────────────────────────────────────────────────────┤
│ Email                                     Wording            │
│ BOOKINGS ─────────────────────────────────────────────────── │
│ ✉ Booking confirmation                    Default        ›   │
│ ✉ Payment reminder                [● On]  Default        ›   │
│ ✉ Pre-arrival information         [● On]  Default        ›   │
│ ✉ Thank you                               Edited         ›   │
│ BILLING ──────────────────────────────────────────────────── │
│ ✉ E-invoice for the guest                 Default        ›   │
│ CONCIERGE ────────────────────────────────────────────────── │
│ ✉ Concierge stay link                     Default        ›   │
└──────────────────────────────────────────────────────────────┘
```

- A row opens the editor, as today.
- The reminder switches save at once (an optimistic update with a toast). See [Reminders](05-automatic-emails.md#reminders).
- Only emails of features the property uses are listed (`GuestEmailText::available()`), as today. With none, the Emails tab is hidden and the page opens on General.

## Editor

The existing editor (a fixed-height `Workspace`, the preview in the right rail). The page header gets a **Writing tips** outline button in its `actions`, before **More actions**.

```
 ‹  Payment reminder  Edited          [ⓘ Writing tips] [⋯ More actions]
┌────────────────────────────────────────────────────┬─ Preview ──────────────┐
│ ┌──┐ Wording                                       │ ┌──┐ Preview           │
│ │✉ │ Sent 14 days before arrival when a balance    │ │👁│ What the guest gets│
│ └──┘ is due.                                       │ └──┘                   │
│                                                    │  ┌──────────────────┐  │
│ Subject  [Balance due for {short_code}          ]  │  │ SAND BAY RESORT  │  │
│ Message                                            │  │ Hi Ali, …        │  │
│ ┌────────────────────────────────────────────────┐ │  │ Balance due …    │  │
│ │Hi {guest_name}, …                              │ │  └──────────────────┘  │
│ └────────────────────────────────────────────────┘ │                        │
│ Placeholders  {guest_name} {short_code} …          │                        │
└────────────────────────────────────────────────────┴────────────────────────┘
```

**⋯ More**: **Reset to default** (only while the property has its own text), as today.

## Built-in emails

| Email                   | Sent when                             | Listed when              | Fixed parts under the message                                                 |
| ----------------------- | ------------------------------------- | ------------------------ | ----------------------------------------------------------------------------- |
| Booking confirmation    | A booking engine booking is confirmed | The booking engine is on | Booking details, Manage booking button                                        |
| Payment reminder        | 14 days before arrival, balance due   | Always                   | Booking details, balance due (no pay online button: the guest pays the hotel) |
| Pre-arrival information | 2 days before arrival                 | Always                   | Booking details; Manage booking button for booking website bookings only      |
| Thank you               | After check-out                       | Always                   | Stay details, the invoice and receipts link (with Concierge)                  |
| Concierge stay link     | After check-in, door PIN ready        | Concierge is on          | Stay details, door PIN, Open my stay button, "Keep this email"                |
| E-invoice for the guest | Staff press Email to guest            | E-invoicing is on        | E-invoice details, View e-invoice button                                      |

The default text of each email is the wording it had before it became editable, with two changes: the greeting ("Hello {guest_name},") is now the first line of the message, and the Concierge stay link subject is always "Your stay at {hotel_name}: your link" (it used to say "your door PIN and link" when the PIN was ready). The two reminders got their cases and default text in step 8, with the code that sends them. Settings › Emails lists them in a Reminders group, each with its switch.

Other guest mail keeps its fixed text: `OnlineBookingCancelled`, `LateOnlinePaymentRefunded`, `ConciergeWalkInConfirmed` and `PosDigitalReceipt`. Every guest email about a booking has a `GuestEmail` case, so [Sent emails](04-sent-emails.md) can name it; `isEditable()` says which ones Settings › Emails lists. Making a built-in email editable gives its case default text and placeholders. No row in `property_guest_emails` means the default text, as today.

The property changes the subject and the message only. The fixed parts are added by the mail template, so the guest always knows which booking the email is about, and a PIN, an amount or a button can never be removed by mistake.

## Placeholders

Booking emails share one set (`BookingEmailValues`). Each email may add its own (the e-invoice email keeps `{invoice_number}`). `{total}` reads the booking summary only when the text uses it, and is empty when a company pays.

| Placeholder     | Value                                                            |
| --------------- | ---------------------------------------------------------------- |
| `{guest_name}`  | The recipient's name: the booker, or the guest the email goes to |
| `{booker_name}` | The booker's name                                                |
| `{short_code}`  | The reservation short code                                       |
| `{reference}`   | The reservation reference                                        |
| `{arrival}`     | First arrival date, in the property's date format                |
| `{departure}`   | Last departure date                                              |
| `{nights}`      | Number of nights                                                 |
| `{total}`       | The booking total, with currency                                 |
| `{balance}`     | The balance due, with currency (Payment reminder, from step 8)   |
| `{manage_link}` | The Manage booking link (booking engine only; empty otherwise)   |
| `{hotel_name}`  | The property's name                                              |
| `{hotel_phone}` | The property's phone                                             |

An unknown placeholder is refused on save, as today.

## Link guard

MillionSend scores the content of every email, and the score counts toward the guest team's score. See [Deliverability](08-deliverability.md#the-score). Saving refuses:

| Text                                                  | Message                                                     |
| ----------------------------------------------------- | ----------------------------------------------------------- |
| A URL shortener (`bit.ly`, `tinyurl.com`, `t.co`, …)  | "Use the full link. Short links often send emails to spam." |
| More than 2 links in the subject and message together | "Use at most 2 links. Booking links are added for you."     |

The list of shorteners lives in `GuestEmailText`. The rules run in `GuestEmailRequest`, so the preview still shows the text while it is refused.

## Writing tips

A read-only right Sheet, with only **Close**. It opens from the editor's page header and from the foot of the Sending health rail. The text is the same for every property and lives in the page.

```
┌─ Writing tips ──────────────────────────────────────────────── ✕ ┐
│ Keep your emails out of spam                                     │
│ Guest emails from every property share one sending address.      │
│ Your wording is scored. If guests mark emails as spam, delivery  │
│ gets worse for everyone, including your booking confirmations.   │
│                                                                  │
│ ✓ Do                                                             │
│ • Write like you would to one guest: short and friendly.         │
│ • Keep to what this email is for (the booking, the payment,      │
│   the stay).                                                     │
│ • Use placeholders like {guest_name} so each email is personal.  │
│ • Check the preview before you save.                             │
│                                                                  │
│ ✕ Avoid                                                          │
│ • Promotions and offers ("20% OFF spa!"). Guests report          │
│   these as spam.                                                 │
│ • ALL CAPS, lots of "!!!", words like FREE or WIN.               │
│ • Short links (bit.ly, tinyurl). They are refused on save.       │
│ • More than 2 links.                                             │
│                                                                  │
│ What we always add                                               │
│ The booking details, amounts and buttons (Manage booking, View          │
│ e-invoice, door PIN) are added below your message, so you        │
│ cannot remove them by mistake.                                   │
│                                                                  │
│ Bounces                                                          │
│ An email bounces when the address is wrong. Check guest emails   │
│ when you add a booking; Estatell suggests fixes for typos like   │
│ gmial.com. See the Sending health rail.                     │
│                                                                  │
│                                                         [Close]  │
└──────────────────────────────────────────────────────────────────┘
```

## Audit

`guest_email.updated` (old and new text) and `guest_email.reset`, as today. `guest_email.reminder_toggled` for a reminder switch.

## On hold: custom emails

Kept for later behind the `CustomGuestEmails` flag (Pennant, off for everyone). Not built in this PR.

- **+ New email** on the Emails tab opens the editor with a **Name** field above Subject.
- **⋯ More** adds **Send a test to me** and **Delete** (refused while a rule uses the email).
- A custom email always ends with the booking details table.
- Storage: `property_guest_emails` gets `kind` (`built_in` or `custom`, `GuestEmailKind`) and `name` (custom rows only). CHECK: a built-in row has `email` and no `name`; a custom row has `name` and no `email`. Partial unique indexes on (`property_id`, `email`) and (`property_id`, `name`).
- A `{due_date}` placeholder for rule emails: the rule's target date.
- Audit adds `guest_email.created` and `guest_email.deleted`.
