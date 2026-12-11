# Mail log

## Purpose

Answer "did that email go out?" from inside the app. Every message that the mailer sends leaves one row, so a platform admin can find it by recipient or subject.

## Rows

Table `mail_events`. One row per send attempt. A queued job that retries leaves one row for each try.

| Column                | Meaning                                                                                                                                                                                           |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `property_id`         | The property the mail was triggered from, otherwise the recipient's property if they are staff.                                                                                                   |
| `actor_type`          | `MailActorType`: `system`, `property`, `partner`, `admin`, `guest`, `company`. Empty on old rows.                                                                                                 |
| `actor_user_id`       | The user who triggered the mail. Empty for system and guest mail.                                                                                                                                 |
| `notification_type`   | The notification class, for example `GoLiveApproved`. Empty for mail that is not a notification.                                                                                                  |
| `recipient`           | The first `to` address. Encrypted (CipherSweet) with an exact-match blind index.                                                                                                                  |
| `recipient_count`     | How many `to` addresses the message had.                                                                                                                                                          |
| `subject`             | Plain text. The body is never stored.                                                                                                                                                             |
| `status`              | `MailStatus`: `sent`, `delivered`, `bounced`, `complained`, `failed`, `suppressed`.                                                                                                               |
| `bounce_type`         | `MailBounceType`, only for a bounce: `permanent` (a hard bounce, and MillionSend suppresses the address), `transient` or `undetermined` (SES gave up after retrying, for example a full mailbox). |
| `provider_message_id` | The id the mail provider returned. Empty when the send failed. Webhooks use it later.                                                                                                             |
| `error`               | The provider message when the send failed.                                                                                                                                                        |
| `sent_at`             | When the attempt happened.                                                                                                                                                                        |

`sent` means the provider accepted the message. It does not mean the guest received it. The delivery webhooks move it on (see below).

## How rows are written

- A `MessageSending` listener in `AppServiceProvider` copies the notification class from the mail data into the `X-Estatell-Notification` header. A `MessageSent` listener then calls the `RecordMailEvent` Action for every message, whichever mailer sent it. No notification class changes.
- `MillionSendTransport` adds headers to the original message after the call: `X-Estatell-Mail-Status` (`suppressed` when every recipient was suppressed, `failed` on HTTP 403), `X-Estatell-Mail-Error` (the provider message on HTTP 403) and `X-Estatell-Provider-Message-Id`. The listener reads them. The headers are not sent to the provider.
- A failed send throws before `MessageSent` fires, so the transport calls `RecordMailEvent` with `failed` and then throws as before. The queued job still retries.
- HTTP 403 is the exception: a paused or suspended team cannot send on a retry. The transport returns without throwing, and the listener writes the `failed` row with the error.

## Who triggered the mail

`MailActorResolver` decides the actor. A queued mail has no signed-in user, so a `Context::dehydrating` callback stores the actor as hidden Context on the job, and `RecordMailEvent` reads it back.

| Actor      | When                                                                                          |
| ---------- | --------------------------------------------------------------------------------------------- |
| `admin`    | The signed-in user is a platform admin, also while viewing a property through support access. |
| `partner`  | The signed-in user belongs to a partner.                                                      |
| `company`  | The signed-in user is a company portal user.                                                  |
| `property` | Any other signed-in user.                                                                     |
| `guest`    | Nobody is signed in and the request is on the booking engine API.                             |
| `system`   | Everything else: scheduled jobs, webhooks and other requests with nobody signed in.           |

A payment webhook counts as `system`, even when the guest's payment caused it.

Rows from before these columns were filled once, only where the type shows the actor: online booking mail is `system`, and night audit mail takes the `trigger` and `run_by` of the audit completed at that property in the hour before the mail. Other old rows stay empty.

Mail to a guest or an agent has no staff recipient to find the property from, so its sender wraps the send in `Context::scope` with `MailActorResolver::PROPERTY_CONTEXT_KEY`. Old rows of those types took the property from the subject, when exactly one property has that name.

## Admin page

`/admin/mail-log`, platform admins only (`can:admin`). It is read-only, so it has no `support.2fa` middleware.

- Status counts, status and property filters, a date range, search and pagination in the URL.
- A "Triggered by" column after "Sent". The first line is the property when it is known, otherwise the actor type. The next line is the actor type and the person, partner or company. A row with neither a property nor an actor shows "—".
- Search by an exact email address (blind index) or by part of the subject.
- A detail page shows the full row.
- The sidebar item is "Mail log".

## Retention

`PruneMailEvents` deletes rows older than 90 days (`MailEvent::RETENTION_DAYS`). It runs daily at 03:45 from `routes/console.php`, on one server. Running it twice deletes nothing more. The encrypted recipient and its blind index rows go with the row.

## Privacy

A mail log keeps recipient addresses for 90 days. Addresses are encrypted at rest. Subjects can name a property or a person, so only platform admins see the page.

## Delivery webhooks

MillionSend tells estatell what happened to a message after it accepted it. The endpoint is `POST /webhooks/millionsend`. It uses Standard Webhooks signatures, the Resend and Svix format. To verify: the exact payload fields, until a real delivery is seen. The code reads `type` and `data.email_id`, the bounce reason from `data.bounce.message` and the bounce type from `data.bounce.type` (MillionSend's docs: `Permanent`, `Transient`, `Undetermined`).

| Event                                             | Row status   | Note                                                                                                                                            |
| ------------------------------------------------- | ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `email.delivered`                                 | `delivered`  | The recipient's server accepted the message.                                                                                                    |
| `email.bounced`                                   | `bounced`    | The reason goes in `error`, the type in `bounce_type`.                                                                                          |
| `email.complained`                                | `complained` | The recipient marked it as spam.                                                                                                                |
| `email.failed`                                    | `failed`     | The provider could not send it.                                                                                                                 |
| `email.suppressed`                                | `suppressed` | The address is on the suppression list.                                                                                                         |
| `deliverability.warning`, `deliverability.paused` | none         | Team-level, no email. Platform admins are told; see [When MillionSend pauses](../38-guest-emails/08-deliverability.md#when-millionsend-pauses). |
| Any other event                                   | none         | Answered 200 and ignored.                                                                                                                       |

The row is found by `provider_message_id`. `MailStatus::canTransitionTo()` decides the move:

- `sent` can become any other status.
- `delivered` can become `bounced` or `complained`, because a later bounce or complaint is real news.
- `bounced`, `complained`, `failed` and `suppressed` do not change.

So a repeated event or an event that arrives late changes nothing.

### Signature check

`VerifyMillionSendSignature` runs before the controller:

- It needs the `webhook-id`, `webhook-timestamp` and `webhook-signature` headers.
- The secret is `MILLIONSEND_WEBHOOK_SECRET`: `whsec_` followed by base64. Decode the part after the prefix to get the key.
- The signature is base64 HMAC-SHA256 of `{id}.{timestamp}.{raw body}`. The header holds one or more space-separated `v1,<signature>` values, and any match passes. That covers key rotation.
- A timestamp more than five minutes off is a replay and gets 401.
- With no secret set, every webhook gets 401.

### Responses

- 200 for a valid signature, even when the event is ignored or the message id is unknown. MillionSend would retry any other answer. The endpoint may also receive events for mail that other apps on the same team sent.
- 401 for a bad or missing signature.

### Two teams

The Estatell Guests team has its own webhook to the same endpoint, signed with `MILLIONSEND_GUESTS_WEBHOOK_SECRET`. `VerifyMillionSendSignature` accepts a signature from either secret. A secret that is not set is skipped. The team whose secret matched is kept on the request (`MailTeam`), so a team-level event knows which team it is about.

### Guest emails

- `deliverability.warning` and `deliverability.paused` notify platform admins. See [Deliverability](../38-guest-emails/08-deliverability.md#when-millionsend-pauses).
- `RecordMailEvent` reads `X-Estatell-Guest-Email-Send` (links the [sent copy](../38-guest-emails/04-sent-emails.md#guest_email_sends)), then queues `FetchEmailInsights` ([content score](../38-guest-emails/08-deliverability.md#the-score)).

### Setup

Your team registers the endpoint with MillionSend (`POST /webhooks` on its API) for the events in the table, and sets the secret in Coolify as `MILLIONSEND_WEBHOOK_SECRET`. The URL is `https://{app domain}/webhooks/millionsend`.
