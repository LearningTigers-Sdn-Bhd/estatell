# Price parts

## Purpose

Split the price of a package or day tour into parts that are taxed differently. A package can hold services the hotel only passes on, such as a tour run by another company, a freelance guide or park fees. Each part is charged on its own charge item and follows the taxes of that item. What is left is the hotel's own part.

A package with no parts works as before: the whole price is taxed as a room.

estatell does not decide what is taxable. Each hotel sets it with the taxes of its charge items, and should confirm it with its accountant.

## Example

Two adults at 1,853.02, of which 1,322.02 an adult is tours by others on an item with no tax. Rooms have 8% SST.

| Line        | Amount   | SST   |
| ----------- | -------- | ----- |
| Own part    | 1,062.00 | 84.96 |
| Other tours | 2,644.04 | 0.00  |
| Total       | 3,706.04 | 84.96 |

The guest pays 3,791.00.

## Data model

```
rate_plan_parts             rate_plan_id, charge_item_id (restrict), name, single_supplement_amount, position
package_price_part_amounts  package_price_id, rate_plan_part_id, property_age_group_id (nullable), amount
booked_price_parts          unit_night_id or facility_booking_id (exactly one), rate_plan_part_id (null on delete),
                            charge_item_id (restrict), name, amount, of_amount, position
rate_plans                  split_policy_fees, default false
print_settings              combine_price_parts, default false
```

A booked part is `amount` of `of_amount`: the price it was taken from, less the inclusions. A night whose price changes later keeps the proportion.

## Settings

**Pricing rules › Pricing** of a package (`SavePackagePricing`):

- **Price parts**: up to 10, each with the name on the invoice and a charge item. The item's taxes show under it.
- **Amounts**: under each price, what each part takes of the adult price and of each child price. A package sold per room takes them per room.
- **Part of single supplement**: when the plan has a fixed single supplement.
- **Split fees the same way**: see [Fees](#fees).

Parts that add up to more than a price, a child price or the single supplement are refused.

A package that follows another uses the parts of the package it follows, scaled to its own price.

### Preview

Each price shows the own part, the tax and the total while staff type (`PricePartsPreview`). It counts percent taxes only. Flat taxes and taxes for foreign guests depend on the stay.

## How a price splits

`PackagePriceParts` works out the parts of a stay:

| Price line                 | A part takes                                                                                                      |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Adult, or the room         | Its amount                                                                                                        |
| Child                      | Its amount for the age group. With none typed, a child priced as a percent of the adult takes that percent of it. |
| Free child                 | Nothing                                                                                                           |
| Single supplement, fixed   | Its part of the single supplement                                                                                 |
| Single supplement, percent | The same percent of its amount                                                                                    |
| Extra guest of a room      | Nothing                                                                                                           |

- Inclusions come out first, then the parts, and the rest is the own part.
- Discounts lower the own part only.
- A stay of several nights spreads each part over its nights.

## Bookings

- The split is saved with each night (`SaveNightPriceParts`) or tour when it is booked. A later change on the Pricing tab does not change a booking.
- A changed price keeps the proportion. A changed party takes the split of its new price.
- New dates carry the split with the price.

## Posting

One charge for each part, next to the room or tour charge, with its own taxes. Keys: `night:{id}:part:{booked part id}` and `facility:{id}:part:{booked part id}`. Parts go to the folio of the room charge. Cancelling a tour reverses every part.

## Documents

The booking summary, folio invoice, trip invoice, AR invoice and e-invoice show one line for each part. **Combine package parts** on Settings › Invoices puts the parts with the same taxes on one line, on the booking summary too. Parts with different taxes are never combined. The e-invoice always reports each charge on its own.

Reports list a part under its charge item. Booking performance counts only the own part as room revenue.

## Fees

Cancellation, no-show and early departure fees of a package:

| Split fees the same way | The fee                                                                        |
| ----------------------- | ------------------------------------------------------------------------------ |
| Off (default)           | Is taxed whole, with the taxes of the policy's code                            |
| On                      | Splits like the booked nights, each part with its own taxes, as its own charge |

`PolicyFeeQuotes` works it out for the previews and the posting. A late check-out fee never splits.

## Update price parts

**More › Update price parts** on a reservation gives its package rooms and tours the parts of the Pricing tab now, for example when a package was booked before its parts were set. It needs `reservations.change-price` and a reason.

- The dialog lists each room and tour with its total now and after. The price before tax stays.
- A night or tour that is not charged yet keeps the new split for its charge.
- A charged one on an open folio is reversed and charged again on the business date, under `night:{id}:fix:{n}` or `facility:{id}:fix:{n}`.
- One on a closed folio stays as it is, and the dialog says why. An issued invoice never changes by itself: use a credit note, or void and reopen it, then update again.
- If a total changed since the dialog opened, nothing is saved.

`UpdatePriceParts` writes, `PricePartsUpdatePlan` plans. Logged as `reservation.price_parts_updated`.

## Not built

- Paying the companies behind the parts, or tracking what they are owed.
- Update price parts for the tours of an event. Cancel the tour and book it again.
