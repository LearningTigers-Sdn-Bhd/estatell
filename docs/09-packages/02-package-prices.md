# Package prices

## Purpose

Let staff set "RM600 for 3D2N" as one price per stay, based on arrival date.

## Data model

```
rate_plans                   fixed_nights (1 to 30), package_unit (PackageUnit)
                             both set on a package, both null on every other plan
                             extra_night_rate_plan_id, extra_bed_night_rate_plan_id (nullable, rate_plans), drop_out_pricing (PackageDropOutPricing,
                             null keeps the price): package only
package_prices               id, rate_plan_id, room_type_id, arrival_from, arrival_to,
                             min_pax, max_pax (nullable, 1–99, min ≤ max), amount
package_price_child_amounts  id, package_price_id (FK cascade), property_age_group_id (FK cascade),
                             amount (≥ 0), unique (package_price_id, property_age_group_id)
rate_plan_arrival_weekdays   id, rate_plan_id, weekday (Weekday)
                             unique (rate_plan_id, weekday)
```

There is no `is_package` column. `pricing_basis = Package` already says it. A database CHECK ties `fixed_nights` and `package_unit` to the Package basis.

## Enums

- `PackageUnit`: PerGuest, PerRoom. Set when the plan is created.
- `PackageDropOutPricing`: KeepPrice, Reprice. See [Party changes](#party-changes).
- `Weekday`: Monday to Sunday, with `label()`, `shortLabel()`, `isoNumber()` and `options()`.

## Why per stay

Package prices depend on the arrival date. A Friday arrival should cost one price, not Friday rate + Saturday rate.

## Meaning of `amount`

- `PackageUnit::PerGuest`: price per adult per stay. Children use the plan's child prices (the Children tab shows for these plans). A Bed room type counts one guest per bed. One adult in a room adds the plan's `single_supplement` once for the stay, unless a child older than the infant band shares the room ([Single supplement](../08-rates/03-pricing-strategies.md#single-supplement)); not on a Bed room type. The Details tab shows it as **Single supplement**, per stay.
- `PackageUnit::PerRoom`: price per room per stay, plus `extra_adult_amount` and `extra_child_amount` **per stay** for guests above the room type's `base_occupancy`. The Details tab shows both fields for these plans.

## Rules

- Applies to plans with `pricing_basis = Package`. `fixed_nights` is the stay length in nights, from 1 to 30.
- Rows exist only for a plan and room type pair linked in `rate_plan_room_types`. A Package plan can link Room and Bed room types.
- Arrival periods of one room type never overlap for the same paying guests. Both ends count, so a period cannot start on the day another ends. Two rows may share dates when their pax ranges do not overlap (see [Pax tiers](#pax-tiers)). The Form Request and the Action both check this. There is no database exclusion constraint.
- Different room types can use the same dates.
- The booking form locks departure = arrival + `fixed_nights`.
- `rate_plan_arrival_weekdays` limits arrival days. No rows means any day. Saving all seven weekdays stores none. At least one weekday must be ticked.
- Stop-sell and closed-to-arrival still come from `rates`.
- `PackagePricing` splits the total across nights so each night covers its inclusions (see [Package nights and inclusions](../08-rates/03-pricing-strategies.md#package-nights-and-inclusions)). A Fixed child price is an amount for the stay.
- A stay price below its inclusions is refused at quote: "The package price is less than its inclusions."

## Pax tiers

Price sheets often price a package by the size of the group ("2 pax", "3–5 pax", "6–8 pax") and give each tier its own child prices (Tanini TK sheet, 2027–2028).

- A row has an optional pax range (`min_pax`, `max_pax`; empty is open). The quote uses the row whose arrival period holds the arrival **and** whose range holds the party's **paying guests**. No row → `package_price_missing`.
- **Paying guests** = every adult (a dorm bed counts as one) + every child whose age group the plan does not price Free. An infant the plan lets stay free does not count; an infant with a price does.
- The party is the **whole booking on the plan**, over all its rooms: `CreateReservation` and the booking form quote (`party`) pass it, and the package booking page prices every room with it. Change guests prices the whole booking too (see [Party changes](#party-changes)). Reinstate prices a unit with its own guests.
- A row's **child amount** for an age group (`package_price_child_amounts`) is that child's price for the stay and wins over the plan's child price. A group with no row amount uses the plan's child price. This also gives a different child price per room type (Civet sheet).
- A package that follows another reads the parent's rows, tiers and child amounts.
- The rate calendar and the derivation preview show the row for the fewest guests. Channels price each occupancy (one room of that many adults) from the row whose range holds it.

## Built first slice

Staff with `settings.manage` use the Pricing tab of a package plan (`settings.rate-plans.pricing.edit`, `settings.rate-plans.pricing.package.update`). `SavePackagePricing` in `app/Actions/Rates/` replaces the prices and the weekdays in one transaction. Price rows with an `id` are updated, new rows are added and rows left out are removed.

- **Refused:** an archived plan, a plan that is not a package, a price `id` from another plan, a room type the plan does not sell, and overlapping periods. A save that changes nothing is not logged.
- **Quotes:** `PackagePricing` prices the stay, see [Pricing strategies](../08-rates/03-pricing-strategies.md). The quote is refused when the nights are not `fixed_nights`, no period holds the arrival date, or the stay price is less than the inclusions.
- **Arrival weekdays:** `RestrictionCheck` reports an arrival on a day that is not allowed. The quote does not check it.
- **Booking form:** departure is locked to arrival + `fixed_nights`.
- **Other endpoints:** the nightly pricing form is closed to Package plans. Dates and guests change as in [Changes after booking](#changes-after-booking). Derivation is open to a package only as a percent of a package parent with the same unit and nights.

## Changes after booking

A package is a fixed price. Changes are subject to availability, and unused nights are not refunded (Tanini's terms). Two settings on the package's Details tab (`rate_plans.extra_night_rate_plan_id`, `rate_plans.drop_out_pricing`) cover what changes the price.

### Dates

`ChangeUnitDates` (Change dates, Extend stay, Early check-out, Move) prices a package unit with `PackageStayDates`. The preview of the Change dates Dialog uses the same service.

| Change                                 | Price                                                                                                                                                                                                                 |
| -------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Move a Confirmed unit to other dates   | The package nights carry their prices to the new dates, in order.                                                                                                                                                     |
| Shorten a Confirmed unit               | The whole package price stays, spread over the nights left in the same proportions.                                                                                                                                   |
| Leave early (Checked-in)               | Early departure: the unused package nights are the fee, whatever the early departure policy says (`PolicyChargeCalculator`). Do not charge, with a reason, waives it (resort fault).                                  |
| Add nights (Extend, a later departure) | Nights beyond the package are priced on the **Extra nights** plan (a dorm bed: **Extra nights for dorm beds**) and carry its rate plan, so they post its inclusions. With no such plan: `package_extra_plan_missing`. |

Nights beyond the package that are not used go with no fee. A guest who arrived earlier (`ArrivedEarlier`) is not offered on a package: the arrival in the past is refused.

### Party changes

Change guests on a package unit (`UnitPartyChangePreview`, `PackagePartyPrice`):

1. The package is priced for the whole booking (every unit on the plan, so the pax tier counts every room) from the package's first day (the earliest stay of the package, or the unit's arrival), with the old party and the new one.
2. A higher price is always charged: an added guest pays their price at the booking's new tier.
3. A lower price (guests dropped out) applies only when **When guests drop out** is **Price the guests left at their tier** (`PackageDropOutPricing::Reprice`). The default, **Keep the price (no refund)**, keeps the booked price.
4. The difference goes on the unit's package nights not charged yet, in proportion to their prices; they stay prices set by hand. Nights beyond the package (on an Extra nights plan) are quoted again on that plan for the new party, like any night. Every package night charged: `package_nights_charged` (post the difference as a charge). A party the package has no price for: `package_price_missing`.

A partner lodge's stay is on its complimentary plan, so its guests change there as on any booking, at 0.00.

## Derived packages

A package can follow another package of the same charged unit and the same nights, with a percent. The child has no `package_prices` of its own. `RateQuoteService` prices the stay from the parent's periods, child prices and extra guest amounts, then adjusts each night. The child's nights and unit are copied from the parent and locked. The child keeps its own room types, arrival weekdays and inclusions. See [Derived rate plans](../08-rates/04-derived-rate-plans.md#derived-packages).

## Edge cases

| Case                       | Behaviour                                                                                    |
| -------------------------- | -------------------------------------------------------------------------------------------- |
| Guest extends by one night | The extra night uses the package's Extra nights plan on its `unit_nights.rate_plan_id`       |
| Guest leaves early         | The unused package nights are the early departure fee (no refund); staff may waive it        |
| Package price edited       | Existing bookings keep their stored nightly amounts                                          |
| Inclusions edited          | Existing bookings keep their stored nightly amounts. A new quote fits the new inclusions     |
| `fixed_nights` edited      | Existing bookings keep their stored nights. Refused while an active package follows the plan |

## Example

Island Escape 3D2N, arrival 1-30 Jun: RM600 per adult. 2 adults + 1 child aged 8 (50%) = RM1,500, stored as RM750 + RM750 when the plan has no inclusions.

## UI

- **New plan:** choosing Package in the new plan Sheet adds Nights and Charged (per guest or per room).
- **Pricing tab:** a package plan shows an "Arrival days" weekday picker and, for each linked room type, a table of arrival periods, **Guests** (fewest – most, empty for any), price and, for a package charged per guest, one child price per age group (empty uses the Children tab), with "Add period". It replaces the pricing form on the rate plan's Pricing tab. "Follow another plan" is offered as a percent of a package with the same unit and nights, and then the price grid is replaced by the follow form. The "Arrival days" picker stays, because a derived package keeps its own arrival days. A plan with no linked room types shows an empty state that points to the Room types tab.
- **Details tab:** a package also shows its Nights. A package charged per room shows the extra adult and extra child amounts, per stay.
- **Children tab:** shown only for packages charged per guest.
- **Inclusions tab:** open to every plan, see [Inclusions](01-inclusions.md).
