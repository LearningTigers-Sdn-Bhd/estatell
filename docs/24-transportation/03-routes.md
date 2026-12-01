# Routes and schedule

Settings › **Transportation** holds the routes, a boat route's departures (its Schedule), every boat route's departures on one page ([Boat schedules](#boat-schedules-tab)), the [fares](04-fares.md), the [vehicles and crew](05-vehicles-crew.md). Staff then pick legs for each room ([Legs](06-legs.md)) and run each date on the [Boat Trips board](08-boat-trips-board.md) and the [Transfers page](09-transfers-page.md).

## Settings item

Settings sidebar: one **Transportation** item (icon `ship`, `settings.manage`), shown when the feature has at least one mode (`SettingsNavigation`). One tab bar (`TransportationSettingsTabs`) shows the same tabs for both modes, plus **Boat schedules** while the property uses boats. The `transportation` middleware shares the modes as `transportModes` for this.

```
Settings › Transportation
 [ Routes ]  Boat schedules  Fares  Vehicles  Crew
```

`/settings/transportation` opens Routes. Each tab has its own URL ([URLs](#urls)).

## Routes tab

```
Routes                                       [Search…]  [All] [⛴ Boat] [🚐 Road]      [+ Add route]
 Available  Name                         Mode    Pick-up and drop-off at  Min  Seats  Per person (RM)    Private (RM)
 [●  ]      Sandakan Airport to Resort   🚐 Road  Sandakan Airport         40   —      Airport van        —
                                                                                       40.00
 [●  ]      KK City to Resort            🚐 Road  Kota Kinabalu            120  —      —                  ⚠ Airport transfer
 [●  ]      Terminal Feri Menumbok       ⛴ Boat  Terminal Feri Menumbok   45   💺 8   Speedboat          Charter Boat
                                                                                       50.00              450.00
```

- Every route of the property's modes, by mode, then name. A route of a mode that is off is not listed, and its update route is a 404.
- The toolbar searches name and place, and, when the property uses both modes, has All, Boat and Road toggles, each with its icon. Both filter in the browser.
- The Mode column shows only when the property uses both modes, as a toned badge with an icon (`TransportMode::tone()`: Boat info, Road neutral). Seats show with a seat icon.
- Each price cell has the fare's name, then its plain amount; the currency is in the header. A price that is not a fare of its unit shows ⚠, with the reason on hover ([Fare pickers](04-fares.md#fare-pickers)).
- The name opens the [route page](#route-page). The row's ⋯ menu has **Edit** (opens the route page) and **Delete**. The Available switch works as on the other settings lists.
- **Delete** opens an AlertDialog and soft deletes the route ([Soft delete](../soft-delete.md)). It is off, with the reason under it, while a departure of the route is on ("Turn them off on the route's Schedule first, or turn the route off.") or an open (Confirmed or In house) booking has a trip on the route, through the route itself or one of its departures ("Move or remove those trips first, or turn the route off."). `TransportRouteUsage` counts both; `DeleteTransportRoute` checks again and refuses with a toast.
- A deleted route is also turned off. It leaves this list, the pickers and the route switcher, its page is a 404, and its departures leave Boat schedules. Past trips, sailings, run sheets and manifests keep its name, because the departure and leg relations read deleted routes. A new route can reuse its name. Logs `transport_route.deleted`.
- **Add route** opens a Sheet, and saving opens the new route's page: Mode (only when both modes are on; set once), Name, Pick-up and drop-off at, Minutes, Seats, the per person price ("Scheduled boat" or "Shared", `TransportMode::perPersonPriceLabel()`), the private price ("Charter" or "Private vehicle", `privatePriceLabel()`), Default vehicle (active vehicles of the route's mode). A name is unique per property and mode. The Sheet cannot open the fare Sheet (one overlay level), so a hint under each price says: "No price yet? Add the route, then create one on its page."
- Every route is two-way and offered in both directions' pickers.
- `SaveTransportRoute` logs `transport_route.created` or `.updated`.

## Route page

Like the room type page (`RouteShell`, a Detail workspace with no rail): the header is the route's name with its mode and Unavailable badges, and a back link to Routes. Its tabs are links. The breadcrumbs are Transportation › Routes › {route} › {tab}; the route crumb switches to another route on the same tab (`TransportRouteSwitchData`).

| Tab          | URL                         | Content                                                                                                                                                |
| ------------ | --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Details      | `…/routes/{route}`          | The route's form in one settings section with a save bar, ending in a Prices sub-heading. It sends no `active`: the Available switch stays on the list |
| Schedule (n) | `…/routes/{route}/schedule` | Boat routes only (a road route's is a 404): the [departures](#schedule)                                                                                |

### Route prices

Staff set a route's prices on its page. The Details card ends with a **Prices** sub-heading (the ticket icon of the Fares tab): "What a trip on this route costs. Pick a fare, or create one." Under it, one field per price: "Scheduled boat price" and "Charter price" for a boat route; "Shared price" and "Private vehicle price" for a road route.

```
 Default vehicle
 [None                      ▾]
 ──────────────────────────────────────────────────────────
 [🎫] Prices
      What a trip on this route costs. Pick a fare, or create one.
 Shared price                      Private vehicle price
 [No charge                 ▾]     [Airport transfer           ▾]
 Charged per guest when a room     ⚠ Airport transfer is charged per stay,
 takes the shared van.               so it isn't a fare. Pick a fare or create one.
```

- Each field (`RoutePriceField`) lists No charge, the fares of its unit with their amounts, then **New fare**.
- **New fare** opens the fare Sheet over the page with the field's unit picked and the other unit's card disabled, titled "{field} for {route}", with "{route} · {field}" as the name to start from. The fare saves at once (`settings.transportation.fares.store` returns to the page it came from and flashes `fareAdded`); the field then picks it. The route itself changes only on **Save details**, and the page keeps its unsaved fields meanwhile.
- One card and one save: two saves on a short page would leave staff unsure which to press.
- A boat route's private price is its charter price.

## Schedule

A boat route's departures: the timetable, one route at a time. One section per direction (`PanelHeading` with **Add departure**), each sorted by **Leaves**. There is no manual order.

```
Boat in                                                                                         [+ Add departure]
 Available  Leaves  Arrives  Seats          Default boat & crew                      Fare                Meals ⓘ
 [●  ]      09:00   09:45    8      MV Sand Bay 1                    Speedboat · RM50.00  Breakfast · Lunch · Dinner  ⋯
                                    Awang (in charge), Daus
 [  ○]      16:00   16:45    —      —                                No fare              Dinner                      ⋯  (muted)

Boat out                                                                                        [+ Add departure]
 Available  Leaves  Arrives  Seats  Default boat & crew  Fare  Meals ⓘ
                     ⛴ No boat out departures yet.
         Add a departure so guests can pick a time on their booking.
```

- **Default boat & crew** shows the boat on the first line and, under it in muted text, the crew member in charge with "(in charge)", then the assistants. "—" when none is set. The default boat and crew prefill each date's first sailing ([Main sailing](07-runs.md#main-sailing)).
- A departure's empty seats, fare or default boat takes the route's. The table shows the value that applies; the form names the route's value ("Route's (Speedboat)", "Leave empty to use the route's: 8."). `DepartureValues` resolves the effective value for the booking form, the Boat Trips board, the main sailing's boat and the fare sync.
- The Pick-up point column shows only when a departure boards somewhere other than the route's place.
- Unavailable rows stay in place and are muted. Seats shows "—" for no limit.
- The **⋯** menu has **Edit** and **Delete**. Delete shows only for a departure that no leg has ever used.
- A direction with no departures keeps the table header, with an empty state in the body.
- One row is the timetable: a departure that runs every day at that time. A single date that differs (a second boat, another time, a cancelled trip, an extra trip) is a [run](07-runs.md), changed on the Boat Trips board, never here. Seasonal closures use the property's closed dates or room blocks.

## Boat schedules tab

Every boat route's departures on one page, the old Settings › Boats › Departures page. It is a tab, not a route page, so staff see all the times without opening each route. The page is a 404 while the property does not use boats.

```
Boat schedules
Every boat route's times. Open a route to add a departure.
[Search routes or times]  [All] [↓ Boat in] [↑ Boat out]

Boat in
 Available  Route                    Leaves  Arrives  Seats  Default boat & crew  Fare        Meals ⓘ
 [●  ]      Terminal Feri Menumbok   06:00   07:00    —      —                    No fare     Breakfast · Lunch · Dinner  ⋯
 [●  ]      Terminal Labuan          08:00   09:30    —      —                    No fare     Lunch · Dinner              ⋯

Boat out
 (table header, then "No boat out departures yet. Open a boat route on the Routes tab to add a departure.")
```

- One section per direction, with a plain heading (no icon box), each sorted by **Leaves** across routes. The table is the Schedule's (`BoatDepartureTable` with `showRoute`), with a **Route** column first. The route name opens that route's Schedule.
- The toolbar has the search and **All**, **Boat in** and **Boat out** toggles, each with its icon (as the Routes tab's mode toggles). A direction toggle hides the other section. The search matches the route name and the times. Both filter in the browser. A search that hides every row says so in the empty state.
- The Available switch, **Edit** and **Delete** work as on the Schedule (`useBoatDepartureActions`, `BoatDepartureDialogs`). Each row uses its own route's URLs, and the update and delete routes go back to the page that sent them, so staff stay on Boat schedules.
- There is no **Add departure** here. The form's defaults ("Route's (Speedboat)", "Leave empty to use the route's: 8.") belong to one route, so a departure is added on its route's Schedule.
- The old `…/settings/boats/departures` link opens this tab.

### Meals column

Shows which meals a guest on the boat can get on the arrival or departure day. It is read only: the meal times decide, so there is nothing to tick and nothing to drift.

| Direction | Time used    | A meal shows when                           |
| --------- | ------------ | ------------------------------------------- |
| Boat in   | `arrives_at` | `arrives_at` is before the meal's `ends_at` |
| Boat out  | `leaves_at`  | `leaves_at` is after the meal's `starts_at` |

- This is the same rule as the kitchen counts ([Meals](06-legs.md#meals)). Both call `MealTimeRule` (`app/Services/Meals/`), so the column and the counts never disagree.
- The cell lists the active meal periods that match, in start time order, as outline `Badge`s with no icon and no tone. With no match or no active meal periods, it shows "—".
- Example with Breakfast 07:00–10:00, Lunch 12:00–14:30, Dinner 19:00–22:00: a boat in that arrives 12:30 shows Lunch · Dinner. A boat out that leaves 12:00 shows Breakfast only, because lunch starts at 12:00.
- A guest gets only the meals their rate plan includes. The column shows what the boat time allows, not what a guest has paid for.
- Charter and own-boat legs are not departures, so they are not listed. They follow the same rule from the unit's time.
- The header reads **Meals** with an info icon button (`aria-label` "Meal times"). It opens a `Popover` (so it also works on a tap) listing the active meal periods, the two rules in one line each, and **Edit meal periods ↗**, which opens `settings.meal-periods` in a new tab. With none: "No meal periods yet."
- Data: the page gets `mealPeriods` (name, `startsAt`, `endsAt`) and a `meals` list on each departure, built by `DepartureMeals` (`app/Services/Boats/`) with `TransportDirection::propertyTime()`.

### Available switch

The first column is a `Switch` (`size="sm"`). It sends the row with the new `active` value at once and is disabled while it saves.

| Action                       | What happens                                                                                                                        |
| ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Turn on                      | Saves. Toast: "09:00 boat in is available."                                                                                         |
| Turn off, no upcoming legs   | Saves. Toast: "09:00 boat in is unavailable."                                                                                       |
| Turn off, with upcoming legs | An AlertDialog first: "5 upcoming bookings use the 09:00 boat in. They keep it. New bookings cannot choose it." [Cancel] [Turn off] |

Upcoming legs are Per person boat legs on the departure whose unit could still change the leg ([Transport tab](06-legs.md#transport-tab)) and whose date is on or after the business date. `BoatTripUsage::upcomingUnits()` is the one query; counts are distinct reservations. An unavailable departure leaves the booking pickers. Legs that use it keep it and it stays on the manifest.

### Add or edit departure

A Sheet (`FormOverlay`, `md`), opened from a section's Add button or from **Edit**.

```
Add departure                                    ×
A boat that runs every day at this time.
Direction      (•) Boat in   ( ) Boat out
Leaves         [09:00]      Arrives  [09:45]
               Meals: [Breakfast] [Lunch] [Dinner]
Pick-up point  [e.g. Kuala Besut jetty     ]
Seats          [e.g. 20]   Leave empty to use the route's: 8.
Fare           [Route's (Speedboat)       ▾]
Default boat   [Route's (MV Sand Bay 1)   ▾]
In charge      [Awang                     ▾]
Assistants     [Daus ×]                    ▾
               Prefill each date on the Boat Trips board.
                              [Cancel] [Add departure]
```

- **Direction** is preset from the section whose Add button was used. A new departure goes on the route in the URL and starts available.
- **Fare** lists the route's fare, **No fare** and the per guest fares ([Fare pickers](04-fares.md#fare-pickers)). The Sheet cannot open the fare Sheet (one overlay level).
- **Default boat** lists available boats. **In charge** and **Assistants** list available crew members, each with the phone as a muted second line. The current values show even when they are now unavailable, so an edit does not drop them. **Assistants** is a multiselect (`Combobox` with chips) and leaves out the person in charge. Assistants without anyone in charge are refused: "Pick who is in charge first."
- When an edit changes the property-side time (**Arrives** for Boat in, **Leaves** for Boat out) on a departure with upcoming legs, a note shows above the buttons: "Updates the times on 12 upcoming bookings." The page gets the counts from one grouped query (`BoatTripUsage::upcomingBookingCounts`).
- A change of fare or seats applies to new legs only.
- **Meals preview.** A muted line under the times shows the meals for the Direction and property-side time, as the column does, and updates as staff type (`departureMeals()` in `resources/js/lib/departure-meals.ts`). After saving, the column shows the server's list.

### Departure actions

| Action                | Does                                                                                                                                                                                                                                                                                                                                                             |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CreateBoatDeparture` | Adds the row on the route. Logs `boat_departure.created`.                                                                                                                                                                                                                                                                                                        |
| `UpdateBoatDeparture` | Saves the row. When the property-side time changes, sets `arrival_time` (In) or `departure_time` (Out) on every upcoming leg's unit whose sailing has no time of its own, in the same transaction. Locks the departure, then the units in id order. Logs `boat_departure.updated` with the before and after values and the number of bookings and units changed. |
| `DeleteBoatDeparture` | Deletes a row with no legs and no runs. Logs `boat_departure.deleted`.                                                                                                                                                                                                                                                                                           |

| Rule      | Detail                                                                                                                                                                 |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Unique    | One departure per route, direction and Leaves time. Message: "A boat in already leaves at 09:00."                                                                      |
| Times     | Arrives after Leaves (database CHECK). Message: "Arrives must be after Leaves."                                                                                        |
| Seats     | Empty (the route's), or a whole number above 0 (database CHECK)                                                                                                        |
| Fare      | Empty (the route's), a per guest fare ([Fare pickers](04-fares.md#fare-pickers)), or the departure's current fare even when it does not fit                            |
| Available | A departure can be made available only while its fare is available, or it has no fare. Message: "Turn the fare Speedboat on first."                                    |
| Direction | Cannot change while any leg uses the departure (`departure_in_use`)                                                                                                    |
| Delete    | Refused while any leg of any status uses it (`departure_in_use`) or any date has a stored [run](07-runs.md) (`departure_has_sailings`). Otherwise turn the switch off. |

## URLs

| Route                                                                               | Name                                                               |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------ |
| `GET /p/{code}/settings/transportation`                                             | `settings.transportation` (opens Routes)                           |
| `GET, POST …/settings/transportation/routes`, `GET, PUT, DELETE …/{transportRoute}` | `settings.transportation.routes.*`                                 |
| `GET …/routes/{transportRoute}/schedule`                                            | `settings.transportation.routes.schedule`                          |
| `GET …/settings/transportation/boat-schedules`                                      | `settings.transportation.boat-schedules.index` (404 without boats) |
| `POST …/routes/{transportRoute}/departures`, `PUT, DELETE …/{departure}`            | `settings.transportation.routes.departures.*`                      |
| `GET, POST …/settings/transportation/fares`, `PUT …/{chargeItem}`                   | `settings.transportation.fares.*`                                  |
| `GET, POST …/settings/transportation/vehicles`, `PUT …/{vehicle}`                   | `settings.transportation.vehicles.*`                               |
| `GET, POST …/settings/transportation/crew`, `PUT, DELETE …/{crewMember}`            | `settings.transportation.crew.*`                                   |
| `GET …/settings/boats`, `…/transfers`, `…/transfers/routes` (old links)             | redirect to Routes                                                 |
| `GET …/settings/boats/departures` (old link)                                        | redirect to Boat schedules                                         |
| `GET …/settings/boats/fares` (old link)                                             | redirect to Fares                                                  |
| `GET …/settings/boats/boats`, `…/transfers/vehicles` (old links)                    | redirect to Vehicles                                               |
| `GET …/settings/boats/crew`, `…/transfers/drivers` (old links)                      | redirect to Crew                                                   |

All need `settings.manage` and the `transportation` middleware (404 while no mode is on). A vehicle, crew member or route of another property is a 404, and so is a departure of another route. `{chargeItem}` must be a Transport fare of the property.
