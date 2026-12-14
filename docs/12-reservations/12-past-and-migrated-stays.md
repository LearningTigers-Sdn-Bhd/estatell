# Past and migrated stays

## Purpose

Enter a stay that began before today. Three cases:

- **Past stay**: the stay started before today and was entered late (a walk-in typed in the next morning, a paper booking). estatell charges every night from go-live on, with its real date. It may begin before go-live, at any time: see [Before go-live](#before-go-live).
- **Migrated stay**: the stay started before the property's first business date, in the old PMS, and the guest is still in the house or checked out on or after go-live. estatell does not charge the old nights. It carries the old folio over (see [Old folio](#old-folio)).
- **Old stay**: the stay started and ended before the property's first business date. History only: rooms and guest history, no money (see [Old stay](#old-stay)).

Normal bookings still refuse an arrival before the business date (`arrival_in_past`). These three modes are the staff paths around it, plus one narrow case in Change dates: a Confirmed unit arriving today may move its arrival one or two days back for a guest who came then and is still here or left today ([Guest came before the booked arrival](../18-front-desk/01-check-in-and-check-out.md#guest-came-before-the-booked-arrival)).

**Go-live date** in this file means the property's first business date (the earliest `business_dates.date`). It is usually the day the property went live. An admin can set it earlier when the owner asked to replay past stays day by day ([Go live](../17-onboarding/03-go-live.md#actions)). That path stays as it is.

## Booking form modes

The booking form's **Reservation mode** select gains three options, shown only to users with `folio.manual`:

| Mode          | Shown                                                                                                     | URL                                   | Name                    |
| ------------- | --------------------------------------------------------------------------------------------------------- | ------------------------------------- | ----------------------- |
| New booking   | Always                                                                                                    | `GET /p/{code}/reservations/new`      | `reservations.new`      |
| Walk-in       | Always                                                                                                    | `GET /p/{code}/reservations/walk-in`  | `reservations.walk-in`  |
| Past stay     | With `folio.manual`                                                                                       | `GET /p/{code}/reservations/past`     | `reservations.past`     |
| Migrated stay | With `folio.manual`, and inside the [migration window](../17-onboarding/07-migration.md#migration-window) | `GET /p/{code}/reservations/migrated` | `reservations.migrated` |
| Old stay      | With `folio.manual`, and inside the migration window                                                      | `GET /p/{code}/reservations/old`      | `reservations.old`      |

All three new modes post to `POST /p/{code}/reservations/past` (`reservations.store-past`, `reservations.manage` and `folio.manual`). Switching modes keeps what was typed, like New booking and Walk-in.

The select opens a wide menu. Each mode has an icon and a one-line description:

| Mode          | Icon             | Description                                                               |
| ------------- | ---------------- | ------------------------------------------------------------------------- |
| New booking   | `CalendarPlus`   | Reserve for a guest who arrives on a later date.                          |
| Walk-in       | `Footprints`     | A guest at the desk now. Checked in today.                                |
| Past stay     | `History`        | Began before today and was entered late. Nights from go-live are charged. |
| Migrated stay | `ArrowRightLeft` | Began in your old PMS, before go-live. Brings the old folio.              |
| Old stay      | `Archive`        | Ended before go-live. History only, nothing charged.                      |

The toggles on this form show an icon and a label: Guest status (`BedDouble` Still in house, `LogOut` Already checked out) and Bring in the old folio (`Banknote` One amount, `ListPlus` Copy line by line), each with a line of help under it that follows the pick.

## Past stay

```
┌─ New booking ───────────────────────────────────────────────────────────────────┐
│  Reservation mode [Past stay ▾]                                                 │
│  ┌ Past stay ─────────────────────────────────────────────────────────────────┐ │
│  │ The stay is entered after it began. Nights before 10 Oct post today with   │ │
│  │ their own dates.                                                           │ │
│  │ Guest status  (•) Still in house   ( ) Already checked out                 │ │
│  │ Checked in    [08 Oct ▾] [15:00]                                           │ │
│  │ Departure     [12 Oct ▾] [12:00]                                           │ │
│  │ Reason *      [e.g. Walk-in entered late                               ]   │ │
│  └────────────────────────────────────────────────────────────────────────────┘ │
│  Line 1   Standard Double · Room Only · 2 adults · Room [103 ▾]                 │
│                                        [Cancel]  [Save and open folio]          │
└─────────────────────────────────────────────────────────────────────────────────┘
```

| Field        | Rule                                                                                                                                                                                                             |
| ------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Guest status | **Still in house**: the departure is after the business date. **Already checked out**: the departure is on or before the business date.                                                                          |
| Checked in   | Before the business date, up to 365 days before go-live on the form. Not the business date: that is a normal walk-in (`arrival_not_past`).                                                                       |
| Rooms        | Every line has a room or bed for the whole stay, as on a Walk-in (the form has one pick for each line, not one for each night). A night that is not free in that room is refused (`room_not_free` on the night). |
| Prices       | Quoted by `RateQuoteService` as today. The ✎ override works as on a normal booking. The booking summary on the right shows the nights as on any booking.                                                         |
| Reason       | Required.                                                                                                                                                                                                        |
| Source       | Any active source. Walk-in is the default.                                                                                                                                                                       |

Restrictions (min stay, closed to arrival) are not checked for the past nights. Availability is.

**Day use** (built). Past stay gains a **Stay type** switch (Overnight, Day use). With Day use, the form asks Date, Start and End instead of Checked in and Departure, Guest status is **Already checked out** only, and a line can use **No plan · enter price**. The date is before the business date and on or after go-live (`arrival_before_go_live`), because its block is charged: a day use on the business date is entered under Walk-in. See [Day use: Past stay, a past date](10-day-use.md#past-stay-a-past-date).

### Saving

`CreatePastStay` (`app/Actions/Reservations/`) runs the existing Actions in one transaction:

1. `CreateBooking` with `allowPastArrival` (new flag, only this Action passes it), so the arrival check and the restriction check are skipped and the room picks are required. Availability is still checked.
2. `CheckInUnit` for each unit, with `checked_in_at` set to the entered date and time through the new `asOf` input. The arrival, the end of the stay and tonight's room are checked on that day, not on the business date, so a stay that has already ended can still be checked in. The nationality check runs as at a normal check-in. The registration card rule is skipped for a user with `front-desk.check-in-without-card`, because no card can exist before the stay is saved.
3. `PostMissedNights` for each unit (below). `CheckInUnit` calls it itself, so `CreatePastStay` does not call it twice.
4. **Already checked out**: `CheckOutUnit` for each unit with `checked_out_at` set to the entered departure date and time (`asOf`), skipping the balance check and the closing of the folios (`skipBalanceCheck`, only this Action passes it). The folio stays **Open** with its balance. The room is not marked Dirty: the stay ended in the past.
5. Logs `reservation.past_stay_created` with the reason and the units.

Any refusal rolls everything back and names the line. On success:

- **Still in house** opens the folio tab.
- **Already checked out** opens the Folio tab on the first folio of the stay, with an alert dialog: "Settle the folio now?". **Settle now** opens the [Manual Folio Editor](../13-folio/08-manual-folio.md) on that folio, with the past stay reason as the page reason, so staff enter the payments and close the folio. **Later** (or Esc) closes the dialog and leaves the folio Open with its balance. The dialog shows once, for users with `folio.manual`. A departure after the business date is refused (`departure_after_today`, "Choose Still in house."). The form shows Guest status as a switch with an icon on each button; changing it clears the departure date.

No policy runs: no no-show, cancellation, early departure or late check-out fee.

### Before go-live

Asked for by the owner on 2026-12-10: a hotel can enter a stay of any past date, also after the migration window.

- A night before go-live is never charged. The form says "Nights before go-live (1–9 Oct) are not charged."
- A stay that also **ended** before go-live is saved by `CreateOldStay` with `$anyTime`: history only, every folio Closed with no lines. The reservation page opens, with no Settle dialog.
- Any other stay gets an Open folio even when no night was charged, so staff can add a line, and sends no webhooks.
- To bring in an old balance, use [Migrated stay](#migrated-stay) inside the window.

### Night audit

Entering a past stay changes no closed night audit. Its occupancy stays out of the closed days' statistics. A charged night posts on the **current business date** (`service_date` is the night), so its revenue and tax are in the next night audit and that day's reports. A stay that ended before go-live posts nothing.

### `PostMissedNights`

`(?User $actor, ReservationUnit $unit): PostingResult` in `app/Actions/NightAudit/`. Posts every night of the unit that is before the business date, on or after the go-live date, and has no `night:{unit_night_id}` line.

- Each night goes through `PostRoomCharges` with that night as `$date`, the same path a [Retry](../20-night-audit/02-readiness-panel.md#retry-a-room-charge) uses. `posting_date` is the business date and `service_date` is the night.
- The key stays `night:{unit_night_id}`, so a rerun posts nothing twice and the next audit never charges the night again.
- Scheduled add-ons with a `service_date` before the business date post the same way (`addon:{id}`).
- One transaction with the unit locked. A refusal of any night posts nothing.

### Late arrival check-in

With **Keep as late arrival**, a unit due on the 8th that checks in on the 10th today gets only the nights from the 10th. `CheckInUnit` now calls `PostMissedNights` after the check-in, so the 8th and 9th post too, each with its own service date. This closes a gap: before this change those nights were never charged (a test showed it, then the fix closed it).

A night marked `no_show` by a [Nightly no-show](../06-catalogues/06-room-revenue.md#nightly-no-show) is skipped: its no-show fee already covers it.

Staff who do not want to charge the missed nights reverse them on the folio, or use Change dates before check-in. No new choice is added to the check-in Dialog.

## Migrated stay

For a guest who is in the house on go-live day, or who checked out on or after it, from a stay that started before go-live. Shown only inside the migration window.

```
┌─ New booking ───────────────────────────────────────────────────────────────────┐
│  Reservation mode [Migrated stay ▾]                                             │
│  ┌ Migrated stay ─────────────────────────────────────────────────────────────┐ │
│  │ Guest status  (•) Still in house   ( ) Already checked out                 │ │
│  │ Checked in    [01 Oct ▾] [15:00]     Departure  [12 Oct ▾] [12:00]         │ │
│  │ Nights before go-live (1–9 Oct) are not charged here.                      │ │
│  │                                                                            │ │
│  │ Bring in the old folio  (•) One amount  ( ) Copy line by line              │ │
│  │ Amount [ 1,080.00 ]                    Old folio no. [e.g. F1203   ]       │ │
│  │                 What the guest still owes in your old system.              │ │
│  │                 Enter a minus amount for a credit.                         │ │
│  │             ( ) Copy line by line   opens the old folio page after saving  │ │
│  │ Reason *    [e.g. Migrated from old PMS                                ]   │ │
│  └────────────────────────────────────────────────────────────────────────────┘ │
│  Night    Room     Price                                                        │
│  01 Oct   [103 ▾]  —        before go-live                                      │
│  ...                                                                            │
│  09 Oct   [103 ▾]  —        before go-live                                      │
│  10 Oct   [103 ▾]  250.00   tonight's audit                                     │
│                                        [Cancel]  [Save and open folio]          │
└─────────────────────────────────────────────────────────────────────────────────┘
```

| Field        | Rule                                                                                                                                                                                                                                                                                                |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Checked in   | Before the go-live date (`arrival_not_before_go_live`, "Use Past stay for a stay that began after go-live.").                                                                                                                                                                                       |
| Guest status | **Still in house** (the default): the departure is after the business date. **Already checked out**: the departure is on or before the business date, and on or after the go-live date. The form shows Guest status as a switch with an icon on each button; changing it clears the departure date. |
| Departure    | As Guest status says. A departure after the business date with Already checked out is refused (`departure_after_today`, "Choose Still in house."). A departure before go-live is refused (`departure_before_go_live`, "The guest left before go-live. Use Old stay.").                              |
| Rooms        | Every night has a room or bed, and must be free, as for a Past stay. Nights before go-live keep their room, so room history and the police report are complete.                                                                                                                                     |
| Prices       | Nights before go-live show "before go-live" and no price. Their `unit_nights` rows keep the quoted amount, which is never posted. A night before go-live needs no rate: see [Nights without a rate](#nights-without-a-rate).                                                                        |
| Old folio    | **One amount** (the default) or **Copy line by line**.                                                                                                                                                                                                                                              |
| Reason       | Required.                                                                                                                                                                                                                                                                                           |

`CreateMigratedStay` runs `CreateBooking` with `allowPastArrival`, `CheckInUnit` with `asOf`, then `PostOpeningBalance` (One amount) for the unit's folio, in one transaction. The form has one amount and one old folio number for the stay, so the opening line posts on the folio of the first unit (the one the success page opens). The form posts `mode=migrated` and `old_folio` (`one_amount` or `copy_line_by_line`) to `reservations.store-past`; an empty amount is zero and posts nothing. It logs `reservation.migrated_stay_created`. **Copy line by line** saves the stay with no opening line and opens the old folio page.

**Already checked out** adds `CheckOutUnit` for each unit with `checked_out_at` set to the entered departure (`asOf`) and `skipBalanceCheck`, as a [Past stay](#saving) does. Nights from go-live up to the departure post through `PostMissedNights`. The folio stays **Open** with its balance. The room is not marked Dirty. With **One amount** the page ends with the "Settle the folio now?" dialog described under Past stay. With **Copy line by line** the old folio page opens first, as for a stay in the house.

**A night before the go-live date is never charged.** This needs no column: `PostRoomCharges`, `PostMissedNights` and the audit refuse a night before the go-live date (`night_before_go_live`). The folio's Scheduled rows and the booking summary totals leave those nights out.

## Old stay

For a stay that started and ended before go-live. It keeps room history, the police report and the guest's stay history. It holds no money. Shown only inside the migration window.

```
┌─ New booking ───────────────────────────────────────────────────────────────────┐
│  Reservation mode [Old stay ▾]                                                  │
│  ┌ Old stay ──────────────────────────────────────────────────────────────────┐ │
│  │ History only. Nothing is charged and no folio lines are made.              │ │
│  │ Checked in    [02 Oct ▾] [15:00]     Checked out  [04 Oct ▾] [12:00]       │ │
│  │ Reason *      [e.g. Stay before go-live, from old PMS                  ]   │ │
│  └────────────────────────────────────────────────────────────────────────────┘ │
│  Line 1   Standard Double · Room Only · 2 adults · Room [103 ▾]                 │
│                                        [Cancel]  [Save old stay]                │
└─────────────────────────────────────────────────────────────────────────────────┘
```

| Field       | Rule                                                                                                                                                                  |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Checked in  | Before the go-live date.                                                                                                                                              |
| Checked out | On or before the day before go-live (`departure_not_before_go_live`, "This stay ends on or after go-live. Use Migrated stay."). After the check-in date.              |
| Rooms       | Every line has a room or bed for the whole stay, and every night must be free, as for a Past stay (`room_not_free`).                                                  |
| Reason      | Required.                                                                                                                                                             |
| Prices      | None shown. The nights keep the quoted amount in `unit_nights` (0.00 when there is no rate, see [Nights without a rate](#nights-without-a-rate)). It is never posted. |

`CreateOldStay` (`app/Actions/Reservations/`) runs `CreateBooking` with `allowPastArrival`, `CheckInUnit` with `asOf`, then `CheckOutUnit` with `asOf` and `skipBalanceCheck`, in one transaction. It posts no line (`PostMissedNights` and `PostRoomCharges` already refuse a night before go-live) and logs `reservation.old_stay_created`.

- Each unit gets its folio through `PrepareOldFolios` (nothing creates a folio before the first posting). Every folio is then **Closed** at 0 with no lines, through `CloseFolio` with no invoice number (`$issueInvoiceNumber` false, only this Action passes it), so the invoice sequence has no gaps. A later close with lines issues one. It is not counted in revenue, tax, cash-up or statistics.
- On success the reservation page opens, with the toast "Old stay {reference} created."
- The room is not marked Dirty.
- No Settle dialog, no opening balance and no old folio page.
- If staff later need a line, they reopen the folio with the existing rules and use the [Manual Folio Editor](../13-folio/08-manual-folio.md).
- Guest profiles still come in through the guest list. This mode adds the stay to a guest's history.

## Nights without a rate

A night before go-live is never charged, so it needs no rate. A property that went live recently usually has none for those dates.

- `RateQuoteService` prices the stay as always. If a night **before go-live** has no rate (`rate_missing`), every night before go-live prices at 0.00 and only the nights from go-live are priced and fitted to the plan's inclusions. The quote and the saved `unit_nights` rows both show 0.00.
- A night **from go-live on** with no rate is still refused (`rate_missing`).
- When every night has a rate, nothing changes: the nights keep their quoted amounts.
- The rule is in the quote service, so the booking form's live quote and the save agree. It covers a Past stay that began before go-live too.

## Old folio

A folio carries its old-system part in one of two ways, never both. Switching from one to the other (inside the window) reverses the lines of the first.

### One amount

`PostOpeningBalance` (`app/Actions/Folio/`) posts one line with the system **Opening balance** code ([Migration](../17-onboarding/07-migration.md#opening-balance-code)):

- `posting_date` is the business date and `service_date` is the go-live date. The description is "Opening balance · old folio {number}". `folios.legacy_number` holds the number.
- The amount is signed: positive when the guest owes, negative for a credit. Zero posts nothing.
- No tax lines. The key is `opening:{folio_id}:{n}`.

```
│ Date     Description                              Amount     Balance │
│ 10 Oct   Opening balance · old folio F1203      1,080.00    1,080.00 │
│ 10 Oct   Room · Standard Double                   250.00    1,330.00 │
│ 10 Oct   SST 8%                                    20.00    1,350.00 │
```

**Change opening balance** is in the line's ⋯ menu (inside the window, `folio.manual`). A Dialog asks for the new amount and a reason. `ChangeOpeningBalance` reverses the current line and posts the new one in one transaction. Staff never see the reversal step.

A payment made in the old system is part of this amount. A payment received after go-live is a normal payment.

### Copy line by line

The **old folio page** (`GET /p/{code}/reservations/{reservation}/old-folio`, `reservations.old-folio`, `folio.manual`, inside the window) uses the same page shell as the [Manual Folio Editor](../13-folio/08-manual-folio.md#page). Its tabs are the reservation's folios instead of New and Posted lines.

```
┌─ Copy old folio · GRH-26100231 · Ahmad Faiz ───────────────────────────────────────┐
│  Lines before go-live (10 Oct). Enter them as your old folios show them.           │
│  [Room 103 · F1203]  [Master · F1204]  [+ Folio ▾]                                 │
│  Old folio no.  [F1203     ]                                                       │
│  Date     Item / method          Description          Qty   Amount                 │
│  01 Oct   Room night             Standard Double       1    [216.00]   🗑          │
│  ...                                                                               │
│  09 Oct   Room night             Standard Double       1    [216.00]   🗑          │
│  [01 Oct▾][SST              ▾]   [e.g. SST 8%     ]    ·    [155.52]   🗑          │
│  [04 Oct▾][Minibar          ▾]   [e.g. 2 x Coke   ]   [2]   [  6.00]   🗑          │
│  [01 Oct▾][Old system · Cash▾]   [e.g. OR-1203    ]    ·    [500.00]   🗑          │
│                                                              [+ Add line]          │
│  This folio   1,779.52        All folios   1,779.52                                │
│                                       [Discard]  [Save old folios]                 │
└────────────────────────────────────────────────────────────────────────────────────┘
```

- **Tabs**: one per folio. **+ Folio** adds a Master or Third-party folio with `CreateFolio` and the existing third-party payer picker. Each tab has its own **Old folio no.** (`folios.legacy_number`).
- **Rows**: a date before the go-live date, an item (a charge item, a tax, or a payment method), a description, a quantity and an amount. Room nights are drafted from the unit nights before go-live, one row per night, with the quoted price ready to edit. Staff can move a row to another tab before saving.
- **Tax is a row of its own**, copied from the old folio. estatell does not calculate it. It posts as a top-level Tax line, the only place a Tax line has no parent.
- **Payments** post through `RecordPayment` with the [Old system](../17-onboarding/07-migration.md#old-system-payment-method) method and the old receipt number as the reference.
- `SaveOldFolios` posts every tab in one transaction. Each line has `migrated` = true, its own `service_date` and the business date as `posting_date`. Keys: `migrated:{folio_id}:{uuid}`.
- **Editing later** inside the window: the page opens with the saved lines. A changed line becomes a reversal and a new line, a removed line a reversal. After the window the page is read only.

### On the folio tab

Copied lines sit in their own section above POSTED:

```
│ ▸ OLD SYSTEM · folio F1203                              1,279.52         │
│ POSTED                                                                    │
│   10 Oct   Room · Standard Double              1      250.00    1,529.52  │
```

- The **OLD SYSTEM** header is a button like SCHEDULED, with its total. It starts **collapsed**. It shows only when the folio has migrated lines.
- **Edit old folio** sits in the section header, inside the window, for `folio.manual`.
- Migrated lines can be moved with Move charges. A copy keeps `migrated`.
- The folio invoice and the voucher print the same section with its own subtotal ([Folio invoice](../13-folio/06-folio-invoice.md#content)).

## Rules

- All three modes need `folio.manual` (Owner, Manager).
- No mode writes into a closed business date. Every line posts on the business date. Only `service_date` goes back in time.
- A migrated stay is a normal reservation from then on: the night audit charges the nights from go-live, and check-out needs a balance of 0.

## Build order

| Item | Commit                                                                | Covers                                                                                                                                                                               |
| ---- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1    | `feat(reservations): add past stays still in house`                   | The Past stay mode and route, `CreatePastStay` (still in house), `allowPastArrival`, `CheckInUnit` `asOf`, `PostMissedNights`, the late-arrival catch-up                             |
| 2    | `feat(reservations): add past stays already checked out`              | Already checked out, `CheckOutUnit` `skipBalanceCheck`, opening the Manual Folio Editor. Needs: the Manual Folio Editor                                                              |
| 3    | `feat(reservations): add migrated stays with one amount`              | The Migrated stay mode and route, `CreateMigratedStay`, `night_before_go_live`, `PostOpeningBalance`, `ChangeOpeningBalance`. Needs: the migration window                            |
| 4    | `feat(reservations): copy old folios line by line`                    | The old folio page, folio tabs, `SaveOldFolios`, `folio_lines.migrated`, top-level copied Tax lines. The first save only: saved lines are read only                                  |
| 5    | `feat(reservations): edit old folios and show the old system section` | Editing inside the window, switching between One amount and Copy line by line, the OLD SYSTEM section on the folio tab, the invoice and the voucher, Move charges keeping `migrated` |
| 6    | `feat(reservations): add migrated stays already checked out`          | The Status switch on Migrated stay, `CheckOutUnit` with `asOf` and `skipBalanceCheck` in `CreateMigratedStay`, `departure_after_today`, the Settle dialog after One amount           |
| 7    | `feat(reservations): add old stays for guest history`                 | The Old stay mode and route, `CreateOldStay`, `departure_not_before_go_live`, the Closed folio with no lines. Needs: migrated stays already checked out                              |

## Entering stays late

Run the night audit up to today before entering a guest who left or is due after the current business date: each run moves one day, and a past stay's departure cannot be after the business date while it is Already checked out.

A manual line or payment on a past stay can be dated from the stay's arrival, not just from the day the reservation was entered, and never before go-live. It posts on the business date and keeps its date as the service date. The money from before go-live uses the Old system method.
