# Booking form

## Purpose

Create a booking in as few fields as possible, with the same flow front desk staff know from wastays.

The [company portal booking form](../23-company-portal/01-company-portal.md#booking) uses the same layout with fewer fields. It reuses the lines table header and columns, and `BookingQuoteCell` (no override). Its line rows, guest rows and summary rail are its own components.

## Container and layout

A full page (Form archetype): it has repeating lines and many fields. Two columns from `xl`: the form on the left, a sticky summary rail on the right. Below `xl` the rail moves under the form. The page uses the `fixed` layout variant (see [Page archetypes](../design-system/04-page-archetypes.md)): it is as tall as the window, the breadcrumb header stays on top, the title, Stay, tabs and rail scroll together in one region, and `FormActions` is below that region, always visible. The title row scrolls with the content.

```
┌────────────────────────────────────────────────────────────┬─────────────────────────┐
│ STAY                                                       │ SUMMARY        (sticky) │
│ Arrival [12 Oct│03:00 PM] 3 nights Departure [15 Oct│12:00 PM] │ Units       5           │
│ Source [Phone ▾]  Ext. ref [____]  Group name [Tan family] │ Rooms     RM 2,310.00   │
│                                                            │ Add-ons   RM    80.00   │
│ Rooms & guests   Discounts   Add-ons (2)   Notes           │ Tax       from folio    │
│ ───────────────                                            │ Total     RM 2,390.00   │
│ ROOMS AND BEDS                                             │                         │
│ Room type │ Rate plan │ Room / Bed │ Ad │ Ch │ Rate     │   │ Billing (2+ units)      │
│ Deluxe ▾  │ BAR RO ▾  │ Select later ▾│ 2 │ 2 │ 840.00 ⓘ ✎ 🗑│ │ (•) Master pays rooms   │
│   Children's ages: [4] [9]                                 │ ( ) Each pays           │
│ Dorm ▾    │ Backpacker▾│ Beds [3]            │ 270.00 ⓘ ✎ 🗑│ │                         │
│   Bed 1 [D1-2 ▾]  Bed 2 [Select later ▾]  Bed 3 [ … ▾]     │ Guests                  │
│                                           [+ Add line]     │  Tan Wei Ming  booker   │
│ GUESTS                                                     │  Ahmad Faiz    Bed 1    │
│ Guest · Phone · Stays in (one collapsible row each)        │  2 units without guest  │
│ 2 units without a guest                   [+ Add guest]    │                         │
├────────────────────────────────────────────────────────────┴─────────────────────────┤
│                                                          [Cancel]  [Create booking]  │
└──────────────────────────────────────────────────────────────────────────────────────┘
```

Stay is always visible above the tabs. The tab strip uses the `line` variant of `Tabs`, with an icon in each tab (bed, percent, package, notebook). **Rooms & guests** holds Rooms and beds and Guests, stacked. **Discounts**, **Add-ons** and **Notes** are the other tabs. **Activities** (icon `Compass`) shows between Add-ons and Notes when a line's package suggests activities; see [Package activities](../09-packages/03-package-activities.md#booking-form).

## Entry points

The page header has a description in both modes: "Reserve rooms or beds for a guest who arrives on a later date." for a new booking, and "A guest at the desk now. Saving checks them in." for a walk-in. The Reservations page has `New ▾` with **New booking** and **Walk-in**. Walk-in opens the same page with the Walk-in [booking source](11-booking-sources.md) and today's business date as arrival. The **Reservation mode** field on the form switches between the two pages without losing what was typed (see [Stay](#sections)). A walk-in is booked, checked in and paid in one save (see [Walk-in](#walk-in)).

| URL                                             | Name                              | Needs                                           |
| ----------------------------------------------- | --------------------------------- | ----------------------------------------------- |
| `GET /p/{code}/reservations/new`                | `reservations.new`                | `reservations.manage`                           |
| `GET /p/{code}/reservations/walk-in`            | `reservations.walk-in`            | `reservations.manage`                           |
| `GET /p/{code}/reservations/past`               | `reservations.past`               | `reservations.manage` and `folio.manual`        |
| `POST /p/{code}/reservations/past`              | `reservations.store-past`         | `reservations.manage` and `folio.manual`        |
| `POST /p/{code}/reservations`                   | `reservations.store`              | `reservations.manage`                           |
| `POST /p/{code}/reservations/walk-in`           | `reservations.store-walk-in`      | `reservations.manage` and `front-desk.check-in` |
| `POST /p/{code}/reservations/walk-in/payment`   | `reservations.walk-in-payment`    | `reservations.manage` and `payment.record`      |
| `POST /p/{code}/reservations/quote`             | `reservations.quote`              | `reservations.manage`                           |
| `GET /p/{code}/reservations/free-units`         | `reservations.free-units`         | `reservations.manage`                           |
| `GET /p/{code}/reservations/night-availability` | `reservations.night-availability` | `reservations.manage`                           |
| `GET /p/{code}/reservations/day-use-offers`     | `reservations.day-use-offers`     | `reservations.manage`                           |

`quote` and `free-units` also answer a day use line (`stay_type=day_use`, `start_time`, `hours`), and `day-use-offers` lists the hours a day use plan sells (see [Day use](10-day-use.md#booking-form)). `new` and `walk-in` render the same page (`pages/reservations/create.tsx`). All five sit before `{reservation}` in `routes/reservations.php`, so `new` is never read as a reservation id. The two walk-in POST routes sit there too.

### Back link

The back arrow in the page header and **Cancel** go back to the page that opened the form. The link names that page with `back` in the query, never with a URL, so a link cannot send staff to another site.

| `back`                   | Opened from                                                                                      | Back and Cancel go to                          |
| ------------------------ | ------------------------------------------------------------------------------------------------ | ---------------------------------------------- |
| `timeline`               | An empty Timeline cell (New booking), the Timeline's **+ New** menu (New booking, Trip, Walk-in) | The Timeline, with the same window and filters |
| `rooms`                  | A vacant Room View card (New booking)                                                            | The Room View, with the same date and filters  |
| `dashboard`              | Dashboard quick actions (New booking, Walk-in)                                                   | The Dashboard                                  |
| missing or anything else | Reservations `New ▾`, a typed URL                                                                | Reservations                                   |

- Every booking type reads it: New booking, Walk-in, Past stay, Migrated stay and Old stay. They share `form()` in `ReservationBookingController`. New trip (`PackageBookingController::create`) reads it the same way.
- `back=timeline` takes `back_query`, the Timeline's own query string. `BookingFormBack` keeps only the Timeline keys (`from`, `to`, `groups[]`, `types[]`, `statuses[]`, `q`, `group_by`) and builds the link with `front-desk.timeline`. The Timeline checks the values again when it opens.
- `back=rooms` takes `back_query` the same way. `BookingFormBack` keeps only the Room View keys (`date`, `groups[]`, `types[]`, `statuses[]`, `show[]`, `q`, `group_by`) and builds the link with `front-desk.rooms`.
- The page gets `back` as `BookingBackData` (`href`, `label`). The label reads "Back to {label}" on the arrow. The breadcrumb does not change.
- Switching **Reservation mode** keeps the back link.
- After a save the form goes to the reservation page or the folio, as before.

## Day use

When the property has an active Day use plan, the Stay section starts with a **Stay type** switch. Day use replaces Arrival and Departure with **Date and start** and the lines table with day use lines (see [Day use](10-day-use.md#booking-form)). The booking posts `stay_type`, `arrival_date`, `start_time`, and for each line `hours` and `room_id`. A refusal of the start comes back as `start_time` or `lines.N.start_time` and shows on the Date and start field. Hours and Room errors show on their line cells.

## Walk-in

A walk-in is a guest at the desk now. One save books the stay, checks in every unit and takes the payment. The units end CheckedIn, not Confirmed. A group walk-in is the same flow with more units.

**Day use** walk-ins can start earlier today and can be saved as **Already checked out** for a guest who has left (decided 2026-10-28, not built). See [Day use: Walk-in, today](10-day-use.md#walk-in-today).

| Area           | New booking                       | Walk-in                                                                  |
| -------------- | --------------------------------- | ------------------------------------------------------------------------ |
| Source         | Picked                            | Walk-in, locked                                                          |
| Arrival        | Business date or later            | Business date and the current time, locked                               |
| Room / Bed     | Optional                          | Required unless `auto_assign_rooms` is on. Rooms not ready show disabled |
| Rail           | Summary, tax "from folio"         | Summary, then **Payment** under the total                                |
| Primary button | Create booking                    | **Check in**                                                             |
| Posts to       | `reservations.store`              | `reservations.store-walk-in`                                             |
| After save     | Reservation page, units Confirmed | Reservation page, units CheckedIn, with a result toast                   |

### Payment section

At the bottom of the summary rail, under the total. Shown only with `payment.record`; without it the walk-in checks in and takes no payment. On mobile the rail drops below the form, so the section sits just above the action bar.

```
│ Total                          RM 540.00 │
├──────────────────────────────────────────┤
│ Registration card                        │  only with card_required_for_check_in
│ ☐ Check in without card                  │  only with front-desk.check-in-without-card
├──────────────────────────────────────────┤
│ Payment                                  │
│ ☑ Room charges and tax         RM 643.20 │  rooms, add-ons, every tax
│ ☑ Security deposit  RM100 × 3  RM 300.00 │  only when an amount is set
│ Total                          RM 943.20 │
│ Method [ Cash ⌄ ]  Reference [ ____ ]    │  reference for Card, Transfer, E-wallet
└──────────────────────────────────────────┘
                              [Cancel] [Check in]
```

**Registration card.** A walk-in guest has not signed a card yet, because the card needs the saved stay. Unticked, a unit without a signed card stays Confirmed (`card_missing`): the guest signs, then staff press **Check in** on the unit, and the [check-in Dialog](../18-front-desk/01-check-in-and-check-out.md#collect-now) takes the payment, room charges included. Ticked, every unit checks in without a card, as the check-in Dialog's override. The box posts `without_card`, and the request drops it for staff without the permission.

With **Room charges and tax** unticked, the rows of the [Collect now](../18-front-desk/01-check-in-and-check-out.md#collect-now) Dialog take its place:

```
│ ☐ Room charges and tax                   │
│   Tourism tax   RM10 × 2 × 3    RM 60.00 │  each tax with Collect at check-in
│   Heritage levy RM2 × 2 × 3     RM 12.00 │
│ ☑ Security deposit             RM 300.00 │
│ Total                          RM 360.00 │
```

| Ticked                | Collected                                                                                                                                     |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| Room charges and tax  | The full bill of each unit: nights, add-ons, every tax, less booking discounts. It already holds the Collect at check-in taxes                |
| Room charges unticked | One row per tax with **Collect at check-in**, as the check-in Dialog. A foreign-only tax shows "Exempt" for a guest of the property's country |
| Security deposit      | `security_deposit_amount` for each unit. Hidden when the amount is 0                                                                          |
| Nothing               | No payment. Staff take it on the folio later                                                                                                  |

- Both boxes start ticked: a walk-in guest usually pays up front. The check-in Dialog starts with its Full bill group unticked.
- Room charges and tax is hidden when the reservation has a company and any billing mode but Each unit pays (Master folio pays, Master folio pays all): `SyncRoutingRules` sends the room charges to the Master folio, and the company is billed, not the guest. The deposit still shows.
- In a group whose room charges go to the Master folio and has no company, the unticked rows are empty: Collect now does not take the Collect at check-in taxes of a unit on the Master folio (`taxesHidden`), and the walk-in form leaves them out. The check-in Dialog shows them as information. Room charges and tax still shows and can be collected.
- In a group with Master folio pays and no company, the room charges of every unit go to the Master folio, and so does their payment (see [Walk-in check-in](../18-front-desk/01-check-in-and-check-out.md#walk-in-check-in)).
- The amounts are read-only. A guest who pays part unticks the boxes and uses Record payment on the folio.
- The browser never adds up the payment. The rail posts the whole form to `reservations.walk-in-payment` and shows what it answers. It asks again 300 ms after the lines, add-ons, discounts, billing mode, company or guests change. The server books the stay as a trial and rolls it back, so the amounts are the folio's own (see [Walk-in check-in](../18-front-desk/01-check-in-and-check-out.md#walk-in-check-in)). A booking that would be refused answers with the same errors as a save, and the rail shows the first error in red (for example "Select a room."), then "The payment shows once the booking can be saved.", until it is fixed. The rail asks only once every line has a room type and a rate plan, the stay has a departure, and the booker has a guest or a name; before that it says "Add the rooms and the booker to see the payment."
- Foreign-only taxes follow the **booker's** nationality for every unit, as the folio does. Changing the booker's nationality changes the payment.
- The form posts `without_card`, `collect_room_charges`, `collect_deposit`, `payment_method_id`, `reference` and `expected_total` (the total the rail showed). It never posts the parts.

### Refusals on save

| Case                                                             | Result                                                                                         |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| The booking is refused (no room free, price, restriction)        | Nothing is saved. Errors show on the form, as a new booking                                    |
| The server total differs from `expected_total`                   | Nothing is saved. `amount_changed` on the Payment section; the rail asks for the payment again |
| A unit's check-in is refused (card, nationality, credit, add-on) | The booking is saved. That unit stays Confirmed and pays nothing. The other units go on        |
| A unit's payment is refused (method, reference)                  | That unit's check-in rolls back and it stays Confirmed. The other units go on                  |
| A missing reference for a method that needs one                  | Nothing is saved. `StoreWalkInRequest` refuses it on `reference` before booking                |

The toast names the result with the currency code: "Reservation R-1042: 3 of 3 checked in · MYR 943.20 collected", or "2 of 3 checked in". When a unit stayed Confirmed the toast is a warning, stays 15 seconds, and lists one line per unit: "Room 106: <reason>" ("Unit 2" when the unit has no room or bed). The reasons are not kept after the toast; staff finish each unit with its own **Check in** on the Units tab. The Check in button is disabled while saving and while the payment loads, so a double click cannot book twice. A unit refused for `card_missing` goes through the [signing flow](../16-registration/04-signing-flow.md) first; its check-in Dialog then offers Room charges and tax, so the guest still pays the whole stay at the desk. The save flow is in [Walk-in check-in](../18-front-desk/01-check-in-and-check-out.md#walk-in-check-in).

## Sections

1. **Stay**: arrival, departure, nights (shown), source, external reference, group name. Arrival and departure apply to every line.
    - Layout: the labels are Arrival and Departure. Each has one `InputGroup` with the date (`DatePicker`) and a native `type="time"` input. A nights badge sits between the two groups and takes no input. Source, External reference and Group name are on the row below. Below `lg` the badge sits between the groups, which stack in order.
    - Times: `arrival_time` and `departure_time` default to the property's `check_in_time` and `check_out_time` and apply to every line. They are the expected times and never change nights or prices (see [Expected times](01-reservation-shape.md#expected-times)). The native input shows 12-hour or 24-hour by the staff PC's locale, and the server always gets `HH:mm`. A stay is at least one night, so the times are never compared.
    - Arrival starts as today's business date on both pages. Staff can pick a later date on a new booking.
    - Walk-in: the arrival date is today and is fixed. The arrival time defaults to now, rounded to the minute, and staff can edit it.
    - Package plans lock the departure date, not the time.
    - Reservation mode: a select after Departure, on the same row from `lg` (about 12rem wide; below `lg` it wraps to the next line). Options: **New booking** and **Walk-in**, plus **Past stay** and **Migrated stay** for users with `folio.manual` (see [Past and migrated stays](12-past-and-migrated-stays.md#booking-form-modes)). Picking the other mode visits `reservations.walk-in` or `reservations.new` as a partial Inertia visit with `preserveState`, so the same page stays mounted and the dates, lines and guests are kept. The URL and the breadcrumb change, and no unsaved-changes prompt appears. To Walk-in: the source becomes Walk-in and is locked, the arrival becomes today with the current time and is locked, and the departure moves with it so the number of nights stays the same (a 2-night booking next week becomes a 2-night walk-in, not a 9-night one). To New booking: the source goes back to the first offered source and the arrival unlocks. A departure that is then not after the arrival gets the normal error on save. Both pages need `reservations.manage`, and the backend does not change.
    - Type to search: Source, Sales person, Market segment, Company, Room type, Rate plan, Room, Bed, Whole dorm, Boat and Transfer are `SearchableSelect` (Company has its own picker), and so are Start from, Source, Sales person, Market segment, Lodge, Rate plan and Room type on New trip (Tanini feedback, 2026-12-29). Short fixed lists (Reservation mode, Hours, Billing, Taxes at check-in) stay a plain select. The company portal, Add unit and the Add add-on dialog follow the same rule (2026-12-31), see [Pickers](../design-system/06-pms-components-and-pickers.md#pickers).
    - Grid: Source, External reference, Company and Group name sit in 3 columns from `lg`. When Company and Group name both show (4 fields), the row stays at 2 columns.
    - Group name: the third field of the row after External reference, shown when the form has 2 or more units. Leave it empty to show the booker's name. `billing_mode` stays in the rail.
    - Company: a combobox before Group name, shown only to staff with `company.view` and when the property has an Active company. It lists the property's Active companies, with the market after the name when set (for example "Acme (Local)") and "No company" as the empty choice, and fills `company_id`. Plans limited to companies ([Who can use this rate](../08-rates/01-rate-plans.md#who-can-use-this-rate)) show on a line by their access: All companies plans with Front desk on once any company is picked, Only these companies plans when the picked company is listed with Front desk on, Everyone plans always. A plan limited to Local or International also needs the company's market to match ([Market](../08-rates/01-rate-plans.md#market)); a company with no market sees only plans open to every market. Changing the company clears the plan of a line that is now hidden, and the staff pick another. A Suspended or foreign id is refused as `company_not_available` on the `company_id` field.
    - Source: a searchable select of the property's active [booking sources](11-booking-sources.md), grouped by type (`BookingSourceOptions`). It posts `booking_source_id`.
        - **New booking** lists the active Direct, OTA and Walk-in sources, and **Company / Travel agent** for staff with `company.view` when the property has an Active company. The first Direct source is the default.
        - External reference is optional for every source. An OTA source shows the hint "Add the OTA booking number if you have it."
        - Company / Travel agent makes Company required (`company_id` error "Select the company."). A Direct or OTA booking can still pick a company.
        - Walk-in mode fixes the source to Walk-in. The other modes and the trip form offer Walk-in too, for any arrival date: a guest can walk in today and book a later stay. Picking it does not check the guest in.
        - `StoreBookingRequest` checks the same rules: the source must be active, of the property, and its type must be allowed for the staff member (Company / Travel agent needs `company.view`, and Booking Engine is never allowed). It checks the type and the permission, not the form mode, because the Walk-in source can be picked in every mode. The walk-in room rule follows the form, not the source (`needsRoomPicks()`).

        ```
        Source [Booking.com ▾]   External reference* [BK-12345 ]   Company [Search…   ▾]   Group name [____]
                ├ Direct:   Phone · WhatsApp · Email
                ├ OTA:      Booking.com · Agoda
                └ Company:  Company / Travel agent
        ```

2. **Rooms and beds** (tab **Rooms & guests**): one line per room type + rate plan.
    - Room lines: adults and children. When children > 0, one required age field per child, under the line.
    - Bed lines: "Beds: N", expanded into N units, with one bed picker per unit.
    - Package plans: departure is locked, the stay total is shown.
    - Children: one required age field per child under the line (not a comma list, unlike the Add unit Sheet on the reservation page).
    - Rate cell: the server quote from `RateQuoteService`. ⓘ opens the night breakdown. ✎ sets an override (logged, with an optional reason). **Reset** clears it and goes back to the quote. ⓘ shows once there are nights to list. ✎ shows only on a priced line, because the server refuses a line it cannot price before it reads a typed price (`canChangePrice`).
    - Price row (`LinePriceRow`, also on day use lines). Below `2xl` it sits under the fields of the line: on the left what the price is for ("Price for 3 nights"), what the line still needs ("Pick a room type and rate plan to see the price."), or in red why it cannot be booked; on the right the price and remove. From `2xl` the price and remove are the last two columns, and the red message has its own row. A line that says why it has no price does not also say "No price yet".
    - A restriction that fails (stop-sell, closed to arrival or departure, min or max stay) shows a warning under the lines. Staff with `rates.override-restrictions` can continue after entering a reason (see [Daily rates and restrictions](../08-rates/02-daily-rates-and-restrictions.md)).
3. **Guests** (tab **Rooms & guests**, under Rooms and beds): see [Guests section](#guests-section).
    - **Transport** (same tab, under Guests; moved from Stay on 2026-12-29 after Tanini feedback): the boat and transfer legs, In and Out, shown when the property has Boats on or an active transfer route. They apply to every room. Hidden for day use and past stays. A scheduled boat sets and locks the time in Stay, and a line under the boat says so. See [Booking form](../24-transportation/06-legs.md#booking-form).
4. **Discounts** and **Add-ons** (optional, one tab each; both tables keep their header and footer when empty, with an `EmptyState` in the body: "Pick a room type in Rooms & guests first" until a room type is picked, "No room discounts" when the property has none, and "No add-ons yet" when the Add-ons table has no rows; the Add add-on button is disabled until a room type is picked). A tab with an error turns red and opens itself on submit; an error on a room, bed, guest or transport leg opens **Rooms & guests**. Both tabs are tables, in the same style as the lines table.
    - Discounts: one row for each line, with the line label (room type and rate plan) and a RoomOnly discount select from the [catalogue](../06-catalogues/05-discounts.md) ("No discount" is the empty choice). One note under the table says the discount is applied on the folio, not in the rate. The booking stores only the discount id in the line's `NewUnitData`.
    - Add-ons: one flat table for all lines, one row for each add-on (see [Add-ons](04-add-ons.md)). Columns: Line, Charge item, Quantity (per-item charges), Service date (charges that are not nightly), Amount (when the item allows an override or has no default), and remove. The Line column is a select of the lines that moves the add-on to another line; with one line it is plain text. A Bed line gives every bed the same add-ons. The footer shows the count and an outline **Add add-on** button, right-aligned, that adds a row for the first line. The request still nests add-ons by line. The Add-ons tab shows a count badge.
    - **All lines** (Sand Bay feedback 2): with 2 or more lines, the Line select has **All lines** first. The row stays one row in the table, so its charge item, quantity, service date and amount are set once. Every line holds a copy tagged with the same client-only `shared` id (`shareAddOn`, `updateSharedAddOn`, `removeSharedAddOn`, `unshareAddOn` in `booking-lines.ts`), so the save, the quote and the walk-in payment send it with each line and the request, `StoreBookingRequest`, the Actions and the quote do not change. A line added later gets a copy (`withSharedAddOns`); a removed line drops its copy; with one line left the row shows as an ordinary row. A line-level add-on error of a line with no own row shows under the first All lines row and names the line ("Line 3: …"). Picking one line in the select turns it back into an ordinary row for that line. Auto-added items are not affected: each line keeps its own. The company portal is not in scope.
5. **Notes** (tab **Notes**): one free text field in an `InputGroup` with a top addon (notebook icon and "Special requests or internal notes") and a bottom addon with a character counter ("0/2000") for special requests or internal notes, up to 2000 characters. It is stored in `reservations.notes` (see [Reservation shape](01-reservation-shape.md)) and shown in the summary card of the reservation page. The creation log records only that notes exist, never the text.

With a company picked and the billing mode Each unit pays (2+ units), the rail shows the same `eachPaysHint` under Billing: "Guests pay everything. Nothing is billed to Acme Sdn Bhd. Choose Master folio pays to bill the company."

With a company picked, a tax with **Collect at check-in** on and a billing mode other than Each unit pays, Billing also shows a **Taxes at check-in** select (also on a 1-unit booking, where Billing then shows only this select). The choices are "Company default ({Company pays or Guest pays})", Company pays and Guest pays; it is sent as `collected_taxes_payer` ("" for the default) and resets to the default when the company changes. A summary row under Tax names the tax (or "Taxes at check-in" for 2 or more) and who pays: the company's name, or "guest, at check-in". The page gets `collectedTaxesPayers`, `collectedTaxNames` (empty when there are no companies) and `CompanyOptionData::paysCollectedTaxes`. See [Taxes at check-in](02-group-bookings.md#taxes-at-check-in).

The rail shows units, room and add-on totals (the add-on total comes from the quote, see [Implementation](#implementation)), the billing mode and the guest list. While a line has no price, Rooms and Total show "—", so a partial sum never reads as the full price. A day use line with an entered price counts as unpriced until staff type one. All amounts come from the server. A catalogue discount is not in the total, because the folio applies it (once per stay for a Fixed discount, when the folio applies it); while any line has one, a note under the total says so. Tax shows "from folio" until [Folios and lines](../13-folio/01-folios-and-lines.md) exists. On a walk-in the [Payment section](#payment-section) shows the tax.

## Room / Bed column

Optional. A picked room or bed fills `room_id` or `bed_id` on every night of the unit.

| Case                             | Empty option says | Must pick? |
| -------------------------------- | ----------------- | ---------- |
| Booking, `auto_assign_rooms` off | Select later      | No         |
| Booking, `auto_assign_rooms` on  | Auto-assign       | No         |
| Walk-in, `auto_assign_rooms` off | Select            | Yes        |
| Walk-in, `auto_assign_rooms` on  | Auto-assign       | No         |

- The list shows only rooms or beds free on every night of the unit, from `AvailabilityService`. A room picked on another line is disabled.
- On a walk-in the list also shows a room or bed that is not ready, disabled, with the reason after the number: `106 · In house` (a unit is still CheckedIn there, for example a guest who leaves today and has not checked out) or `108 · Dirty` (the room's `room_statuses.status` is Dirty). A bed takes the reason of its room for Dirty, and its own for In house. `FreeUnits` returns the reason; a new booking does not ask for it, because the room is not needed today.
- With `auto_assign_rooms` on, a unit left on **Auto-assign** gets a room or bed when the booking is saved (`CreateBooking` runs `AutoAssignRooms` after the picks). With nothing free it saves with no room. A walk-in is assigned the same way before check-in; `CheckInUnit` still assigns any unit left without one. See [Room and bed assignment](../18-front-desk/02-room-and-bed-assignment.md).
- Changing the room type or dates reloads the list. A picked room that is no longer free is cleared.
- `AssignRoom` and `AssignBed` lock the room type row, then check that the room or bed is free on every night. A refusal writes nothing and comes back as an inline error on the line. Two unique indexes on `unit_nights` (room and night, bed and night) enforce it in the database. See [Room and bed assignment](../18-front-desk/02-room-and-bed-assignment.md).
- Mid-stay moves, `AutoAssignRooms` and later changes are in [Room and bed assignment](../18-front-desk/02-room-and-bed-assignment.md).

## Guests section

A table with one collapsible row for each guest, and a footer with the count of units without a guest and **+ Add guest** (outline button, right-aligned, like **Add line** in Rooms and beds).

```
 GUESTS
 ┌───┬──────────────────────┬───────────────────┬───────────────────────┬──────┐
 │   │ GUEST                │ PHONE             │ STAYS IN              │      │
 ├───┼──────────────────────┼───────────────────┼───────────────────────┼──────┤
 │ ▾ │ Tan Wei Ming  Booker │ +60 12-345 6789   │ Deluxe King #1      ▾ │      │
 │   │ Email [tan@x.com]   ⚠ Blacklisted: "Damaged room, 2025"        │      │
 │   │ Saving will update Tan Wei Ming's profile.    [Change guest]   │      │
 │   │ Date of birth · Gender · Nationality · Address …               │      │
 ├───┼──────────────────────┼───────────────────┼───────────────────────┼──────┤
 │ ▸ │ Ahmad Faiz  Existing │ +60 13-888 2211   │ Dorm · Bed 1        ▾ │  ✕   │
 ├───┴──────────────────────┴───────────────────┴───────────────────────┴──────┤
 │ 2 units without a guest                                    [+ Add guest]    │
 └──────────────────────────────────────────────────────────────────────────────┘
```

Typing in Name opens the match list under the Name cell. The list floats over the rows below:

```
 │ ▾ │ ahmad▌               │ +60 ____________  │ Dorm · Bed 1        ▾ │  ✕   │
 │   ┌ Existing guests ───────────────────────────────────┐              │
 │   │ ▸ Ahmad Faiz      +60 12-345 6789  ahmad@x.com  VIP │              │
 │   │   Ahmad Zulkifli  +60 19-222 1010                   │              │
 │   └─────────────────────────────────────────────────────┘              │
```

### Rows

| Part           | Rules                                                                                                                                                                                                                                                        |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Main row       | Chevron, **Name** (autocomplete), **Phone** (autocomplete), **Stays in** (select) and ✕. Most guests need nothing more.                                                                                                                                      |
| Expanded row   | Email (autocomplete), the selected-guest card with the blacklist reason, **Change guest**, what saving does to a changed guest, the `DuplicateWarning`, and the guest details (date of birth, gender, nationality, address, language) with no second toggle. |
| Booker (first) | Always present, cannot be removed (no ✕). Becomes the booker of the reservation. "Stays in" also offers **Not staying**. Starts open.                                                                                                                        |
| Other rows     | One guest staying in a unit. The name shows "Guest N" while empty. A new row opens when it is added.                                                                                                                                                         |
| Badges         | Booker, Existing (linked guest) or New. A VIP or blacklisted guest shows an icon in the main row, so a warning is visible when the row is closed.                                                                                                            |
| Open state     | Several rows can be open. A row with an error opens itself.                                                                                                                                                                                                  |
| Stays in       | Lists every unit on the form (Deluxe King #1, Dorm Bed 1). The first guest in a unit becomes `is_primary`. See [Stays in and capacity](#stays-in-and-capacity).                                                                                              |
| Narrow screens | Below `lg` each row is a stacked card with the same collapsible part.                                                                                                                                                                                        |

### Stays in and capacity

- A unit's capacity is its line's adults + children. A bed unit holds one guest.
- The booker starts in the first unit. A new row starts in the first unit with space left, or empty when every unit is full.
- The select lists **Not staying** (booker only) and every unit. A full unit is disabled, except the unit the row already has.
- When a line loses adults or children, or a unit goes away, the last rows over capacity go back to empty (`clampStaysIn`).
- When every unit is full, **Add guest** is off and the footer says "Every unit is full. This booking holds N guests." N is the sum of the unit capacities. A booker who is **Not staying** takes no place, so the form then shows one row more than N.
- `AttachGuest` checks the same rule (`unit_full`), so the server decides.

Units without a guest are allowed. The footer counts them, and they show "No guest yet" with an **Add** button on the [Guests tab](06-reservation-page.md#guests-tab) of the reservation page.

### Autocomplete

- Name, Phone and Email are autocompletes. The match list floats under the cell that is being typed in. Search starts after 2 characters, to `guests.search`, debounced and cached per query. It returns up to 8 guests of the property, then guests of the group's other properties for staff with `guests.manage` ([shared profiles](../11-guests/06-shared-profiles.md#finding-a-guest-of-another-property)). Merged and anonymized guests never show. Each result carries a `GuestProfileData` (date of birth, gender, nationality, language, address and the blacklist reason), so a pick needs no second request. The same data comes with the `guests.matches` results.
- Selecting a guest links the row to that `guest_id` and fills the fields, including the guest details.
- Typed changes to a linked guest update the profile on save, and the row says so. A guest nobody changed is only linked. The browser compares the row with the picked guest (`guestEdited`) and sends `update_profile`. See [No profile switch](../11-guests/06-shared-profiles.md#no-profile-switch).
- **Change guest** unlinks the guest, keeps the typed values and focuses Name.
- A blacklisted guest shows the reason as a warning. The booking is still allowed.
- With no guest picked, a new guest is created on save. The `DuplicateWarning` (`guests.matches`, `GuestMatcher`) shows under the fields with "Use existing" and "Create new anyway".
- **Nationality is required** for every guest row, the booker too, because foreign-only taxes (tourism tax) need it. A new guest, or a linked guest that staff changed, must pick one ("Pick the nationality."). A linked guest with none on file is refused with "This guest has no nationality. Pick one.", or, for staff without `guests.manage`, "Ask someone who can edit guests to add it." on the Name field. `StoreBookingRequest::checkNationality` checks it. An unknown guest id is left to `CreateBooking` (`guest_not_found`). A new guest row starts with the property's country as the nationality (`defaultNationalityCode`, from `properties.country_code`), so staff change it only for a foreign guest; a linked guest keeps the nationality on file. In the Nationality box the first match is highlighted as you type, so Enter picks it, and Enter never submits the form (`CountrySelect`).

### Guest details

Shown in the expanded part of the row, with no second toggle. Email and the personal fields share one grid of three columns from `lg` (`GuestDetailsFields` with `order="contact-first"`): Email, Date of birth, Gender, then Preferred language, Nationality and **IC / Passport number**; the address keeps its own layout below. The fields come from `GuestDetailsFields`, extracted from `guest-form.tsx` and used by both forms, so they cannot drift apart.

**ID (changed 11 Nov 2026):** a new guest's row has the IC / Passport field (`GuestIdentityFields`, the ID type inside the number box), for staff with `guests.manage` and `guests.view-documents` (`canAddIdentity`). Before, ID was only collected on the [registration card](../16-registration/04-signing-flow.md) at check-in. `StoreBookingRequest` takes `guests.*.identity_type`, `identity_number` (spaces and dashes removed, 4 to 40 characters, 12 digits for MyKad) and `identity_country_code`, and refuses an ID from staff without `guests.view-documents` ("You may not add an ID."). `CreateBooking` saves it as the new guest's first ID document through `CreateGuest`. A linked guest keeps the IDs on its profile, so an ID sent for it (for example after a MyKad scan) is ignored. The portal booking form shows the same field (`PortalIdField`).

### Permissions

`reservations.view` and `reservations.manage` come with the [reservation page](06-reservation-page.md#permissions) item, which ships first. The booking form needs `reservations.manage`.

| Permission      | Allows                                     |
| --------------- | ------------------------------------------ |
| `guests.view`   | Search and select existing guests          |
| `guests.manage` | Create a guest or update a guest's profile |

Without `guests.manage`, a row accepts only an existing guest, and typed changes are not sent. The page gets `canManageGuests`. `CreateBooking` does not check it: `StoreBookingRequest` does, and answers `guests.{i}.full_name` "Pick an existing guest." for a row that would create or update a guest.

## Comes later

| Feature                                | Module                                                                    |
| -------------------------------------- | ------------------------------------------------------------------------- |
| Edit notes on the reservation page     | Not planned yet                                                           |
| Database constraint on room and night  | [Room and bed assignment](../18-front-desk/02-room-and-bed-assignment.md) |
| Tax in the summary, MasterPays routing | [Folio](../13-folio/01-folios-and-lines.md)                               |
| Collect payment on a new booking       | [Payments and refunds](../14-payments/01-payments-and-refunds.md)         |
| Past stay and migrated stay modes      | [Past and migrated stays](12-past-and-migrated-stays.md)                  |

## Implementation

- Inertia `useForm` with a Form Request (`StoreBookingRequest`, shape only). No client-side validation library.
- `CreateBooking` (`app/Actions/Reservations/`) only runs other Actions in one transaction, so there is no god service. In order: `CreateGuest` or `UpdateGuest` for each guest tab (`BringGuestToProperty` for a guest of another stay of a trip), `CreateReservation` (which calls `AddUnit` for each line), `AttachGuest` for each unit with a guest, then `AssignRoom` or `AssignBed` for each unit with a pick. Any refusal rolls everything back, including new guests and the reference number, and names the line. `ReservationRefusals` turns the codes into inline errors.
- `NewReservationData` gains `notes`. `CreateReservation` writes it to `reservations.notes`.
- `AssignRoom` and `AssignBed` (whole stay) are new Actions, one concern each. Each logs `reservation.room_assigned` or `reservation.bed_assigned` with ids only. The Room & Rate editing around them stays in module 18.
- `FreeUnits` (`app/Services/Availability/`) lists the rooms or beds that are free on every night of a stay, from the same data as `AvailabilityService`. It reads only.
- Two JSON routes feed the form. **Quote** takes one line and returns the night breakdown, the total, restriction violations and the free unit count, all from `RateQuoteService`, `RestrictionCheck` and `AvailabilityService`. Commit 2 adds `add_ons` to the request (the same shape as `NewAddOnData`) and `addOnsTotal` to the answer, from the read-only `ChargeQuantityResolver`, so the rail never calculates a nightly or per-guest add-on in the browser. **Free units** takes a room type and dates and returns the pickable rooms or beds, and it is called only when a picker opens. The browser never calculates a price.
- After save, the form redirects to the reservation page with a toast that names the reference. This item shows **New ▾** on the Reservations list, for staff with `reservations.manage`.
- `FormActions` (`components/pms/form-actions.tsx`) is built with this page: a footer with an outline Cancel button (X icon) and the primary button (calendar-plus icon, a spinner while saving), on a muted background. It sticks to the bottom of the window by default; with `fixed` it is a plain row below the scroll region of a `fixed` page. The form uses the `use-unsaved-changes` guard when staff leave the page.
- `guests.search` and `GuestPicker` come from the [reservation page](06-reservation-page.md) item. This item adds the autocomplete field on the same route.
- The profile rules (name, phone checked against the property's country, email, date of birth and the rest) live in one class, `GuestProfileRules`, used by `GuestRequest` and `StoreBookingRequest`.
- Components: Base UI `Combobox` and `Collapsible`. The autocomplete field is `components/pms/guests/guest-autocomplete-field.tsx`. The guest details use `GuestDetailsFields`. `DuplicateWarning` gains **Use existing** (links the row to the match) and **Create new anyway** (hides the warning for the values typed; nothing is sent to the server). Form parts live in `components/pms/reservations/`.
- The page gets a query-count test with lazy loading prevented (see `.ai/rules/tests.md`).

## Saving and errors

- `GET reservations/new`, `GET reservations/walk-in` and `POST reservations` (`reservations.store`) are in `ReservationBookingController`. `new` and `walk-in` share one private render method.
- The page gets the lists it needs with the page, because they are bounded: room types and rate plans (`ReservationFormOptions::addUnit`), charge items, active RoomOnly discounts, the sources (`BookingSourceOptionData`: `{id, name, type, typeLabel, isActive}`, from `BookingSourceOptions::forBooking`), the billing modes, `autoAssignRooms`, the currency, `canOverrideRestrictions` and `today`, the business date, which is the default arrival. The prop is not named `businessDate`, because the app shell shares a prop of that name for the header indicator.
- `StoreBookingRequest` checks the shape and builds `NewBookingData`. It expands each line into units in the order `CreateReservation` adds them (a Bed line with N beds is N units), so the unit index of a pick is the running count. On the walk-in form every unit needs a room or bed pick, unless `auto_assign_rooms` is on. From commit 3 the request has a `guests` array: for each tab `guest_id`, the profile fields, `update_profile` and `stays_in` (the unit index, or empty for a booker who does not stay). The first tab is the booker. `toBookingData()` builds one `NewBookingGuestData` for each tab. `booker_guest_id`, which commit 2 used, is gone.
- A refusal comes back as errors keyed by position: `lines.{i}.room_type_id`, `lines.{i}.rate_plan_id`, `lines.{i}.child_ages`, `lines.{i}.room_id`, `lines.{i}.bed_ids.{n}` and so on, plus `arrival_date`, `departure_date`, `guests.{i}.guest_id`, `guests.{i}.full_name`, `guests.{i}.stays_in` and `form`. A guest refusal (`guest_not_found`, `already_attached`, `bed_unit_full`, `unit_not_found`, `guest_name_required`) names the tab through the guest index of the result; `bed_unit_full` and `already_attached` show on "Stays in". The key comes from `ReservationRefusals` (the field) and the line or unit index of the result. `restricted` shows the override reason field of the line for staff with `rates.override-restrictions`, and a `form` error for everyone else.
- A `restricted` or other line-level refusal never saves anything: `CreateBooking` rolls back.

## Build order

One checklist item per commit, in this order:

1. **Backend:** the `notes` column, `AssignRoom`, `AssignBed`, `FreeUnits`, the quote and free-units routes, and `CreateBooking`, with tests. No UI.
2. **The page, with the booker as an existing guest:** the three routes, `StoreBookingRequest`, Stay, Rooms and beds, Group, Extras, Notes, the summary rail, `FormActions`, `New ▾` and Walk-in, the quote with add-ons, and notes in the summary card of the reservation page. Guests are not on the page yet: the booker is picked with `GuestPicker`, and units get no guest. Until commit 3, a walk-in of a person who is not yet a guest cannot be booked, so commit 3 follows straight after.
3. **Guest tabs:** the Guests section with the autocomplete field, `DuplicateWarning`, create and update of guests, and "Stays in".

4. **Stay times:** the `arrival_time` and `departure_time` columns, backfilled from the property settings; `NewUnitData`, `NewBookingData`, `AddUnit` (copies the times from the first unit when none are given), `CreateReservation` and `StoreBookingRequest`; the `InputGroup` Stay layout; the times on the reservation page. The Add unit Sheet has no time fields.
5. **Guest table:** the Guests section becomes a table with collapsible rows and an Add guest footer, replacing the tabs. UI only: the request, error keys and Actions do not change.
6. **Tabs and group name:** Group name moves into Stay. Rooms and beds and Guests share the **Rooms & guests** tab, and Discounts, Add-ons and Notes get a tab each, in a `line` tab strip. UI only: the request, error keys and Actions do not change.
7. **Discounts and add-ons tables:** the Discounts and Add-ons tabs become tables (a flat add-ons table with a Line column). UI only: the request, error keys and Actions do not change.
8. **Fixed height:** the page uses the `fixed` layout variant (renamed from `grid-only`), with one scroll region and `FormActions` below it. UI only.
9. **Reservation mode:** the field after Departure switches between New booking and Walk-in with a partial visit that keeps the form. UI only.
10. **Booking sources:** the source select lists the property's booking sources, with the OTA and Company rules. See [Booking sources](11-booking-sources.md#build-order). Built.

## Build status

Built (commit 1, backend only): the `notes` column, `NewReservationData.notes`, `AssignRoom`, `AssignBed` and `AssignmentResult`, `FreeUnits` (with `unitsByRoom` and `blockedUnits` made public on `AvailabilityService`), `BookingQuote`, `reservations.quote` and `reservations.free-units` (`ReservationBookingController`), and `CreateBooking` with `NewBookingData`, `NewBookingGuestData`, `UnitPickData` and `BookingResult`. `ReservationRefusals` knows the new codes: `room_not_found`, `bed_not_found`, `room_not_free`, `bed_not_free`, `booker_required`, `guest_name_required` and `unit_not_found`. `CreateBooking` does not check `guests.manage`: the Form Request of the booking form does, when it builds the guest tabs. The page and the guest tabs were not built in commit 1.

The quote answers 200 even when the line cannot be priced: `errors` holds the refusal keyed by form field, as the Add unit Sheet uses it. It prices one bed for a Bed room type, and `lineTotal` is that times `beds`. The catalogue discount and price overrides are not in the preview.

Built (commit 2, the page): `reservations.new`, `reservations.walk-in` and `reservations.store` in `ReservationBookingController`; `StoreBookingRequest` (shape, walk-in picks, `toBookingData()` and `unitsPerLine()`) and `BookingErrorKeys`; the quote with `add_ons`, `override_total` and `addOnsTotal`; `ReservationFormOptions::roomDiscounts` and `fixedNights` on the rate plan options; `canManage` on the list and `notes` on `ReservationData`. The page is `pages/reservations/create.tsx` with `FormActions`, `MoneyInput`, `BookingLineRow`, `BookingUnitPicker`, `BookingQuoteCell`, `BookingExtrasSection`, `BookingSummaryRail` and `NewBookingMenu`, and the pure helpers in `booking-lines.ts`. The billing mode in the rail is a select, not radio buttons. A package line locks the departure for the whole form, because the dates are shared. The booker was picked with `GuestPicker` and units got no guest until commit 3.

Built (commit 3, guest tabs): the `guests` array on `StoreBookingRequest` (the tabs are put back in form order after validation, because the validated array lists a tab where its first present field appears), the `guests.manage` and "stays in" checks, `BookingErrorKeys` for guest refusals, `GuestProfileData` on the search and match results, `GuestProfileRules` (shared with `GuestRequest`), `GuestDetailsFields` (shared with the guest page, as `GuestPersonalFields` and `GuestAddressFields` there), the shared `useGuestSearch` hook, `GuestAutocompleteField`, `DuplicateWarning` with Use existing and Create new anyway, and `BookingGuestsSection` with the helpers in `booking-guests.ts`. A tab is a Base UI `TabsTrigger` with a separate remove button beside it, because a button cannot sit inside a trigger. The unit list for "Stays in" and the bed-unit rule (one guest) are shown in the browser and checked again by `AttachGuest`. Switching tabs resets the duplicate warning of the tab.

Built (commit 4, stay times): the `arrival_time` and `departure_time` columns on `reservation_units` (backfilled from `property_settings`), `NewUnitData.arrivalTime` and `departureTime`, `AddUnit` (explicit time, else the first unit of the reservation, else the property time), `arrival_time` and `departure_time` on `StoreBookingRequest` (optional `H:i`; a missing time takes the property time), the `checkInTime`, `checkOutTime` and `nowTime` page props, `StayDateTime` (`InputGroup` with `DatePicker` and a native time input) with the nights badge, and the times in the unit panel of the reservation page. The Add unit Sheet is unchanged and inherits.

Built (commit 5, guest table): `BookingGuestsSection` is a table with one collapsible `GuestRow` for each guest (a Base UI `Collapsible`; `Tabs` is no longer used here), a header row, and a footer with the count of units without a guest (`unitsWithoutGuest`) and **Add guest**. `GuestAutocompleteField` keeps the search state and passes its parts (Name with badges, Phone, Email, the guest card, the notes) to a render function, so the row puts Name and Phone in its cells and Email in the expanded part; the match list sits under the field being typed in. A row opens by itself when a field outside the main row has an error. `guestTabLabel` is now `guestLabel`, and the section takes `guests` instead of `tabs`. The request, error keys and Actions did not change.

Built (commit 6, tabs and group name): Group name is a Stay field after External reference (shown with 2 or more units), and the Group section is gone. Below Stay a `line` tab strip holds **Rooms & guests**, **Discounts**, **Add-ons** (with a count badge) and **Notes**. Every panel stays mounted (`keepMounted`), so the rate quotes and the rail keep their totals while another tab is open. `BookingExtrasSection` is split into `BookingDiscountsSection` and `BookingAddOnsSection`. `booking-tabs.ts` maps each error key to its tab (`errorTabs`), turns the tab red, and on a failed submit opens the first tab with an error (`firstErrorTab`). The request, error keys and Actions did not change.

**Added automatically.** Each new room on the form gets the active auto-add charge items in its Add-ons, from the form options (`AutoAddOns`), tagged **Added automatically** with **×** to remove. The request sends the kept ones as ordinary add-ons and the removed item ids as `declined_auto_add_ons`, which are logged. See [Add-ons](04-add-ons.md#added-automatically).

Built (commit 7, discounts and add-ons tables): `BookingDiscountsSection` is a table of one row for each line with the discount select and a folio note in the footer. `BookingAddOnsSection` is one flat table with the columns Line, Charge item, Quantity, Service date, Amount and remove, a count and an outline **Add add-on** button in the footer (it adds a row for the first line). The Line column moves an add-on to another line with `moveAddOn` in one change to `lines`, so neither line is left stale; with one line it is plain text. A line-level add-on error shows under the first add-on row of that line. The request, error keys and Actions did not change.

Built (commit 8, fixed height): the layout variant `grid-only` is renamed `fixed` (`PageLayoutVariant`, `AppSidebarLayout`, the rate calendar and its docs). `ReservationCreate.layout` returns `variant: 'fixed'`. The form is a flex column with one scroll region (`scroll-region`, `overflow-y-auto`) that holds the title row and the two columns, and `FormActions fixed` below it. The window does not scroll, the breadcrumb header stays on top and the footer is always visible. The rail's `sticky` works inside the scroll region.

Built (commit 9, reservation mode): a **Reservation mode** select after Departure (New booking or Walk-in, from `lg` a 12rem column). Picking the other mode calls `guard.visitWithout`, a new function of `useUnsavedChanges` that visits without the unsaved-changes dialog, as a partial visit (`only: isWalkIn, sources, nowTime`) with `preserveState` and `preserveScroll`. The page stays mounted, so the dates, lines and guests are kept; an effect on `isWalkIn` then sets the source (WalkIn, or the first offered source) and, for Walk-in, the arrival date and time. A test checks that the walk-in page answers the partial request with only those props.

Built (commit 10, booking sources): the form posts `booking_source_id`. `EnumSelect` takes an optional `group` on an option and shows a heading per group, so the Source select lists Direct, OTA and Company / Travel agent. `sourceSelectOptions` maps the options. A Company / Travel agent source adds "(required)" to Company, and the server enforces it (`company_id` "Select the company."). An OTA source shows a hint under External reference, which stays optional. A Company source without `company.view` is refused on `booking_source_id`. The mode switch sets the first offered source.

The lines are one table-like grid from `lg` (`BookingLinesHeader` and `LINE_COLUMNS` in `booking-line-row.tsx`): a header row, then one row per line with Room type, Rate plan, Room / Bed, Ad, Ch, Rate and remove. A dorm line shows the Beds count in the Room / Bed cell and the bed pickers on a second line; children's ages, quote errors and "Only N free" also go on a second line. Below `lg` the cells stack and show their labels.

## Lessons from wastays

- wastays only asked for child ages at per-guest hotels and fell back to a flat child price when they were missing, which overcharged infants and undercharged older children.
- The booking creation form was 335 lines of ERB plus a 761-line `booking_room_rows_controller.js`. `CreateManualBooking` (439 lines) mixed guest matching, rate override, prepayment and audit.
- wastays stored one `room_number` per booking. estatell stores the room per night, so a picked room fills every night.
- wastays asked for ID type and number at booking. estatell leaves ID to the registration card, so it does not store ID for guests who never arrive.
