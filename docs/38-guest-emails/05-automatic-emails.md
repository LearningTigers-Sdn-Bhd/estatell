# Automatic emails

## Purpose

Send the right email at the right time without staff remembering. Two reminders are built now, with fixed timing. The rule builder, where the property chooses which event sends which email, is on hold.

## Reminders

Each reminder is a `GuestEmail` case with default text, added in the same step that sends it (build plan step 8), so Settings › Emails lists it only once it goes out.

Every property gets them, on by default.

| Reminder                | When                             | Sent only when                                                        |
| ----------------------- | -------------------------------- | --------------------------------------------------------------------- |
| Payment reminder        | 14 days before arrival, at 09:00 | A balance is due, no company pays the folio, the source is not an OTA |
| Pre-arrival information | 2 days before arrival, at 10:00  | Always                                                                |

- Times are hotel time. Both go to the booker's email. Only live properties send them.
- The Payment reminder has no pay online button: Estatell has no page where a guest pays a balance. The default text asks the guest to reply or call. The booking details and the balance due are fixed.
- Pre-arrival information has the Manage booking button only for a booking made on the booking website (it has a hold, whose token makes the link). Other bookings get the booking details only.
- The arrival is the first arrival among the reservation's stays that are still Confirmed.
- The reservation must not be cancelled or a no-show, and must have a booker email.
- The property turns each one off with its switch on the [Emails tab](02-emails.md#settings--emails). It cannot change the timing or the conditions.

### Scheduler

`guest-emails:send-reminders` every 15 minutes, `onOneServer`, `withoutOverlapping`.

1. For each live property, find reservations whose target time (arrival minus the days, at the send time, in the property's time zone) is in the past, looking back 2 days. A reservation made after its target time is left out. The Payment reminder also leaves out OTA bookings and bookings a company pays. A switched-off reminder is still visited, so its targets get a `turned_off` row and turning it back on never sends for a target already past.
2. For each, write a `guest_email_reminder_runs` row first, with no outcome yet. The unique key (`reservation_id`, `email`, `target_date`) stops a second send. An error before the send is reported and removes the row, so the next run tries again. A run that stops once the send has started is not tried again: a missed reminder is better than a double one. An error on one reservation never stops the others.
3. Check again just before sending: the reminder is on, the target is at most 24 hours old, the reservation is still Confirmed, the booker has an email and, for the Payment reminder, the booking summary's balance due is above 0.
4. Send through `SendGuestEmail`, or record the skip reason.

| Case                          | Behaviour                                                                       |
| ----------------------------- | ------------------------------------------------------------------------------- |
| Send window                   | 09:00 to 20:00 hotel time. A target outside it waits for 09:00                  |
| Missed runs                   | A target up to 24 hours old still sends; older ones are skipped with `too_late` |
| Reminder turned on today      | Does not send for targets already past                                          |
| Dates change                  | A new target date is a new key, so the reminder moves with the booking          |
| Booking made after the target | Nothing sends (a booking made 3 days before arrival gets no payment reminder)   |

Skip reasons (`GuestEmailSkipReason`): `cancelled`, `paid`, `no_email`, `turned_off`, `too_late`, `address_refused`.

### Storage

- `property_email_settings` gets `payment_reminder_enabled` and `pre_arrival_enabled`, both boolean, default true. See [Sending](06-sending.md#sender).
- `guest_email_reminder_runs`: `property_id`, `reservation_id`, `email` (`GuestEmail`), `target_date` (the hotel date of the target time), `outcome` (`sent` or `skipped`, empty while the run is going), `skip_reason` (`GuestEmailSkipReason`, only when skipped), `guest_email_send_id`, `ran_at`. Unique (`reservation_id`, `email`, `target_date`).

### Audit

`guest_email.reminder_toggled` when a switch changes.

## On hold: rules

Kept for later behind the `CustomGuestEmails` flag. Not built in this PR. When it is built, the two reminders become default rules and `guest_email_reminder_runs` moves into `guest_email_rule_runs`.

### Settings › Emails › Automatic

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Emails                                                    [+ New rule]   │
│ [✉ Emails] [⚡ Automatic] [@ Sending]                                     │
├──────────────────────────────────────────────────────────────────────────┤
│ On   Rule                   When                      Email          ⋯  │
│ [●]  Booking confirmation   When confirmed            Booking conf…  ⋯  │
│ [○]  Payment reminder       14 days before arrival    Payment rem…   ⋯  │
│                             · balance due · not OTA                      │
│ [●]  Cut-off reminder       7 days before arrival     Cut-off rem…   ⋯  │
│                             09:00 · balance due · Direct, Walk-in        │
│ [●]  Thank you              1 day after check-out     Thank you      ⋯  │
│ [○]  Pre-arrival info       2 days before arrival     Pre-arrival…   ⋯  │
├──────────────────────────────────────────────────────────────────────────┤
│ ⓘ Rules send between 09:00 and 20:00, hotel time. Turning a rule on      │
│   does not send for bookings whose time has passed.                      │
└──────────────────────────────────────────────────────────────────────────┘
```

- The switch saves at once (`AutoSaveStatus`), with a toast.
- **⋯**: Edit, Duplicate, Delete (custom rules; an AlertDialog). Default rules cannot be deleted, only turned off.
- Needs `settings.manage` and `CustomGuestEmails`.

### Rule form (Sheet)

```
┌──────────────────────────────────────┐
│ Edit rule                          ✕ │
│ Name     [Cut-off reminder        ]  │
│ Email    [Cut-off reminder      ▾]   │
│ When                                 │
│ [ 7 ] [days ▾] [before arrival   ▾]  │
│ Send at  [09:00 ▾]                   │
│ Only if                              │
│ ☑ Balance is due                     │
│ ☐ Booker is a company                │
│ Sources  [Direct ✕][Walk-in ✕][▾]    │
│ Send to                              │
│ ☑ Booker   ☐ All guests in booking   │
│ Cc       [                       ]   │
│ ──────────────────────────────────── │
│ Next 7 days: 4 bookings match        │
│             [Cancel]  [Save rule]    │
└──────────────────────────────────────┘
```

### Triggers

`GuestEmailTrigger`:

| Trigger          | Fires                                  | Offset    | Send at     |
| ---------------- | -------------------------------------- | --------- | ----------- |
| `confirmed`      | When the reservation becomes Confirmed | None      | At once     |
| `after_booking`  | N days after the booking was made      | 1–60 days | Picked time |
| `before_arrival` | N days before the first arrival        | 0–60 days | Picked time |
| `arrival_day`    | On the first arrival date              | None      | Picked time |
| `after_checkout` | N days after the last unit checked out | 0–30 days | Picked time |
| `cancelled`      | When the reservation is cancelled      | None      | At once     |

"At once" rules run from the event, after commit. Time rules run from the scheduler.

### Conditions

| Condition           | Values                                          | Checked                   |
| ------------------- | ----------------------------------------------- | ------------------------- |
| Balance is due      | On or off                                       | Folio balance above 0     |
| Booker is a company | Any, only company bookings, no company bookings | `reservations.company_id` |
| Sources             | Any, or a list of booking sources               | The reservation's source  |

Payment reminders must leave out OTA bookings (the OTA collects) and company bookings (the agent pays through [agent payment reminders](../15-city-ledger/06-agent-payment-schedule.md#reminders)). The default rules set these conditions.

### Recipients

- **Booker** (default) and/or **All guests in booking** (each guest with an email, once).
- Optional Cc, up to 5 (for example the hotel's own reservations inbox).
- A recipient with no email is a skip with reason "No email".

### Default rules

Created for a property when `CustomGuestEmails` is turned on. Each points to a built-in email.

| Rule                 | Trigger                          | Conditions                       | On  |
| -------------------- | -------------------------------- | -------------------------------- | --- |
| Booking confirmation | `confirmed`                      | Sources: Booking engine          | Yes |
| Payment reminder     | `before_arrival`, 14 days, 09:00 | Balance due, no company, not OTA | Yes |
| Pre-arrival info     | `before_arrival`, 2 days, 10:00  | None                             | Yes |
| Thank you            | `after_checkout`, 1 day, 10:00   | None                             | Yes |

Booking confirmation and Thank you replace `OnlineBookingConfirmed` and `StayCheckedOutThanks` for the property: while the rule exists, the old notification is not sent, so the guest never gets two. With `CustomGuestEmails` off, the old notifications send as today.

### Scheduler

`guest-emails:run` every 15 minutes, `onOneServer`, `withoutOverlapping`.

1. For each active time rule, find reservations whose target time (date plus offset, at the send time in the property's time zone) is in the past and inside the window below.
2. For each, write a `guest_email_rule_runs` row first. The unique key (`rule_id`, `reservation_id`, `target_date`) stops a second send.
3. Check again just before sending: the reservation is not cancelled (except for `cancelled` rules), the conditions still hold, the rule is still on.
4. Send through `SendGuestEmail`, or record the skip reason.

| Rule                          | Behaviour                                                                                     |
| ----------------------------- | --------------------------------------------------------------------------------------------- |
| Send window                   | 09:00 to 20:00 hotel time. A target outside it waits for 09:00                                |
| Missed runs                   | A target up to 24 hours old still sends; older ones are skipped with "Too late"               |
| Rule turned on today          | Does not send for targets already past                                                        |
| Dates change                  | A new target date is a new key, so the reminder moves with the booking. The old one never ran |
| Booking made after the target | Nothing sends (for example a booking made 3 days before arrival misses a 7-day reminder)      |

### Skip reasons

`GuestEmailSkipReason`: `no_email`, `cancelled`, `paid`, `condition_changed`, `rule_off`, `too_late`, `skipped_by_staff`, `address_refused`.

### Storage

#### `guest_email_rules`

| Column                    | Type                               | Note                                  |
| ------------------------- | ---------------------------------- | ------------------------------------- |
| `property_id`             | foreign key                        |                                       |
| `name`                    | string(100)                        | Unique per property                   |
| `property_guest_email_id` | foreign key                        | The email to send                     |
| `trigger`                 | string(30)                         | `GuestEmailTrigger`, CHECK constraint |
| `offset_days`             | smallint, nullable                 | Required for offset triggers          |
| `send_time`               | time, nullable                     | Required for time triggers            |
| `balance_due_only`        | boolean                            |                                       |
| `company_condition`       | string(20)                         | `any`, `only`, `none`                 |
| `booking_source_ids`      | through `guest_email_rule_sources` | Empty means any                       |
| `send_to_booker`          | boolean                            |                                       |
| `send_to_guests`          | boolean                            | At least one of the two (CHECK)       |
| `cc`                      | text, encrypted, nullable          |                                       |
| `is_default`              | boolean                            | Default rules cannot be deleted       |
| `is_active`               | boolean                            |                                       |

#### `guest_email_rule_runs`

`rule_id`, `reservation_id`, `target_date`, `outcome` (`sent` or `skipped`), `skip_reason`, `guest_email_send_id`, `ran_at`. Unique (`rule_id`, `reservation_id`, `target_date`).

### Audit

`guest_email_rule.created`, `.updated`, `.turned_on`, `.turned_off`, `.deleted`.
