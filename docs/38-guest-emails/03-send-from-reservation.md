# Send from a reservation

> **On hold since 2026-12-10.** Kept for later behind the `CustomGuestEmails` flag. Not built in this PR. Usage counts in the footer are dropped: there is no quota. See [Guest emails overview](01-overview.md#scope-change-2026-12-10).

## Purpose

Let staff email a guest about a booking from the reservation page, see exactly what the guest will get, and keep a record of it.

## Where

- **Send email** in the reservation header, before **⋯ More**. Needs `reservations.manage` and `CustomGuestEmails`.
- **Send email** on the [Emails tab](04-sent-emails.md#emails-tab), and **Resend** on a failed or sent row (opens the sheet with that email and its recipients).

## The sheet

A [preview sheet](../design-system/05-form-containers.md#preview-sheet): fields on the left, the real email on the right.

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Send email · ABC123                                                    ✕ │
├─────────────────────────────────┬────────────────────────────────────────┤
│ Email   [Payment reminder    ▾] │  Preview (real booking details)        │
│ To      [ali@gmail.com ✕][    ] │  ┌──────────────────────────────────┐  │
│ Cc      [                     ] │  │  SAND BAY RESORT                 │  │
│ Bcc     [                     ] │  │  Hi Ali,                         │  │
│ Subject [Payment due for ABC123]│  │  Your balance of RM 1,240.00 …   │  │
│ Message                         │  │  [ Pay now ]                     │  │
│ ┌─────────────────────────────┐ │  └──────────────────────────────────┘  │
│ │Hi {guest_name}, …           │ │                                        │
│ └─────────────────────────────┘ │                                        │
│ Changes apply to this email only│                                        │
│ ⚠ ali@gmial.com bounced on      │                                        │
│   27 Nov. Did you mean gmail.com│                                        │
├─────────────────────────────────┴────────────────────────────────────────┤
│                                                  [Cancel] [Send email]   │
└──────────────────────────────────────────────────────────────────────────┘
```

| Field   | Rule                                                                                                             |
| ------- | ---------------------------------------------------------------------------------------------------------------- |
| Email   | Built-in and custom emails, grouped. "No email" starts with an empty subject and message                         |
| To      | Starts with the booker's email. Picks from the booker and the reservation's guests, or any typed address. 1 to 5 |
| Cc, Bcc | Optional, up to 5 each                                                                                           |
| Subject | Starts with the email's subject, placeholders filled in. Up to 200                                               |
| Message | Starts with the email's message. Placeholders still work. Changes are for this send only                         |

- The preview refreshes 400 ms after typing stops, like the editor.
- Each address gets the [address check](08-deliverability.md#address-check). A bounced-before or misspelt address shows a warning under the field; a malformed one or one whose domain takes no mail is refused.

## Sending

`SendGuestEmail` (Action) does, in order:

1. Runs the address check on every recipient.
2. Renders the subject and body with the booking's real values.
3. Writes the `guest_email_sends` row with the copy, then queues the mail on the guest mailer.
4. Logs `guest_email.sent` on the reservation (shows on the History tab).

The send is idempotent on the sheet's `Idempotency-Key`, so a double press sends once.

## Permissions

| Action                        | Permission            |
| ----------------------------- | --------------------- |
| Send email, Resend            | `reservations.manage` |
| See the Emails tab and copies | `reservations.view`   |
