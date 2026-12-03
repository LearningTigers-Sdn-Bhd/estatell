# Cross-property packages

## Purpose

One package can stay at more than one lodge: for example 1 night at a city hotel, 2 nights at a partner lodge, then 2 nights at the selling lodge. The selling lodge holds the whole price and the folio. Each estatell lodge still runs its own stay (timeline, arrivals, housekeeping, meals, check-in, tourism tax) on its own reservation. Works for any property group, not one customer.

**Status: built** (2026-11-30, branch `feat/tanini-cross-property-packages`).

## Decisions

| Decision                  | Rule                                                                                                                                                                             |
| ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| One reservation per lodge | Every estatell stay is a real reservation at its own lodge, so property scoping never breaks. `package_stays` links them.                                                        |
| Revenue                   | 100% at the selling lodge. A partner lodge books its nights at 0.00 on a **complimentary** plan (`is_complimentary`): occupancy counts, ADR and revenue do not.                  |
| Fixed price               | The package price is the plan's price for `fixed_nights` from the itinerary's first day, however staff split the nights. Staff may change the total with a reason; it is logged. |
| Third-party hotel         | An itinerary row only (hotel, dates, confirmation number, notes). No room, price, cost or occupancy.                                                                             |
| Selling lodge             | Always an estatell lodge, even when the first night is at a third-party hotel.                                                                                                   |
| Access                    | Booking needs `reservations.manage` at every estatell lodge of the itinerary. Access is never widened through the group.                                                         |
| Guests                    | Guests stay per lodge: a partner lodge gets its own copy of the booker and of the guests of each room it also has.                                                               |
| Cancel or move            | Never automatic. The Cancel reservation dialog names the linked stays (with links) so staff cancel them there too. Moving dates stays manual.                                    |
| Tourism tax               | Each lodge collects RM 10 per room per night at its own check-in, on its own nights (the existing Collect at check-in tax works on 0.00 nights).                                 |
| Inter-lodge drive         | The lodge the guest leaves owns it: a Transfer out with mode **In package** on that lodge's reservation, set on its Transfers tab.                                               |

## Data model

```
rate_plan_package_legs  id, property_id (seller), rate_plan_id (FK cascade), leg_order (unique per plan),
                        leg_property_id (nullable FK properties: null = third-party hotel),
                        partner_rate_plan_id (nullable FK rate_plans: set exactly when the stay is at another lodge),
                        default_nights (1–30), third_party_name (set exactly when leg_property_id is null)
package_stays           id, package_group_id (uuid), selling_reservation_id, selling_property_id,
                        reservation_id (unique), property_id, role (PackageStayRole: seller, partner), leg_order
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

- Package activities at a partner lodge (activities need a package plan, and partner stays use a complimentary plan).
- Transfers pre-filled from the package; the inter-lodge drive is set on the leaving lodge's Transfers tab.
