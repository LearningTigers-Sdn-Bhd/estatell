# Deliverability

## Purpose

Hotels type guest addresses Estatell does not control. Typos bounce, and spam reports hurt. This page keeps guest mail from pausing Estatell's own mail (password resets, night audit), and keeps one careless hotel from stopping every hotel's guest mail.

## Two judges

```
 Estatell ──► MillionSend (our AWS SES) ──► Gmail / Outlook ──► Guest
              JUDGE 1: judges the TEAM      JUDGE 2: judges the DOMAIN
              too many bounces → paused     bad score → spam folder
```

|             | Judge 1: MillionSend and SES                                                                                    | Judge 2: Gmail and Outlook              |
| ----------- | --------------------------------------------------------------------------------------------------------------- | --------------------------------------- |
| Judges      | The MillionSend team (the AWS account, when tenants are off)                                                    | Each domain or subdomain                |
| Limits      | MillionSend risk lines 4% hard bounces, 0.05% complaints. SES reviews at 5% and 0.1%, may pause at 10% and 0.5% | Gmail: spam rate below 0.1%, never 0.3% |
| If exceeded | Sending stops                                                                                                   | Mail goes to spam                       |
| Protection  | A separate team and SES tenants                                                                                 | A separate subdomain                    |

## Setup

| Layer         | What                                                                                  | Protects against                            |
| ------------- | ------------------------------------------------------------------------------------- | ------------------------------------------- |
| Subdomain     | Guest mail from `guests.estatell.com`; app mail stays on `notifications.estatell.com` | Guest mail dragging app mail into spam      |
| Separate team | MillionSend team **Estatell Guests**, with its own API key and webhook                | A guest-mail pause stopping app mail        |
| SES tenants   | `SES_TENANTS=true` on our MillionSend                                                 | AWS pausing the whole account, not one team |

### Guest mailer

A second mailer, `millionsend_guests`, with the same `MillionSendTransport` and its own key. Every guest email uses it: the ones in this module and today's guest notifications (`OnlineBookingConfirmed`, `OnlineBookingCancelled`, `LateOnlinePaymentRefunded`, `ConciergeStayLink`, `ConciergeWalkInConfirmed`, `StayCheckedOutThanks`, `EInvoiceForGuest`, `PosDigitalReceipt`). Each starts its message with `guestMailMessage()` from the `App\Concerns\SendsGuestMail` trait, which sets the mailer and the From address. Staff and system mail stay on the default mailer.

| Variable                            | Meaning                               |
| ----------------------------------- | ------------------------------------- |
| `MILLIONSEND_GUESTS_API_KEY`        | API key of the Estatell Guests team   |
| `MILLIONSEND_GUESTS_WEBHOOK_SECRET` | Signing secret of that team's webhook |
| `GUEST_MAIL_FROM_ADDRESS`           | `bookings@guests.estatell.com`        |
| `GUEST_MAIL_MAILER`                 | `millionsend_guests` in production    |

- `GUEST_MAIL_MAILER` defaults to `MAIL_MAILER`, so development (`mailbox`) and tests (`array`) need no change.
- The `millionsend_guests` mailer reads only `MILLIONSEND_GUESTS_API_KEY`. With no key it refuses to build; it never uses the app team's key.

Guest mail is never sent through the app team, not even when the guest team is paused.

### SES tenants

With `SES_TENANTS=true`, MillionSend gives each team its own SES tenant. Suspending a team disables only its tenant; other teams keep sending. It is off by default when self-hosted (`SES_TENANTS` defaults to `IS_CLOUD`). Turning it on needs the tenant actions in the `millionsend-ses` IAM policy first. Shared with every team even then: the SES account's bounce suppression list (fine: a dead address is dead for everyone), the daily quota and the send rate. See [MillionSend self-hosting](https://docs.millionsend.com/self-hosting#ses-tenants-per-team-reputation).

To verify: whether `SES_TENANTS=true` is set on our instance. It blocks nothing: the guest team, the address check and the auto-pause are built either way, and only this section changes once it is confirmed.

## Address check

Most bounces are typos and dead domains. Staff are never stopped while typing: an address is always saved, and the check runs when Estatell sends. Decided on 2026-12-10: no error messages on entry.

| Step | Check                                                      | When         | Result                                                             |
| ---- | ---------------------------------------------------------- | ------------ | ------------------------------------------------------------------ |
| 1    | Format (`email:rfc`, as today)                             | On save      | Refused, as before this module                                     |
| 2    | Common misspelling (`gmial.com`, `hotmal.com`, `yaho.com`) | While typing | A quiet hint under the field: "Did you mean ali@gmail.com? Use it" |
| 3    | The domain takes mail (MX record, or an A record)          | On send      | Skipped with `address_refused`                                     |
| 4    | Bounced or complained before (`mail_events`, blind index)  | On send      | Skipped with `address_refused`                                     |

- **The hint** is `suggestEmail()` in `resources/js/lib/email-suggestion.ts`, shown by the `EmailSuggestionHint` component. It checks a short list of common domains by edit distance, with a swap of two letters counted as one edit. No package, no request. It never blocks saving. It shows on the guest sheet, the booking guest field, the registration card, the package booker, the e-invoice email dialog and the POS receipt email.
- **The send-time checks** are `App\Services\Guests\GuestEmailAddress`: `canReceiveMail()`, `bouncedBefore()` and `isSendable()`. Sending uses them from [Send from a reservation](03-send-from-reservation.md) on.
- **The domain lookup** is `MailDomainLookup`: an MX record, or with none an A or AAAA record (RFC 5321). A null MX (RFC 7505) takes no mail. Each answer is cached for a day. When DNS itself fails, the domain counts as taking mail, so a slow DNS server never stops an email. It uses PHP's `dns_get_record`, so `ext-intl` is not needed. Tests swap it for a fake.
- Channel and booking engine imports never refuse an address either. A bad one is skipped at send time like any other.
- No mailbox probing over SMTP. It is unreliable and hurts reputation.

## Auto-pause per property

MillionSend pauses the whole guest team, so every hotel at once. Estatell pauses one hotel first, below MillionSend's lines.

```
 Hotel A bounces ──► 3%: Estatell pauses Hotel A only
                     4%: MillionSend pauses the Guests team (all hotels)
                     AWS: pauses the account (only when tenants are off)
```

| Measure (last 7 days, from `mail_events`) | Warn the owner | Pause                      |
| ----------------------------------------- | -------------- | -------------------------- |
| Hard bounces                              | 2%             | 3%, with at least 50 sends |
| Complaints                                | 1              | 2                          |

- `guest-emails:check-health` runs every hour (`onOneServer`).
- A paused property cannot use Send email, and its rules skip with `property_paused`. The default Booking confirmation rule still sends.
- The banner shows on Settings › Emails, the Send email sheet and the Emails tab: "Custom emails and automatic rules are paused. Too many emails bounced (6.2% this week). Booking confirmations still send. Check guest emails, then contact support."
- A platform admin lifts the pause on the admin property page. It does not lift itself.
- `property_email_settings` holds `paused_at`, `paused_reason` and `paused_until_cleared_by`.

## When MillionSend pauses

| Signal                                                 | Estatell does                                                                         |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------- |
| Webhook `deliverability.warning`                       | Notify platform admins                                                                |
| Webhook `deliverability.paused`                        | Notify platform admins, stop automatic rules for every property, show an admin banner |
| Send answers 403 (paused, suspended or restricted key) | Mark the send `failed` with the provider message. No retry                            |

- Failed sends show on the Emails tab with **Resend**.
- Rules start again when an admin clears the admin banner after MillionSend reinstates the team.

## Webhook

The guest team registers its own webhook to the same endpoint, `POST /webhooks/millionsend`. `VerifyMillionSendSignature` accepts either secret. Add `deliverability.warning` and `deliverability.paused` to the events in the [mail log](../04-notifications/03-mail-log.md#delivery-webhooks).
