# Facility bookings

> **Built for events and reservations** (checklist items 4 and 5). Posting is planned (item 6). See [Facilities and events](01-overview.md).

## Purpose

Book a facility for a time and a quantity, on an event or a reservation, with no clash, and charge it to a chosen folio.

## Data model

```
facility_bookings  id, property_id, facility_id → facilities (restrict),
                   event_id null → events (cascade),
                   reservation_id null → reservations (cascade),
                   folio_id → folios (restrict),
                   booking_date date, starts_at time, ends_at time,
                   quantity int, children int default 0,
                   unit_amount decimal(12,2) null,
                   status (FacilityBookingStatus),
                   notes text null, created_by, cancelled_at null, cancelled_by null,
                   timestamps
                   CHECK exactly one of event_id, reservation_id
                   CHECK ends_at > starts_at
                   CHECK quantity > 0
                   CHECK 0 <= children <= quantity
                   CHECK unit_amount >= 0
                   INDEX (facility_id, booking_date)
```

- `booking_date` is the day it happens, in the property time zone. A booking cannot cross midnight.
- `folio_id` is **Charge to**. It is saved on the booking, so a later routing rule change does not move it.
- `unit_amount` is the price of one unit of the rate basis (one day, one session, one hour, one item or person). See [Price](#price).
- An event's booking has a date inside the event's dates (`booking_outside_event`).
- A booking of a facility with sessions uses one session's times (`facility_session_not_found`). It copies the times and keeps no link to the session.

### Adults and children

> **Built** 2026-12-01. Decided by the owner on 2026-12-01, for the [Session Sheet](07-activities.md#session-sheet).

- `children` is how many of a Person booking's `quantity` are children. Adults are `quantity - children`, so the head count stays one fact.
- An Item booking always saves 0. Bookings made before this have 0, so they count as all adults.
- The clash check and the price still use `quantity` only. One Per person price covers adults and children.
- A posted booking can still change `children` (and notes), since it does not change the charge.

## Enums

| Enum                    | Cases                           | Notes                                                                                       |
| ----------------------- | ------------------------------- | ------------------------------------------------------------------------------------------- |
| `FacilityBookingStatus` | Tentative, Confirmed, Cancelled | An event's bookings follow the event: Tentative or Confirmed. A reservation's are Confirmed |

## Clash check

`FacilityAvailability` (Service) answers for one facility, one date and one time range.

One rule for Item and Person: at every moment of the range, the quantity of Confirmed bookings plus this one is at most `capacity` (How many). Otherwise it refuses with `facility_full`: "Meeting room is fully booked at that time."

| Booked by | Quantity is      | Default |
| --------- | ---------------- | ------- |
| Item      | Items it takes   | 1       |
| Person    | People it brings | –       |

- Times overlap when one starts before the other ends. 18:00–23:00 and 09:00–18:00 do not overlap.
- A **private** booking (`facility_bookings.private`) takes the whole capacity, however many people it brings. It fits only when nothing else is Confirmed at that time, and nothing else fits next to it. A facility with no private price refuses it (`facility_private_not_offered`).
- **Confirm event** runs the check for each of its Tentative bookings in turn, so two bookings of the same event that clash are caught too. It refuses with `facility_full`. A refusal confirms nothing and names the facility.
- Tentative bookings never block. They show as a **warning** in the Sheet: "Riverside Hall is held 09:00–17:00 (Sabah Tourism meeting, Tentative)."
- `BookFacility` locks the facility row while it checks and writes, so two staff cannot take the last slot together.
- An inactive facility takes no new bookings (`facility_inactive`).
- For a facility with [sessions](02-facility-settings.md#sessions), the Session select shows what is left of each session ("8 of 20 left", "0 of 1 left") from the same Service.

## Price

- A booking copies the charge item's amount into `unit_amount` when it is made. Staff can change it until the booking posts, for example a negotiated hall price.
- The charge is `unit_amount` × `FacilityRateBasis::quantity()`, plus the charge item's taxes. The server calculates it when shown and when posted.
- **Items count (decided 2026-11-23):** an Item facility charges every item it takes, for every rate basis. 3 kayaks for 2 hours at 25.00 per hour is 6 × 25.00 = 150.00; 2 BBQ pits per session is 2 sessions. A Person facility charges Per day, Per session and Per hour once for the group, and Per person for each person.
- **Private:** the booking copies the facility's private price and is charged once (`FacilityRateBasis::quantity()` returns 1 for a private booking). The breakdown reads "Private · 6 people". Switching a booking to or from private takes the list price of the new kind.
- A later price change in Settings does not change saved bookings.
- A price that differs from the list price is logged on the booking's event or reservation (`facility_bookings.price_changed`, with both prices).
- "Charge by hand" (the charge item has no amount): `unit_amount` is null and the price field is hidden.

## Charge to

The **Charge to** select lists the Open folios of the owner.

| Owner       | Choices                                                                           | Default                                                                                |
| ----------- | --------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Event       | The event folio only (the select is read only)                                    | The event folio                                                                        |
| Reservation | Master, each unit folio, each third-party folio, and **+ New third-party folio…** | `FolioRouter::targetFor()` for the first live unit and the facility's transaction code |

- `ReservationChargeTo` (Service) builds the choices. Only Open folios are listed. A choice is `f{folio id}`, or `u{unit id}` for a unit with no folio yet.
- **+ New third-party folio…** swaps the Sheet body to a payer step (Guest or Company), and comes back with the new folio picked. One overlay only. The step posts to `facility-bookings.folios.store`, which calls `CreateFolio::thirdParty` and flashes the new folio (`chargeToFolioCreated`). It needs `folio.transfer`, as on the folio tab, so the choice shows only with that permission.
- A unit folio that does not exist yet is shown as "Unit 101 (new folio)" and created on save, as `PostCharge` does.
- A choice that is not a folio of the reservation (a voided or event folio, another reservation's folio, a cancelled unit) is refused with `folio_not_of_owner`.
- Taxes in the quote use the nationality of the Charge to folio's payer, else of the booker.

## Posting

- Each booking posts **one charge line** (and its tax children) for the [price](#price), with the key `facility:{facility_booking_id}`, the facility's transaction code, the description "{facility} · {from}–{to}", and `service_date` = `booking_date`. Its source is the facility booking (`source_type` = the `FacilityBooking` class). The description and amounts come from `FacilityBookingCharge`, which the Scheduled rows use too.
- **Night audit:** a new step `PostFacilityChargesStep`, after `PostScheduledAddOnsStep`, calls `PostFacilityCharges` for the business date. It posts every Confirmed booking dated on or before that date that has a price and no line. An earlier date catches up a booking that a skipped audit missed or that staff entered after its date: the line posts on the business date with `service_date` = the booking date. Each booking is its own transaction, so one refusal never stops the others. With the `Facilities` feature off, the step does nothing. A Tentative booking on or before that date becomes an exception (`facility_booking_tentative`) and is not posted. A Closed target folio becomes an exception (`folio_not_open`). Both are `Facility` exceptions linked to the booking ([Audit run](../20-night-audit/03-audit-run.md#steps)). **Post now** on the booking, or Dismiss, resolves them.
- **Post now:** staff with `facilities.book` and `folio.post-charge` can post a Confirmed booking with a price from the row menu, before its date. Same Action, same key, so it never posts twice; a second click says it is already on the folio. A line never serves after it posts (`service_date <= posting_date`), so an early line has `service_date` = the business date and its description adds the booking date ("Riverside Hall · 19:00–22:00 · 12 Dec").
- A posted booking shows **Posted** under its amount.
- Until it posts, the folio shows the booking as a **Scheduled** row (`ScheduledFolioRows` adds `facility:{id}` rows), like nights and add-ons. The row moves to Posted when the line exists.
- No amount on the charge item ("Charge by hand"): nothing posts and no Scheduled row shows. Staff post the charge themselves.
- **Change after posting:** "posted" means a line with the key `facility:{id}` exists (no column on the booking). Date, time, quantity, price and Charge to are locked: `UpdateFacilityBooking` refuses `facility_booking_posted`, and Edit leaves the row menu. Notes and the children count can still change. Cancel reverses the line and its tax children through `ReverseLine` (key `reverse:{line_id}`, as every reversal), then staff book again. A cancel with no actor (a guest cancelling online, the audit's no-show) writes the reversal as the system.
- **Cancel on a closed folio:** cancelling one booking is refused (`folio_not_open`); reopen the folio first. Cancelling an event or a reservation's last unit still cancels its bookings, and a charge on a closed folio stays for staff to correct, so those changes are never blocked.

A tour with [price parts](../09-packages/06-price-parts.md#posting) posts one more charge for each part, and **Update price parts** posts it again under `facility:{id}:fix:{n}`.

## In package

A booking with `tour_rate_plan_id` is a [tour](../09-packages/05-day-packages.md): a day package booked with **Book tour**, its places for every guest, `unit_amount` its price for the party, charged once (`FacilityBookingCharge` quantity 1), never edited (cancel and book again).

A booking with `included_in_package` is a [package activity](../09-packages/03-package-activities.md): it holds its places and shows on the manifest, but has no price and never posts, because the plan's inclusion carries the revenue. A CHECK keeps its `unit_amount` null. The tables show an **In package** badge, Post now is not offered, and `UpdateFacilityBooking` never gives it a price. Only the booking form creates one (`BookPackageActivities`); the Book facility Sheet never does.

## No-shows

A reservation's facility bookings are cancelled when the reservation has no live unit left (every unit Cancelled or NoShow).

- `CancelUnit` and `MarkNoShow` call `CancelFacilityBookings::forEndedReservation` after they change a unit. It cancels the bookings only when no live unit is left. There is no separate cancel-reservation Action: Cancel reservation, the company portal, the booking engine and channel cancellations all go through `CancelUnits`, which calls `CancelUnit` for each unit. The night audit marks no-shows through `MarkNoShow`, so its no-shows are covered too.
- The Cancel unit, Mark no-show and Cancel reservation forms warn first: "2 facility bookings will also be cancelled." The unit forms show it when the unit is the last live one (`UnitFeePreviewData::facilityBookingsToCancel`). Cancel reservation shows it when every live unit is ticked (`CancelAllPreviewData::facilityBookings` and `liveUnitIds`).
- Posted bookings are reversed, as on any cancel.
- `ReinstateUnit` does not bring them back. Staff book again.
- The reservations and front desk modules call the Action only. They never touch `facility_bookings`.

## Stay date changes

Built 2026-12-16. Before, a booking kept its date whatever happened to the stay: a tour booked for day 2 stayed on the old day when the stay moved, and a tour after an early check-out stayed booked, held its places and was charged by the night audit.

`FacilityBookingStayPlan` (Service) works out what new stay dates do to a reservation's live bookings. `MoveFacilityBookingsWithStay` applies it inside the date change, after the new dates are saved. `ChangeUnitDates` calls it, so every date change runs it: Change dates, the group Change dates, a move on Stay View (`MoveUnitStay`), Extend stay, a shorter stay, Early check-out and a channel modification. `CheckOutAsDayUse` calls it too.

| Booking charged to                                              | Follows                                                                        |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| This unit's Unit folio                                          | The unit's stay                                                                |
| A folio of the whole reservation (Master, company, third party) | The reservation's stay: earliest arrival to latest departure of its live units |
| Another unit's Unit folio                                       | That unit's stay, so this change does not touch it                             |

For each live booking dated on or after the business date:

| Case                                                                                         | What happens                                                         |
| -------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| The arrival moved                                                                            | The booking moves by the same number of days                         |
| It was inside the old stay (arrival to departure day) and would land after the new departure | Cancelled (`facility_bookings.cancelled`): the guest is gone by then |
| Already on the folio (a `facility:{id}` line exists)                                         | Stays on its date. Staff [cancel or reverse](#posting) it            |
| The facility is full at the new date (the [clash check](#clash-check))                       | Stays on its date                                                    |
| The new date is before the business date                                                     | Stays on its date                                                    |

- The plan checks room as if the moves ran one by one, so two bookings of the stay can swap into each other's slot.
- A booking made outside the stay on purpose (a dinner the night before arrival) moves with the arrival, but is never cancelled.
- A [guest who came before the booked arrival](../18-front-desk/01-check-in-and-check-out.md#guest-came-before-the-booked-arrival) keeps their bookings on their dates: they came early for what they booked.
- In a group change each unit runs in turn, so a whole-reservation booking moves or is cancelled once, when the reservation's stay changes.
- The time, price and folio never change. A cancelled booking does not come back when the stay is made longer again; staff book again.
- **Before saving:** the Change dates dialog (reservation page and Stay View) lists each booking that moves, is cancelled or stays (`stayEffects`, from `StayChangePreview`).
- **After saving:** the toast counts what moved and names what was cancelled or stayed. With anything cancelled or kept, it is a warning. The Early check-out and Check out as day use toasts say the same.
- **Log:** `facility_bookings.moved` on the reservation (moved bookings from and to, and the kept ones) and `facility_bookings.cancelled` (`reason` `after_departure`), so a change from a channel, which shows no toast, still leaves a trace.

### Staff choices

Built 2026-12-16. The plan is a suggestion. In the Change dates dialog each listed booking is a row staff can change, for a guest with their own arrangement: **Move to** a date they pick, **Keep on** its date, or **Cancel**. A row left alone follows the suggestion. The rows go to the server as `stay_choices` (`StayChoices`), and only the rows staff changed are sent.

| Rule                                     | What happens                                                                                                                                |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Who can change a row                     | A user with `facilities.book`. For others the rows are text only, and activity choices sent anyway are ignored                              |
| Booking already on the folio             | Text only, stays on its date                                                                                                                |
| Moved to a full date                     | Refused by name ("Night walk · 16 Oct is full on 20 Oct"), nothing saved. The row then shows **Overbook**: ticked, the booking moves anyway |
| Moved before the business date           | Refused. The date picker does not offer those dates                                                                                         |
| The list changed since the dialog opened | Refused: close the dialog and try again                                                                                                     |

- `StayChoiceCheck` checks the choices with the reservation's bookings and facilities locked, before anything is saved. A group change checks them once for all its units.
- Chosen moves get their room first, so the suggested moves fit around them.
- New dates in the dialog start the rows again from the suggestions.
- The toast counts the rows set as chosen, apart from what moved with the stay. Chosen rows never make it a warning.
- **Log:** each moved booking in `facility_bookings.moved` has `chosen`, kept ones chosen by staff are in `kept_chosen`, and a booking cancelled by choice is logged with `reason` `staff_choice`.

[Dated add-ons](../12-reservations/04-add-ons.md) follow the same rules.

## Book activity or facility (Sheet)

The same Sheet on the event page, the reservation page and the Timeline View peek. Six fields, so a Sheet (DESIGN.md §5). The **Activity or facility** select lists Activities first, then Facilities, under a heading each. A group with no options is left out. See [Book Sheet](07-activities.md#book-sheet).

```
┌──────────────────────────────────────────┐
│ Book activity or facility              ✕ │
│ Activity or facility                     │
│ [ Search activities and facilities     ] │
│ Date          From         To            │
│ [12/12/2026]  [ 18:00 ]    [ 23:00 ]     │
│ Quantity    item   Price       Per day   │
│ [ 1            ]   [ MYR 1,200.00     ]  │
│                    List price 1,500.00   │
│ Charge to                                │
│ [ Master folio · Borneo Trails       ▾ ] │
│ ⚠ Riverside Hall is held 09:00–17:00     │
│   (Sabah Tourism meeting, Tentative).    │
│ 1,200.00 + SST 96.00                     │
│                        [Cancel] [Book]   │
└──────────────────────────────────────────┘
```

A facility with sessions shows **Session** in place of From and To:

```
│ Date          Session                    │
│ [12/12/2026]  [ 20:00–22:00 · 8 of 20 ▾] │
│ Adults     Children 3 people  Price      │
│ [ 2 ]      [ 1 ]              [ 80.00 ]  │
│ 240.00 + SST 19.20                       │
```

- Fields share rows to keep the Sheet short. On a phone, Date takes its own row above From and To, and a Person facility's Price takes its own row under Adults and Children.
- **Notes** (optional) starts at one line, grows as staff type, and sits under Charge to, e.g. Round tables, stage on the left.
- **Private booking** (a switch, under the price row) shows only for a facility with a private price: "Takes the whole River Safari at this time, at one price for the group. Nobody else can join." Turning it on puts the private price in Price, which then reads "Per booking". The rows and the Facility bookings report mark the booking **Private**.
- A Person facility asks **Adults** and **Children** in place of Quantity, and sends their sum as `quantity` with `children`. "Children cannot be more than the people booked." Book is disabled until the sum is at least 1.
- Edit booking is the same Sheet with the facility locked.
- Facility, date and time (or session) prefill from the Timeline cell that opened it.
- **Price** prefills with the list price. "List price …" shows beside it only when staff change it. Hidden for "Charge by hand".
- The price line, the refusal and the Tentative warning come from the server (`POST facility-bookings/quote`, 300 ms after a change, like the payment quote). The browser does not calculate them. Book is disabled while the quote has a refusal.
- A reservation booking defaults the date to the business date when it is inside the stay, else the arrival date. Dates outside the stay are allowed (a dinner the night before arrival).
- A reservation takes bookings while it has a Confirmed or In-house unit (`reservation_not_live`).

## Reservation Activities & facilities tab

A tab on the [reservation page](../12-reservations/06-reservation-page.md), after Add-ons, two panels like Add-ons. Shown when the feature is on. Labelled **Activities** (icon `Compass`) since 2026-11-30, like the Front desk run sheet; the URL stays `/reservations/{id}/facilities`.

```
Activities & facilities                                   [+ Book]
Activity / facility  Date    Time         Qty     Charge to     Amount (MYR)
Riverside Hall       12 Dec  19:00–22:00  1 item  Lee Chong Wei    1,500.00  ⋯
Kayak                11 Dec  09:00–11:00  2       Room 101 folio      80.00  ⋯
                                                          Total    1,580.00
```

- Row menu: Edit (not once posted), Post now and Cancel. See [Posting](#posting).
- Cancelled bookings stay in the list, last and muted. The total counts live bookings only.
- **Book** needs `facilities.book` and a Confirmed or In-house unit.
- With no bookings the table reads "No bookings yet. Book an activity, the hall or a BBQ pit for this reservation."
- Cancelling the reservation cancels its facility bookings. See [No-shows](#no-shows).

## Event Bookings tab

Bookings can also be made with the event, as lines on the [New event page](03-events-and-event-folios.md#facility-lines).

The same table on the event page, without the Charge to column (always the event folio). New bookings default to the event's first date and take its status. The date must be inside the event's dates. Cancelled bookings stay in the list, last and muted. **Book** and the row menu need `facilities.book` and a Tentative or Confirmed event. In the Sheet, Charge to is read only ("Activity & event folio · {payer}").

## Walk-in

> **Built** 2026-12-17. Decided by the owner the same day: a walk-in is booked in one save, and its charge goes to a non-room reservation's one folio, as any event booking does.

A guest who is not staying books an activity (or a hall) at the desk. Before this, staff made a non-room reservation on the New event page first, then booked on it. Now the Book flow (the [Timeline's For step](05-timeline-and-report.md#book-from-the-timeline) and the Activity Calendar's **+ Book**) has a third choice, **Walk-in**:

```
For   [○ Reservation] [○ Event] [● Walk-in]
Guest name  [ Tan Mei Ling                    ]
            Saving the booking makes a non-room reservation in this name,
            with its own folio for the charge.
Phone       [ 🇲🇾 +60 12-345 6789               ]
                                   [Cancel] [Next]
```

- **Next** opens the Book activity or facility Sheet with "For Tan Mei Ling · Walk-in" and Charge to "New activity & event folio · Tan Mei Ling" (read only). The facilities come from `GET facility-bookings/owners/walk-in`.
- The quote sends `walk_in=1`: `FacilityBookingQuote::forEvent()` with an unsaved Confirmed event on the booking's date (`QuoteFacilityBookingRequest::walkInEvent()`), so the price, taxes, places left and refusals are those of an event booking.
- **Book** posts `facility-bookings.walk-in` (`WalkInBookingRequest`: the Sheet's fields without an owner or Charge to, and `guest.full_name`, `guest.phone`). `BookWalkIn` calls `CreateEvent::withBookings()`: a new guest from the name and phone, a **Confirmed** non-room reservation named after the guest on the booking's date only, its folio, and the booking. A refused booking (full session, facility off) rolls everything back, the guest and the event number included, and shows on its field.
- The new non-room reservation shows under the **Activities** tab of the [non-room list](03-events-and-event-folios.md#events-list-index) when the booking is an activity.
- Staff stay on the page they booked from. The toast names the reservation: "Booked for Tan Mei Ling. Non-room reservation BSAA-26900013." The charge posts to its folio like any event booking ([Posting](#posting)); payments are taken on its Folio tab.
- The choice needs `events.manage` and `guests.manage` (it makes an event and a guest) on top of `facilities.book`. Without them it does not show, and the routes refuse.
- It always makes a new guest. Picking an existing guest is not offered: staff use **Event** with a non-room reservation made on the New event page for that.

## Actions

| Action                         | Does                                                                                                                                                                                                                                                                                                                                                  |
| ------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `BookFacility`                 | Locks the event or reservation and the facility, runs the clash check, creates the booking with its price. Refuses `event_not_open` (a Completed or Cancelled event), `facility_inactive`, `booking_outside_event`, `facility_session_not_found`, `folio_not_open`, `facility_full`. Reservations add `reservation_not_live` and `folio_not_of_owner` |
| `UpdateFacilityBooking`        | Date, time, quantity, children, price, Charge to, notes. The facility stays. Runs the same checks, leaving this booking out. Refuses `facility_booking_cancelled`, and `facility_booking_posted` for any change but notes and children once posted                                                                                                    |
| `CancelFacilityBooking`        | → Cancelled. Reverses a posted line first; refuses `folio_not_open` when that folio is closed                                                                                                                                                                                                                                                         |
| `CancelFacilityBookings`       | Cancels all bookings of an event (`CancelEvent`) or of a reservation with no live unit left (`CancelUnit` and `MarkNoShow`)                                                                                                                                                                                                                           |
| `PostFacilityBooking`          | Posts one booking (Post now and the night audit). Idempotent by key. Refuses `facility_booking_cancelled`, `facility_booking_tentative`, `facility_charged_by_hand`, a folio that takes no charges and a tax it cannot work out. Resolves the booking's open `Facility` audit exceptions once it is posted                                            |
| `MoveFacilityBookingsWithStay` | Moves a reservation's live bookings with a unit whose arrival moved ([Stay date changes](#stay-date-changes)). Returns `FacilityBookingsMoved` (how many moved, which stayed)                                                                                                                                                                         |
| `PostFacilityCharges`          | The night audit step body for one business date                                                                                                                                                                                                                                                                                                       |
| `BookWalkIn`                   | A new guest, a Confirmed non-room reservation on the booking's date with its folio, and the booking, in one transaction through `CreateEvent::withBookings()` ([Walk-in](#walk-in))                                                                                                                                                                   |

## Routes

Need `facilities.book` and the `Facilities` feature. The Activities & facilities tab needs `reservations.view` instead. `ReservationFacilityBookings::sheetProps` builds the Sheet's facilities, Charge to options and default date for both the tab and the Timeline. The folio route also needs `folio.transfer`, and Post now (`facility-bookings.post`) needs `folio.post-charge`.

| Route                                                                | Name                                    |
| -------------------------------------------------------------------- | --------------------------------------- |
| `GET /p/{code}/reservations/{reservation}/facilities`                | `reservations.facilities`               |
| `POST /p/{code}/facility-bookings/reservations/{reservation}/folios` | `facility-bookings.folios.store`        |
| `POST /p/{code}/facility-bookings`                                   | `facility-bookings.store`               |
| `POST /p/{code}/facility-bookings/quote`                             | `facility-bookings.quote`               |
| `POST /p/{code}/facility-bookings/walk-in`                           | `facility-bookings.walk-in`             |
| `PUT /p/{code}/facility-bookings/{facilityBooking}`                  | `facility-bookings.update`              |
| `POST /p/{code}/facility-bookings/{facilityBooking}/post`            | `facility-bookings.post`                |
| `POST /p/{code}/facility-bookings/{facilityBooking}/cancel`          | `facility-bookings.cancel`              |
| `GET /p/{code}/facility-bookings/owners/reservations?q=`             | `facility-bookings.owners.reservations` |
| `GET /p/{code}/facility-bookings/owners/reservations/{reservation}`  | `facility-bookings.owners.reservation`  |
| `GET /p/{code}/facility-bookings/owners/events?date=`                | `facility-bookings.owners.events`       |
| `GET /p/{code}/facility-bookings/owners/events/{event}`              | `facility-bookings.owners.event`        |
| `GET /p/{code}/facility-bookings/owners/walk-in?company_id=`         | `facility-bookings.owners.walk-in`      |

The five `owners.*` routes are the [Timeline's For step](05-timeline-and-report.md#book-from-the-timeline). They answer JSON. The two reservation routes also need `reservations.view`, and the two event routes `events.view`. The two walk-in routes also need `events.manage` and `guests.manage`. The event and walk-in answers carry the [tours the payer may book](../09-packages/05-day-packages.md#tours-by-payer).
