# Roles and permissions

## Purpose

Control what each staff member can do, per property.

## Package

`spatie/laravel-permission` v8.3 in **teams mode**.

- `config/permission.php`: `teams => true`, `team_foreign_key => property_id`.
- Set these **before** running the package migrations.
- `EnsurePropertyAccess` (see [Routing](../routing.md)) resolves the property from the raw `{property}` code and calls `setPermissionsTeamId($property->id)`. Register it before `SubstituteBindings`, so route model bindings and policies already see the right team.

## Data model

```
roles    spatie columns + property_id (NOT NULL, FK) + default_role (nullable)
         UNIQUE (property_id, default_role) WHERE default_role IS NOT NULL
```

- `App\Models\Role` extends the package model (`config/permission.php`) and casts `default_role` to `DefaultRoleEnum`.
- `default_role` marks a seeded role. Custom roles leave it null. The role `name` is the label at seed time.
- Every role belongs to one property. There are no global roles.

## Enums

- `PermissionEnum`: every permission name. Permissions are added **per module**: each module adds its own cases and their default-role mapping in its own commit.
- `DefaultRoleEnum`: Owner, Manager, FrontDesk, Housekeeping, Finance. Finance is for the bookkeeper (folios, payments, city ledger, reports); it was called Accounts until renamed to match the Finance sidebar context. `permissions()` returns each role's defaults. Owner returns every case.

## Default permissions

| Permission                         | Guards                                                                                               | Owner | Manager | Front desk, Housekeeping, Finance |
| ---------------------------------- | ---------------------------------------------------------------------------------------------------- | ----- | ------- | --------------------------------- |
| `settings.manage`                  | Property settings pages                                                                              | ✓     | ✓       | –                                 |
| `staff.view`                       | Staff list                                                                                           | ✓     | ✓       | –                                 |
| `staff.manage`                     | Invite, deactivate, reactivate, assign roles                                                         | ✓     | ✓       | –                                 |
| `roles.manage`                     | Create roles, edit role permissions                                                                  | ✓     | –       | –                                 |
| `notification.manage`              | Property notification settings                                                                       | ✓     | –       | –                                 |
| `rates.view`                       | Rate calendar (view)                                                                                 | ✓     | ✓       | ✓                                 |
| `rates.manage`                     | Edit rates and restrictions in the calendar                                                          | ✓     | ✓       | –                                 |
| `rates.override-restrictions`      | Book past a rate restriction at the front desk                                                       | ✓     | ✓       | –                                 |
| `channel.view`                     | Channel Manager (view), while the `ChannelManager` feature is on                                     | ✓     | ✓       | –                                 |
| `channel.reply`                    | Reply to OTA guest messages and reviews, while the `ChannelManager` feature is on (added 2026-12-18) | ✓     | ✓       | Front desk                        |
| `guests.view`                      | Guest list and guest page                                                                            | ✓     | ✓       | Front desk, Finance               |
| `guests.manage`                    | Add and edit guests, tags, VIP mark, notes                                                           | ✓     | ✓       | Front desk                        |
| `guests.blacklist`                 | Blacklist a guest, remove from the blacklist                                                         | ✓     | ✓       | –                                 |
| `guests.view-documents`            | See, add, edit guest ID documents and scans                                                          | ✓     | ✓       | Front desk                        |
| `guests.merge`                     | Merge duplicate guests                                                                               | ✓     | ✓       | –                                 |
| `guests.anonymize`                 | Archive a guest (permanently removes personal data)                                                  | ✓     | –       | –                                 |
| `registration-card.manage-terms`   | Registration terms: publish, add documents, apply templates                                          | ✓     | ✓       | –                                 |
| `registration-card.sign`           | Prepare, complete and sign a registration card                                                       | ✓     | ✓       | Front desk                        |
| `registration-card.send-link`      | Email a guest the link to sign remotely                                                              | ✓     | ✓       | Front desk                        |
| `registration-card.void`           | Void a registration card                                                                             | ✓     | ✓       | –                                 |
| `front-desk.check-in`              | Check in a unit                                                                                      | ✓     | ✓       | Front desk                        |
| `front-desk.check-out`             | Check out a unit                                                                                     | ✓     | ✓       | Front desk                        |
| `front-desk.check-in-without-card` | Check in a unit that has no signed registration card                                                 | ✓     | ✓       | –                                 |
| `front-desk.waive-fees`            | Choose Do not charge on a cancellation or no-show fee                                                | ✓     | ✓       | –                                 |
| `front-desk.undo-check-in`         | Undo a check-in made on the open business date                                                       | ✓     | ✓       | –                                 |
| `front-desk.undo-check-out`        | Undo a check-out made on the open business date                                                      | ✓     | ✓       | –                                 |
| `reservations.view`                | Reservations list and reservation page                                                               | ✓     | ✓       | Front desk, Finance               |
| `reservations.manage`              | Create reservations, add units, attach guests, edit group and add-ons                                | ✓     | ✓       | Front desk                        |
| `reservations.change-price`        | Change the price of booked nights                                                                    | ✓     | ✓       | Finance                           |
| `events.view`                      | Events list and event pages (with the Facilities feature)                                            | ✓     | ✓       | Front desk, Finance               |
| `events.manage`                    | Create, edit, confirm and cancel events                                                              | ✓     | ✓       | Front desk                        |
| `facilities.book`                  | Book, change and cancel facility bookings (with the Facilities feature)                              | ✓     | ✓       | Front desk                        |
| `folio.post-charge`                | Post a manual charge to a unit's folio                                                               | ✓     | ✓       | Front desk, Finance               |
| `folio.reverse`                    | Reverse a folio line                                                                                 | ✓     | ✓       | Finance                           |
| `folio.transfer`                   | Transfer lines between folios and manage routing                                                     | ✓     | ✓       | Finance                           |
| `folio.discount`                   | Apply a Percent or an unchanged Fixed discount, remove a discount                                    | ✓     | ✓       | Front desk, Finance               |
| `folio.discount-open`              | Apply an Open discount, or change the amount of a discount                                           | ✓     | ✓       | Finance                           |
| `folio.close`                      | Close a folio with a balance of 0                                                                    | ✓     | ✓       | Front desk, Finance               |
| `folio.reopen`                     | Reopen a Closed folio                                                                                | ✓     | ✓       | Finance                           |
| `folio.manual`                     | Manual Folio Editor, past and migrated stays, old system balances                                    | ✓     | ✓       | –                                 |
| `folio.view-manual-entries`        | See the Manual marker and its reason on folio lines                                                  | ✓     | ✓       | Finance                           |
| `folio.waive-tax`                  | Stop charging a tax for one unit because it was paid elsewhere                                       | ✓     | ✓       | Front desk, Finance               |
| `payment.record`                   | Record a payment, download a receipt                                                                 | ✓     | ✓       | Front desk, Finance               |
| `payment.refund`                   | Refund a payment to its own method, void a payment, refund a folio's credit                          | ✓     | ✓       | Front desk, Finance               |
| `payment.refund-other-method`      | Refund to a method other than the payment's own, with a reason                                       | ✓     | ✓       | Finance                           |
| `company.view`                     | Companies list and page, pick a company on a booking                                                 | ✓     | ✓       | Front desk, Finance               |
| `company.manage`                   | Create, edit, suspend and reactivate companies                                                       | ✓     | ✓       | Finance                           |
| `company.credit-override`          | Pass a credit limit check, with a reason                                                             | ✓     | ✓       |                                   |
| `city-ledger.invoice`              | Settle a folio to City ledger, void an AR invoice                                                    | ✓     | ✓       | Finance                           |
| `city-ledger.credit-note`          | Issue and void AR credit notes                                                                       | ✓     | ✓       | Finance                           |
| `city-ledger.payment`              | Record and void AR payments                                                                          | ✓     | ✓       | Finance                           |
| `city-ledger.allocate`             | Allocate AR payments, reverse allocations                                                            | ✓     | ✓       | Finance                           |
| `reports.view`                     | Report pages, report exports, the night audit packet                                                 | ✓     | ✓       | Finance                           |
| `front-desk.view`                  | Timeline View, Room View                                                                             | ✓     | ✓       | Front desk                        |
| `housekeeping.view`                | Housekeeping board, print and export                                                                 | ✓     | ✓       | Front desk, Housekeeping          |
| `housekeeping.update`              | Mark clean or dirty, assign, priority, DND, remark, raise Needs maintenance                          | ✓     | ✓       | Front desk, Housekeeping          |
| `housekeeping.inspect`             | Mark a room Inspected                                                                                | ✓     | ✓       | Front desk                        |
| `housekeeping.edit-times`          | Correct housekeeping IN and OUT times                                                                | ✓     | ✓       | Front desk                        |
| `guest-requests.view`              | Guest requests list, reservation Requests tab, board tag                                             | ✓     | ✓       | Front desk, Housekeeping          |
| `guest-requests.manage`            | Open, edit, assign, cancel and reopen guest requests                                                 | ✓     | ✓       | Front desk                        |
| `guest-requests.resolve`           | Start and resolve guest requests                                                                     | ✓     | ✓       | Front desk, Housekeeping          |
| `ai-chats.close`                   | Close a chat in Chat handovers, so the next message starts a new chat                                | ✓     | ✓       |                                   |
| `booking-website.manage`           | Booking website: General, Design, Content, Rates and SEO tabs                                        | ✓     |         |                                   |
| `booking-website.publish`          | Publish or unpublish the booking website                                                             | ✓     |         |                                   |
| `booking-website.api`              | Booking website: API token and return addresses                                                      | ✓     |         |                                   |
| `booking-website.payment-mode`     | Booking website: switch payments between Test and Live                                               | ✓     |         |                                   |
| `einvoice.view`                    | E-invoice list and submission page                                                                   | ✓     | ✓       | Finance                           |
| `einvoice.manage`                  | Submit, cancel, credit-note and consolidate e-invoices                                               | ✓     | ✓       | Finance                           |
| `payouts.view`                     | Finance › Payouts: bookings, commission and payout vouchers from Estatell                            | ✓     |         |                                   |

Later modules add rows here. Their module docs list their permissions.

## Seeding and syncing

- `SeedDefaultRoles` creates the five default roles for a property with their default permissions. It runs when the property is created. It is idempotent: existing roles keep their permissions, so it never undoes an owner's edits.
- `SyncPermissions` creates a permission row for every new `PermissionEnum` case. It grants **only the permissions created in that run** to the default roles whose defaults include them. The Owner role therefore always gets every permission. Custom roles are never touched, and a permission an owner removed from a role stays removed. It is idempotent.
- A migration calls `SyncPermissions`. A module that adds permissions adds a migration that calls it again.

## Rules

- Permissions are global rows created from `PermissionEnum`.
- Default roles are seeded per property.
- Owners can create custom roles per property. Only the Owner role has `roles.manage` by default.
- The Owner role is locked: its permissions cannot be edited.
- Policies check the permission **and** that `property_id` matches.

## Actions

- `SyncPermissions`
- `SeedDefaultRoles`
- `AssignOwnerRole`: gives a user their property's Owner role. It sets and restores the permission team, so it also works outside `/p` routes (registration, migrations).
- `CreateRole`: a custom role with no permissions. The name is unique in the property (60 characters at most). Logs `role.created`.
- `UpdateRolePermissions`: saves the roles grid. It takes each listed role's ticked permissions, updates them in one transaction and clears the permission cache. It skips the Owner role and leaves unlisted roles alone. Only roles that changed are written, each logged as `role.permissions-updated` with old and new lists. Returns the number of changed roles.
- `AssignStaffRole`: gives a staff user one role, replacing the old one. Returns `false` for yourself, for an Owner when the actor is not an Owner, or when it would leave no active Owner. Logs `staff.role-assigned`. The request only accepts roles from `AssignableRoles` (Owner only for Owners, and only this property's roles).

## Pages and routes

| Page or action    | Route                                                                                                | Permission     |
| ----------------- | ---------------------------------------------------------------------------------------------------- | -------------- |
| Roles grid        | `GET /p/{code}/settings/roles` (`settings.roles.index`)                                              | `roles.manage` |
| New role          | `POST /p/{code}/settings/roles` (Dialog: name), back to the grid                                     | `roles.manage` |
| Save the grid     | `PUT /p/{code}/settings/roles` (`settings.roles.update`), body `roles: {role_id: [permission, ...]}` | `roles.manage` |
| Change staff role | `PUT /p/{code}/settings/staff/{user}/role` (Dialog on the Staff page)                                | `staff.manage` |

The roles page is one grid, as in wastays: permissions are rows and roles are columns. The page uses the fixed-height layout: the header and toolbar stay put and only the grid scrolls, in both directions.

```
[🔍 Search permissions] [Features: All ▾]                    [Collapse all]   [New role]
Permission                 │ 🔒 Owner │ Manager │ Front desk │ … │ Night manager
▾ Front desk          (10) │  10/10   │  10/10  │    8/10    │   │    6/10
    View front desk        │   ☑      │   ☑     │    ☑       │   │   ☑
▸ Setup               (10) │  10/10   │   9/10  │    0/10    │   │    0/10
                                         [ Unsaved changes  Discard  Save permissions ]
```

- Columns: default roles first, then custom roles. Each header shows the active staff count and "Custom" for custom roles.
- Rows sit under collapsible group rows from `PermissionEnum::group()`, all open on load. Each group row shows its permission count and, per role, how many it grants (for example 8/10). There are 8 feature groups: Front desk, Reservations, Guests, Folio and payments, Operations, Finance, POS and restaurant, Setup. Enum cases are listed in group order.
- The Features filter (a multi-select of the groups) and the search box filter rows in the browser, with no request. A group with a search match opens. When nothing matches, one row says so.
- Checkboxes are always live. The floating Save bar appears once something changes, and one save covers every role. Leaving with unsaved changes asks first. The Owner column is ticked and disabled.
- The header row, the permission column and the group names stay in place while scrolling.
- The request accepts only this property's role ids as keys, so another property's role fails validation.
- The sidebar shows Roles under **Team** for users with `roles.manage`.
- Not built yet: renaming and deleting custom roles (a column menu, as in wastays).

## Permission list

Each module doc lists its own permissions. `PermissionEnum` is the single source.
