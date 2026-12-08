# Vehicles and crew

Two tabs of Settings › Transportation ([Settings item](03-routes.md#settings-item)). One list of vehicles and one list of crew serve both modes (Decision 8).

## Vehicles

```
Vehicles                                                      [+ Add vehicle]
 Available  Name            Mode   Registration   Seats
 [●  ]      MV Sand Bay 1   Boat   SA10716        20      ✎
 [●  ]      Van 1           Road   SA 1234 B      10      ✎
```

- Every vehicle of the property's modes, boats first, then by name. A vehicle of a mode that is off is not listed, and its update route is a 404. The Mode column shows only when the property uses both modes.
- **Add vehicle** and ✎ open a Dialog: Mode (only on Add, and only when both modes are on), Name, Registration (optional, ≤ 30), Seats (optional; empty is no limit). **The mode is set once:** an edit keeps it, whatever is sent. A name is unique per property and mode, so a boat and a van may share one.
- A rented or part-time vehicle is a vehicle like any other. Estatell does not mark it as rented. To hide one that is no longer used, turn off its Available switch.
- The Available switch and toasts work as on the other settings lists ("Van 1 is unavailable."). A boat out of use for days is turned off here, not booked as a [job](07-runs.md#jobs).
- A vehicle's seats set a run's seat limit ([Seats](07-runs.md#seats)).
- `SaveTransportVehicle` logs `transport_vehicle.created` or `.updated`.

## Crew

```
Crew                                                          [+ Add crew member]
 Available  Name    Phone           Works for
 [●  ]      Din     +60132221111    Own staff     ⋯
 [●  ]      Jimmy   +60198887766    Kina Tours    ⋯
```

- The ⋯ menu has **Edit** and **Delete** ([Soft delete](../soft-delete.md)). `DeleteTransportCrewMember` takes the person off every departure's default crew, turns them off and soft deletes them (`transport_crew.deleted`). It is off while a trip from the business date on that is not cancelled has them (`TransportCrewUsage`). Past trips keep the name (`TransportRun::crew()` includes deleted rows), and the Boat Trips board and the Transfers run sheet list deleted people as off.
- One list of skippers, boat crew and drivers. Who is in charge is set per departure and per run, not here. The list is not filtered by mode.
- A part-timer is a crew member like any other. To hide one who no longer works, turn off their Available switch.
- Dialog: Name, Phone (optional, the shared phone field; stored as E.164, a number without a country code is read as one of the property's country), Works for (optional; empty is own staff, a name is a subcontractor).
- The crew pickers on the Schedule and the Boat Trips board show each person's phone as a muted second line under the name.
- `SaveTransportCrewMember` logs `transport_crew.created` or `.updated`.

Both tabs need `settings.manage` ([URLs](03-routes.md#urls)).

## Add by name

Staff can add a vehicle or crew member while they assign a run, without going to Settings. Hotels use it for part-timers and rented vans.

```
Vehicle
[ Van rent Ali|                         ▾ ]
   Van 1                          10 seats
   Van 2                           8 seats
   ─────────────────────────────────────
   + Add "Van rent Ali"
```

- **Where.** The vehicle, driver, guide, boat, In charge and Assistants pickers in **Put on a van** and **Change van and driver** ([Transfers page](09-transfers-page.md#put-on-a-van)), **Change boat and crew** and **Trip or job** ([Boat Trips board](08-boat-trips-board.md#change-boat-and-crew)), and **Add job** on the Transfers page ([Van jobs](09-transfers-page.md#van-jobs)). Not in the departure Sheet in Settings, which has its own tabs for this.
- **The picker** (`TransportPicker`, one or many) is a Combobox. Typing filters the available vehicles of the run's mode, or the available crew. **+ Add "…"** is the last row, under a separator, and shows only when no listed name matches the typed text exactly (case and outer spaces ignored).
- **A turned-off match.** When the typed text matches a vehicle or crew member that is turned off, the last row reads **Turn on "…"** instead. Picking it selects that row and turns it back on when the form is saved.
- **Details of a new name.** While a pick is a new name, columns open beside the picker (`PickRow`): **Plate** and **Seats** for a new van, **Reg. no.** and **Seats** for a new boat (`NewVehicleFields`), **Phone (optional)** for a new driver or person in charge. All are optional; empty Seats means no limit. A listed or turned-off pick has no extra columns. Assistants have no phone column. The Dialogs are `md` wide for the columns. In Put on a van, the typed seats count for the pax warning.

```
Vehicle                     Plate           Seats
[ Van rent Ali  New ▾ ]     [SAB 1234 A]    [No limit]
Driver                          Phone (optional)
[ Ahmad             New ▾ ]     [ 012-345 6789 ]
```

- **Saved with the form.** A picked new name shows in the field with a **New** badge, and a turned-off one with **Turn on**. Nothing is created until the Dialog's main button is pressed; **Cancel** creates nothing.
- **What is stored.** The request sends a name in place of an id: `transfer_vehicle_name`, `transfer_driver_name` and `transfer_guide_name` on `transfers.run`, and `boat_name`, `in_charge_name` and `assistant_names` on the sailing and job routes. A new name can come with `transfer_vehicle_registration` or `boat_registration` (at most 30 characters), `transfer_vehicle_seats` or `boat_seats` (1 to 9999), `transfer_driver_phone` or `in_charge_phone` (checked like the phone in Settings, read as a number of the property's country, saved in E.164). The Dialog sends them only for a new name, and the server only uses them when it adds the row: a listed row keeps its own registration, seats and phone. A name and an id for the same field are refused. `AddPickedNames` adds the row first, in the run's transaction (`SaveWithPickedNames` for boats), through `SaveTransportVehicle` (the run's mode, the name, the registration and seats if given) or `SaveTransportCrewMember` (the name, the phone if given, own staff). A refused run adds nothing. An existing name of the same property and mode (case ignored) is reused, not added twice. The usual `transport_vehicle.created` or `transport_crew.created` is logged.
- **Who.** Anyone who can change the run (`reservations.manage`). Editing details (seats, registration, phone, works for) stays in Settings with `settings.manage`.
