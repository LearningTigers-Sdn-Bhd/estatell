# Fares

## What a fare is

- A fare is a charge item in the Transport category (`TransactionCategory::Transport`), never added to bookings automatically. It is **per guest** (`PerGuest`), or **once per trip** (`PerItem`, quantity 1). There is no fares table.
- A route has a per person fare and a private fare; a boat departure has its own fare or takes the route's ([Data model](02-data-model.md#routes-and-departures)).
- A leg adds its fare as an add-on ([Charge](06-legs.md#charge)). **Included** and **Own** add nothing.

## Fares tab

Settings › Transportation › Fares (`TransportFareController`), for both modes.

```
Fares                                                                  [+ Add fare]
 Available  Name           Price    Children                      Taxes   Used by
 [●  ]      Speedboat      50.00    Child 4–11 50% · Infant Free  SST 8%  2 routes, 1 departure  ⋯
            Per guest
 [●  ]      Charter Boat   450.00   —                             SST 8%  1 route                ⋯
            Once per trip
 [  ○]      Old ferry      20.00    Same as adult                 None    —                      ⋯  (muted)
            Per guest
```

- Every Transport charge item with one of the two units, available or not, in the charge item order (`TransportFares::query()`). A Transport item of another unit is not listed; it stays on Charge items. Unavailable fares stay in place and are muted.
- **Price** is the fixed amount, with the unit under the name. **Children** reads "Same as adult" when every age group is Percent 100, and "—" for a once per trip fare.
- **Used by** counts available routes and available departures that use the fare.
- The **⋯** menu has **Edit** (the fare Sheet) and **More settings**, which opens the [charge item page](../06-catalogues/02-charge-items.md#pages) for the description and other fields.
- Empty state: the table keeps its header, with "No fares yet." and "A fare is the one-way price of a trip, per guest or once per trip."

### Available switch

It sends the fare with the new `active` value to the fare update route, which calls `UpdateChargeItem`, so the fare's transaction code follows as for any charge item. The fare Sheet leaves `active` out, and the update route then keeps the fare's Available state.

| Action                                            | What happens                                                                                                                                                                       |
| ------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Turn on                                           | Saves. The item moves to the end of the charge item list (the existing reactivation rule)                                                                                          |
| Turn off, no available route or departure uses it | Saves                                                                                                                                                                              |
| An available route or departure uses it           | The switch is disabled with the reason. `UpdateTransportFare` and the charge item page refuse it: "This fare is used by an available route or departure. Change their fare first." |

### Add or edit fare

A Sheet (`FormOverlay`, `lg`). Its short sections and fixed age group rows are allowed in a Sheet by the [form container rules](../design-system/05-form-containers.md#always-a-full-page-whatever-the-count).

```
Add fare                                                    ×
The price of a trip in or out.
 Name        [Speedboat           ]
 Code        [SPEEDBOAT           ]   (typed on create, then read only)
 Charged     ┌ 👥 Per guest ────────────┐ ┌ 🚗 Once per trip ────────┐
             │ Each guest pays. For a   │ │ One price for the whole  │
             │ shared van or a          │ │ trip. For a private      │
             │ scheduled boat.          │ │ vehicle or a charter.    │
             └──────────────────────────┘ └──────────────────────────┘
 Price       RM [50.00]
 [ ] Allow another amount when charging

Children price                        (per guest only)
 Child 4–11   [Percent ▾] [50] %     RM25.00
 Infant 0–3   [Free    ▾]

 Taxes       [SST 8% ×]                          ▾
                                        [Cancel] [Add fare]
```

- An edit is titled "Edit fare · Speedboat" and says: "A new price is used for new trips. Bookings already made keep their price." An add-on copies `unit_amount` when it is added ([Add-ons](../12-reservations/04-add-ons.md#price)).
- **Code** is suggested from the name on create and editable after that ("Past reports will show the new code."). The Available switch sends no code, so the fare keeps it. See [Code rename](../06-catalogues/08-code-rename.md).
- **Price** is required and above 0. A fare always has a fixed price.
- **Children price** reuses the charge item Children control (Free, Percent, Fixed per age group). A once per trip fare has none.
- Fixed and not shown: category Transport, Add to every new booking off.
- Opened from a route page's **New fare**, the Sheet is titled "New fare", has the field's unit picked and the other unit's card disabled ([Route prices](03-routes.md#route-prices)).
- The Sheet asks before it closes with unsaved changes.

### Actions

| Action                | Does                                                                                                                                                                            |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CreateTransportFare` | Calls `CreateChargeItem` (category Transport) and then `UpdateChargeItem` (the unit, PerGuest or PerItem, the price, child prices, taxes, `auto_add` false) in one transaction. |
| `UpdateTransportFare` | Calls `UpdateChargeItem` with the Sheet values (one of the two units) and keeps Transport and `auto_add` false. The Available switch sends no unit, so the fare keeps its own.  |

Transportation never writes `charge_items` directly. Both Actions live in `app/Actions/Transportation/`.

### On the Charge items page

- Fares also show on the Charge items list, with category Transport.
- On the edit page of a charge item that any route or departure uses (available or not), **Add to every new booking** is disabled, so a fare is never charged twice. `ChargeItemRequest` also refuses `auto_add` on for such an item.
- The Charge items list cannot turn off a fare that an available route or departure uses either (`ChargeItemRequest`, shown as an error toast).
- Changing a fare's charging unit there takes it off the Fares tab if the new unit is neither of the two.

## Fare pickers

Each picker lists only the available fares of its unit, with a fixed price and auto-add off (`TransportFares::options()`). The labels follow the mode:

| Picker            | Boat label     | Road label      | Lists                         |
| ----------------- | -------------- | --------------- | ----------------------------- |
| Route, Per person | Scheduled boat | Shared          | Per guest fares               |
| Route, Private    | Charter        | Private vehicle | Once per trip fares           |
| Departure fare    | Fare           | (no departures) | Per guest fares, or "Route's" |

- An item a route or departure already has that does not fit stays until staff change it. Nothing is cleared silently.
- On a route page it is the field's value but not listed, with a warning under the field (`TransportFares::notFareReason()`, for example "Airport transfer is charged per stay, so it isn't a fare. Pick a fare or create one."). The Routes list marks it ⚠ with the same text on hover. The departure form shows it as "(Not a fare)".
- A save that keeps that item passes. Any other item that is not a fare of the unit is refused: "Pick an available fare charged per guest." or "…once per trip."
- Because every picker lists Transport items only, a rate plan inclusion of a fare works the same for road as for boat ([Charge](06-legs.md#charge)).
