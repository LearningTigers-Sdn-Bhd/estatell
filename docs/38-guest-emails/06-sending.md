# Sending

## Purpose

Set who guest emails come from and where replies go, and, with white label, send from the hotel's own subdomain.

## Settings › Emails › Sending

```
┌──────────────────────────────────────────────────────────────────────────┐
│ [✉ Emails] [⚡ Automatic] [@ Sending]                                     │
├──────────────────────────────────────────────────────────────────────────┤
│ @ Sender                                                                 │
│ Sender name  [Sand Bay Resort          ]                                 │
│ Reply-to     [reservations@sandbay.com ]                                 │
│ Sends from   bookings@guests.estatell.com                                │
├──────────────────────────────────────────────────────────────────────────┤
│ 🌐 Your own domain                                    Add-on · Not set   │
│ Subdomain    [mail.sandbayresort.com   ]   [Add domain]                  │
│ Use a subdomain such as mail.yourhotel.com. Your main domain and its     │
│ email stay as they are.                                                  │
│ ┌ after Add ────────────────────────────────────────────────────────┐    │
│ │ Status: ◐ Waiting for DNS          Last check 2 min ago [Verify]  │    │
│ │ Type   Name                         Value                 Status  │    │
│ │ TXT    send.mail.sandbayresort.com  v=spf1 include:…  [⧉] ✓       │    │
│ │ TXT    resend._domainkey.mail…      p=MIGfMA0…        [⧉] …       │    │
│ │ MX     send.mail.sandbayresort.com  feedback-smtp…    [⧉] …       │    │
│ └───────────────────────────────────────────────────────────────────┘    │
├──────────────────────────────────────────────────────────────────────────┤
│ ⏸ Sending health      Bounces 0.8% · Complaints 0 (last 7 days)    OK    │
└──────────────────────────────────────────────────────────────────────────┘
```

The record names above show the shape only. The real ones come from MillionSend.

## Sender

| Field       | Rule                                                                           |
| ----------- | ------------------------------------------------------------------------------ |
| Sender name | Defaults to the property's name. Up to 70. No `<`, `>` or `@`                  |
| Reply-to    | Defaults to the property's contact email. Gets the misspelling hint            |
| Sends from  | Read-only: `bookings@guests.estatell.com`, or the verified white label address |

Saved in `property_email_settings` (`sender_name`, `reply_to`), one row per property. The Save bar and unsaved-changes guard, as on other settings tabs.

## Your own domain (white label)

Shown only with the `CustomMailDomain` feature flag (Pennant, off until a platform admin turns it on).

### Rules

- Only a subdomain is taken (`mail.hotel.com`, at least three labels). MillionSend does not register a main domain. A main domain is refused with "Use a subdomain such as mail.yourhotel.com."
- The From address is `bookings@{subdomain}`. Replies still go to the reply-to.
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

## Sending health

Bounce and complaint figures for the property's last 7 days, from `mail_events`. See [Deliverability](08-deliverability.md#auto-pause-per-property).

## Audit

`email_settings.updated`, `mail_domain.added`, `mail_domain.verified`, `mail_domain.failed`, `mail_domain.removed`.
