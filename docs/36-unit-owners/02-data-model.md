# Data model

All tables are scoped by `property_id`. Money columns are not needed in this release.

## Tables

```
users                     + is_unit_owner (bool, default false)
                            CHECK users_one_kind_check becomes
                              num_nonnulls(property_id, partner_id) + is_admin::int
                                + is_company_user::int + is_unit_owner::int = 1
                            (admin, staff, partner user, company user or unit owner login)

unit_owners               id, property_id, name (string 120), phone (string 40, nullable),
                          notes (string 500, nullable), archived_at (nullable), timestamps
                          CHECK name = btrim(name) AND name <> ''
                          UNIQUE (property_id, lower(name)) WHERE archived_at IS NULL

unit_owner_users          id, property_id, unit_owner_id, user_id, status (UnitOwnerLinkStatus),
                          invited_by (nullable users), last_sent_at, accepted_at, revoked_at (all nullable),
                          timestamps
                          UNIQUE (unit_owner_id) WHERE status IN ('pending', 'active')
                          UNIQUE (property_id, user_id) WHERE status IN ('pending', 'active')
                          CHECK status IN ('pending', 'active', 'revoked')
                          CHECK status <> 'active' OR accepted_at IS NOT NULL
                          CHECK status <> 'revoked' OR revoked_at IS NOT NULL
                          INDEX (user_id)

room_owner_contracts      id, property_id, room_id (restrict), unit_owner_id (restrict),
                          starts_on (date), ends_on (date, nullable), timestamps
                          CHECK ends_on IS NULL OR ends_on >= starts_on
                          EXCLUDE USING gist (room_id WITH =, daterange(starts_on, ends_on, '[]') WITH &&)
                          INDEX (property_id, unit_owner_id), INDEX (property_id, room_id)

property_settings         + unit_owner_show_amounts (bool, default false)
```

Notes:

- The table is `room_owner_contracts` for the database. In UI and docs it is **ownership**.
- `daterange(starts_on, ends_on, '[]')` with a null `ends_on` is open-ended, so a room cannot have two owners at once. The `btree_gist` extension is already used by `unit_day_uses_no_overlap`.
- The database cannot check that the room and the owner belong to the same property. `AssignRoomOwner` checks it, and a test proves it.
- `unit_owner_users` copies `company_users`. The two unique indexes keep one login per unit owner, and one unit owner per login at each property, so `/owner/{code}` always knows who the login is.
- `user_id` is never null. A new email creates the login at once with a temp password. There are no email tokens.
- Foreign keys: `property_id` cascades on delete like `company_users`. `room_id`, `unit_owner_id` and `user_id` restrict.

## Enums

| Enum                    | Cases                                                                      | Notes                                                                                                |
| ----------------------- | -------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `UnitOwnerLinkStatus`   | `Pending`, `Active`, `Revoked`                                             | Same cases, labels and `canTransitionTo()` as `CompanyUserStatus`. Has `isOpen()`                    |
| `UnitOwnerLoginOutcome` | `Unchanged`, `Removed`, `Created`, `Invited`, `Refused`                    | What saving the login email did                                                                      |
| `UnitOwnerLoginRefusal` | `OtherKindOfAccount`, `TakenByOtherOwner`, `NotAvailable`, `OwnerArchived` | `message()` never names another property or owner                                                    |
| `OwnerNightState`       | `Booked`, `Free`, `OwnerStay`, `Blocked`, `NotOwned`                       | A calendar cell. `OwnerStay` is a block with reason `owner_use`. `Blocked` is any other block reason |

Each enum has `label()` and `options()`, and `tone()` where shown, as the enum rules ask.

## Models

| Model               | Relations and scopes                                                                                                                                                     |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `UnitOwner`         | `property()`, `contracts()` (HasMany `RoomOwnerContract`), `links()` (HasMany `UnitOwnerUser`), `openLink()` (HasOne where status open), scope `active()` (not archived) |
| `UnitOwnerUser`     | `property()`, `unitOwner()`, `user()`, scope `open()` (Pending or Active). Cast `status`. Mirrors `CompanyUser`                                                          |
| `RoomOwnerContract` | `property()`, `room()`, `unitOwner()`, scope `current(CarbonImmutable $date)` (the window contains the date), scope `open()` (`ends_on` null)                            |
| `Room`              | `+ ownerContracts()` (HasMany `RoomOwnerContract`)                                                                                                                       |
| `User`              | `+ is_unit_owner` cast and `@property`, `+ unitOwnerLinks()` (HasMany `UnitOwnerUser`)                                                                                   |
| `PropertySetting`   | `+ unit_owner_show_amounts` cast `boolean` and `@property`                                                                                                               |

Factories: `UnitOwnerFactory`, `UnitOwnerUserFactory` (states `pending()`, `active()`, `revoked()`), `RoomOwnerContractFactory`, and `UserFactory::unitOwner()` (sets `is_unit_owner`, no property, verified email).

## Window rule

An ownership covers a night dated `d` when `starts_on <= d` and (`ends_on` is null or `d <= ends_on`). The same rule applies to the calendar, the bookings list, the summary and the dashboard. It is written once, in `UnitOwnerScope`.

## Where the owner's data comes from

No owner table stores revenue or bookings. Everything is read from existing tables, through `UnitOwnerScope`:

| Shown               | Source                                                                                         |
| ------------------- | ---------------------------------------------------------------------------------------------- |
| Nights booked       | `unit_nights` joined to `reservation_units`, `room_id` in the owner's ownerships and in window |
| Stay status, source | `reservation_units.status`, `reservations.booking_source_id` (the source name only)            |
| Guests              | `reservation_units.adults` and `children` (counts only)                                        |
| Blocked nights      | `room_blocks` of the owner's rooms that overlap the owner's window, `completed_at` null        |
| Amount              | `unit_nights.amount`, only when `unit_owner_show_amounts` is on                                |

## Touch points of the fifth user kind

Each place that treats `is_company_user` as a kind of account needs a decision for `is_unit_owner`. Build streams check every file below:

| File                                                                                                                                                                                                         | What to do                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- |
| `app/Models/User.php`, `database/factories/UserFactory.php`                                                                                                                                                  | Cast, `@property`, `unitOwner()` state                                                                                      |
| `app/Http/Controllers/HomeRedirectController.php`                                                                                                                                                            | A unit owner login goes to `owner.index`                                                                                    |
| `app/Http/Responses/LoginResponse.php`                                                                                                                                                                       | Same landing as `HomeRedirectController`                                                                                    |
| `app/Providers/FortifyServiceProvider.php`                                                                                                                                                                   | Sign-in rules that single out company users apply to unit owners too (temp password, device check)                          |
| `app/Http/Middleware/HandleInertiaRequests.php`                                                                                                                                                              | Share owner navigation and switcher for unit owner logins only. A unit owner gets no staff props                            |
| `app/Services/CityLedger/PortalLoginCheck.php`                                                                                                                                                               | Already refuses a unit owner login (`! is_company_user`). Add a test                                                        |
| `app/Services/Staff/PendingCompanyUsers.php`, `app/Actions/Onboarding/RefreshPendingTemporaryPasswords.php`, `app/Services/Notifications/MailActorResolver.php`, `app/Services/Reservations/SalesPeople.php` | Read each. Decide whether a unit owner is excluded, included or needs its own branch. Write the answer in the stream report |
| Staff invitation and partner invitation Actions                                                                                                                                                              | An email that belongs to a unit owner login is refused like any other existing account                                      |
