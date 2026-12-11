# Sending

## Purpose

Set who guest emails come from and where replies go, and show the property how its guest emails are doing.

## Settings › Emails › General

The second link tab on [Settings › Emails](02-emails.md#settings--emails).

```
Settings / Guest experience / Emails / General
┌──────────────────────────────────────────────────────────────┐
│ Emails                                                       │
│ [✉ Emails] [⚙ General]                                        │
├──────────────────────────────────────────────────────────────┤
│ ┌──┐ Sender                                                  │
│ │@ │ Who guest emails come from and where replies go.        │
│ └──┘                                                         │
│ Sender name              Sends from (read-only)              │
│ [Sand Bay Resort      ]  [sandbay@guests.estatell.com ]      │
│ Reply-to                                                     │
│ [frontdesk@sandbay.com]                                      │
│ Guests' replies go here.                                     │
├──────────────────────────────────────────────────────────────┤
│                                    [Discard]  [Save changes] │
└──────────────────────────────────────────────────────────────┘
```

The Save bar and unsaved-changes guard cover Sender only. Sending health is read-only and sits in the right rail of both tabs:

```
┌─ Sending health ─────────────────┐
│ ┌──┐ Sending health              │
│ │♥ │ Your guest emails over the  │
│ └──┘ last 7 days.                │
│ Content score  9.6/10 Excellent  │
│ Sent                        498  │
│ Bounced            ⚠ 12 (2.4%)   │
│ Complaints                    0  │
│ Bounced: addresses that do not   │
│ exist. Complaints: guests who    │
│ marked an email as spam.         │
│ ⚠ 3 Payment reminder emails      │
│   looked like promotions.        │
│ Most bounces: gmial.com (4), …   │
│ [ⓘ Writing tips]                 │
└──────────────────────────────────┘
```

## Sender

| Field       | Rule                                                                |
| ----------- | ------------------------------------------------------------------- |
| Sender name | Defaults to the property's name. Up to 70. No `<`, `>` or `@`       |
| Reply-to    | Defaults to the property's contact email. Gets the misspelling hint |
| Sends from  | Read-only. See [From address](#from-address)                        |

Saved in `property_email_settings`, one row per property:

| Column                     | Type                      | Note                                                            |
| -------------------------- | ------------------------- | --------------------------------------------------------------- |
| `property_id`              | foreign key               | Unique                                                          |
| `sender_name`              | string(70), nullable      | Empty means the property's name                                 |
| `reply_to`                 | text, encrypted, nullable | Empty means the property's contact email                        |
| `payment_reminder_enabled` | boolean                   | Default true. See [Reminders](05-automatic-emails.md#reminders) |
| `pre_arrival_enabled`      | boolean                   | Default true                                                    |
| `warned_at`                | timestamp, nullable       | The last [owner warning](08-deliverability.md#owner-warning)    |

No row means every default. Step 6 creates the table with every column; the reminder switches are used from step 8 and `warned_at` from step 9.

## From address

```
From:     Sand Bay Resort <sandbay@guests.estatell.com>
Reply-To: frontdesk@sandbay.com
```

| Property   | From address                   |
| ---------- | ------------------------------ |
| Has a slug | `{slug}@guests.estatell.com`   |
| No slug    | `bookings@guests.estatell.com` |

- The slug is `properties.slug`, set when the [booking website](../29-booking-engine/01-overview.md) is set up. It cannot change once the site is published, except by an admin.
- One verified domain (`guests.estatell.com`) covers every address before the @. No DNS work per hotel.
- `GUEST_MAIL_FROM_ADDRESS` stays as the address with no slug, and its domain is the domain of every slug address. `GuestEmailSender::for()` works out the name, address and reply-to; `SendGuestEmail` (and the POS receipt) set it on the notification, and `SendsGuestMail::guestMailMessage()` applies it.
- The sent copy keeps the From address used, so a later slug change never rewrites history.
- A subdomain per hotel is not planned. The content score per property already shows which hotel pulls the team score down.

## Sending health

The property's last 7 days, worked out on page load:

| Figure        | From                                                                                                                                                     |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Content score | The average `content_score` of its `guest_email_sends`, with its band                                                                                    |
| Sent          | Its `guest_email_sends` with status `sent`                                                                                                               |
| Bounced       | Sends whose `mail_events` row is `bounced` with `bounce_type` `permanent` (a hard bounce), as a count and a share of Sent. A full mailbox is not counted |
| Complaints    | Sends whose `mail_events` row is `complained`                                                                                                            |
| Promotions    | Sends with `marketing` true, grouped by email                                                                                                            |
| Most bounces  | The 3 recipient domains with the most bounces                                                                                                            |

A figure past the [warning lines](08-deliverability.md#owner-warning) shows ⚠. With fewer than 20 sends, the content score shows – and the rail says how many emails it needs. The band uses MillionSend's cut-offs: 9.0 and up Excellent, 7.0–8.9 Good, 5.0–6.9 Needs attention, below 5.0 At risk. See [Deliverability](08-deliverability.md).

- Everything is counted through `guest_email_sends`, so staff and app mail never count. Only sends with status `sent` count. One send is one, whatever its cc; [Email counts](07-email-counts.md#counting) counts recipients instead.
- `SendingHealth` works the figures out and holds the warning lines; the owner warning uses it too. Both tabs of Settings › Emails show it in the right rail: a list of four figures (Content score, Sent, Bounced, Complaints), a notice for emails that looked like promotions, the bounce domains and Writing tips.
- `recipient` is encrypted, so the bounce domains are grouped in PHP, not SQL.

## Audit

`email_settings.updated` (old and new values).

## On hold: your own domain (white label)

Kept for later behind the `CustomMailDomain` flag, a child of `CustomGuestEmails`: it can be on only while `CustomGuestEmails` is on. Not built in this PR. On the General tab it adds a **Your own domain** section under Sender.

### Rules

- Only a subdomain is taken (`mail.hotel.com`, at least three labels). MillionSend does not register a main domain. A main domain is refused with "Use a subdomain such as mail.yourhotel.com."
- The From address is `{slug}@{subdomain}`. Replies still go to the reply-to.
- One domain per property.

### Flow

1. **Add domain** calls MillionSend `POST /domains` with the guest team's key. The response's records are stored and shown.
2. The hotel adds the records at its DNS host. Each record has a copy button.
3. `guest-emails:check-domains` runs every 10 minutes for `pending` domains (`POST /domains/{id}/verify`), up to 72 hours. **Verify** runs it at once.
4. Verified: guest mail for this property sends from the subdomain.
5. Failed or later broken: guest mail falls back to `guests.estatell.com` at once, and the owner gets an in-app notification.

| Flag | Domain        | Sends from            |
| ---- | ------------- | --------------------- |
| Off  | Any           | `guests.estatell.com` |
| On   | None, pending | `guests.estatell.com` |
| On   | Verified      | `mail.hotel.com`      |

Turning the flag off hides the section and sends from `guests.estatell.com` again. The domain row is kept.

**Remove domain** (⋯ menu, AlertDialog) calls `DELETE /domains/{id}` and deletes the row.

### `property_mail_domains`

| Column               | Type                | Note                                         |
| -------------------- | ------------------- | -------------------------------------------- |
| `property_id`        | foreign key         | Unique                                       |
| `domain`             | string(253)         | Lower case                                   |
| `provider_domain_id` | string              | MillionSend's id                             |
| `status`             | string(20)          | `pending`, `verified`, `failed`              |
| `records`            | jsonb               | The DNS records as MillionSend returned them |
| `verified_at`        | timestamp, nullable |                                              |
| `last_checked_at`    | timestamp, nullable |                                              |

`records` is a raw provider payload, one of the allowed uses of jsonb.

Audit adds `mail_domain.added`, `mail_domain.verified`, `mail_domain.failed` and `mail_domain.removed`.
