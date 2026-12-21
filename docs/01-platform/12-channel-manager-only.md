# Channel Manager only

## Purpose

Let a hotel that keeps its own PMS (or none) use only estatell's Channel Manager: rooms, rates and restrictions go out to the OTAs, and OTA bookings come in and cut availability. Decided on 2026-12-18 ("Way A" in the Channel Manager only plan).

## Product

`properties.product` is a `PropertyProduct` value, string(30) with a CHECK, default `full_pms`.

| Product                | Pages                                                                                                      |
| ---------------------- | ---------------------------------------------------------------------------------------------------------- |
| `full_pms`             | Every page                                                                                                 |
| `channel_manager_only` | Channel Manager, rate calendar, room blocks, the room, rate and tax settings, staff, roles and the profile |

- `PropertyProduct::allowedRoutes()` lists the route-name prefixes a Channel Manager only property opens. `EnsureProductAllowsPage` (`product` middleware, on the live staff group) answers 404 for any other route, and sends the dashboard to `channel-manager.overview`.
- `StaffNavigation::forProduct()` drops sidebar items whose link goes to a closed route, so the sidebar and the pages always agree.
- No night audit: `DueAudits` skips these properties. Room charges are never posted, and availability follows the calendar date (`ChannelAriWindow`).
- Rooms are added with Settings › Rooms (`GenerateRooms`). A room out of service is closed with a room block.
- OTA bookings still create reservations, so availability stays right. Staff do not see the reservation pages.

## Setting the product

- Admin property page › **Features** tab, the **Product** cards above the feature switches.
- `PUT /admin/properties/{code}/product` (`admin.properties.product.update`), middleware `auth`, `can:admin`, `support.2fa`. Body: `product`.
- `SetPropertyProduct` updates the product, turns `ChannelManager` on when the product is Channel Manager only, and logs `property.product_changed` with `from` and `to`. Setting the same product again does nothing.
- Going back to Full PMS opens every page again. The night audit starts from the property's business date, which did not move while it was Channel Manager only: run it or move the date before going back.

## Price

See [Channel Manager only price](../30-commission-fees/07-channel-manager-only-price.md).

## Not built yet

- Setting up rooms and rates from the OTA's own list.
- Closing past OTA stays on their own (they stay Confirmed).
- Hiding money totals the hotel does not use.
