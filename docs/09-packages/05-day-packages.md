# Day packages (tours)

## Purpose

Sell a day tour (Tanini's TK04, TK06, TK07, TK08) at its price sheet: adult, child and infant prices by pax tier, a single supplement, published and agent rates. A tour is booked for people who are not staying (a [non-room reservation](../33-facilities/03-events-and-event-folios.md)) or for a staying guest (their reservation), and takes places on a boat or van.

## Decisions (2 Dec 2026)

| Question                          | Decision                                                                                                                                       |
| --------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Where a tour is booked            | Both: a non-room reservation (walk-ins, agents) and a guest's reservation.                                                                     |
| Places                            | A tour holds a place for every guest on its day package's facility (the boat or van), so the run sheet shows it and a full session refuses it. |
| TK05 (its only night at Selingan) | A day package whose itinerary lists the third-party stay.                                                                                      |
| Cancelling                        | The property's cancellation policy, by hand for now: Cancel reverses a posted tour; staff post a fee when one is due.                          |

## Data model

```
rate_plans          fixed_nights 0 (BETWEEN 0 AND 30) = a day package
                    tour_facility_id (nullable, facilities, null on delete): only on a day package (CHECK)
package_prices      room_type_id nullable: a day package's rows have none
facility_bookings   tour_rate_plan_id (nullable, rate_plans, restrict), tour_adults (nullable)
                    CHECK a tour has adults, a price, and is neither private nor in a package
facility_booking_children
                    id, facility_booking_id (cascade), age (0–17), timestamps
```

A day package is a package plan, so it keeps everything packages have: pax tiers, child amounts per tier, a Free or priced infant, the single supplement (waived when a child older than the infant band comes, see [Single supplement](../08-rates/03-pricing-strategies.md#single-supplement)), published and agent plans with company access, derived promo plans.

## Settings

- **New plan:** Package with **Nights** 0 ("0 is a day tour").
- **Details:** **Tour facility** (only at 0 nights): the facility whose places a tour takes. Extra nights fields are hidden.
- **Pricing:** one group of rows with no room type ("Tour"); `PackagePricingRequest` refuses a room type on a day package, `SavePackagePricing` too.
- **Itinerary:** third-party stays only (TK05's Selingan night); no lodge stay (`SaveRatePlanPackageLegs`).
- Day packages are not stays: `RatePlan::scopeForStays()` (and `nightly()`) leaves them out of the booking form, the package booking page, the booking website, the agent portal, the kiosk and the channels.

## Price

`PackagePriceQuote::dayTour()` prices the party on the tour date with an unsaved room type, so `PackagePricing::priceRow()` reads the rows with no room type. The parts are the same as a package's (`PackagePricing::parts()`): adults × price, each child, the single supplement. No row for the date or party: refused.

## Book a tour

**Book tour** on the event's Bookings tab and the reservation's Activities & facilities tab (`BookTourSheet`), shown with `facilities.book` when a day package with an active facility is open to the payer (`TourOptions`: the event's payer company, or the reservation's company, as `CompanyRateAccess::deskAllows()`).

- Fields: Tour, Date, Session (the facility's sessions), Adults, Children (a number, then one required age field for each child), Charge to (reservation), Change the price (total and reason), Notes. A tour with a third-party stay says so and asks for the hotel's confirmation number in Notes.
- Price: `POST tours/quote` (`tours.quote`) answers `PackageQuoteData`: each part, the paying guests, the total. The browser calculates nothing. A refused age, date or number of adults shows under its field. **Book tour** stays off until the price of the current tour, date and party is in.
- On an event, Date takes the days of the event only.
- Save: `POST tours` (`tours.store`, `TourController`, `TourRequest`) → `BookTour`.

`BookTour` (`forEvent`, `forReservation`) refuses, writing nothing: not an active day package (`tour_not_found`), no facility (`tour_facility_missing`), an agent package the payer may not use (`tour_not_for_company`), no price for the date or party (`tour_price_missing`), a changed price with no reason (`tour_reason_required`), and every refusal of `BookFacility` (`facility_full`, a closed folio, a reservation not live). It books a facility booking on the package's facility: `quantity` = every guest (places), `unit_amount` = the tour's price, the day package, the adults and each child's age. A changed price is logged (`facility_bookings.tour_price_changed`, with the sheet price and the reason).

### Book a tour for a walk-in

> **Built** 2026-12-31. Asked for by Tanini: staff could not book TK04, TK06 or TK07 from the Activity Calendar.

A guest who is not staying books a tour in one save, as a [walk-in activity](../33-facilities/04-facility-bookings.md#walk-in) does. `POST tours/walk-in` (`tours.walk-in`, `TourController::storeWalkIn`, `WalkInTourRequest`) → `BookWalkInTour`: a **Confirmed** non-room reservation named after the guest on the tour date, its folio, and the tour through `BookTour::forEvent()`. A refusal rolls everything back, the reservation number included.

| Who pays                          | Payer of the reservation and folio | Guest profile | Phone                                      |
| --------------------------------- | ---------------------------------- | ------------- | ------------------------------------------ |
| The guest (no `company_id`)       | The new guest                      | Made          | On the guest                               |
| A company or agent (`company_id`) | The company                        | Not made      | In the reservation's Notes: "Guest phone:" |

- A reservation has one payer (`events_payer_check`), so an agent's walk-in keeps the guest's name only as the reservation's name.
- With an agent, agent-only tours and their prices work, as `CompanyRateAccess::deskAllows()` checks the payer.
- It needs `facilities.book`, `events.manage` and `guests.manage`. `company_id` also needs `company.view` and an Active company of the property.

### From the Activity Calendar and the Timeline

The [Book flow](../33-facilities/05-timeline-and-report.md#book-from-the-timeline) starts with **What to book**: One activity (picked first) or Day tour. **Next** opens the Book tour Sheet with the date and a card that names who it is for, with **Change**. The price is the last block, with **Change the price** inside it.

- What to book shows only when a day tour runs on the facility the flow started from, or on any facility when it started from **+ Book**.
- Started from a session, the Sheet offers only the tours of that facility and picks that session.
- A walk-in's day tour also asks for **Company or agent** (optional, with `company.view`).
- A payer with no tour stays on the For step: "No day tour is open to this payer."
- Calendar cards keep the facility's name, because several tours can share one session.

### Tours by payer

The Book flow of the Activity Calendar and the Timeline asks which tours the payer may book (`TourOptions::for()`), so an agent-only tour shows only for its agent.

| For         | Route                                              | Payer                                            |
| ----------- | -------------------------------------------------- | ------------------------------------------------ |
| Reservation | `GET facility-bookings/owners/reservations/{id}`   | The reservation's company                        |
| Event       | `GET facility-bookings/owners/events/{id}`         | The event's payer company                        |
| Walk-in     | `GET facility-bookings/owners/walk-in?company_id=` | The company picked, or the guest with no company |

- The walk-in answer also has `companies`, the Active companies that can pay (empty without `company.view`).
- Both pages send `tourFacilityIds` (`TourOptions::facilityIds()`): the active facilities with a day tour, whoever may book it. It is empty without `facilities.book`.
  A guest who stays only at another lodge of the group takes the tour as a [day trip](04-cross-property-packages.md#day-trips) of their trip.

## Price parts

A tour can have [price parts](06-price-parts.md), such as park fees, each with its own tax.

## Posting and lists

A tour is a facility booking, so posting, Post now, the night audit, cancelling and the run sheet are those of [facility bookings](../33-facilities/04-facility-bookings.md). It is charged once: `FacilityBookingCharge` uses quantity 1 and the description "{tour} · {from}–{to} · 2 adults, 1 child", on the facility's transaction code, with its taxes. The booking rows show the tour name with "Tour · {facility}", the tour's price, and no Edit (cancel and book again).

## Not built yet

- Meal parts of a tour on their own codes, and tour meals in the kitchen's meal counts: the whole price posts on the facility's code.
- A tour line on the New event page itself: book the event, then Book tour on its Bookings tab.
- Cancellation fees by rule (the property's policy is applied by hand).
