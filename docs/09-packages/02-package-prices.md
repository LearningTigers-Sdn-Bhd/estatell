# Package prices

## Purpose

Let staff set "RM600 for 3D2N" as one price per stay, based on arrival date.

## Data model

```
rate_plans                   fixed_nights (1 to 30), package_unit (PackageUnit)
                             both set on a package, both null on every other plan
                             extra_night_rate_plan_id, extra_bed_night_rate_plan_id (nullable, rate_plans), drop_out_pricing (PackageDropOutPricing,
                             null keeps the price): package only
                             single_supplement_percent, bed_single_supplement_percent (nullable, 0–500),
                             child_with_one_adult_pays_adult (bool, default false): per-guest package only
package_prices               id, rate_plan_id, room_type_id, arrival_from, arrival_to,
                             min_pax, max_pax (nullable, 1–99, min ≤ max),
                             min_guests (nullable, 1–99), amount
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

- `PackageUnit::PerGuest`: price per adult per stay. Children use the plan's child prices (the Children tab shows for these plans). A Bed room type counts one guest per bed. One adult in a room adds the plan's single supplement once for the stay, unless a child older than the infant band shares the room ([Single supplement](../08-rates/03-pricing-strategies.md#single-supplement)): `single_supplement_percent` of the adult price when set, else the flat `single_supplement`. A Bed room type takes only the bed supplement percent. See [Solo travellers and room minimums](#solo-travellers-and-room-minimums). The Details tab shows them, per stay.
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

## Price parts

A price can be split into parts with their own tax. See [Price parts](06-price-parts.md).

## Pax tiers

Price sheets often price a package by the size of the group ("2 pax", "3–5 pax", "6–8 pax") and give each tier its own child prices (Tanini TK sheet, 2027–2028).

- A row has an optional pax range (`min_pax`, `max_pax`; empty is open). The quote uses the row whose arrival period holds the arrival **and** whose range holds the party's **paying guests**. No row → `package_price_missing`.
- **The error staff see.** When the dates have a price but not for this many guests, the error names both (`PackageGuestGap`): "No price for 2 guests. This package is priced for 1 and 3–5 guests." It says "paying guests" when the booking has children. When the dates have no price at all, it stays "The package has no price for these dates." Staff see it on New booking, Add room, the package booking page and Change guests. Online guests, the kiosk and agents in the portal keep the dates message, and day tours keep their own.
- **The warning in Pricing rules.** Under a room type (or the tour), amber text names the guest counts that have no price: "Bookings for 1 guest, or 9 or more guests, have no price." It changes while staff type and only warns, so Save pricing still works. When only some arrival dates have the gap, it names them. Dates with no price at all, and rows without dates yet, give no warning. The browser works it out (`package-guest-gaps.ts`).
- **Paying guests** = every adult (a dorm bed counts as one) + every child whose age group the plan does not price Free. An infant the plan lets stay free does not count; an infant with a price does.
- The party is the **whole booking on the plan**, over all its rooms: `CreateReservation` and the booking form quote (`party`) pass it, and the package booking page prices every room with it. Change guests prices the whole booking too (see [Party changes](#party-changes)). Reinstate prices a unit with its own guests.
- A row's **child amount** for an age group (`package_price_child_amounts`) is that child's price for the stay and wins over the plan's child price. A group with no row amount uses the plan's child price. This also gives a different child price per room type (Civet sheet).
- A package that follows another reads the parent's rows, tiers and child amounts.
- The rate calendar and the Saved prices tab show the price for the fewest guests, with its guest range and how many other prices the date has under it ("2 guests +2"). Hovering lists them all. See [the rate calendar](../08-rates/02-daily-rates-and-restrictions.md#the-rate-calendar). The derivation preview shows only the row for the fewest guests. Channels price each occupancy (one room of that many adults) from the row whose range holds it.

## Solo travellers and room minimums

Some price sheets price a solo traveller, a lone child and a small party in a big room by rule, not by amount (Sukau Greenview, 2027–2028: "Solo traveller +30%", "1 adult with 1 child (4–11) will be considered 2 adults", Family room "min. 3 adults"). Per-guest packages only.

The two supplements are worked out by `PackageSupplements` (`app/Services/Rates/Pricing/`), shared by `PackagePricing` (bookings) and `ChannelAriValues` (channel prices), so a solo traveller pays the same everywhere.

| Setting                           | Where                                                         | Rule                                                                                                                                                                                                                                                                                                                                               |
| --------------------------------- | ------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `single_supplement_percent`       | Details tab, **Single supplement percent**                    | One adult in a room (no child above the infant band) adds this percent of the row's adult price, once for the stay, rounded half up to the cent. It replaces the flat `single_supplement`; empty uses the flat amount. It follows the row, so it changes with the room type and the arrival period (Deluxe King 670 → 201.00; July 740 → 222.00)   |
| `bed_single_supplement_percent`   | Details tab, **Single supplement for a dorm bed**             | One guest who books one bed alone (one adult, one bed, no children, and the booking's only paying guest on the plan) adds this percent of the bed price. Empty: no supplement on beds (the default, as before). A bed in a larger party never pays it                                                                                              |
| `child_with_one_adult_pays_adult` | Details tab, **A child with one adult pays as an adult**      | One adult in a room: the first child whose price is not 0.00 pays the row's adult price instead of the child price. The breakdown names it ":group (adult price)". There is no single supplement (the child shares the room). Other children pay their child price. An infant the plan lets stay free stays free and does not take the adult price |
| `package_prices.min_guests`       | Pricing tab, **Fewest in room** (room types sold by the room) | The fewest paying guests in one room for the row's price: adults + children whose price is not 0.00. Fewer → refused `package_min_guests` ("This room type needs more guests for this package price."). Not on beds or tours. Channels send no price for occupancies below it                                                                      |

- These are read from the plan that prices the stay: a package that follows another uses its parent's settings and rows, then its own percent adjustment.
- `min_pax` / `max_pax` still pick a tier by the **booking's** paying guests; `min_guests` checks **one room**. A sheet's "minimum 4 adults in July–August" for the whole group is a `min_pax` of 4 on the July–August rows (a smaller party finds no row: `package_price_missing`).
- Examples (Sukau SGL007 4D3N, Deluxe King 1,750, child 60%, solo 30%): 1 adult 2,275.00; 1 adult + child 6 = 3,500.00 (flag on) or 2,800.00 (off); 1 adult + infant 1 = 2,275.00. SGL004 dorm bed 950, bed 30%: one guest alone 1,235.00. SGL003 Family 1,200, Fewest in room 3: 2 adults refused, 2 adults + child 8 = 3,120.00, 3 adults 3,600.00.

## Built first slice

Staff with `settings.manage` use the Pricing tab of a package plan (`settings.rate-plans.pricing.edit`, `settings.rate-plans.pricing.package.update`). `SavePackagePricing` in `app/Actions/Rates/` replaces the prices and the weekdays in one transaction. Price rows with an `id` are updated, new rows are added and rows left out are removed. A refused save always shows a toast, "Pricing not saved." and the reason, as well as the error beside the field.

- **Refused:** an archived plan, a plan that is not a package, a price `id` from another plan, a room type the plan does not sell, and overlapping periods. A save that changes nothing is not logged.
- **Quotes:** `PackagePricing` prices the stay, see [Pricing strategies](../08-rates/03-pricing-strategies.md). The quote is refused when the nights are not `fixed_nights`, no period holds the arrival date, or the stay price is less than the inclusions.
- **Arrival weekdays:** `RestrictionCheck` reports an arrival on a day that is not allowed. The quote does not check it.
- **Booking form:** departure is locked to arrival + `fixed_nights`.
- **Other endpoints:** the nightly pricing form is closed to Package plans. Dates and guests change as in [Changes after booking](#changes-after-booking). Derivation is open to a package only as a percent of a package parent with the same unit and nights.

### Removed room types

Removing a room type from a package, or archiving it, keeps its price rows and child amounts. They are not sold and the Pricing rules tab does not show them (`PackageKeptPrices`).

- A save keeps the rows of every room type the tab does not show. The form also sends the room types it showed (`room_type_ids`), so a page opened before a room type was added back does not remove its prices.
- The toast on the Room types tab names them: "The prices of Garden Villa are kept and come back if you add it again." When it is added again: "The earlier prices of Garden Villa are back. Check them in Pricing rules." New bookings can use them at once.
- Following another package still deletes all of the package's own prices, the kept ones too. The warning before that also shows when only kept prices are left (`hasOwnPrices`).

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
- **Pricing tab:** a package plan shows an "Arrival days" weekday picker and, for each linked room type, a table of arrival periods, **Guests** (fewest – most, empty for any), **Fewest in room** (per-guest packages, room types sold by the room), price and, for a package charged per guest, one child price per age group (empty uses the Children tab), with "Add period". It replaces the pricing form on the rate plan's Pricing tab. "Follow another plan" is offered as a percent of a package with the same unit and nights, and then the price grid is replaced by the follow form. The "Arrival days" picker stays, because a derived package keeps its own arrival days. A plan with no linked room types shows an empty state that points to the Room types tab.
- **Details tab:** a package also shows its Nights. A package charged per room shows the extra adult and extra child amounts, per stay. A package charged per guest shows Single supplement, Single supplement percent, Single supplement for a dorm bed and the switch "A child with one adult pays as an adult".
- **Children tab:** shown only for packages charged per guest.
- **Inclusions tab:** open to every plan, see [Inclusions](01-inclusions.md).
