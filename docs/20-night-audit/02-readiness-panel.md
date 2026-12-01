# Readiness panel

## Purpose

Fix problems during the day so the audit has nothing to do at night. The panel is a Sheet, **Run Night Audit**, opened from the Front desk sidebar. It also runs the audit.

## Service

`AuditReadiness` (`app/Services/NightAudit/`) reads the checks for the current business date and returns `ReadinessItem` rows, blockers first. It writes nothing and is scoped to the property. `RunNightAudit` calls it for the gate below.

## Checks

| Check (`AuditCheck`)                                      | Rule on business date D                                                                                                                                                                                                                                                                                          | Blocker | Row button                                                     |
| --------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- | -------------------------------------------------------------- |
| `InHouseWithoutRoom` No room or bed tonight               | CheckedIn, with a night on D that has no room and no bed                                                                                                                                                                                                                                                         | **Yes** | **Assign** (`AutoAssignRooms`)                                 |
| `ArrivalNotCheckedIn` Not checked in                      | Confirmed, arrival on or before D, `late_arrival_expected` off                                                                                                                                                                                                                                                   | No      | **Open** the reservation                                       |
| `DepartureNotCheckedOut` Not checked out                  | CheckedIn, departure on or before D. A [day use](../12-reservations/10-day-use.md#night-audit) shows "Day use · ended 14:00" in the detail                                                                                                                                                                       | No      | **Open** the reservation                                       |
| `FolioOpenAfterCheckOut` Folio still open                 | An open Unit folio on a CheckedOut unit. Check-out closes the folio at 0 and it closes itself again at 0, so this means the guest left owing money                                                                                                                                                               | No      | **Open** the reservation                                       |
| `MasterNotBilled` Master folio not billed                 | An Open Master or ThirdParty folio with a balance above 0, on a reservation with no CheckedIn or Confirmed unit and at least one CheckedOut unit. With or without a payer. A company-paid one also counts in the company's [credit exposure](../15-city-ledger/04-credit-control-and-reports.md#credit-exposure) | No      | **Open folio**                                                 |
| `MoneyHeldOnClosedBooking` Money held on a closed booking | An Open folio with a balance below 0: a Unit folio of a Cancelled or NoShow unit, or a Master or ThirdParty folio on a reservation with at least one unit and no CheckedIn or Confirmed unit                                                                                                                     | No      | **Open folio**                                                 |
| `CarriedException` Left from an earlier audit             | An open `night_audit_exceptions` row with a unit, unless it is stale (see below). Planned: also a row with a facility booking, which opens its event or reservation                                                                                                                                              | No      | **Retry** (a room charge), **Open** the reservation (or event) |

A row is one reservation with one problem, so a group booking is one row, not one for each unit. The two folio checks are one row per reservation too: the detail sums the amount and names the folios ("Master F-0031 · MYR 1,700.00 owed", "MYR 250.00 to refund · F-0044"), with the payer company or else the booker as the guest. A reservation whose units are all NoShow is Completed, so these checks read unit statuses, not the reservation status.

The two folio checks are warnings and the audit never acts on them (the wastays lesson: company billing must never trap the audit). The sheet summary therefore no longer says the audit settles warnings: "Ready to run. 2 reservations need a look." A reservation with several units can be opened to treat one unit by itself. An item with a policy is a warning: the audit runs and the policy decides (see [Audit run](03-audit-run.md#steps)).

## What a row says

Each row gives, in plain words: who and which reservation, what is wrong ("3 units — not checked in"), what the audit does if nobody touches it (**If you leave it**), and the buttons. `ReadinessAdvice` writes the words from the property's own policies, so they are what the audit will really do.

| Check                        | If you leave it                                                                                                                                                                                                                                                                                                               | Buttons                                                                                                                                                                                    |
| ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| No room or bed tonight       | The audit cannot run until the unit has a room.                                                                                                                                                                                                                                                                               | **Assign a room**                                                                                                                                                                          |
| Not checked in               | Keep as late arrival: kept, nothing charged. Mark no-show: marked no-show and the fee is charged.                                                                                                                                                                                                                             | **Check in** (link), **Mark no-show**                                                                                                                                                      |
| Not checked out              | Extend one night: one more night is charged. Block departure: no new night, you finish it later.                                                                                                                                                                                                                              | **Check out** (link), **Extend 1 night** (only when a unit departs on the business date, never a day use)                                                                                  |
| Folio still open             | The audit does not touch it.                                                                                                                                                                                                                                                                                                  | **Open folio** (link)                                                                                                                                                                      |
| Master folio not billed      | The audit does not touch it. Settle the folio to the city ledger, or collect the balance and close it.                                                                                                                                                                                                                        | **Open folio** (link, to that folio)                                                                                                                                                       |
| Money held on closed booking | The audit does not touch it. Refund the money, or post the charge it covers.                                                                                                                                                                                                                                                  | **Open folio** (link, to that folio)                                                                                                                                                       |
| Left from an earlier audit   | The reason, in words, from the stored refusal code (`folio_not_open` becomes "The folio was closed, so the night could not be charged."; `folio_settled_to_city_ledger` becomes "The folio was settled to the city ledger, so the charge could not be posted. Open a third-party folio for the company and route it there."). | **Retry** (RoomCharge only), **Open** (link). A `Facility` exception is its own row and opens the event Bookings tab or the reservation Activities & facilities tab, where **Post now** is |

Three buttons run a fix in place (**Assign**, **Mark no-show**, **Extend 1 night**). Three open a Dialog of the reservation page over the sheet:

| Button           | Dialog             | Notes                                                                                                                                                                                                           |
| ---------------- | ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Check in all** | `CheckInAllDialog` | A group row: one row for each unit, as on the reservation page.                                                                                                                                                 |
| **Check in**     | `CheckInDialog`    | One unit, with Collect now. A unit with no room offers **Assign a room**, which opens the reservation page.                                                                                                     |
| **Check out**    | `CheckOutDialog`   | One unit, with the folio balance and the deposit refund. A group row links to the [group check-out](../18-front-desk/05-group-check-out.md) page instead, where every room is settled and checked out together. |

`AuditDialogHost` loads what a Dialog needs from `GET night-audit/reservations/{reservation}` (`NightAuditReservationData`: the reservation, its units with the actions the user may use, the payment options) only when the button is pressed, and the sheet reloads when the Dialog closes. The Dialogs are the reservation page's own, so their rules, previews and refusals are the same. This is the one place a Dialog opens over another overlay (see [Form containers](../design-system/05-form-containers.md#hard-rules)). A user without `front-desk.check-in` or `front-desk.check-out` gets a link to the reservation page on a group row, and no button on a unit row. **Open folio** and **Open** are links, because the folio tab is a full page.

| Fix (`AuditFix`) | Action it calls   | Notes                                                                                                                                                                 |
| ---------------- | ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `assign`         | `AutoAssignRooms` | A free room or bed for the whole stay.                                                                                                                                |
| `no-show`        | `MarkNoShow`      | The fee of the no-show policy. The button asks first and names the total fee (`MYR 180.00`).                                                                          |
| `extend`         | `ExtendStay`      | One night, only for a unit that departs on the business date. A unit that is further past is refused: check it out. A day use is refused with `day_use_not_extended`. |

`RunAuditFix` runs a fix on the units the sheet lists for that reservation, or on one unit. It touches no unit that is not listed, so a unit that changed since the sheet loaded is skipped. The user is the actor, so the activity log names them. A unit an Action refuses does not stop the others: the answer says how many were done and why the rest were not. Fixes need `reservations.manage` as well as `night-audit.run`.

An exception stops being listed when someone resolves it. **Retry** resolves a room charge exception, **Fix price** resolves a package night whose price cannot hold its inclusions, and **Dismiss** resolves any exception staff have dealt with another way (all below).

## Retry a room charge

A `RoomCharge` exception means the night of that audit's business date was never posted. A closed date takes no postings, so the night can only post later. Fix the cause first (reopen the folio, open a third-party folio), then press **Retry**.

`RetryRoomCharge` (`app/Actions/NightAudit/`) takes the user and the exception:

1. The night is the unit's night on the business date of the exception's audit.
2. It calls `PostRoomCharges` for that night, with the user as the actor. The lines are posted on the **current** business date, like every posting. The room line keeps its key `night:{unit_night_id}` and its source, the unit night. Its description adds the night: "Room · night of 8 Oct", and its `service_date` is the night.
3. Posted, or already posted (the key exists): the exception is resolved (`resolved_at`, `resolved_by`) and leaves the panel.
4. Refused: nothing is written or logged and the exception stays open. The answer gives the reason of this try in words.

| Check, in order                                | Refusal                 |
| ---------------------------------------------- | ----------------------- |
| The exception is open and of type `RoomCharge` | `exception_not_retried` |
| The unit is CheckedIn or CheckedOut            | `unit_not_postable`     |
| Any refusal of `PostRoomCharges`               | that refusal            |

- One transaction with the unit locked, like the audit. Two clicks post once, because of the key.
- A posted or already posted night logs one activity on the reservation (`reservation.room_charge_retried`), with the unit, the exception and the night.
- A night whose stored price cannot hold its inclusions (`exceeds_night_amount`) is refused again: Retry never changes a stored price. Such a row shows **Fix price** instead of Retry (below).

## Fix price of a package night

A package night stored with an even split (before the fix to [package nights](../08-rates/03-pricing-strategies.md#package-nights-and-inclusions), or by an even `override_total` spread) can be smaller than its inclusions, so `PostRoomCharges` refuses it with `exceeds_night_amount` and Retry can never post it. Force close would leave the night uncharged.

```
┌ Fix package price · Room 202 · Dive Package ────────────┐
│ Package price          MYR 1,760.00 (kept)              │
│ Already charged        9 Oct  586.67                    │
│ Spread again over the nights not charged yet:           │
│   8 Oct   586.67  →  946.67                             │
│  10 Oct   586.66  →  226.66                             │
│ The 8 Oct night is charged after this.                  │
│                                    [Cancel] [Fix price] │
└─────────────────────────────────────────────────────────┘
```

When the nights not charged yet cannot cover their inclusions (here 9 and 10 Oct were both charged at the even split), the whole stay is spread again and the charged nights are corrected:

```
┌ Fix package price · Room 202 · Dive Package ────────────┐
│ Package price          MYR 1,760.00 (kept)              │
│ Spread again over the whole stay:                       │
│   8 Oct   586.67  →  1,066.67                           │
│   9 Oct   586.67  →    346.67 · charged, corrected      │
│  10 Oct   586.66  →    346.66 · charged, corrected      │
│ Charged nights are reversed and posted again at their   │
│ new price. The 8 Oct night is charged after this.       │
│                                    [Cancel] [Fix price] │
└─────────────────────────────────────────────────────────┘
```

`FixPackageNightPrice(User $actor, NightAuditException $exception, bool $canCorrectChargedNights = false): PostingResult` (`app/Actions/NightAudit/`). It returns what `RetryRoomCharge` returns, so the controller answers Retry and Fix price the same way. The exception row is locked first, like Retry, and everything runs in one transaction:

1. The unit's nights with no `night:{id}` line share the sum of their stored prices (`unit_nights.amount`): the package price minus the stored prices of the charged nights. Not the posted room lines, because a charged night posts its inclusions as separate lines. Charged nights are left as they are.
2. They are split with `PackagePricing::spreadByInclusions()`, flagged by their real place in the stay, so each night covers its own inclusions and only the stay's first night takes the one-off inclusions. The plan's inclusions and the unit's guests are the ones the posting uses. A night with an `override_amount` gets the new amount as its override and as `amount`. Any other night gets a new `amount`, with `extra_amount` split by the new amounts (as in `fitInclusions()`) and `base_amount` the rest.
3. **Whole stay.** When step 2 refuses because the nights left cannot cover their inclusions, and some nights are charged, the whole package price (the sum of every night's stored price) is spread over every night instead, the same way. Each charged night whose price changes is corrected through [`ChangeNightPrice`](../12-reservations/09-change-night-price.md) with the reason "Package price spread by inclusions": its lines are reversed and the night is posted again under `night:{id}:fix:{n}`, and it gets the new amount as `override_amount`. The nights not charged yet are written as in step 2.
4. It runs `RetryRoomCharge` for the exception's night in the same transaction, which posts it and resolves the exception.

- The package total never changes. It refuses with `package_below_inclusions` only when the whole stay cannot cover its inclusions (or the nights left cannot and none is charged): "The package price left (MYR 1,273.34) cannot cover these nights' inclusions. Change the price with Change price."
- Correcting charged nights is what Change price does, so the whole-stay spread also needs `reservations.change-price`. Without it the preview still shows the spread, with "Correcting charged nights needs the Change price permission." and **Fix price** disabled, and the Action refuses `change_price_required`. The controller passes the permission as `$canCorrectChargedNights`.
- The Dialog shows the old and new amount of each night from a preview (`POST night-audit/exceptions/{exception}/fix-price/preview`) before anything is saved. `PackageNightRespread` (`app/Services/NightAudit/`) works out the amounts and reads only; the preview and the Action both use it, so the Dialog shows what will be saved.
- The refusals, in order: `exception_not_retried` (not an open `RoomCharge` exception), `not_package_night` (the message is not `exceeds_night_amount` or the plan is not a Package), `package_below_inclusions`, `change_price_required`, then any refusal of `ChangeNightPrice` or `RetryRoomCharge`. A refusal writes nothing.
- Logged on the reservation: `reservation.package_nights_respread`, with `whole_stay` and the old and new amounts (and `charged`) of each night. Each corrected night also logs `reservation.night_price_changed`.
- Needs `reservations.manage` and `night-audit.run`, like Retry. Only on a carried `RoomCharge` exception with the message `exceeds_night_amount` on a Package plan; other plans use [Change price](../12-reservations/09-change-night-price.md).

## Dismiss an exception

**Dismiss** on any carried exception asks for a required reason and resolves it without posting (`resolved_at`, `resolved_by`, and the reason in the activity log, `night_audit.exception_dismissed`, logged on the unit's reservation). It is for an exception staff have handled another way, for example a night they charged by hand. Needs `night-audit.run`. Nothing is posted or reversed.

`DismissAuditException(User $actor, NightAuditException $exception, string $reason)` (`app/Actions/NightAudit/`) locks the row and refuses an exception that is already resolved (`exception_not_open`) or a blank reason (`reason_required`).

- The row buttons: a carried `RoomCharge` exception shows **Retry**, or **Fix price** when its message is `exceeds_night_amount` on a Package plan. Every carried exception also shows **Dismiss**. `ReadinessItem` carries `exceptionId` (the exception of a carried row) and `canFixPrice`, which replace `retryExceptionId`.
- `ReadinessActionData::fixPrice()` and `ReadinessActionData::dismiss()` open two Dialogs in the sheet's dialog host, on `FormOverlay`: the Fix price preview and the Dismiss reason. Like a fix, a refusal shows on the sheet and the sheet reloads.

- Retry needs `reservations.manage` as well as `night-audit.run`, like the fixes. Like a fix, a refusal shows on the sheet and the sheet reloads.
- The buttons show on a row with one carried exception, and on each entry of a row with several. A row with several carried exceptions has one entry per exception (not per unit), with the business date of its audit.
- Several carried exceptions on **one unit** read "2 issues — left from an earlier audit" and show their entries directly, with no units toggle and no group reasons (`ReadinessGroupData::flatUnits`). Over several units they read "3 issues on 2 units — left from an earlier audit" and keep the toggle.
- `ReadinessAdvice` says `exceeds_night_amount` in words: "The night's price is less than its inclusions, so it could not be split."

## Not built

| Check                  | Why                                                                                                |
| ---------------------- | -------------------------------------------------------------------------------------------------- |
| Pending payments       | Nothing creates a Pending payment: `RecordPayment` completes at once. Add it with online payments. |
| Channel booking errors | Module 21.                                                                                         |
| Overbooked nights      | Only channel bookings can overbook. Module 21. `NightAvailability` already shows the count.        |
| Mark late arrival      | Staff set `late_arrival_expected` on the booking. A later fix can add an Action.                   |

## The gate

`AuditReadiness::gate()` says whether a run that would start the audit may go ahead. `RunNightAudit` and the run route both use it. A date that is already Auditing is under way, so nothing gates it.

| Refusal                   | When                                                                                                                                                                             | Force skips it |
| ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- |
| `business_date_not_ended` | The system date in the property time zone is not after the business date. The day has not ended, so closing it would put the business date ahead of the calendar. Checked first. | **No**         |
| `blocked_by_readiness`    | A blocker is open.                                                                                                                                                               | Yes            |

A forced run (`night-audit.force` and a reason) passes `ignoreBlockers` and skips only `blocked_by_readiness`. **No role can close a day before it has ended**, so the business date never runs ahead of the calendar. After any audit the new date is today, so a second audit on the same day is always refused. A property that is days behind still catches up with audits back to back. A run that resumes a Failed audit is never gated. A scheduled run never forces, so it stops at either. The schedule runs after `audit_time` on the next day, so a scheduled run is never early.

The run route answers `business_date_not_ended` with the date and the next close: "29 Oct has not ended yet. It closes automatically at 00:00 on 30 Oct.", or "29 Oct has not ended yet. Run the audit after midnight." when the automatic audit is off.

Why: on 29 Oct 2026 a hotel's automatic audit closed 28 Oct at 00:00. At 00:48 a staff member on the owner account forced a run, which closed 29 Oct, a day that had just started, and put the business date a day ahead. Force used to skip both refusals.

## The sheet

Opened by the **Run Night Audit** button in the Operations group (shown to users with `night-audit.run` on a Live property). The nav item has an `action` and the sheet loads its data from `GET /p/{code}/night-audit` as JSON (`night-audit.show`), so nothing loads until it opens.

| State     | What it shows                                                                                                                                                                                        | Buttons                  |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ |
| Not ended | "Trading on 29 Oct". A notice of the last audit and the next close (below), then **Fix before running** and **Needs a look**, so staff can fix things during the day. No run and no force is offered | Close                    |
| Ready     | "Closes 12 Oct and opens 13 Oct". **Fix before running** (blockers), **Needs a look** (warnings), or "Everything is ready"                                                                           | Cancel, **Run audit**    |
| Blocked   | The same. **Run audit** is disabled. Users with `night-audit.force` see **Force close…**, which asks for a reason. Others read "Ask a manager to fix these or to force close."                       | Cancel, **Force close**  |
| Running   | The seven steps with their counts, refreshed every 3 seconds                                                                                                                                         | Close                    |
| Failed    | The step it stopped at. Finished steps are kept                                                                                                                                                      | Cancel, **Resume audit** |
| Completed | "Closed 12 Oct · now trading on 13 Oct", and "1 item needs a look" or "N items need a look"                                                                                                          | Done                     |

**Force close…** shows only when all four hold: the user has `night-audit.force`, the date is Open, the date has ended, and a blocker is open.

The Not ended notice says what already happened and when the date closes, with no conditions:

```
✓ 28 Oct was closed automatically at 00:00.
29 Oct is today's business date. It closes automatically at 00:00 on 30 Oct. You don't need to do anything.
```

A manual last audit reads "28 Oct was closed at 00:12 by Aisyah.". With the automatic audit off, the second line reads "Automatic audit is off. Run the audit after 00:00 on 30 Oct.". The data comes from `NightAuditSheetData`:

| Field           | Content                                                                                                                                                                     |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `lastAudit`     | `LastAuditData`: the last Completed audit's date, trigger, `runBy` (name, null for the scheduler), `forced`, and its completed day and time on the property's clock.        |
| `nextAutoAudit` | `NextAutoAuditData`: the day and time the automatic audit closes the current date (`DueAudits::dueAt()`, the rule the schedule uses). Null when the automatic audit is off. |

The sheet shows what its own run is doing until the audit of that date has finished, even before the queue picks the job up. A date that is Auditing when the sheet opens shows as Running or Failed.

## Routes

All under `/p/{code}/night-audit` (`night-audit.`), behind `live` and `can:night-audit.run`.

| Route                                                                                      | Purpose                                                                                                                                                   |
| ------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /` (`show`)                                                                           | The sheet data.                                                                                                                                           |
| `POST run`                                                                                 | Queue `RunNightAuditJob` for the current user. Body: `force`, `reason`. A blocker with no force gives 422. `force` without `night-audit.force` gives 422. |
| `POST reservations/{reservation}/units/{unit}/assign`                                      | `AutoAssignRooms`. Needs `reservations.manage`. 422 with a message when nothing is free.                                                                  |
| `POST exceptions/{nightAuditException}/retry` (`exceptions.retry`)                         | `RetryRoomCharge`. Needs `reservations.manage`. An exception of another property is a 404. A refusal answers 422 with the reason in words.                |
| `POST exceptions/{nightAuditException}/fix-price/preview` (`exceptions.fix-price.preview`) | `PackageNightRespread`: the old and new amount of each night not charged yet. Reads only. Needs `reservations.manage`.                                    |
| `POST exceptions/{nightAuditException}/fix-price` (`exceptions.fix-price`)                 | `FixPackageNightPrice`. Needs `reservations.manage`. A refusal answers 422 with the reason in words.                                                      |
| `POST exceptions/{nightAuditException}/dismiss` (`exceptions.dismiss`)                     | `DismissAuditException`. Body: `reason` (required). Needs `night-audit.run` only.                                                                         |

## Lessons from wastays

7 pre-close and 8 post-close blocking checks, most needing a person at night.
