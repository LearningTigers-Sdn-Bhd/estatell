# Channel Manager only price

## Purpose

Charge a [Channel Manager only](../01-platform/12-channel-manager-only.md) property each month. The usual 3% Channel Manager commission needs a night audit and folio revenue, which these properties do not have.

## Price parts

Any part can be 0, so one form covers a flat fee, a fee per room, a share of bookings, or a mix.

| Part              | Meaning                                                                              |
| ----------------- | ------------------------------------------------------------------------------------ |
| Monthly fee       | Charged each month                                                                   |
| Rooms included    | Rooms the monthly fee covers. Empty: no room limit                                   |
| Each extra room   | A month, for each active room above the limit                                        |
| Share of bookings | Percent of each OTA booking that checks out in the month, on the amount the OTA sent |

Example: RM 99 for 10 rooms, RM 10 for each extra room, 1.5% of bookings. A 12-room hotel with RM 20,000 of OTA bookings pays RM 119 + RM 300 = RM 419.

## Platform default and property price

- `channel_manager_prices`: `property_id` (nullable: null is the platform default), `effective_from`, `monthly_fee`, `included_rooms` (nullable), `extra_room_fee`, `booking_percent` (decimal(5,2)), `created_by`, timestamps. Partial unique indexes allow one row per date for the platform and per property. CHECK: amounts not negative, percent up to 100.
- `ChannelManagerPrices::on($property, $date)` returns the property's own latest price from on or before the date, else the platform default. No price: nothing is charged.
- Rows are never edited. A change is a new row from today or later (`SetChannelManagerPrice`, logs `Channel Manager only price changed`), so a charged month keeps its price.

## Admin pages

| Where                           | What                                                                                                  | Route                                                       |
| ------------------------------- | ----------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- |
| Platform settings › Commissions | Default price history and **Change price**                                                            | `admin.settings.commissions.channel-manager-prices.store`   |
| Admin property › Commissions    | Price today (own or default), room count, a full month's fee, own price history and **Set own price** | `admin.properties.commissions.channel-manager-prices.store` |

Both routes need `support.2fa`. Charging still follows the property's Channel manager [charging period](02-commission-rules.md#charging-periods).

## Monthly charge

`ChargeChannelManagerOnly` runs on the 1st at 01:30 (Asia/Kuala_Lumpur) for the month before, with the run date as the due date. For each live Channel Manager only property with a price:

| Entry        | Amount                                                                                                                                                                            | Key                             |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------- |
| `plan_fee`   | Monthly fee plus extra rooms (rooms counted on the run date), cut to the days the Channel manager period covers. The reason spells out the parts.                                 | `plan-fee:{property}:{Y-m}`     |
| `commission` | Booking share for each Channel Manager booking whose last check-out falls in the month, not fully cancelled, inside the period. Base is the OTA amount in the property's currency | `cm-only-booking:{reservation}` |

Running a month again writes nothing new. The Full PMS 3% commission (`ChannelManagerCommission`) skips Channel Manager only properties, so a booking is never charged twice.

The run reads the charging periods once per property, and each booking's newest message in one query (`channel_booking_revisions.reservation_id` is indexed for it).
