# Email counts

## Purpose

Show platform admins how many guest emails each property sends. There is no quota and no billing (dropped on 2026-12-10), but the numbers help if pricing comes back and show which properties send the most.

## Admin › Property › Emails

A tab on the admin property page. Platform admins only; properties do not see it. Each month row opens to every guest email, with the same columns: the ones sent first (most first), then the rest with 0. All rows start closed.

```
Admin / Properties / Sand Bay Resort / Emails
┌─ Guest emails sent ──────────────────────────────────────┐
│ Month                  Sent  Delivered  Bounced  Content │
│ ⌄ Dec 2026            1,240      1,201       18      9.6 │
│     Booking confirmation 610        601        9      9.7 │
│     Payment reminder     280        274        5      9.4 │
│     Thank you            120        118        1      9.8 │
│ › Nov 2026            4,310      4,255       31      9.4 │
│ › Oct 2026            3,980      3,940       22      9.7 │
└──────────────────────────────────────────────────────────┘
```

## Counting

- `GuestEmailCounts` reads `guest_email_sends` on page load. No `mail_usage` table and no counting job.
- **Sent** is the sum of `recipient_count` for rows with status `sent`: each recipient is one email. [Sending health](06-sending.md#sending-health) counts sends (messages) instead, so an email with a cc counts 2 here and 1 there.
- **Delivered** and **Bounced** come from the linked `mail_events` rows, counted by recipient too. Delivered includes complaints (the email arrived). Bounced is hard bounces only, as in [Sending health](06-sending.md#sending-health).
- `mail_events` keeps its rows 90 days. An older send has no linked row, so it counts in Sent but not in Delivered or Bounced. The tab says so. (Corrected 2026-12-10: the send does not keep a last known status.)
- **Content** is the average `content_score` of the month, or of the email in that month.
- The month is the calendar month in the property's time zone. The last 12 months show; a month with no email sent is left out.
- Skipped and failed sends are not counted.

Uses the index (`property_id`, `email`, `sent_at`) on `guest_email_sends`. See [Sent emails](04-sent-emails.md#guest_email_sends).
