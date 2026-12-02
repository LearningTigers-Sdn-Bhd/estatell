# Unit owners

> **Planned on 2026-12-02.** One operator runs many strata units, each with a different owner, in one building as one hotel. The operator links each unit to its owner. Each owner gets a login and sees only their own units. The build items are in [checklist.md](../checklist.md#36-unit-owners).

## Purpose

Condo-hotel and homestay operators in Malaysia lease or manage many units in one building. The owners are different people. Guests see one hotel. Owners keep asking the operator "was my unit booked?" on WhatsApp.

This module lets the operator:

1. Key in each owner and link the owner to the unit (the room) they own.
2. Give the owner a login.

The owner then opens a read-only portal and sees their units only: a calendar, their bookings and a monthly summary. They never see another owner's unit, and never see guest personal data.

## Terms

Terms follow the [Glossary](../overview.md#glossary).

| Term             | Means                                                                                                     | Do not use                          |
| ---------------- | --------------------------------------------------------------------------------------------------------- | ----------------------------------- |
| Unit             | One strata unit. In estatell it is a `Room`. The unit number is `rooms.number`                            | apartment, lot (in code)            |
| Unit owner       | The person or company that owns one or more units at a property. A record at one property (`unit_owners`) | owner (alone), landlord, investor   |
| Ownership        | The dated link of one unit to one unit owner (`room_owner_contracts`)                                     | contract (in UI), lease             |
| Unit owner login | A portal login for a unit owner. A `users` row with `is_unit_owner` and no `property_id`                  | owner user, owner account           |
| Unit owner link  | One `unit_owner_users` row: login ↔ unit owner at one property. Pending, Active or Revoked                |                                     |
| Owner portal     | The pages for unit owner logins, at `/owner`                                                              | owner app, owner dashboard (as URL) |

"Owner" alone keeps its old meaning: the property's top staff role (`PropertyOwners`). Never use it for a unit owner, in code, docs or UI.

## Decisions

| Area                | Decision                                                                                                                                                                                                    |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| One building        | One `Property`. Each unit is a `Room`. No new unit table. The unit number is the room number                                                                                                                |
| Who sets it up      | Staff with `settings.manage`, on **Settings › Property › Unit owners**. No new permission                                                                                                                   |
| Owner record        | `unit_owners`: name, phone, notes. One per owner per property. Archived, never deleted                                                                                                                      |
| Ownership           | `room_owner_contracts` with `starts_on` and `ends_on` (nullable). One owner per room at a time, enforced by the database. An owner may hold many rooms. No co-owners                                        |
| Handover            | Staff end the old ownership, then add the new one. The old owner keeps the history of their own dates. The new owner sees nothing before their `starts_on`                                                  |
| Nights of an owner  | A night dated `d` belongs to an ownership when `starts_on <= d` and (`ends_on` is null or `d <= ends_on`). The last night is `ends_on`. A handover on 1 Mar is: old `ends_on` 28 Feb, new `starts_on` 1 Mar |
| Login               | A fifth user kind, `users.is_unit_owner`. One login per unit owner. One login can link to unit owners at many properties                                                                                    |
| Setting the login   | A **Portal login email** field on the unit owner form, with the same rules as [company portal logins](../23-company-portal/01-company-portal.md#portal-login)                                               |
| Existing login      | A Pending link and an invitation. The login accepts it in the portal. Decided 2026-12-02: the owner consents before a property can show their login any data                                                |
| Access              | Read-only. `/owner` and `/owner/{property:code}/...`. Another owner's unit, or any unit not in the owner's dates, answers 404                                                                               |
| Isolation           | One class, `UnitOwnerScope`, decides every row an owner sees. No owner query may bypass it. See [Owner portal](04-owner-portal.md#isolation)                                                                |
| Guest privacy       | Never shown: guest names, phone, email, documents, notes, the reservation code, other units of the same booking. Decided 2026-12-02                                                                         |
| Amounts             | Hidden by default. A property setting, **Show room amounts to unit owners** (`property_settings.unit_owner_show_amounts`), turns them on. Decided 2026-12-02                                                |
| What an amount is   | The sum of `unit_nights.amount` of the owner's nights: room revenue before tax, before OTA commission, before the operator's share. It is not a payout. Never tax, folio lines, payments or fees            |
| Which stays         | Units that are Confirmed, Checked in or Checked out. Cancelled and No-show are left out                                                                                                                     |
| Which rooms         | Rooms of a Room room type (`sell_unit = Room`). Beds, dorms and day use are not shown in this release                                                                                                       |
| Unassigned bookings | A booking with no room yet has no owner and is not shown. The calendar says "Free means no booking is assigned to this unit yet"                                                                            |
| Feature flag        | Pennant `UnitOwners`, off by default. See below                                                                                                                                                             |

## Scope of this release

| In                                                                      | Not in (later)                                                            |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| Unit owners, ownership dates, owner logins, Pending invitations         | Revenue share, payout statements, owner ledger, PDF statements            |
| Owner portal: dashboard with units, calendar, bookings, monthly summary | Expenses and receipts, recurring unit costs                               |
| Staff page, property setting for amounts                                | Pooling, tiers, guaranteed return, fixed lease                            |
| Isolation, privacy rules and tests                                      | Free-stay quota, owners blocking their own unit, owner-use attribution    |
| Pennant flag and platform admin switch                                  | Fair room assignment across owners, dual-key rooms, per-unit OTA listings |
|                                                                         | MyInvois billing of owners, owner bank details, TIN, IC number            |

Payouts are the natural next module. The data here (rooms, owners, dated ownership) is what a payout statement needs.

## Feature flag

Pennant feature `UnitOwners` (`App\Features\UnitOwners`, `#[Name('unit-owners')]`), off by default. A platform admin turns it on per property. `PlatformFeature::UnitOwners` lists it. With the feature off the Settings item is hidden, the staff routes answer 404 through the `unit-owners` middleware, and the owner routes of that property answer 404 through `unit-owner`. Turning it off keeps all data.

## Files

| File                               | Covers                                                                          |
| ---------------------------------- | ------------------------------------------------------------------------------- |
| [Data model](02-data-model.md)     | Tables, constraints, enums, models, the fifth user kind                         |
| [Staff pages](03-staff-pages.md)   | Settings › Unit owners, Actions, login rules, staff routes                      |
| [Owner portal](04-owner-portal.md) | Access, isolation, pages, props, owner routes                                   |
| [Build plan](05-build-plan.md)     | Streams for parallel agents, file ownership, shared contracts, tests, checklist |

## Lessons from HostPlatform

We read HostPlatform's public app and help pages (analysis saved outside the repo, 2026-12-01). What we take:

- A building is one property. Units belong to owners. Ownership carries dates, so a sale does not rewrite history.
- The owner sees only their own units and a read-only view. The operator's margins stay hidden.
- Money rules (revenue share, expenses, payouts, audit freeze) are a separate layer on top. We build that later.

What we leave out for now is listed under "Not in". HostPlatform's server code was not observed, so its edge cases (mid-month handovers, cancelled OTA bookings) are our own decisions here.

## To verify

- Whether a moved stay (night 1 in room A, night 2 in room B) shows on each owner's calendar for its own night only. The rule follows `unit_nights.room_id` of each night, so it should. A test proves it.
- Whether a Cancelled unit keeps `room_id` on its nights. The rule hides them by unit status, so it does not matter.
