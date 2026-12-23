# Staff pages

Where staff key in unit owners, link them to units and give them a login. Needs the `UnitOwners` feature and `settings.manage`. Rules and data are in the [Data model](02-data-model.md).

## Page

**Owners › Unit owners**, `/p/{code}/settings/unit-owners`. Page component `settings/unit-owners/index`. Archetype: Index, with a Sheet to add or edit and Dialogs for the small actions. The sidebar items sit in `UnitOwnersNavigation`, the Owners area of the rail, together with Statements and Property costs (2026-12-23). Unit owners and Configuration show only when the feature is on and the user has `settings.manage`.

**Unit owners** contains the directory and owner actions. **Configuration**, its own sidebar item, at `/p/{code}/settings/unit-owners/configuration` groups portal visibility and statement settings.

| Part                | Behaviour                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Amounts switch      | Under Configuration: **Show room amounts to unit owners**, with the text "Room revenue before tax and fees. Not a payout." Saves at once (`PUT amounts`)                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| Table               | One row per active unit owner: **Name**, **Units**, **Portal login**, row menu                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Units panel         | One tile per ownership. The date line shows the owner share, for example `Owned since 1 Jan 2027 · 70%`. The tile menu has **Edit share…** and offers **End ownership** for current ownerships. Ended ownerships show muted.                                                                                                                                                                                                                                                                                                                                                                         |
| Portal login cell   | The login email and a status Badge (Active, Waiting to accept, none). Row menu: **Copy sign-in message** (only right after a new login was created and while the temp password is valid), **Reset password**, **Resend invitation** (Pending only)                                                                                                                                                                                                                                                                                                                                                   |
| **Add unit owner**  | Button. Opens a Sheet with an **Owner type** switch. **Individual**: Name, IC number, Gender, Phone (WhatsApp), Email, Address. **Company**: Company name, Business registration no., Company address, Company email, then a **Person in charge** block (Name, IC number, Gender, Phone (WhatsApp), Email). All of these are required. Below: optional **Notes** and **Portal login email** (a link fills it from the owner or person-in-charge email). Saving runs the login rules below. A row shows an Individual or Company badge, and its expanded panel lists the details above the unit tiles |
| Row menu            | **Edit**, **Add unit**, **Archive**                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| **Add unit** Dialog | **Unit** (Select of rooms with no current owner, label `A-12-03 · 2BR Suite`, `items` set), **Owner since** (date, default today), and required **Owner share (%)** (prefilled from the property default). Saving calls `AssignRoomOwner`.                                                                                                                                                                                                                                                                                                                                                           |
| **End ownership**   | Dialog: **Last night owned** (date, default today, not before `starts_on`). Calls `EndRoomOwnerContract`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| **Archive**         | AlertDialog "Archive {name}?" Refused while the owner has a current or future ownership. The text says "End their ownerships first."                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Empty state         | "No unit owners yet. Add the people who own the units you run." with the Add button                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |

Handover of a unit: **End ownership** on the old owner (last night), then **Add unit** on the new owner (owner since the next day).

## Props

Page `settings/unit-owners/index` receives these. The Data classes are in `app/Data/UnitOwners/`; the TypeScript types are generated.

| Prop           | Type                        | Notes                                                              |
| -------------- | --------------------------- | ------------------------------------------------------------------ |
| `owners`       | `UnitOwnerRowData[]`        | Active owners by name. Bounded list: loaded once, no paging        |
| `rooms`        | `UnitOwnerRoomOptionData[]` | Active rooms of Room room types with no current owner, by position |
| `kinds`        | `EnumOption[]`              | `UnitOwnerKind::options()`, the Owner type switch                  |
| `genders`      | `EnumOption[]`              | `Gender::options()`                                                |
| `defaultShare` | `string`                    | `Default share for a new ownership`                                |
| `today`        | `string`                    | `Y-m-d`, the property's business date                              |

| Data class                | Fields                                                                                                                                                                                                                                                                                                                                                                      |
| ------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `UnitOwnerRowData`        | `id: int`, `kind: UnitOwnerKind`, `name: string`, `identityNumber`, `gender`, `phone`, `email`, `address`, `registrationNumber`, `picName`, `picIdentityNumber`, `picGender`, `picPhone`, `picEmail` (all `?string`/`?Gender`), `notes: ?string`, `loginEmail: ?string`, `loginStatus: ?BadgeData`, `canCopyMessage: bool`, `canResend: bool`, `units: UnitOwnerUnitData[]` |
| `UnitOwnerUnitData`       | `contractId: int`, `roomId: int`, `roomNumber: string`, `roomTypeName: string`, `startsOn: string`, `endsOn: ?string`, `sharePercent: string`                                                                                                                                                                                                                               |
| `UnitOwnerRoomOptionData` | `id: int`, `number: string`, `roomTypeName: string`                                                                                                                                                                                                                                                                                                                         |

## Portal login rules

Same as [company portal logins](../23-company-portal/01-company-portal.md#portal-login), with unit owners in place of companies.

| Email is…                                        | Result                                                                                                                                                           |
| ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Empty                                            | No login. An open link is revoked.                                                                                                                               |
| Unchanged                                        | Nothing happens.                                                                                                                                                 |
| New to estatell                                  | Creates the login (named after the unit owner) with a temp password, a verified email and an Active link.                                                        |
| An existing unit owner login                     | A Pending link and the notification `UnitOwnerLinkInvitation` (in-app and mail). The login accepts it in the portal.                                             |
| A staff, admin, partner or company account       | Error: "This email belongs to another kind of estatell account."                                                                                                 |
| An open staff or partner invitation              | The same error.                                                                                                                                                  |
| A login that an admin deactivated                | Error: "This login is not available."                                                                                                                            |
| The login of another unit owner at this property | Error: "This email is already the portal login of another unit owner here."                                                                                      |
| The unit owner is archived                       | Error: "Restore the unit owner before you change their login." (There is no restore page yet: this case cannot happen from the UI. Keep the refusal for safety.) |

Removing the login revokes the link. A property never deactivates the login itself, because other properties may use it. Only a platform admin can. Passwords are never logged.

## Actions

All in `app/Actions/UnitOwners/`, one verb each, invokable. Expected refusals return a result. Each writes an `activity()` log entry with `property_id`. Multi-table writes run in a transaction.

| Action                            | Does                                                                                                                                                             | Refuses when                                                                                                                    | Log event                                       |
| --------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| `CreateUnitOwner`                 | Creates the owner and calls `SetUnitOwnerLogin` in the same transaction. Rolls back on a login refusal                                                           | The login email is refused                                                                                                      | `unit-owner.created`                            |
| `UpdateUnitOwner`                 | Saves the owner details (kind, name, IC, contact and company fields; the fields of the other kind are cleared). Calls `SetUnitOwnerLogin` when the email changed | The owner is archived, or the login email is refused                                                                            | `unit-owner.updated`                            |
| `ArchiveUnitOwner`                | Sets `archived_at`, revokes the open link                                                                                                                        | The owner has an ownership that is open or ends today or later (returns `false`)                                                | `unit-owner.archived`                           |
| `SetUnitOwnerLogin`               | Table above. Returns `UnitOwnerLoginResult` (`outcome`, `link`, `refusal`)                                                                                       | See the table                                                                                                                   | `unit-owner.login-set`, `.login-removed`        |
| `ResendUnitOwnerLinkInvitation`   | Sends the invitation again, sets `last_sent_at`                                                                                                                  | The link is not Pending, or it was sent in the last 5 minutes                                                                   | `unit-owner.login-resent`                       |
| `ResetUnitOwnerTemporaryPassword` | New temp password for a login whose only open link is this owner's. Reuses `ResetTemporaryPassword`                                                              | The login has other open links, because another property depends on that password too (returns `false`)                         | `unit-owner.password-reset`                     |
| `AssignRoomOwner`                 | Creates a `room_owner_contracts` row with `starts_on` and the submitted owner share. Returns `RoomOwnerResult` (`contract`, `refusal`)                           | Room or owner of another property, owner archived, room archived, room type sells beds, the dates overlap an existing ownership | `unit-owner.room-assigned` (includes the share) |
| `EndRoomOwnerContract`            | Sets `ends_on` on an open ownership                                                                                                                              | `ends_on` before `starts_on`, or the ownership already has an `ends_on` (returns `false`)                                       | `unit-owner.ownership-ended`                    |
| `SetUnitOwnerAmountsVisible`      | Sets `property_settings.unit_owner_show_amounts`                                                                                                                 | Never                                                                                                                           | `unit-owner.amounts-visibility-set`             |

The overlap refusal is checked in the Action under a row lock on the room, and the database exclusion constraint backs it up. A constraint violation that gets past the Action is caught and returned as the same refusal.

`UnitOwnerLoginCheck` (`app/Services/UnitOwners/`) reads whether an email may be a login, like `PortalLoginCheck`. The Form Requests use it so a refusal shows on the field.

## Routes

File `routes/unit-owners.php`, required inside the `live` group of `web.php`. Prefix `settings/unit-owners`, name prefix `settings.unit-owners.`, middleware `unit-owners` and `can:settings.manage`, `scopeBindings()`. Unit owner ids use `whereNumber`.

| URL                                                                    | Name             | Controller method                       |
| ---------------------------------------------------------------------- | ---------------- | --------------------------------------- |
| `GET /p/{code}/settings/unit-owners`                                   | `index`          | `UnitOwnerController@index`             |
| `GET /p/{code}/settings/unit-owners/configuration`                     | `configuration`  | `UnitOwnerController@configuration`     |
| `POST /p/{code}/settings/unit-owners`                                  | `store`          | `UnitOwnerController@store`             |
| `PUT /p/{code}/settings/unit-owners/amounts`                           | `amounts.update` | `UnitOwnerController@amounts`           |
| `PUT /p/{code}/settings/unit-owners/{unitOwner}`                       | `update`         | `UnitOwnerController@update`            |
| `DELETE /p/{code}/settings/unit-owners/{unitOwner}`                    | `destroy`        | `UnitOwnerController@destroy` (archive) |
| `POST /p/{code}/settings/unit-owners/{unitOwner}/login/resend`         | `login.resend`   | `UnitOwnerLoginController@resend`       |
| `POST /p/{code}/settings/unit-owners/{unitOwner}/login/reset`          | `login.reset`    | `UnitOwnerLoginController@reset`        |
| `POST /p/{code}/settings/unit-owners/{unitOwner}/login/message`        | `login.message`  | `UnitOwnerLoginController@message`      |
| `POST /p/{code}/settings/unit-owners/{unitOwner}/units`                | `units.store`    | `RoomOwnershipController@store`         |
| `POST /p/{code}/settings/unit-owners/{unitOwner}/units/{contract}/end` | `units.end`      | `RoomOwnershipController@end`           |

`amounts` is declared before `{unitOwner}` so it does not clash. Throttle the login actions (`throttle:20,1`).

## Controllers and requests

Thin, as the HTTP rules ask: Form Request, one Action, one Inertia response or redirect with a toast. Controllers in `app/Http/Controllers/UnitOwners/`. Form Requests in `app/Http/Requests/UnitOwners/`: `UnitOwnerRequest` (kind, the individual or company details, notes, login email; required fields depend on the kind), `AssignRoomOwnerRequest`, `EndRoomOwnerContractRequest`, `UnitOwnerAmountsRequest`. Every id in a request is checked against `property_id`.

## Tests

Pest, in `tests/Feature/UnitOwners/`. Every test file adds `require_once __DIR__.'/Support/UnitOwnerWorld.php';` where it uses the shared helper (see the [Build plan](05-build-plan.md#shared-test-helper)).

- Create, update and archive an owner. Archive refused while an ownership is open or runs to today or later.
- Every row of the login table above, including the toast on a refusal and that nothing was written or logged.
- Assign: happy path, overlap refused (also straight through the database constraint), a room of another property refused (and a 404 for another property's code), a bed room type refused, an archived room refused, two owners on different dates for one room.
- End ownership: happy path, before `starts_on` refused, an already ended ownership refused.
- Amounts switch saves and the page prop follows it.
- Authorization: a user without `settings.manage` gets 403, another property's owner id gets 404, the feature off gets 404.
- Activity log entries exist for each write and hold no password.
