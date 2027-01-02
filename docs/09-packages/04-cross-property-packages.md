# Cross-property packages

## Purpose

One package can stay at more than one lodge: for example 1 night at a city hotel, 2 nights at a partner lodge, then 2 nights at the selling lodge. The selling lodge holds the whole price and the folio. Each estatell lodge still runs its own stay (timeline, arrivals, housekeeping, meals, check-in, tourism tax) on its own reservation. Works for any property group, not one customer.

**Status: built** (2026-11-30, branch `feat/tanini-cross-property-packages`).

## Decisions

| Decision                  | Rule                                                                                                                                                                                                                                                                                                                                               |
| ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| One reservation per lodge | Every estatell stay is a real reservation at its own lodge, so property scoping never breaks. `package_stays` links them.                                                                                                                                                                                                                          |
| Revenue                   | 100% at the selling lodge. A partner lodge books its nights at 0.00 on a **complimentary** plan (`is_complimentary`): occupancy counts, ADR and revenue do not.                                                                                                                                                                                    |
| Fixed price               | The package price is the plan's price for `fixed_nights` from the itinerary's first day, however staff split the nights. Staff may change the total with a reason; it is logged.                                                                                                                                                                   |
| Third-party hotel         | An itinerary row only (hotel, dates, confirmation number, notes). No room, price, cost or occupancy.                                                                                                                                                                                                                                               |
| Selling lodge             | Always an estatell lodge, even when the first night is at a third-party hotel.                                                                                                                                                                                                                                                                     |
| Access                    | Booking needs `reservations.manage` at every estatell lodge of the itinerary. Access is never widened through the group.                                                                                                                                                                                                                           |
| Guests                    | Guests stay per lodge: a partner lodge gets its own copy of the booker and of the guests of each room it also has. In a group that shares guests, the copy is linked and has the ID documents, and a guest already linked there is used again. An edit reaches the linked guests. See [Shared guest profiles](../11-guests/06-shared-profiles.md). |
| Cancel or move            | Never automatic. The Cancel reservation dialog names the linked stays (with links) so staff cancel them there too. Moving dates stays manual.                                                                                                                                                                                                      |
| Tourism tax               | Each lodge collects RM 10 per room per night at its own check-in, on its own nights (the existing Collect at check-in tax works on 0.00 nights).                                                                                                                                                                                                   |
| Inter-lodge drive         | The lodge the guest leaves owns it: a Transfer out with mode **In package** on that lodge's reservation, set on its Transfers tab.                                                                                                                                                                                                                 |

## Data model

```
rate_plan_package_legs  id, property_id (seller), rate_plan_id (FK cascade), leg_order (unique per plan),
                        leg_property_id (nullable FK properties: null = third-party hotel),
                        partner_rate_plan_id (nullable FK rate_plans: set exactly when the stay is at another lodge),
                        default_nights (1–30), third_party_name (set exactly when leg_property_id is null)
package_stays           id, package_group_id (uuid = trips.id), selling_reservation_id, selling_property_id,
                        reservation_id (unique), property_id, role (PackageStayRole: seller, partner, stay), leg_order
trips                   id (uuid, the package_group_id), property_id (the trip lodge), lead_reservation_id (unique)
package_external_legs   id, property_id (seller), selling_reservation_id, leg_order, hotel_name,
                        arrival_date, departure_date (CHECK after arrival), confirmation_number, notes
```

`NewUnitData::$packageLeg` marks a unit of a package stay. `AddUnit` then accepts a stay the plan's quote refuses (2 nights of a 4-night package, or a complimentary plan with no rates) and spreads `overrideTotal` over its nights, as it does for channel bookings. Every other check (availability, restrictions, dates) still runs. Only `CreatePackageBooking` sets it.

## Settings

Settings › Rate plans › {package} › **Itinerary** (icon `Route`, after Activities). One row per stay: Stay at (this lodge, a group lodge the user has access to, or Third-party hotel), Partner plan (the lodge's active complimentary plans) or Hotel name, Nights. `SaveRatePlanPackageLegs` replaces the list and logs `rate_plan.package_legs_updated` when it changed. An empty list makes it a one-lodge package again.

Refused (error toast, nothing written): no stay or two at this lodge; a partner lodge twice; a lodge outside the group or one the user has no access to; a partner plan that is not an active complimentary plan of that lodge; an archived or non-package plan. A third-party row without a name fails validation.

## Booking

Reservations › **New ▾ › Package booking** (shown when a package has an itinerary). The page (`reservations/package`, `PackageBookingController`) lists the packages whose partner lodges the user can open (`PackageBookingOptions`). Picking one pre-fills the itinerary; staff set the first day, each stay's nights (each stay starts the day the one before it ends), the room type at each lodge, the hotel name and confirmation number, the rooms (adults and children's ages per room, the same at every lodge; in a dorm each guest takes a bed, a child a bed of its own, and a free infant shares an adult's bed). With more than one room, each room can take its own room type at each lodge (`rooms.{n}.room_types.{stay}`; empty is the stay's room type), so a group in Orang Utan and Gajah chalets is one package priced at the tier of the whole party. The quote reads each room's selling-lodge room type (`rooms.{n}.room_type_id`), the booker (an existing guest or a new one), the selling lodge's [package activities](03-package-activities.md), remarks and notes. With `company.view` the page also has the booking form's agent fields: Company (with the credit override), Billing (more than one room), who pays the taxes collected at check-in, Sales person and Market segment. A package limited to some companies is listed once one of them is picked (`PackageBookingOptionData.access`); a Company / Travel agent source needs a company. These go to the selling reservation only; partner stays are 0.00 and have no company. The page has the booking form's layout: sections on the left (Package, Agent and billing, Itinerary, Rooms, Booker, Activities, Remarks and notes, Package price) and a sticky **Summary** on the right (`PackageSummaryRail`). The summary lists the itinerary (Package price at the selling lodge, 0.00 at a partner, Itinerary only for a hotel), then the selling lodge's price room by room: each part (adults × price, each child by age group, the single supplement, beds; a free child shows "free"), the pax tier it was read from ("5 paying guests · 3–5 pax price"), Tax "from folio" and the total, with the Book button. The server works it out (`POST reservations/package/quote`: `PackagePriceQuote::breakdown()`, `RateQuoteService::packageBreakdown()`, `PackagePricing::parts()`, the same parts the quote adds up; `PackageQuoteData`). **Change the package price** asks for a new total and a reason; the summary then shows the sheet price struck through and the changed total.

`CreatePackageBooking` runs in one transaction:

1. Checks (the request, before the Action): a room holds no more adults or children than its room type at each lodge takes (`rooms.{n}.adults`, `rooms.{n}.children`; a dorm has no limit), and a room's own room type belongs to that lodge (`rooms.{n}.room_types.{stay}`), as on the booking form; the booking source rules. Then the Action: an active package of the lodge; exactly one stay here; stays in order with no overlap; each partner lodge in the group and in the itinerary, with a partner plan that is not archived; `reservations.manage` at each partner lodge; a hotel name for each third-party stay; a reason for a changed total.
2. Prices each selling line with `PackagePriceQuote` (every line with the whole party, so a [pax tier](02-package-prices.md#pax-tiers) counts every room), or shares the typed total over the lines in proportion.
3. Books the selling stay with `CreateBooking` (units `packageLeg`, reason "Package price" or the staff reason), then each partner stay with `CreateBooking` on its complimentary plan at 0.00, its first active Direct booking source, and the note "Part of package {ref} ({lodge})".
4. Writes `package_stays` (one group id) and `package_external_legs`, and logs `package.booked` on the selling reservation with `quoted_total`, `total`, `override_reason` and the partner reservation ids.

Any refusal rolls back every stay. `PackageBookingRefusals` keys the error by stay (`legs.{n}`), `rate_plan_id`, `override_reason`, `activities.{n}` or `form`.

| Route                                           | Name                          |
| ----------------------------------------------- | ----------------------------- |
| `GET /p/{property}/reservations/package`        | `reservations.package.create` |
| `POST /p/{property}/reservations/package/quote` | `reservations.package.quote`  |
| `POST /p/{property}/reservations/package`       | `reservations.package.store`  |

All need `reservations.manage` at the selling lodge (route middleware); the Action checks the partner lodges.

## Trips

Added 2026-12-15 (branch `feat/tanini-trip-booking`) for Tanini: guests mix a room-rate stay at one lodge with a package at another, in either order. The Package booking page became **New ▾ › Trip** (same route, `reservations/package`), offered when the lodge is in a group or a package has an itinerary (`offersTrips`).

| Decision                | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| What a trip is          | Stays at one or more lodges of the group, each a real reservation at its own lodge, linked by `package_stays` and one `trips` row.                                                                                                                                                                                                                                                                                                                                                                                                           |
| Trip lodge              | The lodge the trip is booked from. Its first stay is the **lead** reservation: it gets the booker, the company, the billing, the sales person and the market segment. Every other stay books with Master folio pays and its lodge's first Direct source. Refused without a stay at this lodge (`trip_lodge_missing`).                                                                                                                                                                                                                        |
| Paid stay               | A stay with its own `rate_plan_id` (role `stay`): any active, nightly, non-complimentary plan of its lodge, a package included (`stay_plan_invalid` otherwise). `CreateBooking` prices it as the booking form does. Revenue and taxes stay at its lodge (Tanini finance, 15 Dec 2026).                                                                                                                                                                                                                                                       |
| Change price            | A paid stay's row has **Change price**: a new total for the stay (all its rooms and beds) and a required reason (`legs.{n}.override_total`, `legs.{n}.override_reason`; `reason_required` on the stay otherwise). The total is shared equally over its rooms and beds, the odd cent to the first, and booked as each unit's override; the summary shows the lodge's price struck through. `trip.booked` / `package.booked` logs `changed_stays` (reservation id, total, reason).                                                             |
| Starting from a package | Optional. A package with an itinerary pre-fills the rows as before. Its own stay holds the package price, partner lodges book at 0.00, and the package is priced from its first non-paid stay. The page lists this lodge's packages, then those of each group lodge the user can book a trip at (an agent package by [Agent rates at another lodge](#agent-rates-at-another-lodge)), named "{package} ({lodge})". Such a package is priced by its own lodge's `reservations.package.quote`, and its suggested activities go on its own stay. |
| Rate plan of each stay  | Every stay of a package picks its rate plan (`withStayPlan`). A partner lodge is **Included in package** (0.00) or takes a plan of its own lodge, such as Base Rate: a paid stay on top of the package price, and the package is then priced from its own first stay. The package's own stay holds the package price, so another plan there (a TK or Civet package, a room rate) ends the package: **Start from** goes to No package and every partner lodge becomes a paid stay on its first plan.                                          |
| Dates                   | Chained from the first day, or **Custom dates**: each stay picks its own start and end in one calendar (`StayRangePicker`). Rows sort by arrival. A gap is allowed; an overlap is refused (`legs_overlap`).                                                                                                                                                                                                                                                                                                                                  |
| Availability            | The row's calendar strikes through nights with fewer free units of its room type than rooms in the booking, and the room type list shows "3 free" or "Sold out", from each lodge's `reservations.night-availability`. Each paid stay is priced on its row from its own lodge's `reservations.quote`, one call per room, or for a bed room type one call for the adults' beds and one per child's own bed (0 adults; the quote takes 0 adults with a child), as the server books it. Display only: `CreateBooking` checks again on save.      |
| One company             | Paid stays at more than one lodge need the same legal name, TIN and SST registration where a lodge has them set (`trip_suppliers_differ`), so one trip invoice can cover them. A lodge with none set is not compared.                                                                                                                                                                                                                                                                                                                        |
| Access                  | `reservations.manage` at every lodge of the trip (`TripLodges`), as for partner stays.                                                                                                                                                                                                                                                                                                                                                                                                                                                       |

The page gets `lodges` (`TripLodgeOptionData`, from `TripLodges::options`): this lodge first, then each group lodge the user can manage, with its room types and the plans a paid stay may use. `CreatePackageBooking` books the lead first, then the package seller, then the rest in order, and logs `trip.booked` (no package) or `package.booked` on the lead with `partner_reservation_ids` and `stay_reservation_ids`. The Package card on the reservation page is titled **Trip**; the reservations list names a trip without a package "Trip" and lists its other lodges.

| Route                                               | Name                              | Permission            |
| --------------------------------------------------- | --------------------------------- | --------------------- |
| `GET /p/{property}/reservations/night-availability` | `reservations.night-availability` | `reservations.manage` |

`from` up to `to` (at most 93 nights): room type id => date => free units (`AvailabilityService::nightsForRoomTypes`).

## Add stay to trip

**Add stay** on the Trip card, or More › **Add stay to trip** on a reservation in no trip (any live reservation of a lodge in a group, for a user with `reservations.manage`). The dialog (`AddTripStayDialog`) picks the lodge, rate plan, dates (one range picker) and one room type for every room, with the same free-room counts, sold-out nights and price as a Trip page row. It opens on the day the trip's last live stay ends, and flags dates that overlap a live stay. Its options load when it opens (`addTripStayOptions`, from `AddTripStayOptions`).

`AddTripStay` books the stay through `CreateBooking` with the reservation's live rooms (each with its adults and children; a bed room type books a bed for each guest). Dorm beds count as one party (`AddTripStayOptions::parties`): a family of 2 adults and a child in 3 beds gets one room for all three at a lodge that sells rooms, and 3 beds again in a dorm. A party with more adults or children than one room of the picked type takes is refused (`trip_room_too_small`), as on the Trip page, its guests (`TripGuests` and `BringGuestToProperty`, shared with `CreatePackageBooking`) and its remarks, and links it as a paid stay (`stay`). A reservation in no trip becomes the lead of a new trip, with its lodge as the trip lodge. A stay at the trip lodge gets the lead's company, billing, sales person and segment; at another lodge, Master folio pays on its first Direct source. Logs `trip.stay_added` on the lead. Refusals, nothing written: no live room (`reservation_not_live`), access, plan, overlap with a live stay or a third-party hotel, another company, no Direct source, and any `CreateBooking` refusal. They show at the top of the dialog.

| Route                                                      | Name                            |
| ---------------------------------------------------------- | ------------------------------- |
| `POST /p/{property}/reservations/{reservation}/trip/stays` | `reservations.trip.stays.store` |

The Trip card lists the stays by date.

## Agent rates at another lodge

A company belongs to one lodge, so an agent that sells two lodges has a record at each. A plan that is not open to everyone (a tour, a room plan or a package) is checked at its own lodge with that lodge's record of the trip's company (`TripCompanyRates`). The trip lodge still bills the agent, on the one invoice; the stay or day trip at the other lodge holds no company.

| The other lodge has                                                                                      | The agent may use there                                     |
| -------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- |
| A record with the same TIN or business registration number, or the same name with no number that differs | What that record may use at the front desk, with its market |
| No such record                                                                                           | All companies plans, with the market set at the trip lodge  |
| A Suspended record                                                                                       | Only plans open to everyone                                 |

- Numbers are compared without spaces, dashes and letter case; names without letter case and extra spaces. Two companies with the same name and different numbers are two companies.
- To open an Only these companies plan to an agent, add the agent at the plan's lodge and list it on the plan there.
- The New trip page lists the plans and tours open to the picked company. Add stay to trip and Add day trip list those open to the trip's company. The server checks again.
- `UpdateReservationCompany` on the lead refuses a new company while a live stay or day trip at another lodge uses a rate that company may not use (`company_trip_conflict`). Cancel it first.

## Day trips

A guest can take a [day tour](05-day-packages.md) at a lodge where they do not stay, on the same trip: 2 nights at Tanini Sepilok on Room Only, and TK07 at Tanini Kinabatangan. The day trip is an [event](../33-facilities/03-events-and-event-folios.md) (a non-room reservation) at the lodge that sells the tour, with `events.trip_id` set. Its folio, revenue and SST stay at that lodge, and the trip has one total.

| Item    | Rule                                                                                                                                                                                                                                                                                                                              |
| ------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Where   | **Add day trip** in the Day trips section of the New trip page, on the Trip card, and under More on a reservation in no trip. Offered at a lodge in a group when a lodge of the group has a tour (`DayTripOptions`).                                                                                                              |
| Sheet   | `BookTourSheet` with a Lodge field: the tour, date, session, party, price (that lodge's `tours.quote`), a changed price with its reason, and notes. The party starts as the booking's guests, the date as the day after arrival.                                                                                                  |
| Access  | `reservations.manage` here, and `events.manage` and `facilities.book` at the lodge that sells the tour, with its Facilities feature on.                                                                                                                                                                                           |
| Payer   | The lead's booker, brought to that lodge (`BringGuestToProperty`). At the trip lodge, the lead's company when it has one. An agent tour of another lodge is open to the lead's company as [Agent rates at another lodge](#agent-rates-at-another-lodge) says.                                                                     |
| Dates   | Any date. A day trip is taken during a stay, so it never counts as an overlap.                                                                                                                                                                                                                                                    |
| Money   | Its folio counts in the trip total, Pay the trip, the trip invoice, the agent's one AR invoice and the Invoice summary report.                                                                                                                                                                                                    |
| Invoice | The trip is not invoiced or billed to the agent while a tour is not charged yet (`day_trip_uncharged`): the night audit of its day charges it, or staff use Post now. A day trip left alone (every other stay and day trip cancelled) closes with an invoice number of its own, for a fee.                                        |
| Cancel  | On the Trip card (`CancelDayTrip`, `events.manage` at its lodge) or on the event page. The tour is cancelled and a posted charge reversed; the folio stays Open for a refund, and holds up the trip invoice only when something is on it. Cancelling a stay does not cancel the day trip; the Cancel reservation dialog names it. |

A trip always starts from a stay, so a guest who only takes a tour gets a non-room reservation with no trip. When the guest also stays at the tour's lodge, **Book tour** on that stay charges the stay's own folio.

`AddDayTrip` makes the event, books the tour (`BookTour`) and links it, in one transaction; `StartTrip` makes the trip of a reservation that has none. `CreatePackageBooking` calls it for each day trip after the stays, and a refused one books nothing (`day_trips.{n}`). Refusals: `reservation_not_live`, `day_trip_access_denied`, `trip_invoice_issued`, `trip_suppliers_differ` and every refusal of `BookTour`. Logs `trip.day_trip_added` on the lead and `trip.day_trip_cancelled`.

| Route                                                                         | Name                                 | Permission            |
| ----------------------------------------------------------------------------- | ------------------------------------ | --------------------- |
| `POST /p/{property}/reservations/{reservation}/trip/day-trips`                | `reservations.trip.day-trips.store`  | `reservations.manage` |
| `POST /p/{property}/reservations/{reservation}/trip/day-trips/{event}/cancel` | `reservations.trip.day-trips.cancel` | `reservations.manage` |

## Trip documents

The [booking summary](../12-reservations/08-booking-summary.md#rules) (the trip quotation) and the [confirmation letter](../12-reservations/17-confirmation-letter.md#blocks) of any reservation in a trip print the whole trip. `TripSummary` reads each stay's own `BookingSummary` at its lodge, so each lodge's charges and taxes stay its own, and a day trip's `EventBookingSummary` (printed with its tour, session and party), and sums the totals, payments and balance. The Stay on the booking summary covers the whole trip (`TripSummaryDocument::$stay`). A trip with a company at any stay prints no prices. The booking summary prints the [tax notes](../12-reservations/08-booking-summary.md#rules) of every stay once, under the totals block. Each lodge has its own charges table, and one [totals block](../12-reservations/08-booking-summary.md#totals-block) adds them up.

## Pay the trip

A reservation in a trip with another stay or a day trip shows the **trip total, paid, credits and balance due** on the Trip card (`tripMoney`, from each booking's own summary), and **Pay the trip** for a user with `payment.record` while a booking owes money. The Sheet takes one method of this lodge, the amount (the balance due to start), **Received on** (the business date to start), a reference and notes. **Record payment** on a folio of the trip offers the same payment as **Whole trip** ([Pay for](../14-payments/01-payments-and-refunds.md#pay-for)).

**Balance due** is what every booking still owes at its own lodge (`TripMoneyData::$amountToPay`), the amount that pays each one in full. Money on one booking does not pay another's, so a booking with more paid than charged is a **credit** row with its lodge and reference (`credits`): **To refund** when the booking is cancelled or completed, **In credit** on a live one (an advance, a deposit or an overpayment). Total less paid plus the credits is the balance due. Staff refund a credit on that booking's folio (Refund credit); nothing moves between lodges by itself, as each lodge holds its own cash. The money shows also when every other booking is cancelled, while one of them has an open folio that is not at 0 (`hasMoneyElsewhere`).

The guest's documents print the net of the whole trip (total less paid). It equals the balance due once the credits are refunded.

`PayTrip` records one Advance per stay and per day trip at its own lodge (`RecordPayment`), in one transaction, on the stay's Master folio, else its first live unit, and on a day trip's event folio. A stay with no live unit (checked out, or cancelled with a fee) takes it on its open unit folio that owes the most. The split (Tanini finance, 15 Dec 2026):

- Everything owed or more pays each booking's balance in full; anything above goes to the lead stay (the first live booking when the lead is cancelled).
- A **cancelled booking that still owes**, such as a cancellation fee, takes its share like any other. One that owes nothing is left out.
- A part payment is shared in proportion to each booking's balance, in cents rounded down; the cents left go to the lead, or to the largest balance when the lead owes nothing.
- Each lodge uses its own method of the same type and name, else its only active method of that type.
- Each share's key is derived from the form's key (UUID v5). A repeat records nothing twice and returns the first payments, even when the balances changed in between. A form first sent for the whole trip and then for this stay (or the other way round) also records once (`TripPostingKeys`), and the toast says what was recorded first.
- A **Fixed** surcharge is charged once for the whole payment: on the lead's share, or on the largest share when the lead takes none. A **Percent** surcharge follows each share.

**Preview:** before the user confirms, the form lists each booking with what it owes and its share, then the surcharge, its tax and the total to collect. Money above everything owed is named with the lodge that keeps it as credit. `TripPaymentPlanner` works out the shares, the methods and who charges a Fixed surcharge for both the preview (`TripPaymentQuote`) and `PayTrip`, so the two agree. A refusal shows as the preview's message, and the form cannot be sent. It also cannot be sent while a new amount or method waits for its preview. When the server gives no answer, the form says so and offers **Try again** (`PaymentQuoteError`, on the refund form too).

**Received on** is kept on every share. A day after this lodge's business date is refused. A lodge whose night audit is behind has not reached that day yet, so its share takes its own business date.

`TripShareSplit` does the split. It sees only what each booking owes, never a tax, a package or a lodge name.

**One receipt number (2026-12-31):** every share carries the same number, the next receipt number of the trip lodge, and `payments.trip_id`. The other lodges use no number of their own. Trip payments made before keep a number per lodge and no `trip_id`.

**One printed receipt:** opening the receipt of any share, at any lodge or on the guest page, gives the same PDF on the trip lodge's letterhead. In place of Reservation and Folio it shows **Trip** (the dates and the number of properties), then **This payment covers**: property, reservation (or the day trip's number), dates and amount for each share, then the surcharge and the total collected (`TripReceipt`, `ReceiptShare`). The booking summary, the trip invoice and the agent's AR invoice print the payment as one row (`DocumentPayment::mergeTripShares`). A document of one lodge alone prints that lodge's share.

Refusals, nothing written: not in a trip, no live booking and nothing owed (`trip_nothing_due`), no `payment.record` at a lodge (`trip_payment_access_denied`), no matching method at a lodge (`trip_method_missing`), and any `RecordPayment` refusal, named with its lodge. Logs `trip.paid` on the lead with each share. The toast names the receipt.

| Route                                                               | Name                               | Permission       |
| ------------------------------------------------------------------- | ---------------------------------- | ---------------- |
| `POST /p/{property}/reservations/{reservation}/trip/payments`       | `reservations.trip.payments.store` | `payment.record` |
| `POST /p/{property}/reservations/{reservation}/trip/payments/quote` | `reservations.trip.payments.quote` | `payment.record` |

The money routes of a trip (payments, [invoice](#trip-invoice) and [settle](#agent-trips)) need `reservations.view` and the permission listed, not `reservations.manage`, so the Finance role can use them.

## Refund or void a trip payment

A payment row whose payment has a `trip_id` is one share of a whole trip payment. **Refund** and **Void payment** on it cover the whole payment (`RefundTripPayment`), from a stay's folio and from a day trip's event folio. Payments made before 2026-12-31 have no `trip_id`, so each one is refunded or voided on its own.

| Action | Covers                                                                                                                                                                                                                                                                    |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Refund | **Whole trip payment** (the start) or **This stay only**, which is the normal [`RefundPayment`](../14-payments/01-payments-and-refunds.md#refundpayment) of this share. It starts on This stay only for a user who may not refund at every lodge that still holds a part. |
| Void   | Always the whole payment, because it has one receipt. Not offered once any share has a refund.                                                                                                                                                                            |

- **Split:** in proportion to what is left of each share, in cents rounded down. The cents left go to the lead, but no share gives back more than it has left (`TripShareSplit::capped`).
- **All or nothing:** one transaction. If one lodge refuses, nothing is saved at any lodge and the message names it.
- Each part posts on the share's own folio, at its own lodge and business date, to the share's own method. Another method follows the same rule as [Pay the trip](#pay-the-trip): each lodge's own method like it (`TripLodgeMethod`).
- A void needs every share posted on its own lodge's current business date. After one lodge's night audit, refund instead.
- The surcharge stays, as in any refund.
- Each part's key is derived from the form's key (UUID v5). A repeat refunds nothing twice and returns the first refunds, also when it is sent again with the other choice.
- **Preview:** the refund form lists each stay with what is left and its part, then the total. `TripRefundPlanner` works it out for both the preview and `RefundTripPayment`, so the two agree.
- **Refund credit** and the refunds at check-out stay at one stay.

Refusals, nothing written: no `payment.refund` at a lodge, or no `payment.refund-other-method` there for another method (`trip_refund_access_denied`), no matching method at a lodge (`trip_method_missing`), more than what is left of the whole payment (`refund_exceeds_payment`), and any `RefundPayment` refusal, named with its lodge. Logs `trip.refunded` or `trip.payment_voided` on the lead with each part, besides each lodge's own `payment.refunded` or `payment.voided`.

| Route                                                                                           | Name                                         | Permission       |
| ----------------------------------------------------------------------------------------------- | -------------------------------------------- | ---------------- |
| `POST /p/{property}/reservations/{reservation}/folios/{folio}/payments/{payment}/refunds/quote` | `reservations.folios.payments.refunds.quote` | `payment.refund` |

The refund and void themselves use the normal payment routes. The refund route takes `scope` (`whole_trip` or `this_stay`).

## Trip invoice

One tax invoice for a trip with another stay, from the trip lodge (Tanini, 15 Dec 2026: both lodges are one company).

| Item         | Rule                                                                                                                                                                                                                                    |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Lodge folios | A folio of a reservation in a trip with another live stay closes **without** an invoice number (`CloseFolio` asks `TripInvoicing::closesWithoutNumber`). A folio closed without a number is not sent to MyInvois on close.              |
| Issue        | **Issue trip invoice** on the Trip card (`folio.close` at the trip lodge), once every folio of the trip that is not Voided is closed (`trip_folios_open` names the open ones). Cancelled stays' folios are included, with their fees.   |
| Number       | One number from the trip lodge's Invoice series, on `trips.invoice_number`; `invoiced_at` is set while it is issued. Logs `trip.invoiced` on the lead.                                                                                  |
| PDF          | On the trip lodge's letterhead: Bill to from the lead's folio and the whole trip's dates, then each folio under "Lodge · reference · dates" with its lines and taxes as on a folio invoice, one Trip total, every payment, the balance. |
| Reopen       | Reopening a folio of an invoiced trip is refused (`trip_invoice_issued`). **Reopen** on the Trip card (`folio.reopen` at the trip lodge) clears `invoiced_at` and keeps the number, so issuing again uses it, as a folio keeps its own. |
| Add stay     | Refused once the trip invoice is issued (`trip_invoice_issued`); the menu item and the card button are hidden.                                                                                                                          |

| Route                                                        | Name                               | Permission            |
| ------------------------------------------------------------ | ---------------------------------- | --------------------- |
| `POST /p/{property}/reservations/{reservation}/trip/invoice` | `reservations.trip.invoice.store`  | `folio.close`         |
| `POST .../trip/invoice/reopen`                               | `reservations.trip.invoice.reopen` | `folio.reopen`        |
| `GET .../trip/invoice`                                       | `reservations.trip.invoice.show`   | `folio.print-voucher` |

E-invoicing stays with each lodge's folios: a trip folio goes into its lodge's monthly consolidated e-invoice under its folio number. Sending the trip invoice itself to MyInvois, for a buyer with a tax number, is not built.

## Agent trips

A trip whose lead reservation has an open folio paid by a company (`billsAgent`) is billed to the agent on **one AR invoice** from the trip lodge (user, 15 Dec 2026), instead of a trip invoice. **Settle trip to City ledger** on the Trip card (`city-ledger.invoice` at the trip lodge, `folio.close` at each other lodge), after the last check-out. `SettleTripToCityLedger` does it in one transaction:

1. Each other stay's open **Master** folio, and each day trip's folio, moves its balance to the lead's company folio with a pair of **Trip settlement** payment lines (system code `trip_settlement`, `TRIP_SETTLEMENT`): `-balance` "To {trip lodge} · {lead}" on it, `+balance` "{lodge} · {stay} · {dates}" on the lead's folio, on each lodge's own business date, one `transfer_group_id`, keys `trip-settlement:{folio id}:{n}:out` and `:in`. It then closes without a number. Revenue and taxes stay on each lodge's folio.
2. Every other open folio of the trip must have a balance of 0 and closes (`trip_folios_open` names the others). A Master folio in credit is refused (`trip_folio_in_credit`).
3. The trip takes its number from the trip lodge's Invoice series (kept from an earlier issue) and is marked invoiced.
4. `SettleToCityLedger` settles the lead's folio, now the trip total, to the agent. The AR invoice takes the trip's number; `trips.ar_invoice_id` points to it. Logs `trip.settled`.

A refusal of any folio step (a unit still in-house, scheduled charges, direct billing off for the agent) rolls back every line and names the lodge and folio. Afterwards:

| Item           | Rule                                                                                                                                                                                                                                                                    |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AR invoice PDF | Prints each lodge's folio under "Lodge · reference · dates", as the trip invoice does, then the guests' own payments and the amount due.                                                                                                                                |
| Documents      | A Trip settlement line counts as billed (`FolioPaymentRows`, `DocumentPayment::BILLING_TRIP_SETTLEMENT`). The trip invoice and the trip summary leave the pairs out, since they cancel out across the trip.                                                             |
| Reopen         | Refused while the AR invoice is not Void (`trip_has_ar_invoice`): issue a credit note, as for a folio with an AR invoice.                                                                                                                                               |
| Accounting     | Each lodge maps **Trip settlement** to an inter-lodge account (the mapping page says so). The other lodge debits it ("Due from" the trip lodge); the trip lodge credits it ("Due to" the other lodge) and debits City ledger for the trip total. Both journals balance. |
| Payments       | The agent pays the one AR invoice at the trip lodge. Each payment matched to it is split over the lodges, one receipt for all of it. See [AR payments](../15-city-ledger/03-ar-payments.md#agent-trips).                                                                |
| E-invoice      | Each lodge's revenue is reported once: the lead's folio by the AR invoice's e-invoice, the other lodges' folios in their monthly consolidated e-invoice. One e-invoice for the whole trip is not built.                                                                 |

| Route                                                       | Name                       | Permission            |
| ----------------------------------------------------------- | -------------------------- | --------------------- |
| `POST /p/{property}/reservations/{reservation}/trip/settle` | `reservations.trip.settle` | `city-ledger.invoice` |

## Reservation page

A **Package** card above the summary (`ReservationPackage`, `ReservationPackageData`) lists every stay in order with its dates, the lodge's reference (a link when the user can open that lodge) or the hotel's confirmation number. A live stay whose nights overlap another live stay's (a lodge's or a third-party hotel's) shows **Dates overlap another stay in this package** (`overlaps`). Moving one lodge's stay does not move the others, so this tells staff to fix the itinerary; nothing is refused. A cancelled stay is left out. The Cancel reservation dialog lists the linked live stays.

The units tab leaves out the price override the package set at booking: a partner stay's 0.00, and the seller's package price unless staff changed it with a reason when booking (`package.booked` keeps that reason, and the note shows it). A later Change price always shows (`ReservationPackage::pricedAtBooking`).

**Cancel** on a partner stay (shown when the user can open that lodge, `canCancel`) asks to confirm, then `CancelLinkedPackageStay` cancels its Confirmed units through `CancelUnits` with Do not charge, and logs `package.linked_stay_cancelled` on the reservation it was started from. Refused with an error toast: a stay of another package, the selling stay (`package_stay_not_partner`), no `reservations.manage` at that lodge, nothing left to cancel, or that lodge has no cancellation policy. Route: `POST /p/{property}/reservations/{reservation}/package/cancel-linked` (`reservations.package.cancel-linked`, `can:reservations.manage`).

## Reservations list

Every row and card of a package's reservation shows a **Package** badge, the package name and one line, so staff know without opening it (`ReservationPackageTags`, `ReservationPackageTagData`, `ReservationPackageLine`). The name is the package plan of the selling reservation, because a partner stay is booked on its lodge's complimentary plan.

| Reservation  | Line                                                                           | Example                                           |
| ------------ | ------------------------------------------------------------------------------ | ------------------------------------------------- |
| Partner stay | Where the room is billed                                                       | Room billed at Tanini Kinabatangan · TAK-26100005 |
| Seller       | The package's other stays in itinerary order, cancelled partner stays left out | Also at Sandakan city hotel, Tanini Sepilok       |

Only bookings made on the Package booking page have it: a package plan booked on the normal booking form has no `package_stays` row.

## Reports

| Report                                        | Selling lodge                                                                     | Partner lodge                                      |
| --------------------------------------------- | --------------------------------------------------------------------------------- | -------------------------------------------------- |
| Revenue (by code)                             | Room and each inclusion on its own code                                           | Nothing                                            |
| Occupancy, night audit, dashboard Performance | Room revenue; ADR over paid rooms                                                 | Counted as sold; out of ADR (`complimentary_sold`) |
| History and forecast                          | Room charges                                                                      | Complimentary column; out of ADR                   |
| Booking performance                           | Revenue is the room part (inclusions taken out); Rate plan tab shows each package | Room nights only; out of ADR                       |

The seller's nights carry the whole package price, partner and third-party nights included, so its ADR on those nights is high.

## Demo

`DemoPackageSeeder` sets this up on the Demo group: Boreno Hotel (partner) gets a complimentary **Package stay** plan; Kopi Lane Hostel (seller) gets **5D4N City, Hills & Rainforest** with its itinerary and activities, and two package bookings by Melissa Tan. Run it after the other demo seeders; it refuses production.

On the booking page a room type sold by the bed books one bed for each adult (`PackageLineInputData::forRoom`).

## Not built yet

Trip work still to come (plan: `Jesselton-Pixel/docs/estatell/tanini/2026-12-14-package-extra-stays-build-plan.md`):

- Sending the trip invoice to MyInvois for a buyer with a tax number; today each lodge's folio goes into its monthly consolidated e-invoice.
- One e-invoice for a whole agent trip; today the AR invoice's e-invoice covers the trip lodge's lines.
- The inter-lodge account names for Trip settlement: confirm with Tanini's accountant before go-live.

Packages:

- Package activities at a partner lodge (activities need a package plan, and partner stays use a complimentary plan).
- Transfers pre-filled from the package; the inter-lodge drive is set on the leaving lodge's Transfers tab.
