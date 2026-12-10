# Build plan

One branch, `feat/guest-emails`, and one PR. Each step is one commit that passes its tests on its own. The checklist item is in [checklist.md](../checklist.md#38-guest-emails).

| #   | Commit                                                              | Part | Builds                                                                                                                                       | Docs                                                                  |
| --- | ------------------------------------------------------------------- | ---- | -------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| 1   | `docs(emails): plan guest emails and delivery safety`               | –    | This module and the linked updates                                                                                                           | All                                                                   |
| 2   | `feat(mail): send guest mail through the guests team and subdomain` | B    | The `millionsend_guests` mailer, `GUEST_MAIL_FROM_ADDRESS`, today's guest notifications moved to it, the second webhook secret, 403 handling | [Deliverability](08-deliverability.md#guest-mailer)                   |
| 3   | `feat(guests): check email addresses on entry`                      | B    | `GuestEmailAddress` and `MailDomainLookup` for send time, the quiet misspelling hint. Nothing refused on entry                               | [Address check](08-deliverability.md#address-check)                   |
| 4   | `feat(emails): add custom guest emails`                             | A    | `GuestEmailPlan`, `kind` and `name` on `property_guest_emails`, the tabs, New email, the shared placeholders                                 | [Emails](02-emails.md)                                                |
| 5   | `feat(reservations): send an email from a reservation`              | A    | `SendGuestEmail`, `guest_email_sends`, the send sheet, the Emails tab, Log › Sent emails                                                     | [Send](03-send-from-reservation.md), [Sent emails](04-sent-emails.md) |
| 6   | `feat(emails): send emails by rule`                                 | A    | `guest_email_rules`, `guest_email_rule_runs`, the Automatic tab, the rule Sheet, default rules, the scheduler                                | [Automatic emails](05-automatic-emails.md)                            |
| 7   | `feat(emails): pause sending on high bounces`                       | B    | `guest-emails:check-health`, the property pause and banner, the `deliverability.*` webhooks, Sending health                                  | [Auto-pause](08-deliverability.md#auto-pause-per-property)            |
| 8   | `feat(emails): count usage and bill the email plan`                 | A    | `mail_usage`, the usage bar, quota notifications, `service_fee`, `service_fee_prices`, plan periods                                          | [Usage and billing](07-usage-and-billing.md)                          |
| 9   | `feat(emails): send from the hotel's own subdomain`                 | A    | `CustomMailDomain`, `property_mail_domains`, the domain section, `guest-emails:check-domains`                                                | [Sending](06-sending.md)                                              |

Step 7 lands in the same PR as step 6, so automatic emails never run without the auto-pause.

## Before deploy

Nothing blocks building. Tests use the `array` mailer and local development uses `/mailbox`. Only sending real guest mail needs:

- The MillionSend team **Estatell Guests**, with `guests.estatell.com` verified and a webhook to `/webhooks/millionsend`.
- Its key and secret set in Coolify.

`SES_TENANTS` does not block any step either. The build goes ahead without it; when its setting is confirmed, adjust [SES tenants](08-deliverability.md#ses-tenants) and nothing else.
