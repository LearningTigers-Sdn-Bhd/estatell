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
- Vehicles are only the property's own. A subcontractor's van is not recorded.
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
- Dialog: Name, Phone (optional, the shared phone field; stored as E.164, a number without a country code is read as one of the property's country), Works for (optional; empty is own staff, a name is a subcontractor).
- The crew pickers on the Schedule and the Boat Trips board show each person's phone as a muted second line under the name.
- `SaveTransportCrewMember` logs `transport_crew.created` or `.updated`.

Both tabs need `settings.manage` ([URLs](03-routes.md#urls)).
