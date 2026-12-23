# Calculation

The exact rules for one owner statement and the forecast. One class, `OwnerStatementCalculator` (`app/Services/OwnerStatements/`), applies them. The statement page, the issue Action, the PDF and the forecast all read its output. No other code does this arithmetic, except the made-up example on the Configuration page (`StatementExampleData`). For many owners at once, `context()` reads what they share in a month (the base, the costs, who carries them and the booked nights) one time, and `statement()` takes it as an optional third argument. The statement list passes one context to every owner, so each extra owner costs about four queries. Terms and decisions are in the [Overview](01-overview.md).

## What counts

The same rules as the owner portal ([Unit owners](../36-unit-owners/01-overview.md#decisions)):

- Nights of units that are Confirmed, Checked in or Checked out (`UnitOwnerScope::VISIBLE_STATUSES`). Cancelled and No-show are left out.
- Rooms of a Room room type only (`sell_unit = Room`). Beds, dorms and day use are not in this release.
- A night belongs to the owner when it falls inside one of the owner's ownerships ([window rule](../36-unit-owners/02-data-model.md#window-rule)).
- A booking with no room yet has no owner. It earns nothing for anyone until a room is assigned.

## Steps for one owner and one month

An owner can hold several ownerships in the month (many units, or one unit before and after a gap). Each ownership is a **line**. The calculator works line by line, then adds up.

For each ownership `c` of the owner that touches the month, on room `u`:

1. **Revenue.** For each night of `u` inside the month and inside `c`'s window, take the night's amount (`unit_nights.amount`).
    - Revenue base **Before OTA**: use the amount as it is.
    - Revenue base **After OTA**: multiply by `1 − p/100`, where `p` is `ota_commission_percent` of the booking's source. A source with no commission, or any non-OTA source, has `p = 0`.
    - Add the nights up, then round once to 2 decimals: `revenue_c`.
2. **Costs.** For each cost `k` that applies to the month (see [Which costs apply](#which-costs-apply)) and covers room `u`:
    - Find the unit's weight `w` for that cost (see [Allocation](#allocation)).
    - The part of the month that `c` held: `held = days of the month inside c's window ÷ days in the month`.
    - `cost_k,c = round(amount_k × w × held, 2)`.
    - `costs_c` is the sum of the `cost_k,c`.
3. **Distributable.** `net_c = revenue_c − costs_c`. It may be negative.
4. **Owner amount.** `owner_c = round(net_c × share_c ÷ 100, 2)`, where `share_c` is the ownership's `owner_share_percent`.
5. **Operator amount.** `operator_c = net_c − owner_c`. It is stored for staff and never shown to an owner.

The statement totals are the sums over the owner's lines: `revenue`, `costs`, `net`, `owner_amount`, and `operator_amount` for staff.

### Rounding

Money is `decimal(12,2)`. The calculator works in whole cents and rounds half away from zero. It rounds at three points only: a line's revenue, each cost line, and the owner amount. The operator amount is a subtraction, so owner plus operator always equals net with no stray cent. Totals are sums of rounded line figures. A test proves that the totals on the page equal the sum of the lines on the page.

### Allocation

`w` is the unit's weight for cost `k`. The pool is the rooms the cost covers: every active room of a Room room type (scope **All units**), or the chosen rooms (scope **Chosen units**). A room with no owner on some days is still in the pool. Its part stays with the operator for those days.

| Allocation           | Weight of unit `u`                                                                      |
| -------------------- | --------------------------------------------------------------------------------------- |
| **Equally**          | `1 ÷ N`, where `N` is the number of rooms in the pool                                   |
| **By nights booked** | `n_u ÷ Σn`, where `n_u` is the booked nights of `u` in the month, for any owner or none |

If `Σn` is zero in the month, **By nights booked** falls back to **Equally** for that month. A cost with one chosen unit gives that unit all of it, so "assign this cost to unit A-12-03" is a cost with that one unit.

### Which costs apply

A cost applies to a month when it is not archived and one of these holds:

| Recurrence  | Applies to month `M` when                                                                                   |
| ----------- | ----------------------------------------------------------------------------------------------------------- |
| **Once**    | `starts_on` falls in `M`                                                                                    |
| **Monthly** | `starts_on` is on or before the last day of `M`, and `ends_on` is empty or on or after the first day of `M` |

A cost is never prorated by its own dates. A monthly cost that starts on 20 May is a full cost in May.

## Worked example

Property with 10 rooms, all with owners who hold the full month. Month: May 2027 (31 days). Unit A-1, share 70%.

| Item                                                                                      | Value                                |
| ----------------------------------------------------------------------------------------- | ------------------------------------ |
| A-1 booked nights                                                                         | 20                                   |
| 10 nights from direct bookings at RM 200                                                  | RM 2,000.00                          |
| 10 nights from Airbnb at RM 200, source commission 15%                                    | RM 2,000.00 before OTA               |
| Cost: Cleaning supplies, RM 300, once, all units, **Equally** (N = 10)                    | RM 30.00 for A-1                     |
| Cost: Utilities, RM 1,550, monthly, all units, **By nights** (155 nights in the building) | 1,550 × 20 ÷ 155 = RM 200.00 for A-1 |
| Costs on A-1                                                                              | RM 230.00                            |

| Step                  | Before OTA               | After OTA                       |
| --------------------- | ------------------------ | ------------------------------- |
| Revenue               | 2,000 + 2,000 = 4,000.00 | 2,000 + 2,000 × 0.85 = 3,700.00 |
| Costs                 | 230.00                   | 230.00                          |
| Distributable         | 3,770.00                 | 3,470.00                        |
| Owner amount (70%)    | **2,639.00**             | **2,429.00**                    |
| Operator amount (30%) | 1,131.00                 | 1,041.00                        |

At 90/10 the same month, Before OTA, gives the owner 3,393.00 and the operator 377.00.

Part month: if A-1 changed owner after 14 May, the first owner held 14 of 31 days. Their costs are `round(230 × 14 ÷ 31, 2) = 103.87`. Their revenue is the nights on or before 14 May. The new owner holds the other 17 days and carries `round(230 × 17 ÷ 31, 2) = 126.13`. Here the two parts add to 230.00. In other months they can differ from the cost by one cent, because each line rounds on its own. That is accepted, and each statement shows the figures it has.

## Forecast

The forecast runs the same calculator for the next 12 months, starting with the current month, with these differences:

- Nights are the nights already booked in Confirmed, Checked in and Checked out units, whenever they fall. Future months show bookings made so far, not a prediction.
- Costs follow [Which costs apply](#which-costs-apply): monthly costs continue until their `ends_on` (or without end), one-off costs appear only in their month.
- The current month mixes nights already stayed with nights still to come.
- The OTA commission percent and the revenue base are today's values.
- Ownerships that end inside the window stop at their `ends_on`. A unit the owner does not hold on a day adds nothing.
- The owner sees a plain label: "Based on bookings so far. Not a promise."

The forecast is never stored.

## Draft and out of date

- A **draft** is a calculation on today's data. It is never stored.
- An issued statement is **out of date** when a fresh calculation for the same month gives a different `owner_amount`, `revenue` or `costs` than its snapshot. Staff see this badge and can reissue. Owners never see it.

## Tests

The calculator is the money logic, so it gets the most tests. In `tests/Feature/OwnerStatements/OwnerStatementCalculatorTest.php` and `tests/Unit/` where no database is needed:

- Both revenue bases, with a commission of 0, 15 and 100 percent, and a non-OTA source that carries a stray percent.
- Shares 70, 90, 62.5, 0 and 100. A negative net gives a negative owner amount.
- Both allocations, the fallback to Equally, a single chosen unit, a pool that includes an unowned unit.
- A mid-month handover: two owners, one room, revenue by nights and costs by days.
- Once and Monthly costs: first month, last month, month outside, archived.
- Cancelled and No-show nights excluded, bed room types excluded, another property's rows ignored.
- Rounding: totals equal the sum of the lines, owner plus operator equals net.
- The forecast: a monthly cost continues, a one-off cost does not, an ownership ending inside the window.
