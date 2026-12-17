# Runs

A departure is the timetable: it runs every day at the same time. A **run** is what really runs on one date: one vehicle, its crew and its time. Boat runs are called **sailings** on screen. Table: [Data model](02-data-model.md#runs).

Boat sailings let a single date differ from the timetable without changing it:

- More than one boat on a departure (a busy 09:00 boat in).
- Another time for one date (today's 14:30 leaves at 15:00).
- A cancelled trip for one date.
- An extra trip that is not on the timetable.
- A **boat job** that carries no guests: diesel, linen, supplies, staff, maintenance.

Staff change sailings on the [Boat Trips board](08-boat-trips-board.md) and van runs on the [Transfers page](09-transfers-page.md).

## Main sailing

- A date with **no stored sailing** for a departure runs as the timetable: one sailing with the departure's default boat and crew. This sailing is not stored. `DateSailings` (`app/Services/Boats/`) builds it in memory, so a normal day needs no rows and no data entry.
- The first change on a date for a departure (boat, crew, time, a second boat, cancel) stores that sailing first, copying the departure's default boat and crew (`StoreMainSailing`). This is the **main sailing**: the departure's sailing on that date with the lowest id.
- Boat legs of that departure and date with no `transport_run_id` are on the main sailing. A leg is on another sailing only when staff move it there ([Move guests](#move-guests)).
- A later change to the departure's default boat or crew changes dates with no stored sailing only. Stored sailings keep what they copied.
- **Reset to timetable** deletes a departure's stored sailings for the date. It is refused while an added boat or an extra trip has guests (`sailing_has_guests`).
- Who is on a sailing: the legs whose `transport_run_id` points at it, and on the main sailing also the legs of that departure and date with no run.

## Times

- A departure sailing with null times uses the timetable. A changed time is stored on the sailing and shows "(changed)".
- Each boat of a departure can have its own time (boat 2 leaves at 09:30).
- **Unit times follow the sailing.** When a sailing's property-side time changes (Boat in: `arrives_at`, Boat out: `leaves_at`), `SaveSailing` sets `arrival_time` or `departure_time` on the units of its legs in the same transaction (`SetSailingUnitTimes`). Meals and the front desk lists follow.
- `UpdateBoatDeparture` moves upcoming unit times only for legs whose sailing has no time of its own.
- A guest already checked in keeps their arrival time.

## Seats

| Run                           | Limit                                                   |
| ----------------------------- | ------------------------------------------------------- |
| Main sailing with no boat set | The departure's seats (or the route's)                  |
| Any sailing with a boat       | The boat's seats, else the departure's seats, else none |
| Extra trip with no boat       | None                                                    |
| Van run                       | The van's seats, else none                              |

- The board shows the count per run: "9 / 12 seats".
- A departure's limit on a date is the sum of its sailings' limits, or no limit when any sailing has none. The booking pickers use this ([Seats](06-legs.md#seats)).
- Seats are never a refusal.

## Cancel

- **Cancel trip** cancels a departure on one date: all its sailings get `cancelled_at`. The board offers it only on the main sailing's menu, and says "(all boats)" when the departure has more boats that date. It is refused while any leg is on the departure on that date (`sailing_has_guests`, "Move the 6 guests first.").
- A cancelled departure leaves the booking pickers for that date, and `SetTransportLeg` refuses it (`departure_cancelled`).
- **Undo** clears `cancelled_at`. The board shows the cancelled departure muted, with Undo.
- An added boat or an extra trip with no guests is deleted (**Remove boat**, **Delete**), not cancelled. Refused while it has guests.

## Move guests

`MoveBoatTrips` moves boat legs to another sailing of the **same date and direction**:

- To another boat of the same departure, or to an extra trip: sets `transport_run_id`. The booked departure and the fare do not change.
- To another departure: runs `SetTransportLeg` with that departure, so the fare changes as for any departure change ([Charge](06-legs.md#charge)).
- The unit time follows the target sailing. The tick clears, because the guest is now on another boat.
- It runs on many legs at once and is all or nothing. A refused unit names the room ("Double · 104: …"). It locks the departures (by id), then the units (by id), as `SetTransportLegs`.
- Logs `reservation.boat_trip_moved` on each reservation.

## Jobs

A job is a run of kind Job: a vehicle and crew going out without guests, such as for fuel, supplies or staff. Boats and vans both have jobs. A boat job is added on the [Boat Trips board](08-boat-trips-board.md#trip-or-job), a van job on the [Transfers page](09-transfers-page.md#van-jobs).

- Fields: Job type, Leaves, Vehicle (Boat or Van), Crew (In charge and Assistants on a boat, Driver on a van), Note. The note is required for Other ("Say what the job is.").
- Job types: one list for both modes (`RunJobType`): Diesel, Linen, Supplies, Staff, Maintenance, Other.
- **Done** is a tick on the board. It records who and when (`done_at`, `done_by`), like the leg tick.
- A job can be changed or deleted while it is not done. A done job can only be un-ticked first.
- A job is not a guest trip: it has no seats, no fare, no direction and no effect on unit times or meals.
- A van job is not removed when it has no legs: no leg is ever on a job, so `runEndsWithLastLeg()` never reaches it.
- Each board keeps its own jobs: the boat job routes and reads take boat runs only, and the van job routes road runs only. A job of the other mode is a 404.
- **Maintenance** is a trip of one date, such as to the workshop and back. A vehicle out of use for days is not a job: turn off its Available switch on the [Vehicles](05-vehicles-crew.md#vehicles) tab.

## Van runs

A van run is a road run: the date, direction, pick-up time (`leaves_at`), vehicle (`vehicle_id`), driver (in charge in `transport_run_crew`) and an optional guide (the one crew row not in charge). It has no departure and no fixed time: it exists only for the road legs on it. Vans have no extra trips: a guest ride that was not booked is added as a leg on the reservation's Transport tab, so the fare is charged, and then put on a van. A van [job](#jobs) is the only road run with no legs.

- An **activity trip** is a road run of kind Activity: a booked session of an activity that needs a van, with no legs. See [Activity trips](12-activity-trips.md).
- **Placing.** `PlaceTransferOnRun` puts a road leg on the run of its date, direction, pick-up time, vehicle and driver, adding the run when there is none, and removes a run left with no leg (`runEndsWithLastLeg()`). With no vehicle and no driver the leg is on no run ("No van yet").
- `AssignTransfer` and `AssignTransferRun` call it from the Transfers page ([Put on a van](09-transfers-page.md#put-on-a-van)). `SetTransportLeg` calls it when a road leg on a run changes route or time. `ClearTransportLeg` removes an emptied run. `SyncTransfersToStay` (called by `ChangeUnitDates`, `ProcessEarlyDeparture` and `CheckOutAsDayUse`) moves road legs to the run of their new date.
- A run's end time is its pick-up plus the longest route time of its legs. A van job has no end time: it clashes with a run of its van that is on the road when it leaves. Two runs of one van that overlap in time are flagged on the Transfers page, jobs included; a run with no route time overlaps only a run at the same minute.

## Actions

Boat run Actions are in `app/Actions/Boats/`, van run Actions in `app/Actions/Transfers/`. Each locks what it changes, logs activity and returns a result for an expected refusal.

| Action                 | Does                                                                                                    | Logs                                                                     |
| ---------------------- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `SaveSailing`          | Sets the boat, crew and time of a sailing. Stores the main sailing first when needed. Moves unit times. | `boat_sailing.saved`                                                     |
| `AddSailingBoat`       | Adds another boat to a departure on a date                                                              | `boat_sailing.boat_added`                                                |
| `RemoveSailing`        | Deletes an added boat or an extra trip with no guests                                                   | `boat_sailing.removed`                                                   |
| `ResetDepartureDate`   | **Reset to timetable**: deletes the departure's stored sailings for the date                            | `boat_sailing.reset`                                                     |
| `CancelDepartureDate`  | Cancels a departure on a date, or undoes it                                                             | `boat_sailing.cancelled`, `.restored`                                    |
| `AddExtraSailing`      | Adds an extra guest trip                                                                                | `boat_sailing.extra_added`                                               |
| `SaveBoatJob`          | Adds or changes a boat job                                                                              | `boat_job.saved`                                                         |
| `DeleteBoatJob`        | Deletes a job that is not done                                                                          | `boat_job.deleted`                                                       |
| `SetBoatJobDone`       | Ticks or un-ticks a job                                                                                 | `boat_job.done`, `.undone`                                               |
| `MoveBoatTrips`        | Moves boat legs to another sailing ([Move guests](#move-guests))                                        | `reservation.boat_trip_moved`                                            |
| `SyncBoatTripsToStay`  | Clears `transport_run_id` and resets the time when a boat leg's date moves                              | none (the stay change logs)                                              |
| `AssignTransfer`       | Puts one road leg on a van, driver and pick-up time                                                     | `reservation.transfer_assigned`                                          |
| `AssignTransferRun`    | Runs `AssignTransfer` on several road legs, all or nothing                                              | as `AssignTransfer`; a new time logs `reservation.transfer_time_changed` |
| `SetTransportRunGuide` | Makes one crew member the van run's guide (not in charge), or removes the guide                         | `van_run.guide_set`                                                      |
| `SyncTransfersToStay`  | Moves road legs to the run of their new date                                                            | none (the stay change logs)                                              |
| `SaveVanJob`           | Adds or changes a van job                                                                               | `van_job.saved`                                                          |
| `DeleteVanJob`         | Deletes a van job that is not done                                                                      | `van_job.deleted`                                                        |
| `SetVanJobDone`        | Ticks or un-ticks a van job                                                                             | `van_job.done`, `.undone`                                                |

| Refusal              | When                                                                                          |
| -------------------- | --------------------------------------------------------------------------------------------- |
| `sailing_has_guests` | Cancel, remove or reset while guests are on it                                                |
| `boat_unavailable`   | An unavailable boat or crew member that is not already on the sailing, or of another property |
| `in_charge_required` | Assistants without anyone in charge                                                           |
| `date_closed`        | A date before the business date. Past dates are read only.                                    |
| `job_done`           | Changing or deleting a done job                                                               |
| `note_required`      | A job of type Other with no note                                                              |

Sailings for dates before the business date stay as they were.
