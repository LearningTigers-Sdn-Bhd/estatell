# Deliverability

## Purpose

Hotels type guest addresses Estatell does not control. Typos bounce, and spam reports hurt. This page keeps guest mail from pausing Estatell's own mail (password resets, night audit), and warns early when one hotel's bounces or wording put every hotel's guest mail at risk.

## Two judges

```
 Estatell ──► MillionSend (our AWS SES) ──► Gmail / Outlook ──► Guest
              JUDGE 1: scores the TEAM      JUDGE 2: judges the DOMAIN
              score too low → paused        bad score → spam folder
```

|             | Judge 1: MillionSend and SES                                                                                                                                  | Judge 2: Gmail and Outlook              |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------- |
| Judges      | The MillionSend team                                                                                                                                          | Each domain or subdomain                |
| Limits      | The team score (see [The score](#the-score)). MillionSend risk lines 4% hard bounces, 0.05% complaints. SES reviews at 5% and 0.1%, may pause at 10% and 0.5% | Gmail: spam rate below 0.1%, never 0.3% |
| If exceeded | Sending stops                                                                                                                                                 | Mail goes to spam                       |
| Protection  | A separate team                                                                                                                                               | A separate subdomain                    |

## Setup

| Layer         | What                                                                                  | Protects against                       |
| ------------- | ------------------------------------------------------------------------------------- | -------------------------------------- |
| Subdomain     | Guest mail from `guests.estatell.com`; app mail stays on `notifications.estatell.com` | Guest mail dragging app mail into spam |
| Separate team | MillionSend team **Estatell Guests**, with its own API key and webhook                | A guest-mail pause stopping app mail   |

### Guest mailer

A second mailer, `millionsend_guests`, with the same `MillionSendTransport` and its own key. Every guest email uses it: the ones in this module and today's guest notifications (`OnlineBookingConfirmed`, `OnlineBookingCancelled`, `LateOnlinePaymentRefunded`, `ConciergeStayLink`, `ConciergeWalkInConfirmed`, `StayCheckedOutThanks`, `EInvoiceForGuest`, `PosDigitalReceipt`). Each starts its message with `guestMailMessage()` from the `App\Concerns\SendsGuestMail` trait, which sets the mailer and the From address. Staff and system mail stay on the default mailer.

| Variable                            | Meaning                                                                                                     |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `MILLIONSEND_GUESTS_API_KEY`        | API key of the Estatell Guests team                                                                         |
| `MILLIONSEND_GUESTS_WEBHOOK_SECRET` | Signing secret of that team's webhook                                                                       |
| `GUEST_MAIL_FROM_ADDRESS`           | `bookings@guests.estatell.com`, for a property with no slug. See [From address](06-sending.md#from-address) |
| `GUEST_MAIL_MAILER`                 | `millionsend_guests` in production                                                                          |

- `GUEST_MAIL_MAILER` defaults to `MAIL_MAILER`, so development (`mailbox`) and tests (`array`) need no change.
- The `millionsend_guests` mailer reads only `MILLIONSEND_GUESTS_API_KEY`. With no key it refuses to build; it never uses the app team's key.

Guest mail is never sent through the app team, not even when the guest team is paused.

## Address check

Most bounces are typos and dead domains. Staff are never stopped while typing: an address is always saved, and the check runs when Estatell sends. Decided on 2026-12-10: no error messages on entry.

| Step | Check                                                                                                         | When         | Result                                                             |
| ---- | ------------------------------------------------------------------------------------------------------------- | ------------ | ------------------------------------------------------------------ |
| 1    | Format (`email:rfc`, as today)                                                                                | On save      | Refused, as before this module                                     |
| 2    | Common misspelling (`gmial.com`, `hotmal.com`, `yaho.com`)                                                    | While typing | A quiet hint under the field: "Did you mean ali@gmail.com? Use it" |
| 3    | The domain takes mail (MX record, or an A record)                                                             | On send      | Skipped with `address_refused`                                     |
| 4    | Bounced or complained before (`mail_events`, blind index). A transient bounce (a full mailbox) does not count | On send      | Skipped with `address_refused`                                     |

- **The hint** is `suggestEmail()` in `resources/js/lib/email-suggestion.ts`, shown by the `EmailSuggestionHint` component. It checks a short list of common domains by edit distance, with a swap of two letters counted as one edit. No package, no request. It never blocks saving. It shows on the guest sheet, the booking guest field, the registration card, the package booker, the e-invoice email dialog and the POS receipt email.
- **The send-time checks** are `App\Services\Guests\GuestEmailAddress`: `canReceiveMail()`, `bouncedBefore()` and `isSendable()`. `SendGuestEmail` uses them. See [Sent emails](04-sent-emails.md#sending).
- **The domain lookup** is `MailDomainLookup`: an MX record, or with none an A or AAAA record (RFC 5321). A null MX (RFC 7505) takes no mail. "Takes mail" is cached for a day and "takes no mail" for an hour, so a domain that was briefly broken is not refused all day. When DNS itself fails, the domain counts as taking mail and nothing is cached, so a slow DNS server never stops an email. It uses PHP's `dns_get_record`, so `ext-intl` is not needed. Tests swap it for a fake.
- Channel and booking engine imports never refuse an address either. A bad one is skipped at send time like any other.
- No mailbox probing over SMTP. It is unreliable and hurts reputation.

## The score

MillionSend gives each team a score out of 10 over the last 30 days. When it drops too low, the team stops sending. Each team is scored on its own, so a low guest score never stops app mail. All properties share the guest team, so one property can lower the score for all.

| Part    | What it measures                                             |
| ------- | ------------------------------------------------------------ |
| Content | MillionSend checks every email it sends and scores it (0–10) |
| Outcome | Complaints and hard bounces against sends                    |

Bands: `excellent`, `good`, `needs_attention`, `at_risk`. Estatell reads both levels through the API (verified in MillionSend's `openapi.json` on 2026-12-10):

| Call                        | Gives                                                                                                                                              | Used for                                     |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- |
| `GET /emails/{id}/insights` | One email's `score`, `band`, `marketing` (looks like a promotion) and the `checks` it failed                                                       | `content_score` and `marketing` on each send |
| `GET /deliverability`       | The team's `score`, `band`, `content_score`, `outcome_score`, `complaint_rate`, `hard_bounce_rate`, `guardrail_status` (`ok`, `warning`, `paused`) | The admin team card                          |

- `LinkGuestEmailSend` links a send to its `mail_events` row and queues `FetchEmailInsightsJob` a minute later, when MillionSend took the email and gave it an id. The job runs the `FetchEmailInsights` Action, which reads the score through `MillionSendInsights` and saves `content_score` (one decimal) and `marketing` on the `guest_email_sends` row. MillionSend works out the score when it sends the email. A failed call is tried 3 times in all (1 and 5 minutes apart), then both stay empty.
- The call uses the key of the guest mailer's team, with the same fallback to the app team key as the mail transport. While guest mail does not go through MillionSend (local, tests), nothing is called.
- There is no check before sending. The score is known only after an email goes out, so the [link guard](02-emails.md#link-guard) and [Writing tips](02-emails.md#writing-tips) work on the wording before it is saved.

## Owner warning

No auto-pause: every guest email is an event email the guest needs, so pausing would stop booking confirmations. Instead the hotel is told early, before the team score drops.

`guest-emails:check-health` runs every hour (`onOneServer`, `withoutOverlapping`) and calls `CheckGuestEmailHealth`. For each live property, over its last 7 days (`SendingHealth`, the same figures as [Sending health](06-sending.md#sending-health)):

| Measure                               | Warn when                 |
| ------------------------------------- | ------------------------- |
| Hard bounces                          | 2% or more, with 50 sends |
| Complaints                            | 1 or more                 |
| Content score                         | Below 7, with 20 sends    |
| Emails MillionSend marks as marketing | 1 or more                 |

- `EmailHealthWarning` (`NotificationType`) goes in-app and by mail to the active staff with `settings.manage`, like the other settings warnings (decided 2026-12-10; owners have this permission). They can turn off the mail copy in their preferences.
- At most once a week per property, not per measure: `property_email_settings.warned_at` is claimed in one update, so two runs send it once. A new problem in the same week waits; the panel always shows today's figures.
- The mail has one line per measure past its line, with the figure: the bounce share and the top bounce domains, the number of complaints, the content score with its band, and each email that looked like a promotion. The button opens Settings › Emails › General, where Sending health and Writing tips are.

```
┌──────────────────────────────────────────────────────┐
│ ⚠ Guest emails need a look                           │
│ 2.4% of guest emails bounced this week (12 of 498).  │
│ 3 Payment reminder emails looked like promotions.    │
│                                   [See sending health]│
└──────────────────────────────────────────────────────┘
```

### For platform admins

- Admin › Properties, All tab, gets **Bounce %** and **Content** columns (last 7 days), with ⚠ past the lines above. `SendingHealthSummaries` works them out for the page of properties in two grouped queries, with the `SendingHealth` lines. A property with no guest email that week shows —.
- Admin › Settings › **Guest emails** shows the team card from `GET /deliverability` (`MillionSendDeliverability`): the team score and band, content and outcome scores, the guardrail status (`MailGuardrailStatus`) and emails sent. Cached for 15 minutes; a failed call is not cached and the tab says MillionSend did not answer. While guest mail does not go through MillionSend (local, tests), nothing is called. The card only shows the status; it never notifies.
- Platform admins are notified by the `deliverability.warning` and `deliverability.paused` webhooks only (decided 2026-12-10), so one problem gives one notice. See [When MillionSend pauses](#when-millionsend-pauses).

## When MillionSend pauses

| Signal                                                 | Estatell does                                              |
| ------------------------------------------------------ | ---------------------------------------------------------- |
| Webhook `deliverability.warning`                       | Notify platform admins                                     |
| Webhook `deliverability.paused`                        | Notify platform admins, show an admin banner               |
| Send answers 403 (paused, suspended or restricted key) | Mark the send `failed` with the provider message. No retry |

- Failed sends show on the reservation's Emails tab and in Log › Sent emails with the provider message.
- Reminders keep running. A send while the team is paused fails the same way and is not retried.
- Both teams post to the same endpoint. `VerifyMillionSendSignature` keeps the team whose secret matched (`MailTeam`: `app` or `guests`), so a pause of the app team (staff and system mail) is caught too.
- `RecordMailTeamDeliverability` sends `MailTeamDeliverabilityAlert` (mail and bell) to every active platform admin, with the team, measure, rate, limit, window and a link to MillionSend. The rate and limit show as MillionSend sends them (to verify: fraction or percent).
- A pause sets `platform_settings.app_mail_paused_at` or `guest_mail_paused_at`, claimed in one update, so a repeated pause tells no one. A webhook delivered twice (same `webhook-id`) is acted on once, so a late redelivery of a pause does not bring back a banner an admin cleared.
- While a team is paused, every admin page shows a red banner: the team, since when, and what fails. MillionSend sends no event when it reinstates a team, so an admin clicks **Clear** (`DELETE /admin/mail-teams/{team}/pause`, `support.2fa`) after checking MillionSend. `ClearMailTeamPause` logs it.

## Webhook

The guest team registers its own webhook to the same endpoint, `POST /webhooks/millionsend`. `VerifyMillionSendSignature` accepts either secret. Both teams' webhooks include `deliverability.warning` and `deliverability.paused`; see the [mail log](../04-notifications/03-mail-log.md#delivery-webhooks).
