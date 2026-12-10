# Email counts

## Purpose

Show platform admins how many guest emails each property sends. There is no quota and no billing (dropped on 2026-12-10), but the numbers help if pricing comes back and show which properties send the most.

## Admin › Property › Emails

A tab on the admin property page. Platform admins only; properties do not see it.

```
Admin / Properties / Sand Bay Resort / Emails
┌─ Guest emails sent ──────────────────────────────────┐
│ Month      Sent    Delivered  Bounced  Content       │
│ Dec 2026   1,240     1,201      18      9.6          │
│ Nov 2026   4,310     4,255      31      9.4          │
│ Oct 2026   3,980     3,940      22      9.7          │
├──────────────────────────────────────────────────────┤
│ Dec 2026 by email                                    │
│ Booking confirmation 610 · Payment reminder 280 ·    │
│ Pre-arrival 190 · Thank you 120 · Concierge 30 · …   │
└──────────────────────────────────────────────────────┘
```

## Counting

- Read from `guest_email_sends` on page load. No `mail_usage` table and no counting job.
- **Sent** is the sum of `recipient_count` for rows with status `sent`: each recipient is one email.
- **Delivered** and **Bounced** come from the linked `mail_events` rows. After `mail_events` drops a row (90 days), the send keeps its last known status.
- **Content** is the average `content_score` of the month.
- The month is the calendar month in the property's time zone. The last 12 months show.
- Skipped and failed sends are not counted.

Uses the index (`property_id`, `email`, `sent_at`) on `guest_email_sends`. See [Sent emails](04-sent-emails.md#guest_email_sends).
