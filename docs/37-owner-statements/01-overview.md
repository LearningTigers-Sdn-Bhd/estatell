# Owner statements

> **Built on 2026-12-02.** Builds on [Unit owners](../36-unit-owners/01-overview.md). The operator records the costs of a property, sets how revenue is split with each owner, and issues each owner a monthly statement. Each owner also sees a forecast of the months ahead. The build items are in [checklist.md](../checklist.md#37-owner-statements).

## Purpose

A homestay operator such as Homesuite manages many units for many owners and splits the profit with each owner (70/30, 90/10, whatever was agreed). The operator also runs hotels such as The Sigar Hotel, where every room has a different owner. Each owner wants a monthly earnings report and a look at the months ahead. The operator wants to record what the property costs and charge each unit its part.

Unit owners today shows owners their nights and room revenue. It has no money layer. This module adds it:

1. The operator sets the **revenue base** and the **owner share** for each ownership.
2. The operator records **property costs** and says which units carry them.
3. The system calculates one **statement** per owner per month. The operator reviews it and **issues** it.
4. The owner opens the statement in the portal, or downloads it as a PDF.
5. The owner also sees a **forecast** of the next months from bookings already made.

Estatell does not move money. The operator pays the owner outside the system. A statement says what is due. Nothing tracks whether it was paid.

## Terms

Terms follow the [Glossary](../overview.md#glossary) and [Unit owners](../36-unit-owners/01-overview.md#terms).

| Term            | Means                                                                                                             | Do not use                     |
| --------------- | ----------------------------------------------------------------------------------------------------------------- | ------------------------------ |
| Revenue base    | The room revenue the split starts from: **Before OTA** (full room revenue) or **After OTA** (less OTA commission) | basis, gross/net (alone)       |
| Owner share     | The percent of the distributable amount that goes to the owner. Set per ownership. The operator keeps the rest    | commission, cut, split (in UI) |
| Property cost   | A cost of running the property that the operator records and shares across units                                  | expense (in UI), bill          |
| Allocation      | How a cost is spread across the units it covers: **Equally** or **By nights booked**                              | split (in UI)                  |
| Distributable   | Revenue base minus the costs allocated to the unit, for one month                                                 | profit, net                    |
| Owner statement | The issued document that shows one owner's month: revenue, costs, share and the amount due to the owner           | payout, invoice, report        |
| Forecast        | The expected owner amount for a future month, from bookings already made and costs already recorded               | projection, budget             |

## Decisions

All decided with the user on 2026-12-02.

| Area               | Decision                                                                                                                                                                                                                                    |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Revenue base       | One property setting, `property_settings.owner_revenue_base`: `before_ota` or `after_ota`. The operator chooses. Default `before_ota`                                                                                                       |
| Before OTA         | Base revenue is `unit_nights.amount`: room revenue before tax and before any OTA commission                                                                                                                                                 |
| After OTA          | Base revenue is `unit_nights.amount` less the OTA commission of the booking's source. The commission is a percent on the booking source (`booking_sources.ota_commission_percent`, default 0). Only OTA sources can have one                |
| Owner share        | A percent per ownership (`room_owner_contracts.owner_share_percent`), 0 to 100, two decimals. 70, 90 and 62.5 are all fine. The property setting `owner_default_share_percent` (default 70) fills the field when staff add a unit           |
| Revenue and costs  | Split in the same ratio. The owner carries the share percent of the costs, because the share is taken from the distributable amount (revenue base minus costs)                                                                              |
| The formula        | Per unit and month: `owner amount = share% × (base revenue − allocated costs)`. The operator keeps the rest. No tax, no fees, no other deductions                                                                                           |
| Negative months    | Shown as they are. A negative owner amount reads "Due from owner" ("Due from you" to the owner) and is printed without the minus sign, beside that label. It is not carried into the next month. The operator settles it outside the system |
| Payment            | Outside the system. Estatell produces statements only. No paid flag, no bank details, no payment ledger                                                                                                                                     |
| Changing the share | Staff can correct a share until a statement that uses the ownership is issued. After that, end the ownership and add a new one with the new share. Old statements keep their numbers                                                        |
| Costs              | Recorded by staff. Each has a month (or a start and end for a monthly cost), a scope (all units, or chosen units) and an allocation method                                                                                                  |
| Allocation         | **Equally**: the amount divided by the number of units in scope. **By nights booked**: shared by each unit's booked nights that month. If no unit has nights, it falls back to equally                                                      |
| Unowned units      | A unit with no owner on some days is the operator's on those days. Its part of a cost on those days stays with the operator. It never reaches an owner                                                                                      |
| Part-month owners  | Revenue follows the nights the owner held. Costs follow the days the owner held, as a fraction of the days in the month                                                                                                                     |
| Statement          | One per owner per month. Calculated live as a draft. **Issue** freezes it as a snapshot. A correction is a new revision. The old revision stays, marked Superseded                                                                          |
| Who sees what      | An owner sees only issued statements of their own units, and the latest revision of each month. Never the operator's share, other owners, or costs of other units                                                                           |
| Forecast           | Next 12 months from confirmed bookings and recorded costs. Visible to the owner when **Show room amounts to unit owners** is on                                                                                                             |
| Statements and PDF | Issued statements are always visible to their owner. A PDF is made on demand from the snapshot (dompdf, already installed)                                                                                                                  |
| Feature flag       | The existing `UnitOwners` flag. No new flag                                                                                                                                                                                                 |
| Permissions        | `owner_statements.view` and `owner_statements.manage`, in the Finance group. Settings (revenue base, default share, OTA commission) stay under `settings.manage`                                                                            |

## Scope of this release

| In                                                                          | Not in (later)                                                        |
| --------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| Revenue base and owner share, set by the operator                           | Payments, paid flag, bank details, payout files                       |
| OTA commission percent per OTA booking source                               | OTA commission read from OTA payloads per booking                     |
| Property costs: once or monthly, all units or chosen units, two allocations | Receipts and attachments, supplier records, approvals                 |
| Monthly statement per owner: draft, issue, reissue, PDF                     | Tax on statements, MyInvois billing of owners, withholding            |
| Owner portal: statements list, statement page, PDF, forecast                | Emailing statements, WhatsApp delivery                                |
| Forecast of the next 12 months                                              | Pooling, tiers, guaranteed return, fixed lease, minimum payout        |
| Isolation, privacy rules and tests                                          | Carrying a negative month forward, owner-paid costs, free-stay quotas |

## Files

| File                               | Covers                                                                          |
| ---------------------------------- | ------------------------------------------------------------------------------- |
| [Calculation](02-calculation.md)   | The exact rules: base, allocation, shares, rounding, forecast, worked example   |
| [Data model](03-data-model.md)     | Tables, constraints, enums, models, snapshot shape                              |
| [Staff pages](04-staff-pages.md)   | Finance pages, settings, Actions, permissions, routes                           |
| [Owner portal](05-owner-portal.md) | Statements, statement page, PDF, forecast, isolation, routes                    |
| [Build plan](06-build-plan.md)     | Streams for parallel agents, file ownership, shared contracts, tests, checklist |

## To verify

- Whether Confirmed units of past days that staff never marked Checked in still count. The portal counts them today, so statements do too. A statement preview shows a note to staff: "N nights are still Confirmed."
- Which default roles get the two new permissions. Follow `payouts.view` and the city-ledger permissions when building the foundation.
