# Check-in and check-out

## Purpose

Move a unit through its stay.

## Actions

- `CheckInUnit`: requires an assigned room or bed for tonight (with `auto_assign_rooms` on, it first calls `AutoAssignRooms`), enforces the registration card scope, needs a known nationality when an enabled foreign-only tax exists (`nationality_required`), posts undated add-ons, sets `checked_in_at` and `UnitStatus::CheckedIn`.
- `CheckInWalkIn`: books a walk-in, checks in each unit and takes the payment, from the booking form. See [Walk-in check-in](#walk-in-check-in).
- `CheckOutUnit`: requires the unit folio balance to be 0 or transferred to the master folio (`balance_not_settled`). A held security deposit is a credit on the folio, so it must be refunded or used against charges first. It sets `checked_out_at`, `UnitStatus::CheckedOut` and marks the room Dirty.
- `ChangeUnitDates`: changes the arrival and departure of a Confirmed unit, or the departure of a CheckedIn unit. Kept nights keep their prices, plan and rooms. Removed nights are deleted. Added nights are priced for the added stretch only and try to keep the neighbouring night's room or bed. When the new dates do not overlap the old ones, the stay keeps the room or bed of its nearest old night if that is free and still sold. Otherwise the nights have no room and count in `unassignedNights`.
- `ProcessEarlyDeparture`: called by `ChangeUnitDates` when the departure moves earlier. For a CheckedIn unit it applies the early departure [room revenue policy](../06-catalogues/06-room-revenue.md#policies) and removes the unused nights.
- `EarlyCheckOut`: check a CheckedIn unit out before its departure date, in one step. It runs `ProcessEarlyDeparture` with the stay day (see [Night audit pending](#night-audit-pending)) as the new departure, then `CheckOutAndRefund`, in one transaction. A refusal of either rolls both back. See [Early check-out](#early-check-out).
- `ExtendStay`: a later departure with the arrival kept. A thin wrapper over `ChangeUnitDates` (`not_an_extension` for a date that is not later). The night audit's "Extend stay" fix calls it.
- `ExtendDepartureTime`: late check-out on the departure date. Sets a later `departure_time` and posts the late check-out policy charge. Refused unless the unit is CheckedIn, on its departure date, and the new time is later and before midnight.
- `MarkNoShow`, `CancelUnit`: post the no-show or cancellation policy charge, unless staff choose **Do not charge**. Each can also delete the unit's unposted add-ons (`$removeAddOns`).
- `ReinstateUnit`: moves a Cancelled or NoShow unit back to Confirmed, with a required reason. It re-prices the unit from `reservation_unit_children` and clears the room or bed of every night.
- `ChangeUnitDates`, `ExtendStay`, `ProcessEarlyDeparture`, `MarkNoShow`, `PostUnitPolicyFee`, `RemoveUnpostedAddOns` and `RemoveUnitAddOn` take a nullable actor. A null actor is the night audit: the posted lines carry no user and the activity log has no causer.
- Each of these Actions calls `SyncReservationStatus` (module 12) after it changes a unit, so the reservation status follows its units. `ResolveMissedArrivals` in the night audit calls `MarkNoShow` for each unit its policy marks.

## Rules

- Each transition is one Action, checked by `UnitStatus::canTransitionTo()`.
- Group actions ("check in all") loop over units.
- Credit exposure is checked at check-in for company-billed reservations.
- A unit checked in after its arrival date (Keep as late arrival) also posts its missed nights through `PostMissedNights`, each with its own service date. See [Late arrival check-in](../12-reservations/12-past-and-migrated-stays.md#late-arrival-check-in).
- A night before the property's first business date is never charged (`night_before_go_live`).

## Refusals

Every Action here returns a `UnitStayResult` and writes nothing on a refusal. The unit row is locked first.

| Action         | Check, in order                                                                          | Refusal                                    |
| -------------- | ---------------------------------------------------------------------------------------- | ------------------------------------------ |
| `CheckInUnit`  | `UnitStatus::canTransitionTo()` allows CheckedIn                                         | `invalid_status`                           |
|                | A business date exists                                                                   | `no_business_date`                         |
|                | The stay day is on or after the arrival date                                             | `arrival_not_reached`                      |
|                | The stay day is before the departure date                                                | `stay_ended`                               |
|                | The unit has a room or bed on the night of the stay day                                  | `no_room_assigned`                         |
|                | The card rule: with `card_required_for_check_in`, every required guest has a signed card | `card_missing` (skipped with the override) |
|                | The nationality is known when an enabled foreign-only tax exists                         | `nationality_required`                     |
|                | A company-billed reservation passes `CreditCheck` (additional 0)                         | `credit_limit_exceeded`                    |
|                | Each undated add-on posts through `PostCharge`                                           | the `PostCharge` refusal code              |
| `CheckOutUnit` | `UnitStatus::canTransitionTo()` allows CheckedOut                                        | `invalid_status`                           |
|                | A business date exists                                                                   | `no_business_date`                         |
|                | The stay day is on or after the departure date                                           | `before_departure_date`                    |
|                | No live unit routes unposted Scheduled rows to one of the unit's own folios              | `folio_receives_scheduled_charges`         |
|                | The unit's own folios each have a balance of 0                                           | `balance_not_settled`                      |

- The route passes `$withoutCard` only to a user with `front-desk.check-in-without-card`, and `$creditOverrideReason` only to a user with `company.credit-override`. A credit override logs `credit.overridden` on the company with the action `check_in`.
- An add-on refusal rolls the whole check-in back, so the unit stays Confirmed.
- `CheckOutUnit` alone refuses a check-out before the departure date. An early check-out goes through `EarlyCheckOut`, which shortens the stay first. See [Early check-out](#early-check-out).
- Check-out marks the room Dirty: the room of the unit's last night up to the business date, or the room of its bed.
- A Master folio balance never blocks a unit check-out. Only the unit's own folios count.
- **Check-out closes the unit's own folios.** After the balance check and the status change, `CheckOutUnit` closes each Open Unit folio of the unit through `CloseFolio`, in the same transaction. A close that is refused (a posting raced in) rolls the check-out back as `balance_not_settled`. `CheckOutAndRefund` and `EarlyCheckOut` go through `CheckOutUnit`, so they close too. Master and ThirdParty folios stay Open. Closing needs no `folio.close`: it is part of check-out (`front-desk.check-out`). Each close issues the folio's invoice number once and logs `folio.closed`.

### Check in after the stay ended

A guest can arrive and leave before anyone logs it, for example a 02:00 arrival on a night shift. The night audit then moves the business date to the departure date, and a plain check-in refuses `stay_ended`.

- **When it applies.** `EndedStayCheckIn` (`app/Services/FrontDesk/`) holds the rule: the unit is Confirmed, it is not a day use and its departure date is the business date. A stay that ended 2 or more days ago uses [Past stay](../12-reservations/12-past-and-migrated-stays.md).
- **Where it shows.** The unit menu keeps Check in on the departure date, and [Check in all](#built-check-in-all) asks the same question. The check-in preview sends `endedStay`, and the Dialog shows two cards. The form sends `ended_stay_choice`. The Dialog asks "Do you want to check the guest in for the previous business day?" and the text under each card gives its dates. **Yes, they arrived after night audit was done** is the default and names arrivals after midnight, because a 02:00 guest did arrive "today" but came for the booked night. It points to No-show for a guest who never came. A guest who stayed and is staying on is checked in with the first card, then extended.
- **No-show.** The Check in Sheet of one unit has a **Mark as no-show** button for a user who may mark a no-show. It opens the No-show form, so the fee and the confirm stay the same. Check in all, the night audit panel and a user without the right show a line of text instead.
- **Arrival time.** "What time did they arrive?" sits inside the first card and shows only while that card is selected.
- **Layout (changed 2026-11-13).** Both Check in forms are Sheets, the wide size with the question. The question sits above the rest of the form in one column, because the Sheet is too narrow for two, and its two choice cards sit side by side from 640 px. Before, the Dialog put the question on the left and the form on the right, from 1024 px.
- **`CheckInEndedStay`** (Action) runs the choice. It refuses `stay_ended` when the rule does not apply.

| Card                                             | What happens                                                                                                                                                                                                                                                      | Permission                                   |
| ------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- |
| **Yes, they arrived after night audit was done** | Checks in for the last night. **What time did they arrive?** is required and sets `checked_in_at`. `PostMissedNights` charges each unposted night with its own service date. Staff then check out normally. A later time than now refuses `arrived_at_in_future`. | `front-desk.check-in`                        |
| **No, they arrive today**                        | Moves the stay to today → tomorrow with `ChangeUnitDates`, keeps the room or bed of the last night when it is free, then checks in. One transaction, so a refusal saves neither. The card shows the new total and the full bill is not offered.                   | `front-desk.check-in`, `reservations.manage` |

**What time did they arrive?** is a clock time at the property. A time before noon is on the departure date and a time from noon is on the last night.

### Guest came before the booked arrival

A guest can come one or two days before the booked arrival and not be checked in before the night audit, for example a unit keyed in as 29 → 30 Nov for a guest who stayed 28 → 29 Nov. Added 2026-11-29 for one day, widened to two days the same day.

- **When it applies.** `ArrivedEarlier` (`app/Services/FrontDesk/`) holds the rule: the unit is Confirmed, it is not a day use, it arrives on the business date or up to two days before it (a missed arrival, or one already moved back once), and the new arrival is earlier, at most two days before the business date (`MAX_DAYS_BACK`). The new departure must be the business date or later, so check-in can still reach the stay.
- **Refusals.** Three or more days back is `arrival_in_past`. A new stay that ends before the business date (came 27, left 28, business date 29) is `ended_before_today`: "This stay ended before the business date. Enter it as a Past stay instead." Both use [Past stay](../12-reservations/12-past-and-migrated-stays.md).

| Real stay (business date 29 Nov, booked 29 → 30) | Result                                                                    |
| ------------------------------------------------ | ------------------------------------------------------------------------- |
| 28 → 29 or 27 → 29 (left today)                  | Allowed. Check in as a stay that ended, every night charged with its date |
| 28 → 30 or 27 → 30 (still here)                  | Allowed. Normal check-in, `PostMissedNights` charges the earlier nights   |
| 27 → 28 (left before today)                      | `ended_before_today`                                                      |
| 26 → 29                                          | `arrival_in_past`                                                         |

- **`ChangeUnitDates`.** Accepts that arrival only with `allowArrivedEarlier`, which the staff Change dates route and its preview pass. A channel modification (`IngestChannelBooking`), a stay move (`MoveUnitStay`), the wastays replay and the other callers still get `arrival_in_past`.
- **Nights.** Each night before the booked arrival copies the booked first night: its price lines and its room or bed when free for those nights (otherwise they count in `unassignedNights`). They are not quoted and skip `RestrictionCheck`, as a past stay does. Availability is still checked. Nights added after the old departure are quoted and checked as before.
- **Preview.** `UnitActionPreview::dates()` returns `arrivedEarlier: true` and the total with the copied prices. It also refuses any other past arrival of a Confirmed unit, and a stay that ended, before Save.
- **Form.** Change dates shows "Before the booked arrival. Use this when the guest came on this date and was not checked in." under Arrival and "The nights before the booked arrival keep the booked price." under the totals. For a user who may check in, the button is **Save and check in**: after the save, the Check in Sheet opens by itself.
- **Check in.** When the guest left today the unit is a [stay that ended](#check-in-after-the-stay-ended). The Sheet skips the two cards, says "Dates saved. Checking in from 27 Nov.", asks only **What time did they arrive?**, then runs **Yes, they arrived after night audit was done**. As in that flow, the time is placed on the last night, so for a two-night stay `checked_in_at` is on the second night. When the guest stays on, the Sheet is the normal check-in and `checked_in_at` is the time of the check-in.
- **Closed by mistake.** The dates are already saved. Check in from the unit menu shows the normal [stay that ended](#check-in-after-the-stay-ended) question, with **Yes, they arrived after night audit was done** selected. Choosing **No, they arrive today** there would move the stay to today again.
- **Not changed.** A CheckedIn unit keeps its arrival (`arrival_locked`). Check out stays in the unit menu.

### Day use

A day use unit checks in and out on its date, and its block posts at check-in. Cancel and no-show count it as one night priced at the block. Change dates, extend, early and late check-out are not offered for it at first. See [Day use](../12-reservations/10-day-use.md#front-desk).

### Rooms that charge to another room's folio

A unit's own folio can hold another room's charges: a Manual rule such as "Room 102 · Room → Unit 101", or charges moved there with [Move charges](../13-folio/07-move-charges.md). The Master and third-party folios are not part of this, because check-out does not close them.

| Decision          | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Balance rule      | Unchanged: a unit checks out only when its own folios are at 0, whoever the charges belong to.                                                                                                                                                                                                                                                                                                                                                                                                            |
| Whose charges     | The check-out preview splits the unit folio balance by room, from the line source (a child takes its parent's). When another room's charges are in it, the Dialog lists each room with its amount and says "This folio pays for another room. Collect it all here, or move Room 102's charges first." with **Move charges**, which opens the Move charges page with those lines ticked (`?lines[]=`). With only the room's own charges nothing new shows.                                                 |
| Scheduled charges | Check-out is refused while a live unit (Confirmed or CheckedIn) still routes unposted Scheduled rows to one of the unit's own folios (`folio_receives_scheduled_charges`). Every unposted row counts, whatever its date: tonight's night is posted by tonight's audit, and an older night that failed is retried by the next one. Otherwise the folio closes and the next night audit fails those nights with `folio_not_open`. The check runs before the balance check, so the message is the right one. |

- **Message:** "Room 102 (15–16 Oct) still charges its scheduled nights to this folio. Send them to another folio first." with **Move charges**, which opens the Move charges page with nothing ticked; the room's scheduled choice on the From side changes the rule. Several rooms are listed with their dates: "Room 102 (15–16 Oct) and Room 103 (15 Oct) still charge their scheduled nights to this folio."
- `IncomingScheduledCharges` (service, `app/Services/Folio/`) lists the live units and their dates whose unposted Scheduled rows route to a folio, through `FolioRouter` and the same rows as the folio tab. `CheckOutUnit` and `CloseFolio` both use it.
- The `balance_not_settled` message names other rooms when their charges are in the balance: "The unit folio is not settled. It holds MYR 540.00 for Room 102. Collect it, or move those charges first."
- **A checked-out unit's folio closes itself at 0.** After a posting, payment, refund, reversal or transfer leaves an Open Unit folio of a CheckedOut unit at 0, the Action closes it in the same transaction (`CloseFolio`). So staff reopen to fix something and never have to close again. A folio left above 0 stays Open, and the night audit lists it ("Folio still open": the guest left owing money).
- Logged on the reservation: `reservation.unit_checked_in` and `reservation.unit_checked_out`.

### Early check-out

`EarlyCheckOut` is a wrapper over `ProcessEarlyDeparture` and `CheckOutAndRefund`. It has no rules of its own beyond the first two checks.

| Check, in order                                                                                           | Refusal                                         |
| --------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| The unit is CheckedIn (the unit row is locked first)                                                      | `invalid_status`                                |
| A business date exists and it is before the departure date                                                | `no_business_date`, `not_early`                 |
| The new departure (the stay day) is after the arrival date                                                | `arrived_today`                                 |
| **Guest left yesterday** only while the audit is pending and the night of the business date is not posted | `left_yesterday_unavailable`                    |
| The night audit is not Overdue (calendar date 2 or more days after business date)                         | `night_audit_pending`                           |
| The checks of `ProcessEarlyDeparture` (reason, policy row, `fee_changed`, charge)                         | its refusals                                    |
| The refund and the checks of `CheckOutUnit`                                                               | `refund_exceeds_payment`, `balance_not_settled` |

- **One transaction.** The fee, the deleted nights, the payment, the refund and the check-out commit together. A refusal at any step writes nothing.
- **New departure** is the stay day: the business date, or the property's calendar date while the night audit is pending. The form never sends it, except the **Guest actually left yesterday** choice (see [Night audit pending](#night-audit-pending)).
- **Same-day stay.** A unit that arrived on the business date has no night to keep, so `departure_date > arrival_date` cannot hold. Early check-out refuses it with `arrived_today`. `EarlyCheckOutRule` (`app/Services/FrontDesk/`) holds this rule. The unit menu, group check-out page, preview and Action all ask it. Before midnight, the menu and group page offer [Check out as day use](#check-out-as-day-use) instead. Plain **Check out** stays disabled with its note. Staff can also undo a mistaken check-in (see [Cancel, void and undo](#cancel-void-and-undo)).
- **Departure today or later.** `not_early` is refused. Normal check-out runs through `CheckOutAndRefund`.
- **Fee:** read by `PolicyChargeCalculator` with the new departure, and posted with the key `early_departure:{unit}:{n}`. **Do not charge** needs a reason and `front-desk.waive-fees`. `$expectedFee` from the form guards against a policy change (`fee_changed`).
- **Balance:** the fee joins the unit folio, so the balance to settle includes it. Posted add-ons on removed nights stay and can leave a balance. The form shows the balance before submit, and settles it as the check-out Dialog does: Collect balance when the guest owes, a refund when the folio holds a credit ([Refund the credit](#refund-the-credit)).
- **Money for the unused nights.** The night audit posts one night at a time, so the unused nights were never charged: they are Scheduled and are deleted. A payment line never changes, so money paid for them stays on the folio as a **credit**. The fee is the only part of that credit the hotel keeps. The rest goes back to the guest at check-out. See [Early departure examples](#early-departure-examples).
- **Night audit pending:** the new departure is the calendar date and the night of the business date is posted first. See [Night audit pending](#night-audit-pending). Only an Overdue audit still refuses (`night_audit_pending`).

#### Early departure examples

3 nights at MYR 100.00, booked 19 to 22 Oct. The guest paid MYR 300.00 as an Advance and a MYR 100.00 deposit, and leaves on 20 Oct after 1 night. Taxes are left out.

| Policy                    | Night posted | Fee    | Paid   | Balance | At check-out                                  |
| ------------------------- | ------------ | ------ | ------ | ------- | --------------------------------------------- |
| Free                      | 100.00       | 0.00   | 400.00 | −300.00 | Refund 300.00: deposit 100.00, Advance 200.00 |
| Fixed amount 50.00        | 100.00       | 50.00  | 400.00 | −250.00 | Refund 250.00: deposit 100.00, Advance 150.00 |
| 100% of unused nights     | 100.00       | 200.00 | 400.00 | −100.00 | Refund 100.00: the deposit                    |
| Free, nothing paid before | 100.00       | 0.00   | 100.00 | 0.00    | Use the deposit toward the bill, or refund it |
| Free, no deposit, unpaid  | 100.00       | 0.00   | 0.00   | 100.00  | Collect 100.00                                |
| **Do not charge**         | 100.00       | 0.00   | 400.00 | −300.00 | Refund 300.00, as Free                        |

Built: the Advance is refunded with the deposit, so the first two rows check out in one step. [Refund the credit](#refund-the-credit) describes how.

| Edge case                                                | What happens                                                                                                         |
| -------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| The night audit has not run                              | The night of the business date is posted, then the guest checks out. See [Night audit pending](#night-audit-pending) |
| Arrived today, leaves today                              | Early check-out refuses (`arrived_today`). Use **Check out as day use** before midnight, or undo a mistaken check-in |
| The card surcharge of the prepayment                     | Not refunded: it is a charge. Staff reverse it by hand when it must go too                                           |
| A posted add-on for a removed day (a transfer, a tour)   | Stays. Staff reverse it when the guest did not use it                                                                |
| An unposted nightly add-on (breakfast) on removed nights | Deleted with the nights                                                                                              |
| Room charges go to the Master folio                      | The unit folio holds no prepayment. A credit on the Master settles when the group settles                            |
| An OTA collected the money                               | Not built. The OTA refunds the guest, not the desk ([Booking ingestion](../21-channels/05-booking-ingestion.md))     |
| Keep part of the deposit for damages                     | The Dialog posts the charge ([Keep the deposit for damages](#keep-the-deposit-for-damages))                          |
| A charge is posted while the Dialog is open              | The refund no longer settles the folio: `balance_not_settled`, nothing is written                                    |
| Undo check-out after an early check-out                  | Payments and refunds stay. The nights and the fee do not come back: extend the stay, reverse the fee                 |

- **Permissions:** `front-desk.check-out` and `reservations.manage`, both checked by the route. The refund needs `payment.refund`, as in the check-out Dialog.
- Logged on the reservation: `reservation.unit_dates_changed` and `reservation.unit_checked_out`, each as today.

### Check out as day use

**Built.** A guest who arrived on the business date can leave the same day, before midnight. It works with or without a Day use plan. The unit menu, single-unit reservation header and group check-out page open the same Dialog.

`CheckOutAsDayUse` (Action) ends an overnight unit as a day use block, in one transaction. A refusal of any step rolls everything back.

| Check, in order                                                                          | Refusal                                         |
| ---------------------------------------------------------------------------------------- | ----------------------------------------------- |
| The unit is CheckedIn (the unit row is locked first)                                     | `invalid_status`                                |
| The unit is not a day use unit                                                           | `day_use_unit`                                  |
| The room type is sold per room, not per bed (dorm beds are out, as for day use)          | `bed_unit`                                      |
| The unit is overnight, arrived on the business date and departs later                    | `not_same_day`                                  |
| The property's calendar date is still the business date                                  | `past_midnight`                                 |
| Start and end are on the business date, end after start; Start is before 23:00           | `start_time_invalid`, `hours_invalid`           |
| Without a quoted price (no plan, hours not sold or no hour price): an amount (0 or more) | `amount_required`                               |
| The checks of `CheckOutAndRefund`                                                        | `refund_exceeds_payment`, `balance_not_settled` |

- **Midnight is the line, not the audit.** Once the calendar date has passed the business date (the audit is pending), the guest stayed past midnight, so the stay has a night. It is refused with `past_midnight`, and staff use normal or early check-out, which posts that night through `PostPendingNight`. After the audit runs, the business date moves on and the unit no longer arrived on it, so `not_same_day` covers that case. No night of the unit can be posted while this path is offered.

- **Start** defaults to the time of `checked_in_at` (the real check-in), **End** to now, both in the property time zone. Both are editable. `arrival_time` is not used: it holds the booked time (the property's check-in time by default).
- **Hours** = (End − Start) rounded up to whole hours. The block is stored as Start to Start + Hours, because `unit_day_uses` requires `ends_at − starts_at` to equal `hours`. So the stored end can be later than the real departure: 14:05 to 18:20 is 4h15, stored as 5 hours, 14:05–19:05. The real departure stays in `checked_out_at`.
- **Midnight.** `starts_at` and `ends_at` are `time` columns and `ends_at` must be after `starts_at`, so the block must end strictly before midnight. When rounding up reaches or passes midnight, Hours rounds down to the whole hours that end before midnight. The last part hour is not charged: 22:30 to 23:40 is 1 hour, 22:30–23:30. A Start at or after 23:00 is refused with `start_time_invalid`.
- **Price.** For each active Day use plan on the room type, the Action calls `quoteDayUse()` unchanged with `ignoreStopSell: true`. Its minimum and maximum hours still apply. Its Sold between window does not apply. Booking behavior is unchanged.
- **Plan.** Staff pick the plan, as in the booking form (decided 2026-10-28):

    | Option                                                         | When it can be picked                                                                                                                                                                | Result                                                            |
    | -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------- |
    | Each active Day use plan on the room type, by `position`       | Its quote is not refused. A refused plan is listed, disabled, with its reason: "Sells 2–6 hours" (`hours_not_sold`), "No price for 28 Oct" (`no_hour_price`), or the refusal message | The plan price, ✎ to override. `rate_plan_id` becomes that plan   |
    | **No plan · enter price**, with "Keeps Standard Rate" under it | Always                                                                                                                                                                               | The unit keeps its per-night plan. Amount is required (0 allowed) |
    - **Default.** The first Day use plan whose quote is not refused. When none can price the stay, **No plan · enter price**, with an ⓘ note naming why the first plan cannot: "Day Use Promo sells 2–6 hours." A quote refusal never refuses check-out by itself.
    - **Staff choice wins.** Until staff touch the select, each preview picks the default again. Once they pick, the Dialog sends that choice and keeps it when Start or End changes. If the picked plan can no longer price the stay, the preview refuses with the plan's refusal on the Plan field, and staff pick again.
    - **No select** when the room type has no active Day use plan: the Dialog shows "Plan · No plan · enter price" as text.
    - This replaces "an unquoted price still switches the unit to the Day use plan" (built 2026-10-27). An entered amount on a plan that cannot price the stay is no longer possible.

- **Amount.** With **No plan · enter price**, staff enter an amount and an optional reason. Zero is allowed. A missing amount refuses with `amount_required`. The preview's `amount_required` is not shown as a field error until staff press save. The reason was required until 2026-10-28; it is now optional, as on a booking line (`override_reason_required` is removed, built with [Entered price](../12-reservations/10-day-use.md#entered-price)).
- **Override.** Staff change the plan price with ✎ and an optional reason, as on a booking line (see [Day use: price override](../12-reservations/10-day-use.md#price-override)). No extra permission: the route's permissions are enough. The amount goes to `unit_day_uses.override_amount` and the reason to the log. An amount entered with no plan is stored the same way.
- **Preview.** `reservations.units.check-out-as-day-use.preview` runs the same checks and returns the hours, the stored block, the plan options, the price, the folio lines after check-out, the balance and the refund, as the early check-out preview does. It writes nothing. The Dialog calls it when Start, End, the plan or the amount changes.
- **Steps.**
    1. Delete the unit's `unit_nights`. This frees the room for those nights (`unit_nights_room_date_unique`). Delete the unposted add-on rows the shorter stay no longer uses, as early check-out does (`UnpostedAddOnsAfter` with the arrival date: nightly items from the arrival date, other items after it). A posted add-on stays.
    2. Set `stay_type = DayUse` and `departure_date = arrival_date`. Set `arrival_time` and `departure_time` to Start and Start + Hours. With a Day use plan picked, set `rate_plan_id` to that plan, as `AddDayUseUnit` does. With **No plan · enter price**, keep it. Fire `ReservationChanged` for the booked dates, so the channels get the freed nights.
    3. Create the `unit_day_uses` row (room kept, Start, Start + Hours, Hours, amount, `override_amount`).
    4. Post the block with `PostDayUseBlock`, key `dayuse:{unit_id}`, to DAY_USE with its taxes. `DayUseChargeQuote` splits the inclusions of the unit's `ratePlan`. With a Day use plan these are that plan's inclusions. Without one, the unit keeps its overnight plan, so `DayUseChargeQuote` must skip inclusions when the plan's pricing basis is not Day use. Otherwise a "Room + Breakfast" plan would split the entered amount into a breakfast line. This item makes that code change. Without a plan, the whole amount is one DAY_USE line.
    5. Run `CheckOutAndRefund`, which marks the room Dirty.
- **Log.** The reservation keeps its booked dates in the log (`reservation.unit_checked_out_as_day_use`, with the old dates and the reason).
- **Reports.** The unit counts in `day_use_sold` and `day_use_revenue`, and not in occupancy, ADR or RevPAR.
- **Menu.** `UnitActionMenu` lists **Check out as day use** for a CheckedIn overnight unit of a room type sold per room that arrived on the business date and departs later, to a user with `reservations.manage` and `front-desk.check-out`. It sits where `EarlyCheckOutRule` returns `arrived_today`. Plain **Check out** stays in the menu, disabled, with "Arrived today, so there is no night to remove." After midnight the item is disabled with "The guest stayed past midnight, so this is a night." and **Check out early…** is offered. The group check-out page shows **Check out as day use** in the row in place of **Check out**, with the note "Arrived today."
- **Routes.** `reservations.units.check-out-as-day-use` and its `.preview`, in the `reservations.manage` group with `front-desk.check-out` inside it.
- **Backend request.** Both routes use POST. Optional `start` and `end` accept property-local `H:i` or `H:i:s` times. Omitted values use the real check-in and now. Optional `rate_plan_id` picks a Day use plan; `rate_plan_not_linked` when it is not an active Day use plan on the room type. Optional `no_plan` (boolean) picks **No plan · enter price**. With neither, the default applies. `amount` and `reason` set the override. Settlement uses the existing check-out fields (`refund_amount`, `collect_amount`, `payment_method_id`, `reference`, `idempotency_key`).
- **Backend preview.** The response includes `refusal`, `date`, `start`, `end`, `blockEnd`, `hours`, `ratePlanId` (null for No plan), `planPrice`, `amount`, `overrideAmount` and `midnightLimited`. `planOptions` lists each Day use plan as `id`, `name`, `price` (null when refused) and `disabledReason`. `perNightPlanName` names the plan No plan keeps. `planNote` holds the ⓘ note when the default fell to No plan. The quoted `lines` show the new charges and taxes. `settlement` holds the balance and refund figures. `folioLines` lists the unit folios' existing lines, the block lines routed there and the default refund. The preview creates no rows or activity logs.
- **Dialog props.** The preview also sends `checkedInTime`, `ratePlanName`, `noTaxes`, `droppedAddOns` (the add-on rows step 1 removes, as "Breakfast × 2 · 14 Oct", shown in a note) and field-keyed `errors` through `ReservationRefusals`. Requests wait 300 ms after a change. An older response cannot replace newer choices or enable their save. Refunds use the original payment methods, as in the check-out Dialog. Collect balance loads the payment methods when needed. Success closes the Dialog with **Unit checked out as day use.** The group page refreshes its preview and keeps the other row choices.
- **Taxes.** The block is taxed with the DAY_USE taxes. When DAY_USE has none, the Dialog shows "DAY_USE has no taxes set. Set them under Room revenue." The [Day use tab](../06-catalogues/06-room-revenue.md#day-use-tab) is always shown, so a property without a Day use plan can set them.

- **Times.** Start, Hours and End sit in one input group. Start and End are time inputs. Hours is a read-only middle segment ("5 h") that follows them. Under the group, "Charged 14:05 – 19:05" shows the stored block (Start to `blockEnd`) when it differs from End, so staff see why part of an hour is charged as a whole hour. The booking form keeps Start and an Hours select, because there staff sell hours ahead.

```
┌─ Check out as day use · Room 204 ─────────────────────────────┐
│ Aisha Rahman · Checked in 14:05 today · Booked 12 → 14 Oct    │
│                                                               │
│ Start · Hours · End                                           │
│ ┌──────────────┬───────┬──────────────┐                       │
│ │ 14:05     ◷  │  5 h  │ 18:20     ◷  │                       │
│ └──────────────┴───────┴──────────────┘                       │
│ Charged 14:05 – 19:05                                         │
│                                                               │
│ Plan   [ Day use                                    ▾ ]       │
│ Price  MYR 95.00  (5 hours, Deluxe King)  ⓘ  ✎                │
│                                                               │
│                                                               │
│ ┌ Folio after check-out ────────────────────────────────────┐ │
│ │ Day use · 14:05–19:05                       MYR   95.00   │ │
│ │ SST 8%                                      MYR    7.60   │ │
│ │ Payments                                    MYR  -200.00  │ │
│ │ Refund to guest                             MYR   97.40   │ │
│ └───────────────────────────────────────────────────────────┘ │
│ Refund  [ 97.40 ]  Method [ Cash ▾ ]                          │
│                      [ Cancel ]  [ Check out as day use ]     │
└───────────────────────────────────────────────────────────────┘
```

After ✎, the Price row becomes an amount with the plan price beside it, and an optional reason:

```
│ Price  [ 80.00 ] MYR  ✕   (plan price 95.00)                  │
│ Override reason (optional) [ e.g. Guest left after 2 hours ]  │
```

When no plan can price the stay (here 1 hour on a 2–6 hour plan), the default is **No plan · enter price**. No red error shows until staff press save with no amount:

```
│ ┌──────────────┬───────┬──────────────┐                       │
│ │ 08:03     ◷  │  1 h  │ 08:15     ◷  │                       │
│ └──────────────┴───────┴──────────────┘                       │
│ Charged 08:03 – 09:03                                         │
│                                                               │
│ Plan   [ No plan · enter price                      ▾ ]       │
│ ⓘ Day Use Promo sells 2–6 hours.                              │
│                                                               │
│ Amount [ MYR  e.g. 30.00 ]   0 allowed.                       │
│ Reason (optional) [ e.g. Guest left the same day ]            │
```

The Plan select, open:

```
│ ┌───────────────────────────────────────────────────────┐     │
│ │ Day Use Promo                                         │     │
│ │   Sells 2–6 hours                          (disabled) │     │
│ │ Day Use Standard                                      │     │
│ │   No price for 28 Oct                      (disabled) │     │
│ │───────────────────────────────────────────────────────│     │
│ │ ✓ No plan · enter price                               │     │
│ │   Keeps Standard Rate                                 │     │
│ └───────────────────────────────────────────────────────┘     │
```

With no Day use plan on the room type, there is no select, and the taxes note shows when DAY_USE has none:

```
│ Plan · No plan · enter price                                  │
│ Amount [ MYR  e.g. 30.00 ]   0 allowed.                       │
│ Reason (optional) [ e.g. Guest left the same day ]            │
│                                                               │
│ ⚠ DAY_USE has no taxes set. Set them under Room revenue.      │
```

Late in the day, the Dialog shows the midnight limit under the times:

```
│ ┌──────────────┬───────┬──────────────┐                       │
│ │ 22:30     ◷  │  1 h  │ 23:40     ◷  │                       │
│ └──────────────┴───────┴──────────────┘                       │
│ Ends at 23:30: a day use must end before midnight.            │
│ The last part hour is not charged.                            │
```

**Decisions** (from the client review, 2026-10-27).

| Point                                   | Decision                                                                                                                                                   |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Taxes of DAY_USE without a Day use plan | The Day use tab on Room revenue is always shown. The property sets the taxes; the Dialog warns when none.                                                  |
| A night already posted                  | Midnight is the line: `past_midnight` after it. The audit case cannot reach this path.                                                                     |
| Entered amount                          | Day use gets a price override with a reason, as overnight lines have. No `front-desk.waive-fees`.                                                          |
| Needs a Day use plan                    | No. With a plan the price comes from it; without one staff enter the amount.                                                                               |
| Plan choice (2026-10-28)                | A Plan select with each Day use plan and **No plan · enter price**, as in the booking form. A plan that cannot price the stay is disabled with its reason. |
| Times (2026-10-28)                      | Start · Hours · End in one group. Hours stays read-only; "Charged" shows the stored block.                                                                 |

### Night audit pending

Staff can check guests in and out before the night audit runs. They never need to know what the audit is. The system works out what happened to the pending night and says so in one line.

Example: business date **20 Oct**, the property's calendar date **21 Oct**, audit not run yet.

- **When it applies.** The property's calendar date (`PropertyToday`, its time zone) is 1 day after the business date: the Audit pending state of the [business date indicator](../design-system/09-app-shell.md#business-date-and-system-date). An Overdue audit (2 or more days behind) keeps the old rules, and early check-out refuses `night_audit_pending` there.
- **When it applies, running audit.** A date that is Auditing counts as pending too: the calendar date is still 1 day after it. Nothing is refused. The audit locks each unit row and every key is idempotent, so a check-out before the room charge step is skipped by it, and one after it replays the posted night. The strip says "Night audit running" instead of "not run yet".
- **Stay day.** `StayDay` (`app/Services/FrontDesk/`) holds the rule. For check-out, early check-out, late check-out and the menu it is the calendar date while the audit is pending, otherwise the business date. For check-in it is the calendar date only when the unit arrives on the calendar date, otherwise the business date, so a guest booked 20 → 21 Oct who arrives after midnight still checks in for the night of 20 Oct. Every posting still uses the business date.
- **Not affected.** Day use units keep the business date. Past and migrated stays (`$asOf`, `$skipBalanceCheck`) post no pending night and keep their own day. The wastays replay alone passes `sameDayLeaver: true` to `CheckOutUnit`: a one-night stay checks out on its arrival business date, and `PostPendingNight` posts its night first (see [Grand Eastern](../migration-plan/grand-eastern-hotel.md#day-loop)). The dashboard's arrivals and departures still show the business date: a later topic.
- **The pending night.** A guest still checked in on 21 Oct slept the night of 20 Oct. Before the check-out, the same transaction posts that night through `PostRoomCharges` and its add-ons dated 20 Oct through `PostScheduledAddOns::post()`. The keys are the audit's (`night:{unit_night_id}`, `addon:{id}`), so the audit finds the lines and writes nothing. The night must post **before** the status changes: `PostRoomCharges` refuses a CheckedOut unit for the night of the business date, and the audit never posts add-ons of a CheckedOut unit. A refusal of either posting rolls the check-out back.
- **`PostPendingNight`** (Action) does this posting. It does nothing unless the audit is pending, the unit is CheckedIn and it has a night on the business date, so a unit that arrived on the calendar date or departs on the business date is skipped, not refused. It runs at the start of `CheckOutAndRefund` and `EarlyCheckOut`, before the payment and the refund, so the balance they settle includes the night. `CheckOutUnit` calls it too, for `CheckOutGroup` and other direct callers. A second call writes nothing. The preview reads the same lines through `NightChargeQuote`, so the Dialog's balance includes them.

| Case                                           | What happens                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| ---------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Check-out, departure 21 Oct                    | Post the 20 Oct night and add-ons, then check out                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Early check-out, departure 23 Oct              | New departure 21 Oct. Post the 20 Oct night and add-ons, remove 21 and 22 Oct, then check out                                                                                                                                                                                                                                                                                                                                                                                             |
| Early check-out, **Guest left yesterday**      | New departure 20 Oct. Nothing posts for 20 Oct. Reason required. The early departure fee is read with the 20 Oct departure; Do not charge stays available. A unit that arrived on 20 Oct is refused with `arrived_today`                                                                                                                                                                                                                                                                  |
| Check-out, departure 21 Oct, guest left 20 Oct | The Dialog shows two cards: **They left yesterday** (the early check-out path with Guest left yesterday: departure 20 Oct, no night posted, reason required) and **They stayed last night** (the plain check-out above, selected by default). The cards show only while the audit is pending, the unit is CheckedIn, its night of the business date is not posted, it did not arrive on the business date and it does not depart on the business date (that guest gets the Overdue cards) |
| Late check-out, departure 21 Oct               | Offered: the departure is the stay day                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Overdue guest, departure 20 Oct                | The Dialog asks (below)                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| Check-in, arrival 21 Oct                       | Allowed. The room is the one on the night of 21 Oct. Tonight's audit posts 21 Oct                                                                                                                                                                                                                                                                                                                                                                                                         |
| Check-in, arrival 20 Oct (arrives after 0:00)  | As today: the check-in day is the business date, so the room is the one on the night of 20 Oct                                                                                                                                                                                                                                                                                                                                                                                            |

**Left yesterday cards.** `UnitCheckOutPreviewData::$leftYesterdayChoice` is true while the audit is pending and `EarlyCheckOutRule::refusal(..., leftYesterday: true)` is null or `arrived_today`. For `arrived_today` the **They left yesterday** card is shown disabled, and `leftYesterdayBlocked` carries the reason ("Arrived on 21 Oct, so there is no night to remove. If they checked in by mistake, use Undo check-in."). The card is hidden when the night is already posted, the unit departs on the business date or the audit is not pending. The early check-out Dialog uses the same two cards in place of the old text link, so the choice looks the same whether the guest departs on the stay day or later. Choosing **They left yesterday** reloads the preview with `left_yesterday`, which adds the `early` block, and the form posts to `reservations.units.early-check-out`.

**Overdue guest.** A guest booked to 20 Oct who is still checked in may have stayed, or staff forgot to check them out. Only staff know, so the check-out Dialog asks:

```
This guest was due to leave yesterday (20 Oct). What happened?

┌─────────────────────────┐  ┌─────────────────────────┐
│ They left yesterday     │  │ They stayed last night  │
│ Check out on 20 Oct.    │  │ Add 20 Oct (RM 180),    │
│ No extra night.         │  │ then check out today.   │
└─────────────────────────┘  └─────────────────────────┘
```

**They stayed** runs `ExtendStay` to 21 Oct, posts the night of 20 Oct and checks out, in one transaction (`CheckOutOverdueStay`, request field `stayed_last_night`). Restrictions are passed with a fixed reason, "Guest stayed the night", because the guest already slept there. `not_available` is still refused: "Room 204 is booked by another guest for 20 Oct. Move one of them first." **They left** is the normal check-out on the business date.

**Group check-out.** The [group check-out page](05-group-check-out.md) follows the same rules: a row that departs on the stay day is ready, and `CheckOutGroup` posts its pending night before it moves charges or settles. The `night_audit_pending` row note stays only for an Overdue audit. A room that was due to leave on the business date stays ready as "They left yesterday", with the note "Due to leave yesterday (20 Oct). If they stayed last night, check this room out on its own." The page has no "They stayed" choice.

**Dialogs.** Check in, Check out and Check out early show a `warning` strip at the top of the body while the audit is pending: "Hotel day 20 Oct · Today 21 Oct. Night audit not run yet." It uses the sidebar's word "Night audit". An ⓘ line under the stay says what it means for this guest: "Last night (20 Oct) is added to the bill now. The night audit will skip it." or "That's fine. Tonight's night audit charges 21 Oct." The bill marks the posted lines **(added now)**. The preview sends the strip, the line and the lines to post, so the browser has no date rules of its own.

| Checked in the code (2026-10-22)         | Result                                                                                                                      |
| ---------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| The audit skips a posted night           | Yes. `PostRoomCharges` replays an existing `night:` line. `PostRoomChargesStep` only picks CheckedIn units                  |
| Missed arrivals and an early check-in    | Not touched. `ResolveMissedArrivals` only reads Confirmed units. No step reads a unit with no night on the business date    |
| Add-ons dated the departure day (21 Oct) | Not posted at check-out, as today                                                                                           |
| Departures report                        | Right: it filters on `departure_date`                                                                                       |
| Occupancy and ADR                        | Must change: `StatisticsCalculator::sleptNights()` counts CheckedIn units only. It must also count CheckedOut units' nights |
| Arrival and departure counts             | Must change: the check-in and check-out log entries carry the stay day as `business_date`, so 21 Oct counts on 21 Oct       |

- **Statistics.** A CheckedOut unit keeps only the nights it slept (an early check-out deletes the rest), so counting its nights as sold changes nothing that works today. See [Statistics](../20-night-audit/05-statistics.md).
- **Undo check-out** before the audit sets the unit back to CheckedIn. The night stays posted and the audit skips it.
- **Undo check-in, known gap.** A guest checked in at 1:00 on 21 Oct cannot be undone after the audit runs at 3:00, although no night is posted: `UndoCheckInRule` compares `checked_in_at` with `opened_at` of 21 Oct. Accepted for now.
- **Replaces** the plain `night_audit_pending` refusal of early check-out (`d88ba864`) for the Audit pending state.

### Cancel, no-show and reinstate

| Action          | Check, in order                                                                  | Refusal                                           |
| --------------- | -------------------------------------------------------------------------------- | ------------------------------------------------- |
| `CancelUnit`    | `UnitStatus::canTransitionTo()` allows Cancelled                                 | `invalid_status`                                  |
| `MarkNoShow`    | `UnitStatus::canTransitionTo()` allows NoShow                                    | `invalid_status`                                  |
| both            | A business date exists                                                           | `no_business_date`                                |
| `MarkNoShow`    | The business date is on or after the arrival date                                | `arrival_not_reached`                             |
| both            | Do not charge comes with a reason                                                | `reason_required`                                 |
|                 | The property has the cancellation or no-show policy row                          | `policy_not_found`                                |
|                 | When a fee posts and `$expectedFee` is given, it equals the fee now              | `fee_changed`                                     |
|                 | The policy's charge code is active, its folio is open and its tax calculates     | `charge_not_found`, `folio_not_open`, tax refusal |
| `ReinstateUnit` | `UnitStatus::canTransitionTo()` allows Confirmed                                 | `invalid_status`                                  |
|                 | The reason is not blank                                                          | `reason_required`                                 |
|                 | A business date exists                                                           | `no_business_date`                                |
|                 | The business date is before the departure date                                   | `stay_ended`                                      |
|                 | The room type has a free unit on every night (the room type row is locked first) | `not_available`                                   |
|                 | `RateQuoteService` can price the stay                                            | the quote refusal (for example `rate_missing`)    |

- The fee comes from `PolicyChargeCalculator` on the business date. `PostUnitPolicyFee` posts it with `PostFolioCharge`, because `PostCharge` refuses a unit that is not CheckedIn or CheckedOut. The key is `cancel:{unit}:{n}` or `no_show:{unit}:{n}`, where n counts the unit's earlier fees of that kind, so a unit cancelled again after a reinstate is charged again. A fee of 0 posts nothing.
- **Do not charge** is a route decision: the route passes `$doNotCharge` only to a user with `front-desk.waive-fees`. The Action needs the reason and logs it with the fee it did not post.
- `$removeAddOns` runs `RemoveUnpostedAddOns` while the unit is still Confirmed. It calls `RemoveUnitAddOn` for each add-on with no folio line, so each removal is logged. A posted add-on stays. With the option off, add-ons stay on the unit and come back with it on reinstate. Removed add-ons do not come back.
- Cancel and no-show keep the night rows and their prices as history and clear `room_id` and `bed_id` on every night (`ReleaseUnitRooms`), so the rooms can be sold again. The released room and bed ids are in the log. A Cancelled or NoShow unit does not hold inventory (`UnitStatus::holdsInventory()`). Reinstate has nothing to clear (it clears again as a safeguard), so staff pick a room with `AssignRoom` or `AssignBed`. This follows wastays, where a reinstated booking picks from the rooms free now.
- Reinstate keeps a stay override: a night with an `override_amount` keeps it as its amount. It never touches a posted fee.
- Logged on the reservation: `reservation.unit_cancelled`, `reservation.unit_no_show` and `reservation.unit_reinstated`.

### Cancel reservation

One Dialog cancels several units, so a group is not cancelled one Dialog at a time and never ends half cancelled.

```
┌ Cancel reservation · WA1-0142 · Acme Sdn Bhd ────────────────────────┐
│ ⓘ Acme Sdn Bhd requested cancellation on 10 Oct.                     │
│ ☑ Room 101 · Deluxe King · 14–17 Oct · Tan Wei Ming    Fee 280.00    │
│ ☑ Room 102 · Deluxe King · 14–17 Oct · Lee Mei Ling    Fee 280.00    │
│ ☐ Room 110 · Checked in: use Check out or Early check-out            │
│ Cancellation policy: Free until 2 days before arrival.               │
│ Fees            9 rooms         MYR 2,520.00 + tax  = 2,721.60       │
│ ☐ Do not charge     Reason [ …required with Do not charge… ]         │
│ ☐ Also remove add-ons                                                │
│ Paid on this reservation        MYR 2,000.00                         │
│ After the fees, Acme owes       MYR 721.60                           │
│                             [Keep reservation] [Cancel 9 rooms]      │
└──────────────────────────────────────────────────────────────────────┘
```

| Rule           | Detail                                                                                                                                                                                                                                         |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Entry          | **⋯ More › Cancel reservation** on the reservation page, with `reservations.manage`, when at least one unit is Confirmed                                                                                                                       |
| Rows           | Every unit. A Confirmed unit is ticked by default. Any other unit is dimmed with the reason; a CheckedIn unit says "Checked in: use Check out or Early check-out."                                                                             |
| Untick         | Cancel only some rooms. The button reads "Cancel 3 rooms"                                                                                                                                                                                      |
| Fee per row    | `PolicyChargeCalculator` on the business date, the same figure as Cancel unit; "No charge" inside the free window                                                                                                                              |
| Nationality    | Needed only when a room has a fee with a foreign-only tax. Without it that room is dimmed: "Add the guest's nationality first. The cancellation fee has a tax that depends on it." A room with no fee cancels without it                       |
| Do not charge  | One switch and one reason for every ticked unit, with `front-desk.waive-fees`. Waiving one room only uses Cancel unit                                                                                                                          |
| Add-ons        | One **Also remove add-ons** switch, the same meaning as Cancel unit                                                                                                                                                                            |
| Money line     | Paid on the reservation (net, every folio that is not Voided) against the fees with tax: "owes" or "to refund". Read only; a refund is made on the folio tab, and the night audit's **Money held on a closed booking** warning still covers it |
| Portal request | When `cancellation_requested_at` is set, a banner names the company and the date. Cancelling resolves the request, and the log says so                                                                                                         |
| Preview        | `UnitActionPreview::cancelAll()` gives the rows, fees and money line, from `POST …/{reservation}/cancel/preview`                                                                                                                               |

`CancelUnits(User $actor, Reservation $reservation, list<ReservationUnit> $units, bool $doNotCharge, ?string $reason, bool $removeAddOns, array $expectedFees): CancelUnitsResult` (`app/Actions/FrontDesk/`):

- Calls `CancelUnit` for each ticked unit **in one transaction, all or nothing**. A refusal cancels nothing and names the room ("Room 106: the folio is closed."). A failed check-in leaves the others in, but a half-cancelled group leaves rooms held and fees half posted, so cancel does not follow Check in all here.
- `$expectedFees` holds one fee per unit from the preview; a changed fee refuses (`fee_changed`) with the room.
- Each unit keeps its own `reservation.unit_cancelled` entry, and one `reservation.cancelled` entry holds the count, the total fee and the reason.
- `SyncReservationStatus` runs once at the end.
- Route `POST …/{reservation}/cancel` (`reservations.cancel`), `reservations.manage`; Do not charge is passed only with `front-desk.waive-fees`.
- No **No-show all**: the night audit's missed arrivals step marks no-shows.

### OTA bookings

estatell cannot cancel a booking on an OTA: Channex only passes the OTA's own cancellation to us. So for an OTA booking, Cancel reservation and Cancel unit show only a note to cancel it on the OTA, with a small link for a booking that is stuck here (decided 2026-12-26).

```
┌ Cancel reservation ───────────────────────────┐
│ ⚠ Cancel this booking on Agoda                │
│   When Agoda cancels it, Estatell will        │
│   automatically receive the cancellation and  │
│   update it here.                             │
│   Agoda booking no. 123456789 [Copy]          │
│   Agoda property ID 1234567 [Copy]            │
│   Already cancelled on Agoda but still here?  │
│                                       [Close] │
└───────────────────────────────────────────────┘
```

| Rule          | Detail                                                                                                                                                                                                                                                                                                                                                              |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Which         | A reservation whose booking source has the type OTA. Direct, walk-in, company and booking engine bookings see no change                                                                                                                                                                                                                                             |
| Notice        | Names the OTA and shows its booking number with **Copy**: `ota_reservation_code` of the newest saved revision, or else the External reference                                                                                                                                                                                                                       |
| Property ID   | The hotel's ID on the OTA with **Copy**, because staff need it when they call the OTA: from the connection, or else the OTA login the owner handed over. Left out when neither has one, and on the Other channel                                                                                                                                                    |
| Linked        | The booking has a saved revision and the property is on the channel manager. The OTA's cancellation then arrives by itself. Otherwise the notice says to cancel here too                                                                                                                                                                                            |
| Whole or part | When other live rooms stay, the notice says **Remove this on {OTA}**                                                                                                                                                                                                                                                                                                |
| Link          | **Already cancelled on {OTA} but still here?** opens the form. The click is the confirmation: there is no tick box (decided 2026-12-26). The OTA's cancellation can fail to arrive, for example when the OTA connection was removed, and the booking would hold its room for ever. A booking that is not linked says **Already cancelled on {OTA}? Cancel it here** |
| Warning       | Replaces the note above the open form: **Only if {OTA} already cancelled it** (or **removed**), with what happens when it did not                                                                                                                                                                                                                                   |
| Server        | The open form sends `cancelled_on_ota`. `ConfirmsCancelledOnOta` refuses an OTA booking without it, and leaves it out for any other booking                                                                                                                                                                                                                         |
| Log           | `cancelled_on_ota` on `reservation.unit_cancelled` and `reservation.cancelled`                                                                                                                                                                                                                                                                                      |
| No-show       | No notice and no confirmation                                                                                                                                                                                                                                                                                                                                       |

`OtaCancelNotice` (`app/Services/Reservations/`) builds the notice, and `ChannelBookingLink` (`app/Services/Channels/`) reads the revisions. The previews send it as `otaNotice`.

### Cancel, void and undo

|              | Cancel                                   | Void (later)                                                                                               | Undo check-in                                  | Undo check-out                                                               |
| ------------ | ---------------------------------------- | ---------------------------------------------------------------------------------------------------------- | ---------------------------------------------- | ---------------------------------------------------------------------------- |
| For          | A real booking called off before arrival | A booking that should never have existed: duplicate, test, wrong property                                  | Checked in by mistake                          | Checked out by mistake, or the guest stays on                                |
| Allowed when | The unit is Confirmed                    | Nothing posted is left (all reversed) and no money is left (refunded)                                      | Same business date, before any night is posted | Checked out on the current business date, and the room is still free tonight |
| Fee          | Policy may charge                        | Never                                                                                                      | None                                           | None                                                                         |
| Reports      | Counts as a cancellation                 | Left out                                                                                                   | –                                              | –                                                                            |
| Result       | Unit Cancelled; Reinstate undoes it      | `voided_at` and a reason on the reservation; its units Cancelled with no fee; hidden from the default list | Unit back to Confirmed, room assignment kept   | Unit back to CheckedIn, its folios reopened                                  |

- A CheckedIn unit cannot be cancelled: the guest has used the room. Early check-out or check-out is the action.
- **Void** uses a `voided_at` mark on a Cancelled reservation instead of a new status, so code that reads "closed" statuses does not need a second case (the wastays bug where a voided booking read as Paid).
- **Undo check-out** keeps every payment and refund made at check-out (ledger lines), reopens the unit folios with their invoice number through `ReopenFolio`, and leaves the room Dirty. It is refused after the night audit (`undo_too_late`), when another unit has the room tonight (`room_taken`), when a unit folio was settled to the city ledger since, and without a reason. After an **early** check-out it does not restore the removed nights or reverse the fee; the Dialog says to extend the stay and reverse the fee if it no longer applies. A guest staying on is Undo check-out, then Extend stay.
- **Undo check-in** sets the unit back to Confirmed and clears `checked_in_at`. It is allowed only when the unit checked in during the open business date (`checked_in_at` is at or after `business_dates.opened_at`) and no `night:` or `dayuse:` line is posted for it (`night_posted`), so a day use unit never qualifies. It keeps what check-in posted: payments, collected taxes and deposit, and add-ons posted at check-in stay on the folio, and the Dialog lists them so staff can reverse them from the folio. The room or bed assignment stays; Cancel releases it later. Signed registration cards stay.
- **Undo check-out** uses the same business date rule on `checked_out_at` (`undo_too_late` after the night audit). `UndoCheckOutRule` also refuses `room_taken` when another unit has a night, or a day use block that is not released, on the room or bed the guest used last (for a day use, also a night in its room on its date, because an early check-out frees the room), and `folio_has_ar_invoice` when a folio to reopen was settled to the city ledger. It reopens only the unit folios that check-out closed (`closed_at` at or after `checked_out_at`), keeps every payment and refund, and leaves the room Dirty. For a day use it clears `vacated_at`. The Dialog lists the folios that reopen with their invoice numbers.
- **Permissions.** Undo check-in needs `front-desk.undo-check-in` and Undo check-out `front-desk.undo-check-out`, both Owner and Manager only. Both need a reason and log `reservation.unit_check_in_undone` or `reservation.unit_check_out_undone`. The unit **⋯** menu shows the item only while the rules allow it.

### Change dates, extend and late check-out

| Action                  | Check, in order                                                                                                                                                                     | Refusal                                              |
| ----------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| `ChangeUnitDates`       | The unit is Confirmed or CheckedIn                                                                                                                                                  | `invalid_status`                                     |
|                         | A business date exists                                                                                                                                                              | `no_business_date`                                   |
|                         | The departure is after the arrival                                                                                                                                                  | `invalid_stay`                                       |
|                         | At least one date changes                                                                                                                                                           | `dates_unchanged`                                    |
|                         | An in-house unit keeps its arrival and does not depart before the business date                                                                                                     | `arrival_locked`, `departure_in_past`                |
|                         | A Confirmed unit's new arrival is not before the business date, except one or two days back for a [guest who came before the booked arrival](#guest-came-before-the-booked-arrival) | `arrival_in_past`                                    |
|                         | A Package plan is priced by `PackageStayDates` ([Changes after booking](../09-packages/02-package-prices.md#changes-after-booking)); nights beyond it need the Extra nights plan    | `package_extra_plan_missing`                         |
|                         | The unit is not a day use (its date and hours do not change)                                                                                                                        | `day_use_unit`                                       |
|                         | New nights pass `RestrictionCheck` (an override reason lets them through)                                                                                                           | `restricted`                                         |
|                         | Every new night has a free unit on the room type (the room type row is locked first)                                                                                                | `not_available`                                      |
|                         | `RateQuoteService` can price the new nights                                                                                                                                         | the quote refusal (for example `rate_missing`)       |
|                         | A shorter departure: the checks of `ProcessEarlyDeparture` below                                                                                                                    | its refusals                                         |
| `ProcessEarlyDeparture` | The new departure is earlier                                                                                                                                                        | `not_shorter`                                        |
|                         | Do not charge comes with a reason                                                                                                                                                   | `reason_required`                                    |
|                         | The property has the early departure policy row                                                                                                                                     | `policy_not_found`                                   |
|                         | When a fee posts and `$expectedFee` is given, it equals the fee now                                                                                                                 | `fee_changed`                                        |
|                         | The charge code is active, its folio is open and its tax calculates                                                                                                                 | `charge_not_found`, `folio_not_open`, tax refusal    |
| `ExtendStay`            | The new departure is later than the current one, then the checks of `ChangeUnitDates`                                                                                               | `not_an_extension`                                   |
| `ExtendDepartureTime`   | The unit is CheckedIn                                                                                                                                                               | `invalid_status`                                     |
|                         | A business date exists and it is the departure date                                                                                                                                 | `no_business_date`, `not_departure_date`             |
|                         | The new time (`H:i`) is later than the current `departure_time`                                                                                                                     | `time_not_later`                                     |
|                         | No live day use in the unit's room on that date starts before the new time                                                                                                          | `room_not_free`                                      |
|                         | Do not charge comes with a reason, the policy row exists, the fee matches, the fee posts                                                                                            | `reason_required`, `policy_not_found`, `fee_changed` |

- `ChangeUnitDates` and `ProcessEarlyDeparture` return a `StayDatesResult` (the unit, the fee, whether it was charged, the unit total before and after, `unassignedNights`, and `stayEffects`: what the change did to facility bookings and dated add-ons). `ExtendDepartureTime` returns a `UnitStayResult`.
- **Prices:** nights that stay never change: a rate change does not touch an existing booking. Added nights are quoted for the added stretch only, so a long-stay discount does not reach the old nights. A stay override keeps its share on the old nights.
- **Rooms:** an added night takes the room or bed of the nearest kept night when it is free on those nights. With no kept night, it takes that of the nearest old night. If not free, it stays unassigned and counts in `unassignedNights`. Staff assign with `AssignRoom` or `AssignBed`.
- **Add-ons:** `AddNightlyAddOnRows` gives each nightly add-on (PerNight, PerGuestNight) rows for the new nights on or after the business date. A shorter stay deletes the unposted rows of the removed nights. A dated one-off add-on moves with the arrival, or stays or is removed when its date no longer fits, and the toast names it (`ShiftAddOnsWithStay`, see [Add-ons](../12-reservations/04-add-ons.md#stay-date-changes)). Undated and posted add-ons stay.
- **Activities and facilities:** when the arrival moves, the reservation's facility bookings move by the same number of days, so a tour on day 2 is still on day 2. When the stay gets shorter (Change dates, Early check-out, Check out as day use), bookings after the new departure are cancelled. A guest who came before the booked arrival keeps their bookings. A booking already posted, or whose new day is full, stays on its date. The Change dates dialog lists all this before saving, and the toast names what was cancelled or stayed. Staff can change each listed activity or add-on in the dialog (move to another date, keep, cancel or remove), and a full date needs **Overbook**. See [Stay date changes](../33-facilities/04-facility-bookings.md#stay-date-changes) and [Staff choices](../33-facilities/04-facility-bookings.md#staff-choices).
- **Early departure fee:** `PolicyChargeCalculator` reads it with the new departure while the unit still holds its booked nights. It posts with `PostUnitPolicyFee` and the key `early_departure:{unit}:{n}`. Only a CheckedIn unit with a shorter departure and the arrival unchanged is an early departure. A Confirmed unit that has not arrived is a date change with no fee: the guest has not left early, and the cancellation policy (first night or whole stay) does not price removed nights. Staff post a manual charge if the hotel wants one. A change that also moves the arrival is a new booking of the unit and has no fee.
- **Restrictions:** the route passes `$restrictionOverrideReason` only to a user with `rates.override-restrictions`. Without a reason, a restriction is refused.
- **Late check-out:** the fee is the late check-out policy (`OneCharge`) with the key `late_checkout:{unit}:{n}`. A second extension on the same day posts the fee again, and staff can choose Do not charge.
- Permissions: `ChangeUnitDates` and `ExtendStay` need `reservations.manage`. `ExtendDepartureTime` needs `front-desk.check-out`. Do not charge needs `front-desk.waive-fees`.
- Logged on the reservation: `reservation.unit_dates_changed` (old and new dates, totals, fee, reasons) and `reservation.unit_departure_time_extended`.

### Change the dates of a group

`ChangeGroupDates` (`app/Actions/FrontDesk/`) gives the picked units of a reservation the same arrival and departure. Changing one unit alone still uses `ChangeUnitDates`. One Dialog (`ChangeDatesDialog`) does both.

```
┌ Change dates ───────────────────────────────────┐
│ Units      [ All units (30)                   ] │
│ Arrival    [ 22 Dec 2026 ]                      │
│ Departure  [ 24 Dec 2026 ]  2 nights            │
│ 2 units need another room: Twin · B3, Twin · B7 │
│ Was / Now / Difference                          │
│              [Cancel] [Save dates · 30 units]   │
└─────────────────────────────────────────────────┘
```

| Opened from                                             | Units field                                                                     |
| ------------------------------------------------------- | ------------------------------------------------------------------------------- |
| **Change dates** on the Units tab, All view             | The units on the dates most units share, with those dates filled in             |
| The ⋯ menu of a Confirmed or checked-in unit in a group | That unit. Staff can pick more units or **All units**, and the typed dates stay |
| The only unit that can change its dates                 | No field                                                                        |

- **One unit picked** uses the routes of one unit, so **Save and check in** still works for the unit whose menu opened the form. **Two or more** use the group routes.
- Confirmed and checked-in overnight units are listed (`datesUnits()` in `change-dates-units.ts`).
- **Checked-in units** lock the arrival for every picked unit. Arrival is then a disabled field with the reason under it (`lockedArrivalNote()`), and only the departure changes:

| Picked                            | Arrival shows                  | Note                                                               |
| --------------------------------- | ------------------------------ | ------------------------------------------------------------------ |
| One checked-in unit               | Its date                       | "Already checked in. You can only change the departure."           |
| Several, all checked in           | The date, or "Different dates" | "These guests have checked in. You can only change the departure." |
| Checked-in and Confirmed together | The date, or "Different dates" | "Some guests have checked in. You can only change the departure."  |

When the arrivals differ, the note also says "Each unit keeps its own arrival date." Removing the checked-in units unlocks the field.

- When the picked units have different dates now, a warning says that all of them get the dates in the form.
- The Dialog names at most three units that cannot move or need another room, then "+N more". When every unit has the same problem, it shows once.

| Rule                 | Detail                                                                                                                                                                                                                                   |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| All or nothing       | One `ChangeUnitDates` call per unit, in id order, in one transaction. The first refusal rolls every unit back and names its unit                                                                                                         |
| Which units          | Confirmed and CheckedIn units. Any other status refuses `invalid_status`. No unit left is `no_units_selected`                                                                                                                            |
| Own arrivals         | With `$arrival` null each unit keeps its arrival and only the departure changes. A new arrival with a CheckedIn unit is refused (`arrival_locked`)                                                                                       |
| Leaving earlier      | A CheckedIn unit can only stay longer here (`shorter_in_house`). Each unit can have its own early departure fee, so leaving earlier is one unit at a time. A whole group that leaves today uses [Group check-out](05-group-check-out.md) |
| Already on the dates | The unit is skipped. When every unit is, `dates_unchanged`                                                                                                                                                                               |
| Prices and rooms     | As for one unit. A unit whose room is taken still moves, and `unassignedUnits` counts it                                                                                                                                                 |
| Restrictions         | One override reason for every unit                                                                                                                                                                                                       |
| Arrival before today | Refused (`arrival_in_past`). [Guest came before the booked arrival](#guest-came-before-the-booked-arrival) is for one unit                                                                                                               |
| Log                  | Each unit keeps its own `reservation.unit_dates_changed` entry                                                                                                                                                                           |

- **Routes:** `POST …/{reservation}/dates/preview` (`reservations.dates-preview`) and `PUT …/{reservation}/dates` (`reservations.dates`), both with `reservations.manage`. They take `unit_ids`, `arrival_date`, `departure_date`, `keep_arrival` (each unit keeps its own arrival, and `arrival_date` is ignored) and `restriction_override_reason`, which is passed on only with `rates.override-restrictions`.
- **Preview:** `GroupDatesPreview` returns one line per unit (`unchanged`, `restricted`, `needsRoom`, `error`) and the total before and after of the units that move. The totals are null while a unit is refused. The price of each unit comes from `UnitActionPreview::dates()`.
- **Counted together:** rooms left and room numbers are counted over the picked units in the order of the save. Five units cannot move into three free rooms, and two units cannot keep the same room.
- **`CarriedRooms`** (`app/Services/FrontDesk/`) finds the room or bed the added nights take over. `ChangeUnitDates` and the preview both ask it.
- **Save waits for the preview:** after a change of dates or units, **Save dates** is disabled until the preview of those dates is in. This also holds for one unit.
- **Errors:** a problem with the dates or the override reason shows on its field, any other at the top of the form. The message starts with the unit, except for an arrival before the business date and the override reason, which are the same for every unit ("Deluxe King · 106: No unit of this room type is free for these dates.").

## Taxes and deposit

- **Nationality** for a foreign-only tax is the unit's primary guest, or the booker when the unit has no primary guest. Check-in shows a Nationality field when it is missing and saves it to the guest profile.
- **Taxes stay on the room revenue line.** Check-in posts no tax. Each night's tax is a child line of the room line (see [Posting charges](../13-folio/02-posting-charges.md)). A tax with **Collect at check-in** ([Taxes](../06-catalogues/03-taxes.md)) only changes what the guest is asked to pay at check-in.
- **Security deposit** is a payment with `PaymentPurpose::SecurityDeposit` on the unit's own folio. The default amount is `property_settings.security_deposit_amount`.
- **Held deposit** is a credit, so the plain zero-balance rule at check-out covers it. The check-out form uses the credit toward the bill, or refunds it with `RefundPayment`. To keep part of it for damages, staff post a charge on the folio first (the deposit offsets it), then refund the rest. The check-out form now posts the damage charge itself ([Keep the deposit for damages](#keep-the-deposit-for-damages)).

## Permissions

`front-desk.check-in`, `front-desk.check-out`, `front-desk.check-in-without-card`, `front-desk.waive-fees`, `front-desk.undo-check-in`, `front-desk.undo-check-out` (Owner and Manager). The cancel, no-show and reinstate Actions need `reservations.manage`, checked by the route.

## Build order

One checklist item per group, in this order. The Actions come first and the reservation page forms follow.

1. `CheckInUnit` and `CheckOutUnit`, with the three permissions.
2. The room revenue policies, then `CancelUnit`, `MarkNoShow` and `ReinstateUnit`.
3. `ExtendStay`, `ChangeUnitDates`, `ProcessEarlyDeparture` and `ExtendDepartureTime`.
4. The unit **⋯** menu on the [reservation page](../12-reservations/06-reservation-page.md#units-tab), with the forms below.
5. `EarlyCheckOut` and the early mode of the check-out Dialog.

## Forms on the reservation page

Each form uses `FormOverlay` and the container from [Form containers](../design-system/05-form-containers.md).

| Action                                         | Container | Fields and notes                                                                                                                                                                                |
| ---------------------------------------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Check in                                       | Sheet     | Shows the room, the registration card status, a card override (permission), Nationality when missing, and [Collect now](#collect-now)                                                           |
| Check out                                      | Dialog    | Shows the folio balance (split by room when it holds another room's charges) and the deposit credit. Collect the balance and use or refund the deposit. Moving charges is the Move charges page |
| Check out all                                  | Page      | Every room of a group settled and checked out together. See [Group check-out](05-group-check-out.md)                                                                                            |
| Cancel reservation                             | Dialog    | A row per unit with its fee, one Do not charge and reason, Also remove add-ons, and the money line. See [Cancel reservation](#cancel-reservation)                                               |
| Cancel unit, Mark no-show                      | Dialog    | Shows the policy fee ("No charge" inside the free window), Do not charge, a reason, Also remove add-ons                                                                                         |
| Reinstate                                      | Dialog    | A required reason. Re-prices the unit and shows the new total. The rooms are cleared, so staff assign them again                                                                                |
| Check out, early mode                          | Dialog    | The check-out Dialog plus an **Early departure** block: the old departure, the nights removed, the policy fee, Do not charge and a reason, and the balance with the fee                         |
| Change dates (also Extend and Early departure) | Dialog    | Dates and a live price difference. A shorter stay shows the early departure policy result                                                                                                       |
| Late check-out                                 | Dialog    | New time, the policy fee, Do not charge, a reason                                                                                                                                               |

**Do not charge** means the fee is not posted to the folio. It shows only for staff with `front-desk.waive-fees` (the code keeps the word "waive"). The reason is required and the choice is logged with the user. The fee is read-only text from the server.

## How the forms work

1. The unit **⋯** menu lists only the actions that `UnitStatus::canTransitionTo()` and the staff member's permission allow. The server sends the list.
2. The action opens its form in `FormOverlay`. Data the form needs (the fee, the price difference, free rooms) loads when the form opens, through a read-only route that changes nothing.
3. The form sends only choices: dates, a room, **Do not charge** and a reason. It never sends an amount. The server calculates the fee and the price again on submit.
4. Success closes the form with a toast. A refusal stays open and shows on the matching field, or as a form alert, through `ReservationRefusals`.
5. Each Action writes an activity entry with ids and the reason (for example `reservation.unit_cancelled`) and calls `SyncReservationStatus`.

- The cancellation window and "on the departure date" use the property business date (`CurrentBusinessDate`), not the system date.
- Cancel, no-show, reinstate, change dates and move room need `reservations.manage`. Check in and check out need their own permission. Late check-out needs `front-desk.check-out`.
- If the policy changes while a form is open and the fee differs on submit, the server refuses with `fee_changed` and the form shows the new amount for staff to confirm again.
- A fee posts through the folio routing rules. When the unit has no open folio, the Action creates it, as `RecordPayment` does for a deposit (`PostUnitPolicyFee` through `PostFolioCharge`).
- Reinstating a unit keeps a posted fee. The Reinstate form shows a note, and the fee is corrected with Reverse on the folio.
- A group "Check in all" lists one row per unit in a Sheet (decided 2026-11-13: a group of 30 rooms is too tall for a Dialog, and DESIGN.md gives a Dialog no scroll). The body scrolls and the Check in button stays at the bottom. A failed unit does not stop the others, and each failure shows on its own row. With `payment.record` it collects too: one To collect list adds up the ticked rooms, and each room records its own payments (see [Built: check in all](#built-check-in-all)).

### Built: cancel, no-show, reinstate and change dates

- **Menu.** `UnitAction` (enum) lists the menu actions and `UnitActionMenu` (`app/Services/Reservations/`) picks those the status and the user's permissions allow. The list goes to the page as `unit.actions`, so the browser has no rules of its own. Reinstate hides once the business date reaches the departure date.
- **Previews.** `UnitActionPreview` reads the fee, the price after a reinstate and the price after a date change. Each has a `POST .../units/{unit}/{action}/preview` route (`cancel`, `no-show`, `reinstate`, `dates`) that answers JSON and writes nothing, like the quote routes. The browser asks when the form opens and, for dates, again 300 ms after each change.
- **Actions.** `reservations.units.cancel`, `.no-show`, `.reinstate` and `.dates` (PUT) take `reservations.manage` in the route and call the Action. The Form Requests drop **Do not charge** without `front-desk.waive-fees` and the restriction reason without `rates.override-restrictions`.
- **Refusals.** `ReservationRefusals::unitErrors()` maps each refusal to a field. `fee_changed` lands on `expected_fee`, and the Dialog asks for a new preview.
- **Dialogs.** Cancel and No-show share one Dialog. **Also remove add-ons** shows only when the unit has add-ons that are not posted. **Reason** is always visible and needed with Do not charge.
- **Change dates** previews the extra nights without running the Action. Added nights are quoted alone, as in `ChangeUnitDates`. Extending an in-house unit uses the same Dialog with the arrival locked.

### Built: cancel reservation

- **Action.** `CancelUnits` runs `CancelUnit` for each ticked unit in unit id order inside one transaction. The first refusal rolls everything back and `CancelUnitsResult` names the unit and its room ("Room 106: ..."). `UnitStayResult::$fee` carries the fee each `CancelUnit` posted, for the total in the `reservation.cancelled` entry.
- **Routes.** `reservations.cancel` and `reservations.cancel-preview` sit on the reservation (the unit routes are `reservations.units.cancel`). The request sends `unit_ids`, `expected_fees` keyed by unit id, `do_not_charge`, `reason` and `remove_add_ons`.
- **Preview.** `UnitActionPreview::cancelAll()` returns one row per unit with the fee before and after tax, the net money held (folios that are not Voided, without the city ledger line) and the portal request. The Dialog works out the "owes" and "to refund" line from those figures. A row also has what its cancel gives back through Curlec, with the fee and with Do not charge, for a user with `payment.refund`. See [Cancel and refund](../29-booking-engine/05-cancel-and-refund.md#cases).
- **Page.** The `canCancelReservation` prop (`reservations.manage` and at least one Confirmed unit) shows **⋯ More › Cancel reservation**.
- **Portal request.** `CancelUnits` clears `cancellation_requested_at` and `cancellation_requested_by` and says so in the log. The company portal's own request action is `RequestPortalCancellation` (module 23).

### Built: check in, check out and late check-out

- **Menu.** The menu lists Check in from the arrival date until the departure date (and on it for a stay that was not logged in time, see [Check in after the stay ended](#check-in-after-the-stay-ended)), Check out from the departure date, and Late check-out on the departure date, the days each Action accepts. A shorter stay is changed first with Change dates. Early check-out (see [Early check-out](#early-check-out)) also lists Check out for a CheckedIn unit between the day after arrival and the day before departure, to a user with `reservations.manage`.
- **Previews.** `UnitActionPreview` gains `checkIn()`, `checkOut()` and `lateCheckOut()`. `CheckInCollection` and `CheckOutSettlement` (`app/Services/FrontDesk/`) work out Collect now and the deposit.
- **Check in.** `CheckInAndCollect` saves a missing nationality (to the primary guest, or the booker, through `UpdateGuest`) and runs `CheckInUnit`, then Collect now takes the taxes as an Advance payment and the deposit as a SecurityDeposit payment, with the keys `{uuid}:taxes` and `{uuid}:deposit`. All of it is one transaction, so a refused check-in or a refused payment saves nothing. The Collect now amounts come from `CheckInCollection` and the form sends no amount. The tax rows are the Scheduled tax rows of the unit's nights, so the guest pays what the night audit will post. A deposit already held on the unit folio is not asked again. Collect now shows only with `payment.record`.
- **Room tonight.** The preview sends `roomState` (`CheckInRoomState`): `assigned` shows the room, `auto` (no room, `auto_assign_rooms` on) shows "Assigned when you check in", and `none` shows "Not assigned for tonight", disables **Check in** and offers **Assign a room**, which opens the Move room Dialog (a user without `reservations.manage` sees "Ask someone who can assign rooms"). In `auto` mode a check-in can still be refused as `no_room_assigned` when nothing is free.
- **Nothing to collect.** When the offer has rows but nothing is due (every tax is exempt and there is no deposit), the Dialog shows "No collection is needed." in place of Collect now and the Method field, and sends `collect_now` false. The server also skips a 0.00 taxes total, so no payment is recorded either way.
- **More fields.** The Dialog adds a **Check in without a card** box (with `front-desk.check-in-without-card`, shown when a card is missing) and a **Credit limit override reason** (with `company.credit-override`, shown when the company is over its limit). They appear only when needed, so the usual form still has the five fields above.
- **Check out.** `CheckOutAndRefund` records the Collect balance payment (`RecordPayment`, Settlement, key `{uuid}:collect`), refunds the deposit (oldest deposit payment first, each through `RefundPayment`) and then runs `CheckOutUnit`, in one transaction. A refusal at any step rolls every step back. It refuses a refund above what is held before it writes. The Dialog needs `payment.record` for Collect balance and `payment.refund` for the refund, and opens check-out when the folio will be 0. **Keep for damages** links to the folio tab. See [Collect balance](#collect-balance).
- **Late check-out.** `reservations.units.late-check-out` calls `ExtendDepartureTime` with the same Do not charge and reason fields as the other fee forms.
- **Routes.** `reservations.units.check-in`, `.check-out` and `.late-check-out` with their `-preview` routes. Check in uses `front-desk.check-in`. Check out and late check-out use `front-desk.check-out`.

### Built: early check-out

- **Action.** `EarlyCheckOut` locks the unit, then calls `ChangeUnitDates` (arrival kept, departure the business date) and `CheckOutAndRefund`. It opens its own transaction and rolls back when either step returns a refusal, because those Actions return refusals and do not throw. A refusal code passes through unchanged. `not_early` is new.
- **Preview.** The `check-out-preview` route adds an `early` block (`UnitEarlyDepartureData`: booked departure, nights removed, the fee before tax and the fee with tax) when the unit is CheckedIn and its departure is after the business date. The fee with tax comes from `TaxCalculator`. A free fee has `feeTotal` 0.00: `ProcessEarlyDeparture` posts nothing for it, so a flat tax such as Tourism tax must not reach the balance or the refund default. A property with no early departure policy row gets the `policy_not_found` error in the preview.
- **Dialog.** The check-out Dialog switches to early mode when the preview has an `early` block: the fee block, Do not charge (with `front-desk.waive-fees`) and Reason. The balance and the default refund include the fee, as display math only. It posts to `reservations.units.early-check-out`, which has the extra `front-desk.check-out` middleware inside the `reservations.manage` group.
- **Menu.** `UnitActionMenu::isEarlyCheckOut()` lists Check out before the departure date for a CheckedIn unit that arrived before the business date, to a user with `reservations.manage`.
- **Night audit pending.** Replaced by [Night audit pending](#night-audit-pending): `EarlyCheckOutRule` asks `StayDay` and refuses `night_audit_pending` only for an Overdue audit (`StayDay::isAuditOverdue()`). It checks it after `arrived_today`. **Guest left yesterday** is refused with `left_yesterday_unavailable` when the audit is not pending (the audit may have run while the Dialog was open) or the night of the business date is already posted. It is also offered for a unit that departs on the stay day. The text below describes the first build. `EarlyCheckOut`, the preview and the group page row note all use that rule. The message names the business date (`20 Oct`), which reaches the response in `UnitStayResult::$rooms` and the preview through `ReservationRefusals::message()`. Decisions the doc did not cover: the unit menu lists **Check out** for an early stay-day check-out while the audit is pending (it hides it only when the stay day is not before the departure, where the plain check-out applies). The Dialog shows the message in its body and keeps the submit button disabled, as it does for `arrived_today`; `FormOverlay` has no option to hide its button.

### Built: check in all

- **Entry.** **Check in all** is in the **⋯ More** menu of the reservation page, for a reservation with 2 or more units that is not closed, to a user with `front-desk.check-in`. The page sends `canCheckIn`.
- **Rows.** `UnitActionPreview::checkInAll()` lists each Confirmed unit with its room, primary guest and unsigned cards. A unit is **ready** inside its stay. A unit that is not ready is dimmed and disabled, and its note says why and what to do: "Cannot check in yet: booked to arrive 15 Oct 2026 (in 2 days). To check in today, change the dates first." or "Cannot check in: the stay ended on 8 Oct 2026." A ready unit with no room tonight says "No room yet. One is given at check-in." when `auto_assign_rooms` is on, otherwise "No room for tonight. Assign a room before check-in." When no unit is ready, the Dialog says "No guest in this booking can check in today. The reason is under each name.", shows no To collect list, and the disabled button reads **Check in**.
- **Nationality.** A unit whose tax needs the guest's nationality, and has none, is not ready: "Needs the guest's nationality. Check in this room on its own." The single check-in asks it.
- **Action.** `CheckInAllUnits` calls `CheckInAndCollect` once for each chosen unit, each in its own transaction, ignores an id that is not a unit of the reservation and returns each unit's result. It saves no nationality and takes no credit override, because those belong to one unit. A **Check in without a card** box shows for a user with `front-desk.check-in-without-card`.
- **Collect now (decided 2026-11-13).** Before, Check in all took no payment. Now, for a user with `payment.record`, the preview sends each ready row's `CheckInCollection` offer, read with `forUnits` so the reservation's Scheduled rows are read once for all the rows, and the Sheet shows one To collect list for the ticked rooms, added up for display: each tax by name, **Security deposit**, **Full bill** with Room and a row per charge added up across the rooms (hidden for a move to today; each room pays at most what it owes) and **Collect now** with the total, then one Method and Reference. A tax row says "On the master folio", "Billed to …" or "Paid by …" only when every ticked room that is not exempt says the same (an exempt room is left out; all exempt says "Exempt"), otherwise it shows the sum the rooms pay at check-in. Its **Paid elsewhere…** (when any ticked room can take a waiver) opens the group **Taxes paid elsewhere…** with the ticked rooms picked, and saving opens Check in all again. The form sends choices only. Each unit gets its own `CollectNowData` with the key `{uuid}:{unit id}`, so its payments are keyed `{uuid}:{unit id}:taxes`, `:deposit` or `:bill`, and the server works out every amount. A refused unit, at check-in or at payment, takes no money and stays Confirmed; the others go on. A refused payment shows on the row as "The payment was refused: …". One swipe at the desk is one payment per room with the same reference, as the walk-in form records it.

```
┌ Check in all ──────────────────────────────── ✕ ┐
│ SAR-26100059 · Fujita Kotone                    │
│ ┌─────────────────────────────────────────────┐ │
│ │ ☑ Garden Room · 110 · Fujita Kotone         │ │
│ │   1 card not signed                         │ │
│ ├─────────────────────────────────────────────┤ │
│ │ ☑ Garden Room · 102 · Kim Minjun            │ │
│ └─────────────────────────────────────────────┘ │
│ ☐ Check in without a card                       │
│ ┌ To collect · 2 rooms ───────────────────────┐ │
│ │ ☑ Tourism tax                     RM 40.00  │ │
│ │ ☑ Security deposit               RM 200.00  │ │
│ │ ☐ Full bill                    RM 1,852.00  │ │
│ │   ☐ Room · 2 nights            RM 1,710.00  │ │
│ │   ☐ Speedboat fare · 4×          RM 142.00  │ │
│ ├─────────────────────────────────────────────┤ │
│ │ ☑ Collect now            Total RM 240.00    │ │
│ └─────────────────────────────────────────────┘ │
│ Method [ Cash ⌄ ]                               │
│                   [Cancel] [Check in 2 units]   │
└─────────────────────────────────────────────────┘
```

- **Errors.** A refused unit shows its message on its own row (the error key is `units.{id}`). The units that were checked in leave the list and the failed ones stay.
- **Stay not logged in time.** A unit that [Check in after the stay ended](#check-in-after-the-stay-ended) applies to is ready. The Dialog asks the same question once, with one arrival time, for those units among the ticked ones. Other units check in as usual. `CheckInAllUnits` runs `CheckInEndedStay` for each one. A move to today can be refused for one room while the others move, and that room's row says why. Moving to today needs `reservations.manage`.

### Cancel unit

```
┌ Cancel unit · Deluxe King ──────────────────────┐
│ Tan Wei Ming · 12 Oct → 15 Oct · room 101       │
│                                                 │
│ Cancellation policy                             │
│ Free until 2 days before arrival                │
│ Today is 1 day before arrival                   │
│                                                 │
│ Fee         RM 280.00 + tax        (policy)     │  "No charge" inside the free window
│ ☐ Do not charge                                 │  Only with front-desk.waive-fees
│ Reason      [ Required with Do not charge ___ ] │
│                                                 │
│ ☐ Also remove add-ons                           │
│ The room is released.                           │
│                  [Keep unit] [Cancel unit]      │
└─────────────────────────────────────────────────┘
```

Mark no-show has the same layout, with the no-show policy and no free-until line. **Also remove add-ons** is unticked by default and removes only add-ons that are not posted to a folio yet.

### Change dates

```
┌ Change dates · Deluxe King ─────────────────────┐
│ Arrival    [ 12 Oct 2026 ]  (locked once in-house)
│ Departure  [ 14 Oct 2026 ]  2 nights (-1)       │
│ ┌ Price ─────────────────────────────────────┐  │
│ │ Was RM 840.00     Now RM 560.00            │  │
│ │ Difference                    - RM 280.00  │  │
│ └────────────────────────────────────────────┘  │
│ Shorter stay · early departure policy           │  Only when an in-house stay is shorter
│ Unused night 14 Oct   RM 280.00 + tax           │
│ ☐ Do not charge   Reason [ ____________ ]       │
│ Room 101 is free for the new nights  ✓          │
│                    [Cancel] [Save dates]        │
└─────────────────────────────────────────────────┘
```

An in-house unit can change only the departure date. Extend stay opens this form with Arrival disabled and the note "Already checked in. You can only change the departure." A Confirmed unit with a shorter stay shows no fee block.

### Late check-out

```
┌ Late check-out · Deluxe King ───────────────────┐
│ Departure   15 Oct · standard 11:00             │
│ New time    [ 16:00 ]   (+5 hours)              │  Later than now, before midnight
│ Fee         RM 140.00 + tax   (50% of a night)  │
│ ☐ Do not charge   Reason [ ____________ ]       │
│                    [Cancel] [Apply]             │
└─────────────────────────────────────────────────┘
```

### Collect now

A section of the check-in Dialog, shown only with `payment.record`. The form sends choices only: the checkboxes (`collect_tax_ids` for the ticked taxes), the method and the reference. The server calculates every amount.

One **To collect** list, like a receipt: plain checkbox rows, no bordered boxes (decided 2026-11-13).

```
┌ Check in · Deluxe King ───────────────────── ✕ ┐
│ Lim Wei Jie · 12 → 15 Oct · 3 nights           │
│ Room                                     106   │
│ Registration card            1 card not signed │  only with card_required_for_check_in
│ ☐ Check in without a card                      │  only with front-desk.check-in-without-card
│ Nationality                 ● MyKad reader     │  only when missing; the reader shows here
│ [ Singapore ⌄ ]                                │
│                                                │
│ To collect                                     │
│ ☑ Tourism tax                     RM  30.00    │  shown while Room is unticked
│     Paid elsewhere…                            │  only for a tax that can be paid elsewhere
│ ☑ International tax               RM   9.00    │  untick = stays on the folio, paid later
│ ☑ Security deposit                RM 100.00    │  only when the property sets an amount
│ ☐ Full bill                       RM 391.60    │  a summary, unticked
│   ☐ Room · 3 nights               RM 321.60    │  with inclusions and taxes
│   ☐ Speedboat fare · 2×           RM  70.00    │  with its own taxes
│ ────────────────────────────────────────────── │
│ ☑ Collect now              Total RM 139.00     │
│ Method [ Cash ⌄ ]   Reference [ ____ ]         │  reference for Card, Transfer, E-wallet
│                    [Cancel] [Check in]         │
└────────────────────────────────────────────────┘
```

With **Room** ticked, the tax rows hide, because the room already holds them:

```
│ ☑ Security deposit                RM 100.00    │
│ ◐ Full bill                       RM 391.60    │  mixed: some ticked
│   ☑ Room · 3 nights               RM 321.60    │
│   ☐ Speedboat fare · 2×           RM  70.00    │
│ ────────────────────────────────────────────── │
│ ☑ Collect now              Total RM 421.60     │
```

When the rooms go to the Master, Room still shows and says where it is charged:

```
│ ☐ Full bill                       RM 367.60    │
│   ☐ Room · 3 nights               RM 321.60    │  a Master no company pays: paid into the Master
│     On the master folio                        │
│   ☐ Speedboat fare · 2×           RM  70.00    │  paid on the room folio
│   Still owed after RM 24.00 paid.              │
│                                                │
│     Room · 3 nights               RM 321.60    │  a company's Master: no tick
│     Billed to Acme Sdn Bhd                     │
```

A waived tax keeps its row with who paid it and adds 0:

```
│   Tourism tax          Paid by Trip.com        │
```

When the room charges go to the Master folio and the guest does not pay the collected taxes there, the tax row stays and adds 0 unless ticked. It names the company that pays the Master folio, or the Master folio when no company does (Master folio pays and Master folio pays all alike). **Paid elsewhere…** still shows on it:

```
│ ☐ Tourism tax                     RM  20.00    │  no company pays the Master: unticked by default
│   On the master folio                          │
│   Tourism tax         Billed to Acme Sdn Bhd    │  the company pays the collected taxes
```

- **Pay a Master tax at the desk (decided 2026-11-13).** On a Master no company pays (`payableOnMaster`), the tax row has a tick, unticked by default because the leader may have paid the Master already. Ticked, Collect now records that tax as an Advance on the **Master folio** (key `{uuid}:master_taxes`). The tax line stays on the Master with the room; routing does not change. The form sends this tick in its own field, `collect_master_tax_ids`. A tax id in `collect_tax_ids` alone never takes a Master tax, and a caller that sends neither (walk-in, kiosk) never takes it. With a company that pays the collected taxes the row stays text ("Billed to …"). Check in all ticks it once for all the ticked rooms; each room records its own Advance on the Master. The row is a Master tick only when every paying room puts the tax on such a Master. When some rooms pay it on their own folio and others on the Master, the row shows and takes only the room-folio part.

- **Full bill summary (decided 2026-11-13).** `CheckInCollection` lists the unit's Scheduled charges as a short bill (`charges`): one **Room** entry (room nights or the day use block with their inclusions and taxes) and one entry per other transaction code (a speedboat fare with its landing fee), wherever they are charged. Each says where (`folio`: `unit`, `master` or `other`; `chargedTo`: "On the master folio" or "Billed to …") and whether the desk may take it (`payable`: the unit folio, or a Master no company pays). The collected taxes the guest pays on the unit folio stay tax rows (`holdsTaxes` is then false on Room). The parent tick ticks every payable charge and shows mixed when only some are. Its amount is what is still owed: the unit-folio charges less the Completed payments on the unit folio (`chargesPaid`). A payment covers the collected taxes the guest pays on the unit folio first, so a tax paid before check-in does not lower what the charges ask (decided 2026-11-13), plus the payable Master charges up to what the Master still owes (`masterOwed`: its posted lines plus every unit's Scheduled rows to it). The last room to pay also takes a [rounding](../13-folio/10-rounding.md#at-check-in) up on the Master. The paid note adds `masterPaid` when a Master charge is payable. A move to today hides the group. With **Room charges and tax** (`room_charges`) the full bill already holds every charge, so the server ignores the ticked charges and takes nothing twice.
- It starts unticked: a booked guest often paid before arrival or pays at check-out. The form sends the ticked charge codes (`collect_charge_ids`). `CheckInAndCollect` reads them before the check-in, as it does the bill, and records one Advance on the unit folio for the unit-folio charges (`{uuid}:charges`, `paysUnitFolioCharges`, so `advance_on_master` does not apply) and one on the Master for a ticked Room there (`{uuid}:master_charges`), each never more than its folio still owes. A ticked Room that holds the collected taxes skips the tax payments. The walk-in form keeps **Room charges and tax** (`roomCharges`), which takes the whole bill (see [Walk-in check-in](#walk-in-check-in)).
- **Which taxes show (decided 2026-11-13).** Two settings of each tax decide it. No tax is special, so any tax works the same way:

    | Collect at check-in | Can be paid elsewhere | In the check-in Dialog                                            |
    | ------------------- | --------------------- | ----------------------------------------------------------------- |
    | On                  | On                    | A row with a tick and **Paid elsewhere…**                         |
    | On                  | Off                   | A row with a tick                                                 |
    | Off                 | On                    | Not shown. Waive it from the unit menu, **Taxes paid elsewhere…** |
    | Off                 | Off                   | Not shown                                                         |

- **Each tax has its own tick**, ticked by default. An unticked tax is not collected now: it stays on the folio and is paid later. A waived, exempt or Master folio tax has no tick; its row is text. `CheckInCollectionData::taxesFor()` adds up only the ticked tax ids (`CollectNowData::taxIds`; null takes every tax, as the walk-in and the kiosk do), still as one Advance. Check in all ticks by tax for all the ticked rooms.
- The tax rows sum the Scheduled tax rows of every tax with **Collect at check-in** for the unit's nights, one row per tax. A foreign-only tax for a guest it does not apply to shows "Exempt" and adds 0. A [waived](../06-catalogues/03-taxes.md#tax-waivers) tax shows who paid it ("Paid by Trip.com", "Paid by guest") and adds 0. With no flagged tax, the tax rows are hidden.
- **Paid elsewhere…** shows under a tax row with an amount when the tax can be paid elsewhere and the unit menu offers Taxes paid elsewhere (`folio.waive-tax`). It swaps to that Dialog. Saving opens check-in again with the new total. From the dashboard or night audit sheet there is no link.
- The amount is read-only. A guest who pays only part unticks **Collect now** (the Method field hides) and uses Record payment on the folio.
- The deposit row is ticked by default. It shows only when `security_deposit_amount` is above 0.
- With Collect now ticked, the server runs `CheckInUnit`, then `RecordPayment` for the taxes (Advance), then `RecordPayment` for the deposit (SecurityDeposit), with the same method and reference. It is all or nothing: a payment refusal shows on the method or reference field and saves nothing, not the check-in, the nationality or a payment that already went through. Staff fix the field and press **Check in** again.
- When the room charges route to a Master folio, the taxes are not collected (`taxesHidden`; the rows stay as information with `chargedTo`), unless the guest pays them (a company that does not pay tourism tax, see [Collected taxes](../13-folio/03-routing.md#collected-taxes)): then they show and the Advance goes on the unit folio. The deposit still posts to the unit folio. Full bill, when ticked, records the Advance on the Master folio, not the unit folio. So Collect now never records an Advance on a unit whose rooms go to the Master, and never meets the `advance_on_master` refusal ([Payments](../14-payments/01-payments-and-refunds.md#rules)). `CheckInCollection` and `RecordPayment` share `FolioRouter::roomChargesGoToMaster`.
- The Dialog counts seven fields at most besides the tick rows: Without card, Nationality, the deposit, Collect now, Method and Reference.
- **Any tax can be collected at check-in**, not only Tourism tax. Each enabled tax with **Collect at check-in** gets its own row. `CheckInCollection` sums only the tax rows of the room nights (`night:{n}:tax:{id}`), so a flagged tax on an add-on or a rate plan inclusion is left out (see [Open](#open-walk-in)).

### Self check-in payment

`SelfCheckInPayment` (`app/Services/FrontDesk/`) answers one question for the kiosk: does the unit folio already hold what Collect now would take? It reads only and writes nothing. `isPaidEnough($unit)` is true when `shortfall($unit)` is `0.00`. See the kiosk decision D19.

- **Due** is the Collect at check-in taxes plus the security deposit, both from `CheckInCollection` (taxes hidden when the room charges go to a Master folio).
- **Held** is the Completed payments on the unit's own folios minus their refunds (a void is a refund). Counted by amount, not by purpose: a deposit before arrival is an Advance. Voided folios, Pending and Failed payments, and payments on a Master folio do not count.
- **Deposit not due** (already held, or the property sets none): SecurityDeposit payments are left out of Held, so a held deposit does not also pay the taxes.
- Nothing due is enough. An overpayment is enough.
- Still open: the exact deposit rule with the client, and a unit with a company that pays the bill.

### Walk-in check-in

The booking form in Walk-in mode books, checks in and collects in one save. The form, the Payment section and the toast are in [Booking form: Walk-in](../12-reservations/05-booking-form.md#walk-in).

`CheckInWalkIn` (`app/Actions/FrontDesk/`) runs other Actions only, in one transaction:

1. `CreateBooking`. A refusal rolls everything back and returns the booking errors.
2. When the form asks for a payment, `WalkInPayment` totals the saved reservation from `ScheduledFolioRows` and the deposit. A total that is not `expected_total` rolls everything back (`amount_changed`).
3. For each unit, in unit order: `CheckInAndCollect`, with the walk-in's method, reference and `without_card`. Each call runs in its own savepoint, so a refused unit rolls back alone and the others go on. A refused unit stays Confirmed.
4. `SyncReservationStatus` once at the end.

**Already checked out (day use only).** With `checkedOutAt` (the form's End), step 3 also runs `CheckOutUnit` with `asOf` at End for each unit. The guest has left, so a refusal at the check-in, the payment or the check-out (`card_missing`, `balance_not_settled`, a payment code) raises `WalkInUnitRefused` and rolls the whole walk-in back. The result is `WalkInResult::unitRefused()` with that unit, and the form shows the reason on Guest status. See [Walk-in, today](../12-reservations/10-day-use.md#walk-in-today).

It returns `WalkInResult`: the reservation (null when the booking was refused), the booking refusal, and one row per unit with its refusal code or null, and the amount collected.

**What each unit pays.** `CheckInCollection` gains the full bill of the unit, and `CollectNowData` gains `roomCharges`:

| `roomCharges` | `CheckInAndCollect` records                                                                                                      |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| true          | One Advance for the unit's full bill (every Scheduled row of the unit: nights, add-ons, taxes, less discounts), then the deposit |
| false         | The Collect at check-in taxes as one Advance, then the deposit, as the check-in Dialog does today                                |

- The full bill goes to the folio that gets the unit's room charges. A unit whose room charges go to the Master folio pays its share as an Advance on the Master folio. `RecordPayment` allows that; it refuses an Advance only on a Unit folio whose room charges go to the Master (`advance_on_master`).
- A reservation with a company and any billing mode but Each unit pays collects no room charges (the form hides the box). The deposit still goes to each unit folio.
- `RecordPayment` does not check the stay stage, so an Advance right after check-in is accepted (checked in the code). Only the payment form limits the purposes by stage (`PaymentPurpose::forStage`).
- The keys are `{uuid}:{unit}:bill`, `{uuid}:{unit}:taxes` and `{uuid}:{unit}:deposit`. On the check-in Dialog the uuid comes from the form, so a repeated submit returns the same payments. On a walk-in the server makes the uuid, so the keys only keep one save's units apart; the disabled button stops a second save.
- `CheckInAndCollect` reads the bill **before** `CheckInUnit`, because the check-in posts the undated add-ons and a Scheduled read afterwards would leave them out. The taxes are still read after the check-in.
- With a company and any billing mode but Each unit pays (`billHidden`), `roomCharges` is ignored: the Collect at check-in taxes are taken instead, as with the box unticked.
- The check-in Dialog sends the ticked charges (`collect_charge_ids`) from its **Full bill** group (unticked by default; see [Collect now](#collect-now)). A walk-in unit refused for `card_missing` is finished there after the guest signs, so the guest still pays the whole stay at the desk.

**The preview: a trial booking, rolled back.** `CheckInCollectionData` carries `billTotal`, the sum of every Scheduled row of the unit; the check-in Dialog preview gets it too. `WalkInPayment::preview()` (`app/Services/FrontDesk/`) answers `reservations.walk-in-payment` before anything is kept. It opens a transaction, runs `CreateBooking` with the form's data, reads the new reservation through `CheckInCollection` (the full bill, the Collect at check-in taxes and the deposit of each unit, from `ScheduledFolioRows`), then rolls back. The save runs the same code, so the preview and the save can only differ when a rate, tax or deposit changed in between (`amount_changed`).

- Why not price the lines without saving: the night prices are set inside `AddUnit` (rate quote, package spread, price override), and `NightChargeQuote` needs saved nights. A second copy of that pricing could drift from the folio by a cent. The trial booking cannot.
- What the trial costs: it locks the room type rows (`AssignRoom`) and the reservation `document_sequences` row for the length of the request, about 100 ms. Nothing is kept: the reference number, the activity log and the channel outbox lines roll back with it.
- **Channel sync waits for the commit.** `RecordChannelAriChange` dispatches `FlushChannelAriJob` with `->afterCommit()`, so a rolled-back trial never queues a flush. Real bookings are unchanged: they commit, then the flush is queued (see [ARI sync](../21-channels/04-ari-sync.md)).
- A refused trial answers with the booking errors (`ReservationRefusals`), the same as a save.
- **Nationality.** Foreign-only taxes follow the booker's nationality for every unit, as `ScheduledFolioRows` and `PostCharge` do, not each unit's guest. The trial books the guests as the form has them, so the preview follows the same rule.
- A test books the same input with `CreateBooking` and checks that the preview equals that reservation's Scheduled rows.

**Refusals.** The booking refusals, `amount_changed`, every `CheckInUnit` refusal per unit, and every `RecordPayment` refusal per unit. `ReservationRefusals` maps them as the booking form and the check-in Dialog do.

**Permissions.** `reservations.manage` and `front-desk.check-in` for the save. `payment.record` for the Payment section; without it the request drops the payment fields. `front-desk.check-in-without-card` shows **Check in without card** on the walk-in form, as on the check-in Dialog; it applies to every unit, and the request drops it for staff without the permission. Unticked, a unit without a signed card stays Confirmed and goes through the signing flow.

**Activity.** Each Action logs as it does alone (`reservation.created`, check-in, `payment.recorded`). `CheckInWalkIn` adds one `reservation.walk_in` entry with the counts and the total collected.

#### Open (walk-in)

- **Confirmed gap:** a tax with **Collect at check-in** on an add-on (`addon:{id}:tax:{tax}`) or a rate plan inclusion (`night:{id}:incl:{inclusion}:tax:{tax}`) is not counted by `CheckInCollection`, which matches `night:{n}:tax:{id}` only. The check-in Dialog has the same gap today. With Full bill ticked the full bill holds these taxes, so only the unticked case is short. It is fixed apart from the walk-in.

### Check out

The check-out Dialog is the one Dialog with the `lg` size ([Form containers](../design-system/05-form-containers.md#sizes)). Desktop (1024 px and wider):

```
┌─ Check out early · Unit 202 · Hanami Ume ──────────────────────────────────────┐
│ ⚠ Hotel day 21 Oct · Today 22 Oct. Night audit not run yet.                    │
│                                                                                │
│  ⓘ Last night (21 Oct) is added to the   │ ╭────────────────────────────────────╮ │
│    bill now. 22 and 23 Oct are removed.  │ │ Booked departure      24 Oct 2026  │ │
│  When did the guest leave?               │ │ Nights removed                  2  │ │
│  (•) Left yesterday   ( ) Stayed         │ │ Early departure fee    No charge   │ │
│  Reason [ e.g. Flight changed, ...    ]  │ │ ────────────────────────────────── │ │
│                                          │ │ Room · Dive Package (added now)    │ │
│  Security deposit                        │ │ Charges                   1,103.07 │ │
│  (•) Use toward the bill ( ) Refund it   │ │ Paid                       −30.00  │ │
│  ( ) Keep part for damages               │ │ Deposit                   −100.00  │ │
│  Method  [ Cash                     ▾ ]  │ │ To pay                 MYR 973.07  │ │
│  Collect by Cash           MYR 973.07    │ ╰────────────────────────────────────╯ │
│  Remaining after check-out   MYR 0.00    │                                        │
│                                                  [ Cancel ] [ Collect and check out ]│
└────────────────────────────────────────────────────────────────────────────────┘
```

- **Left column, decisions:** the pending-audit ⓘ line, the "When did the guest leave?" or overdue cards, **Do not charge** and the reason, **Security deposit**, the method and the collect or refund summary. The pending-audit strip spans both columns at the top.
- **Right column, the summary:** a muted panel with a rounded border (`rounded-lg border bg-muted p-4`). In early mode it starts with the facts (**Booked departure**, **Nights removed**, **Early departure fee**), then the "(added now)" lines and the folio block. Read only. Always open on desktop. The two columns have a minimum height (`lg:min-h-96`) so the Dialog does not jump between plain and early mode.
- **Phone and tablet (below 1024 px):** one column. The bill is a `Collapsible` at the top, closed by default. Closed it shows "Bill", the amount to pay (or to refund) and "Charges X · Paid Y"; open, every line and the folio block. The decisions follow.

**Security deposit.** A section with that title, shown only when a deposit is held and the user may refund. What it shows depends on whether there is a real choice (`checkOutFigures().choosesDeposit`: the guest owes money before any damage charge):

| Situation                                                | Control                                                                                                                                                          |
| -------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| The guest owes money                                     | Cards: **Use toward the bill** (the default), **Refund it** and, with the damage item, **Keep part for damages** (the deposit offsets the damage, then the bill) |
| The deposit already settles the bill (the folio is at 0) | Text "MYR 100.00 used toward the bill. Nothing to refund." and, with the damage item, the checkbox **Keep part of it for damages**                               |
| The folio holds a credit                                 | The deposit can only be refunded, so there is no choice and the refund shows directly                                                                            |

The refund by the method shown is **Refund it**. A damage charge shows its Damage and Note fields under the cards. The amounts and the server are unchanged; only the controls changed (they were a checkbox and a second checkbox). See [Keep the deposit for damages](#keep-the-deposit-for-damages).

**The folio block.** The Dialog breaks the balance down: **Charges** (every line that is not a payment, so taxes, discounts and reversals count; in early mode it includes the fee shown above), **Paid** (every payment and refund but the deposit held, hidden at 0), **Deposit held**, then **To pay**, **Credit** or **Settled**. Charges + Paid − Deposit held is the balance, so the rows never disagree. The preview sends `charges` and `paid` (`CheckOutSettlement`). The summary under the method no longer repeats "Deposit used toward the bill": the deposit is already in the block.

### Collect balance

A section of the check-out Dialog, shown only with `payment.record` and when the guest still owes money. It replaces the "Collect the balance with Record payment on the folio" line, which stays for a user without `payment.record`.

```
┌ Check out · Standard Double ─────────────── ✕ ┐
│ Ong Kok Leong · 104 · departs 09 Oct 2026     │
│                                               │
│ Unit folio                                    │
│   Charges             MYR 596.00              │
│   Deposit held       −MYR 200.00              │
│   To pay              MYR 396.00              │
│                                               │
│ ( ) Use toward the bill                       │
│ (•) Refund deposit · Cash   [ 200.00 ]        │
│ ( ) Keep for damages                          │
│                                               │
│ Collect balance               MYR 596.00      │
│ Method [ Card ⌄ ]   Reference [ ____ ]        │
│ ───────────────────────────────────────────── │
│ Collect by Card               MYR 596.00      │
│ Refund by Cash               −MYR 200.00      │
│ Remaining after check-out     MYR 0.00        │
│        [Cancel] [Collect, refund and check out]│
└───────────────────────────────────────────────┘
```

| Deposit choice                | Collect                        | Server steps                    |
| ----------------------------- | ------------------------------ | ------------------------------- |
| Use toward the bill (default) | The balance                    | Payment, check-out              |
| Refund deposit                | The balance + the refund       | Payment, refund, check-out      |
| Keep for damages              | Nothing; post the charge first | Same as before: folio tab first |

Since then, **Keep for damages** posts the charge in the Dialog ([Keep the deposit for damages](#keep-the-deposit-for-damages)).

- **Use toward the bill** shows only when the guest owes money, and is then the default. With only the deposit left, **Refund deposit** stays the default.
- The collect amount is read-only: the balance plus the refund. The form sends it with the method and reference. The server records it as it is, and `CheckOutUnit` then needs the folio at 0, so an amount that no longer settles it (a charge posted while the form was open) is refused as `balance_not_settled` and nothing is written.
- The payment, the refund and the check-out are one transaction. A payment refusal shows on the method or reference field.
- The button names the steps: **Check out**, **Collect and check out**, **Refund and check out** or **Collect, refund and check out**.
- A method with a surcharge adds the fee as a charge, and the payment covers it, so the folio still reaches 0. The Dialog does not show the fee yet.
- Transfer to the Master folio is not in the Dialog. Staff use the folio tab.

### Refund the credit

An Online part is asked of Curlec, so the unit checks out and its folio closes when Curlec confirms. See [Check-out](../29-booking-engine/05-cancel-and-refund.md#check-out).

Built. Before this change `CheckOutAndRefund` refunded only security deposits (`heldDeposits()`), so a credit from an Advance or a Settlement payment, for example a prepaid stay cut short by [early check-out](#early-check-out), stayed on the folio, and check-out was refused as `balance_not_settled`. Staff had to refund on the folio tab first.

Built: `CheckOutSettlement::refundPool()` lists the refund pool: the security deposits held (oldest first), then the other completed payments that still hold money (oldest first). Each part goes through `RefundPayment`.

Built, decisions the doc did not cover:

- A credit above the deposit is refunded as a whole, so its amount is read only and the Dialog lists each part (purpose, method and the reference after "ref"). Below the deposit the amount stays editable, as before.
- The early check-out preview recomputes the default with the fee the form will post, so the refund matches the folio after the fee. **Do not charge** changes the amount in the Dialog. Its parts are listed only while the amount is the server's default.
- The preview carries `refundable`, what the payments can give back in all. The Dialog caps the refund at it.
- A refusal for a limit (above the larger of the deposit held and the credit, or above `refundable`) is `refund_exceeds_payment`, and nothing is written.

The check-out Dialog, single and early, refunds the whole credit from every payment that still holds money.

```
┌ Check out early · Deluxe King ────────────── ✕ ┐
│ Tan Wei Ming · 101 · booked to 22 Oct          │
│ Leaves today, 20 Oct · 2 nights removed        │
│                                                │
│ Early departure fee        Free                │
│ Unit folio                                     │
│   Charges                  MYR 100.00          │
│   Paid                    −MYR 300.00          │
│   Deposit held            −MYR 100.00          │
│   Credit                   MYR 300.00          │
│                                                │
│ Refund                                         │
│   Security deposit · Cash      MYR 100.00      │
│   Advance · Card ref 4411      MYR 200.00      │
│ ────────────────────────────────────────────── │
│ Remaining after check-out      MYR 0.00        │
│               [Cancel] [Refund and check out]  │
└────────────────────────────────────────────────┘
```

- **The pool.** `CheckOutAndRefund` refunds from `heldPayments()`: every Completed payment of the unit's Open folios with money left, whatever its purpose. Security deposits go first, then the other payments oldest first, as Move charges does. Each part runs through `RefundPayment`, with the key `{uuid}:{payment id}` as today.
- **The amount.** At most the larger of the deposit held and the credit. With a credit above the deposit, the refund is the credit and is read only: any other amount cannot settle the folio. With the guest owing money, only the deposit is offered, as today ([Collect balance](#collect-balance)). A higher amount is refused as `refund_exceeds_payment` before anything is written.
- **The method.** Each part goes back by the method of its own payment (`RefundPayment` copies it). The Dialog lists each part with its purpose, method and reference, so staff know where the money goes. Decided: the Dialog does not refund by another method. Staff use **Refund credit** on the folio tab first ([Refund folio credit](../14-payments/01-payments-and-refunds.md#refundfoliocredit), `payment.refund-other-method` with a reason), then check out with the folio at 0.
- **Rows.** The last row of the [folio block](#check-out) reads **Credit** with the amount to give back. **Keep for damages** stays: post the charge first, and the credit falls. Since then, the Dialog posts it ([Keep the deposit for damages](#keep-the-deposit-for-damages)).
- **Money that cannot be refunded.** A credit from a line with no payment row (a City ledger line) cannot go through `RefundPayment` (`holdsUnrefundable()`). The Dialog shows "Part of this credit cannot be refunded here. Open the folio." and offers no refund.
- **Preview.** `UnitCheckOutPreviewData` gains `refundParts` (purpose, method, reference and amount of each part, in refund order) from `CheckOutSettlement`. `refundDefault` becomes the credit when it is above the deposit.
- **Group check-out** uses the same pool for a CheckedIn row: `GroupCheckOutPreview` stops limiting its refund to deposits ([Group check-out](05-group-check-out.md#rows)). A room checked out early from the page uses the single Dialog, so it gets the fix with it.
- Permissions do not change: a refund needs `payment.refund` and support access needs money corrections allowed. Front desk holds `payment.refund` by default, so it refunds a deposit at check-out. The check-out Dialogs refund to the payment's own method only.

### Keep the deposit for damages

Built. Before, **Keep it for damages? ›** only linked to the folio tab: staff posted the charge there, came back and refunded the rest. The Dialog now posts the damage charge itself, in the same transaction as the payment, the refund and the check-out.

The deposit payment line stays as it is, because the ledger is immutable. The damage charge is a new line, and the deposit credit offsets it.

```
│  Security deposit                        │  Charges                       1,103.07│
│  [✓] Keep part of it for damages         │  Paid                          −30.00  │
│      Damage [ e.g. 50.00 ] Note [ ... ]  │  Damage                         33.00  │
│      Posts to Damage, plus its tax.      │  Deposit held                 −100.00  │
│  Collect balance          MYR 1,006.07   │  To pay                    MYR 1,006.07│
│  Method  [ Cash                     ▾ ]  │                                        │
│  Damage 33.00 · Collect 1,006.07 by Cash │                                        │
```

- **The control.** **Keep part for damages** is the third card of the Security deposit section when the guest owes money, or a checkbox when the deposit already settles the bill. It shows when a deposit is held and the user holds `folio.post-charge` (the preview's `damageItem`). No setup is needed: it posts to the built-in **Damage** item. The old **Keep it for damages? ›** link is gone.
- **The deposit goes to the damage first.** While the damage is chosen, **Use toward the bill** and **Refund it** are not offered: the deposit always offsets the damage and the bill, and only what is left is refunded.
- **Damage amount.** Staff type it, before tax. It starts empty, or at the charge item's default price when the item has one. It must be above 0. Check-out stays closed until the server has priced it.
- **Tax.** The damage posts with its item's taxes, like any charge. The preview takes `damage_amount` (asked 300 ms after typing stops) and sends `damageTotal`, the amount with tax, and a `refundDefault` and `refundParts` that already count it. The browser adds `damageTotal` to the balance for display only.
- **Note.** Optional, up to 100 characters. It goes after the item name in the line description, for example "Damage · Broken lamp".
- **Above the deposit.** Allowed. With a deposit of 100.00 and damage of 250.00 (no tax), nothing is refunded and 150.00 is collected.
- **The bill column.** A **Damage** row (with tax) shows while the box is ticked and an amount is priced, so Charges + Paid + Damage − Deposit held is the balance.
- **The summary** under the method lists the damage first, then Collect or Refund, then Remaining after check-out.
- **Early and overdue check-out** take it too: `EarlyCheckOut` and `CheckOutOverdueStay` pass it to `CheckOutAndRefund`.
- **Group check-out** does not offer it. A room with damage is checked out through the single Dialog.
- **Fixing it later.** The charge is a normal folio line. Reopen the folio, reverse the line, and post the right amount or refund the difference.

| Example (deposit 100.00, folio otherwise at 0, no tax) | Damage | Refund | Collect |
| ------------------------------------------------------ | ------ | ------ | ------- |
| Small damage                                           | 30.00  | 70.00  | 0.00    |
| Damage equal to the deposit                            | 100.00 | 0.00   | 0.00    |
| Damage above the deposit                               | 250.00 | 0.00   | 150.00  |

**Server.** `CheckOutUnitRequest` takes `damage_amount` and `damage_note` (`damage()`), and `CheckOutAndRefund` runs, in one transaction:

| Step | Action                                                                                | Key                   |
| ---- | ------------------------------------------------------------------------------------- | --------------------- |
| 0    | Post the pending night while the audit is pending (`PostPendingNight`), as before     | the audit's keys      |
| 1    | Post the damage charge (`PostCharge`, the built-in Damage item, the unit's own folio) | `{uuid}:damage`       |
| 2    | Collect what the form showed (`RecordPayment`, Settlement)                            | `{uuid}:collect`      |
| 3    | Refund what is left of the deposit (`RefundPayment`, deposits first)                  | `{uuid}:{payment id}` |
| 4    | Check out (`CheckOutUnit`)                                                            | —                     |

- The damage lands on the unit's own folio (`ownFolio`), not through routing, because the deposit it offsets is there. It posts on the business date.
- `DamageChargeItem` (`app/Services/FrontDesk/`) finds the item by its DAMAGE system code (active) and prices it with `TaxCalculator`, as `PostCharge` does.
- A refusal at any step rolls back every step. A user without `folio.post-charge` gets an error on `damage_amount` from the request. A Damage item that was turned off is refused as `damage_not_allowed`, and an amount an item with a fixed price does not allow as `damage_price_fixed`, both on `damage_amount`.

**The Damage item.** Every property has a built-in **Damage** charge item, so nothing has to be set up. It is a [starter item](../06-catalogues/02-charge-items.md#starter-items) on the DAMAGE system code (category Other): no default price (staff type the amount), no tax until the property adds one. Staff can rename it, price it or add a tax; the Dialog still finds it by its code. An owner who turns it off hides the damage choice. A migration added the code and the item to every property that had finished Basics.

An earlier version asked the owner to pick the item in Registration card settings (`property_settings.damage_charge_item_id`). Staff missed the setting, so the column and the select were removed before release.
