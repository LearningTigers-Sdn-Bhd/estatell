# Build plan

One branch, `feat/guest-emails`, and one PR. Each step is one commit that passes its tests on its own. The checklist item is in [checklist.md](../checklist.md#38-guest-emails). Trimmed on 2026-12-10: see [Scope change](01-overview.md#scope-change-2026-12-10).

| #   | Commit                                                                | Builds                                                                                                                                                                          | Docs                                                                                                |
| --- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| 1   | `docs(emails): plan guest emails and delivery safety`                 | This module and the linked updates. Done                                                                                                                                        | All                                                                                                 |
| 2   | `feat(mail): send guest mail through the guests team and subdomain`   | The `millionsend_guests` mailer, `GUEST_MAIL_FROM_ADDRESS`, today's guest notifications moved to it, the second webhook secret, 403 handling. Done                              | [Deliverability](08-deliverability.md#guest-mailer)                                                 |
| 3   | `feat(guests): check email addresses on entry`                        | `GuestEmailAddress` and `MailDomainLookup` for send time, the quiet misspelling hint. Nothing refused on entry. Done                                                            | [Address check](08-deliverability.md#address-check)                                                 |
| 4   | `docs(emails): trim guest emails to event emails`                     | This trim                                                                                                                                                                       | All                                                                                                 |
| 5   | `feat(emails): log every guest email sent`                            | `SendGuestEmail`, `guest_email_sends`, a `GuestEmail` case for each of today's 7 booking guest emails, all sent through it, the reservation Emails tab, Log › Sent emails. Done | [Sent emails](04-sent-emails.md)                                                                    |
| 6   | `feat(emails): tabs, sender settings and per-property sender address` | The Emails and General tabs, `property_email_settings` (every column), the slug From address. Done                                                                              | [Emails](02-emails.md#settings--emails), [Sending](06-sending.md)                                   |
| 7   | `feat(emails): let properties edit built-in guest emails`             | Default text for Booking confirmation, Thank you and Concierge stay link, shared placeholders, the link guard, Writing tips. Done                                               | [Emails](02-emails.md)                                                                              |
| 8   | `feat(emails): send payment and pre-arrival reminders`                | The two reminders with their `GuestEmail` cases and default text, their switches, `guest_email_reminder_runs`, `guest-emails:send-reminders`. Done                              | [Reminders](05-automatic-emails.md#reminders)                                                       |
| 9a  | `feat(emails): fetch the content score of each guest email`           | `FetchEmailInsights`, `content_score` and `marketing` on each send. Done                                                                                                        | [The score](08-deliverability.md#the-score)                                                         |
| 9b  | `feat(emails): show sending health on the General tab`                | `SendingHealth`, the Sending health panel, `mail_events.bounce_type`. Done                                                                                                      | [Sending health](06-sending.md#sending-health)                                                      |
| 9c  | `feat(emails): warn the owner when guest emails need a look`          | `guest-emails:check-health`, `EmailHealthWarning`. Done                                                                                                                         | [Owner warning](08-deliverability.md#owner-warning)                                                 |
| 10  | `feat(admin): guest email health and counts per property`             | Bounce % and Content columns, the team card, the Emails tab on the admin property page. Done                                                                                    | [Email counts](07-email-counts.md), [For platform admins](08-deliverability.md#for-platform-admins) |
| 11  | `feat(admin): act on MillionSend deliverability webhooks`             | Handle `deliverability.warning` and `deliverability.paused`: notify platform admins, show the paused banner that an admin clears, for both teams. Done                          | [When MillionSend pauses](08-deliverability.md#when-millionsend-pauses)                             |

## On hold

Not in this PR. Each lands behind its flag when management asks for it.

| Feature                       | Flag                                             | Docs                                                         |
| ----------------------------- | ------------------------------------------------ | ------------------------------------------------------------ |
| Custom emails                 | `CustomGuestEmails`                              | [Emails](02-emails.md#on-hold-custom-emails)                 |
| Send email from a reservation | `CustomGuestEmails`                              | [Send from a reservation](03-send-from-reservation.md)       |
| Rules (Automatic tab)         | `CustomGuestEmails`                              | [Automatic emails](05-automatic-emails.md#on-hold-rules)     |
| White label                   | `CustomMailDomain`, child of `CustomGuestEmails` | [Sending](06-sending.md#on-hold-your-own-domain-white-label) |

## Before deploy

Nothing blocks building. Tests use the `array` mailer and local development uses `/mailbox`. Only sending real guest mail needs:

1. The MillionSend team **Estatell Guests**.
2. `guests.estatell.com` on that team: region ap-southeast-1, "Yes, through another provider" (it is today's guest mail moving, so no warm-up that could hold confirmations). Add its DNS records and wait for Verified. Merge SPF or DMARC into a record that already exists on the same name; never add a second one.
3. A webhook on that team to `/webhooks/millionsend`.
4. In Coolify: `MILLIONSEND_GUESTS_API_KEY` (full access) and `MILLIONSEND_GUESTS_WEBHOOK_SECRET`. `compose.yaml` already defaults `GUEST_MAIL_MAILER` to `millionsend_guests`.
