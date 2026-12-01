# Soft delete

Planned on 2026-12-01. Built for booking sources, market segments, bank accounts, activity guides and boats, transport crew and transport routes. Branch `feat/delete-and-code-rename`. Items: [checklist](checklist.md#delete-and-code-rename).

Settings items that old records point at are never removed from the database. Today staff can only turn them off, so the list fills up with items they no longer want. Soft delete lets staff delete an item: it leaves the list and the pickers, and old records keep their link. This page is the shared pattern; each module doc says which of its items can be deleted.

## Scope

The first branch covers only items that few tables point at. POS is out.

| Area         | Table                    | Tables that point at it                          |
| ------------ | ------------------------ | ------------------------------------------------ |
| Reservations | `booking_sources`        | `reservations`                                   |
| Reservations | `market_segments`        | `reservations`                                   |
| Property     | `property_bank_accounts` | `payment_proofs`                                 |
| Facilities   | `facility_guides`        | `facility_slot_crews`                            |
| Facilities   | `facility_boats`         | `facility_slot_crews`                            |
| Transport    | `transport_crew`         | `transport_departure_crew`, `transport_run_crew` |
| Transport    | `transport_routes`       | `transport_departures`, `unit_transport_legs`    |

Not in scope: amenities are a platform catalogue (no `property_id`), managed by admins. FAQs, info topics and Wi-Fi networks already have a real delete, because nothing points at them, and nearby places are unlinked from the property. Left for later: discounts, taxes, meal periods, payment methods, facilities, transport vehicles and departures, beds, charge items, rooms, room types, rate plans and POS. Transaction codes, companies, OTA channels, properties and partners stay off only.

## Off and Delete

| Action | List                | Pickers | Old records   | Undo           |
| ------ | ------------------- | ------- | ------------- | -------------- |
| Off    | Stays, shown as off | Hidden  | Keep the item | Turn it on     |
| Delete | Removed             | Hidden  | Keep the item | None in the UI |

Off stays as a pause. Delete is for items staff never want again.

## How

- Laravel's own `SoftDeletes` trait (`Illuminate\Database\Eloquent\SoftDeletes`), as `PosTable` already uses. No new package.
- Each table gets a `deleted_at` timestamp. A unique index on a code or name becomes a partial index `WHERE deleted_at IS NULL`, so a new item can reuse a deleted item's code or name.
- Each history relation that points at a deleted item uses `withTrashed()`, so old bookings, proofs and trips still show its name. Examples: reservation → booking source and market segment, payment proof → bank account, slot crew → guide or boat, departure and leg → route.
- One Delete action per table in the module's `app/Actions/{Module}/` folder and a `destroy` route under the existing settings route.
- A list filter that offers off items for past records (for example the booking source filter) also offers deleted items that past records use.
- Delete is refused while an open item uses it: for reservations a Confirmed or In house booking (`ReservationStatus::openCases()`), for trips and sessions one from the business date on. The toast says "{name} is used by open bookings. Turn it off with Available instead." Past use does not block it.
- Delete sits in the row's ⋯ menu (**Edit**, **Delete**) and opens an AlertDialog. While open items use the row it is off, with the reason under it. The edit Dialog has no Delete.
- Bank accounts count a Submitted payment proof as the open item. Guides and boats count a session from the business date on, crew a trip from the business date on that is not cancelled.
- Transport routes count a departure that is on, and an open booking with a trip on the route or one of its departures. Boat schedules lists departures through `whereHas('route', fn ($route) => $route->withoutTrashed())`, because the relation itself reads deleted routes.
- Rows that pick lists show while picked (guides, boats, crew, routes) are also turned off when deleted, and the lists that name past picks read deleted rows too, so a deleted person shows on old trips but is never offered again.
- New lists use `RowActionsMenu` and `DeleteConfirmDialog` (`components/pms/settings/`).
- Report labels and activity-log names read deleted rows too (`withoutGlobalScope(SoftDeletingScope::class)`).

## Tests

For each table:

- The item leaves the list and the pickers.
- An old record still shows its name.
- A new item can reuse its code or name.
- An upcoming use refuses the delete.
- Another property's item cannot be deleted.

## Docs to update when built

| Doc                                                      | Line that changes                     |
| -------------------------------------------------------- | ------------------------------------- |
| [Booking sources](12-reservations/11-booking-sources.md) | A used source is never deleted (done) |
| [Market segments](12-reservations/15-market-segments.md) | Never deleted (done)                  |
| [Bank accounts](06-catalogues/07-bank-accounts.md)       | Accounts are never deleted (done)     |
| [Guides and boats](33-facilities/06-guides-and-boats.md) | Never deleted (done)                  |
| Transport crew and routes docs                           | Add Delete beside Off (done)          |
