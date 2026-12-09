# Usage and billing

## Purpose

Count the emails each property chooses to send, show it to them, and bill the email plan each month through the commission ledger.

## The plan

| Item              | Value                                                              |
| ----------------- | ------------------------------------------------------------------ |
| Feature flag      | `GuestEmailPlan` (Pennant, off until a platform admin turns it on) |
| Included          | 5,000 emails a month                                               |
| Price             | RM 25 a month                                                      |
| Over the included | RM 5 for each 1,000 started                                        |
| Over the quota    | Emails keep sending. Never blocked                                 |
| White label       | `CustomMailDomain`, a separate add-on. Price to decide             |

The amounts are platform settings with an effective date, not code, so a price change needs no deploy. See [Price settings](#price-settings).

## What counts

| Counts                          | Free                                                                            |
| ------------------------------- | ------------------------------------------------------------------------------- |
| Emails sent from **Send email** | The default rules Booking confirmation and Thank you (they replace system mail) |
| Emails sent by every other rule | E-invoice email, concierge stay link, all staff and system mail                 |
| Each recipient: To + Cc + Bcc   | Failed and suppressed sends                                                     |
|                                 | Test emails to staff (**Send a test to me**)                                    |

A property is never billed for an email it got before the plan. Payment reminder and Pre-arrival info are default rules too, but they are new emails, so they count.

## Counting

- `SendGuestEmail` sets the `X-Estatell-Billable: {count}` header on billable mail.
- `RecordMailEvent` adds the count to `mail_usage` when it writes a `sent` row that has a `provider_message_id` and the header. A retry only follows a failure, and failures never count, so nothing is counted twice.
- The month is the calendar month in the property's time zone.

### `mail_usage`

| Column            | Type                  | Note                                 |
| ----------------- | --------------------- | ------------------------------------ |
| `property_id`     | foreign key           |                                      |
| `period`          | char(7)               | `2026-12`                            |
| `billable_count`  | integer               | Added to with an atomic upsert       |
| `billed_entry_id` | foreign key, nullable | The `service_fee` entry, once billed |

Unique (`property_id`, `period`). Rows are kept forever (one per property per month). No reset job: a new month is a new row.

## What staff see

- The usage bar on Settings › Emails: "1,240 of 5,000 emails this month".
- Over the included: "+340 over the plan · about RM 5".
- An in-app and mail notification to the owner at 80% and at 100%, once each a month (`EmailQuotaReached`, `NotificationType`).
- The month's line on Finance › Payouts, from the voucher.

## Billing

On the 1st, `guest-emails:bill-usage` (`onOneServer`) writes one entry for the month before, for each property with an open email plan period:

| Type          | Sign | Amount                                             | Key                                               |
| ------------- | ---- | -------------------------------------------------- | ------------------------------------------------- |
| `service_fee` | −    | RM 25 + RM 5 × ceil(max(0, count − 5,000) ÷ 1,000) | `service-fee:guest_emails:{property_id}:{period}` |

- Written through `PostCommissionEntry`, so a second run writes nothing.
- The entry carries `service = guest_emails` and a description ("Guest emails Dec 2026: 6,120 emails").
- A month the plan was on only part of: not charged. The plan is charged from the first full month.
- The amount is taken from the next payout, or, with no booking engine money, carried forward and paid by bank transfer, as the [ledger](../30-commission-fees/03-ledger.md) does today.

### Plan periods

The plan is turned on and off with a charging period, like the commission services: `property_commission_periods` with `service = guest_emails`. Starting a period turns on `GuestEmailPlan`; ending it turns it off at the end of the period's last day. Done on the admin property page's Commissions tab, renamed **Services**.

## Price settings

`service_fee_prices`: `service`, `base_amount`, `included_count`, `step_count`, `step_amount`, `effective_from`, `created_by`. Unique (`service`, `effective_from`). The migration seeds `guest_emails`: 25.00, 5,000, 1,000, 5.00, from 2026-12-01. Edited in the admin settings, next to commission rates.
