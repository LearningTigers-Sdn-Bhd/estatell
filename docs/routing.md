# Routing

URL shape, route groups, names and middleware for estatell. Wayfinder generates frontend route functions (`@/routes/...`) from route names, so names are part of the contract.

## Principles

- **Property code in the URL.** Staff routes live under `/p/{property:code}`, for example `app.example.com/p/ES1142/front-desk/timeline`.
- **One app domain.** Staff app, admin and guest links share `app.example.com`, so impersonation works within one session. The marketing site is `example.com`. The app is `app.estatell.com`. `/` is the public landing page (`Route::inertia('/', 'landing')`, name `home`), with `/terms-and-conditions` (`terms`) and `/privacy-policy` (`privacy`) beside it. They are guest pages with no layout, no auth and no property scope. Sign-in is `auth`, and signed-in users reach their home through `home.redirect` (`/dashboard`).
- **Names match folders.** The URL prefix, route name prefix, page folder and `pms/{feature}` folder use the same word, for example `front-desk`.
- MyKad Reader downloads use the public `GET /downloads/mykad-reader/{platform}` (`mykad-reader.download`) for `windows` and `mac`. See [MyKad reader](11-guests/05-mykad-reader.md#downloads).
- **Device and integration API** lives under `/api` (`routes/api.php`, `api` middleware group: no session, no CSRF). Kiosk: `POST /api/kiosk/v1/pair`, `GET /api/kiosk/v1/me`, `POST /api/kiosk/v1/bookings/find`, `POST /api/kiosk/v1/stays/{id}/identity`, `POST /api/kiosk/v1/stays/{id}/guest`, `GET /api/kiosk/v1/config`, and under `stays/{id}`: `GET registration-card`, `POST registration-card/sign`, `GET eligibility`, `POST check-in`, `GET key`, `POST cards`, `GET folio`, `POST check-out`, plus `POST /api/kiosk/v1/cards/lookup`, `POST /api/kiosk/v1/walk-in/quote` and `POST /api/kiosk/v1/walk-in/book` (`api.kiosk.v1.*`; the writes sit behind `api.idempotent`). Each family has its own prefix and scope. Token authentication runs before throttling; both walk-in routes also share the per-kiosk and per-IP `api-walk-in` limit. See [API tokens](28-api-access/01-api-tokens.md) and [kiosks](28-api-access/02-kiosks.md). `bookings/find` accepts per-stay QR links; ambiguous references go to the front desk. No public `/c/{token}` route exists yet. Staff manage kiosks and the kiosk settings at `/p/{code}/settings/kiosks` (`settings.kiosks.*`). See [kiosk signing, check-in and keys](28-api-access/05-kiosk-signing-check-in-and-keys.md).
- Error-page previews use `GET /_preview/errors/{status}` (`errors.preview`) for 403, 404, 419, 500 and 503. They are available only when `APP_ENV=local`; other environments return 404.
- **Dot names per level.** Resource routes use Laravel's verbs: `index`, `create`, `store`, `show`, `edit`, `update`, `destroy`.
- **One route file per module**, required from `routes/web.php`.

## Property code

- `properties.code`: a 2-letter prefix and a number (`ES1142`), unique, from one counter per prefix, and changed only when the property moves between direct and a partner. See [Properties](02-property/01-properties.md#property-code).
- Easy to say on the phone and to search in admin ⌘K.
- The route group is `Route::prefix('p/{property:code}')->where(['property' => '[A-Za-z]{2}[0-9]{4,}'])->middleware([EnsurePropertyAccess::class, 'verified'])`. Use the class, not the `property.access` alias: `wayfinder:generate` only reads `URL::defaults` from middleware it can resolve, and aliases are not resolved in the console. Admin routes with `{property}` use the same pattern.
- `AppServiceProvider` binds `{property}` by the upper-cased code explicitly (`Route::bind`), because `Route::inertia` routes have no typed parameter for implicit binding. `EnsurePropertyAccess` runs after `SubstituteBindings` (middleware priority).
- `EnsurePropertyAccess` sets `URL::defaults(['property' => $property->code])`, so server code never passes the code by hand. Wayfinder then makes `property` optional in the generated functions. `AppLayout` calls Wayfinder's `setUrlDefaults({ property })` from the shared `property` prop during render, so the sidebar and pages call `dashboard()` without the code. Code that runs outside a render (module-level constants, layout callbacks) passes the code explicitly.
- A code that does not match the user's property returns `404` (never `403`).
- Company users (`users.is_company_user`) get `404` on every `/p/{code}` route.
- Partners (`users.partner_id`) reach `/p/{code}` only through view as, and only for their own properties (see [Impersonation](01-platform/04-impersonation.md)).

## Middleware

| Alias                 | Does                                                                                                                                                                                                                                                                                          | Applies to                            |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------- |
| `property.access`     | `EnsurePropertyAccess`: authenticates staff for the code, allows impersonation, redirects admins and the property's partner to the view-as page, sets the permission team, URL defaults and Pennant scope. See [Impersonation](01-platform/04-impersonation.md#middleware).                   | All `/p/{code}` routes                |
| `web` group           | `LogoutDeactivatedUsers`: signs out deactivated staff and suspended partners while signed in. See [Staff and invitations](03-staff/01-staff-and-invitations.md)                                                                                                                               | Every web request                     |
| `web` group           | `AuthenticateSession` (`auth.session`): ends a session when the user's password changes. See [Sessions](#sessions)                                                                                                                                                                            | Every web request                     |
| `web` group           | `EnsurePasswordChanged`: sends users with `must_change_password` to `/account/set-password`. Exempt: set-password routes and `logout`. See [Temp passwords](03-staff/03-temp-passwords.md)                                                                                                    | Every web request                     |
| `verified`            | Email verified (starter kit)                                                                                                                                                                                                                                                                  | All `/p/{code}` routes                |
| `live`                | `EnsurePropertyIsLive`: redirects to the current onboarding section until the property is Live. See [The fence](17-onboarding/02-wizard-steps.md#the-fence)                                                                                                                                   | Every PMS route file                  |
| `onboarding.only`     | `EnsureOnboarding`: redirects Live properties to the dashboard and staff other than the Owner (and view as) to the waiting page                                                                                                                                                               | `/p/{code}/onboarding`                |
| `block.impersonation` | `BlockDuringImpersonation`                                                                                                                                                                                                                                                                    | Blocked routes (see Impersonation)    |
| `channel-manager`     | `EnsureChannelManagerIsActive`: 404 when the property's `ChannelManager` flag is off, like `boats`. See [Connections](21-channels/01-connections-and-feature-gate.md#feature-gate)                                                                                                            | Channels owner and admin routes       |
| `can:admin`           | Platform admin gate (`users.is_admin`), used with `auth`                                                                                                                                                                                                                                      | `/admin`                              |
| `can:partner`         | Partner gate (`users.partner_id` set and the partner Active), used with `auth`                                                                                                                                                                                                                | `/partner`                            |
| `support.2fa`         | `RequireSupportTwoFactor`: admin and partner actions need confirmed 2FA only when `SUPPORT_REQUIRE_2FA` is true (default false). See [Platform admins](01-platform/01-platform-admins.md#two-factor-for-admins)                                                                               | Admin writes, partner writes, view as |
| `api.idempotent`      | `ReplayIdempotentRequest`: replays the first answer for the same `Idempotency-Key` for 24 hours. See [kiosk check-in](28-api-access/03-kiosk-check-in-endpoints.md#idempotency-for-every-kiosk-write)                                                                                         | kiosk and booking engine write routes |
| `api.token:{scope}`   | `AuthenticateApiToken`: Sanctum bearer token, ability, and the property from the token owner (a booking client's comes from the path, checked for reach). 401 JSON error otherwise. See [API access](28-api-access/01-api-tokens.md#requests)                                                 | `/api/*` except `pair`                |
| `portal`              | `EnsurePortalAccess`: the user is a company user with an Active link at the property in the URL, and the property is Live. 404 otherwise. Sets URL defaults for `property`.                                                                                                                   | `/portal/{code}`                      |
| `unit-owners`         | `EnsureUnitOwnersAreActive`: the property's `UnitOwners` feature is on. 404 otherwise. Staff routes of [Unit owners](36-unit-owners/03-staff-pages.md#routes)                                                                                                                                 | `/p/{code}/settings/unit-owners`      |
| `unit-owner`          | `EnsureUnitOwnerAccess`: the user is a unit owner login with an Active link at the property in the URL, the owner is not archived, the property is Live and `UnitOwners` is on. 404 otherwise. Sets URL defaults for `property`. See [Owner portal](36-unit-owners/04-owner-portal.md#access) | `/owner/{code}`                       |
| `signed`              | Temporary signed URLs                                                                                                                                                                                                                                                                         | Guest-facing links                    |

## Route groups

| Group              | URL prefix                                                                             | Name prefix               | Middleware                                                                                      | Route file         |
| ------------------ | -------------------------------------------------------------------------------------- | ------------------------- | ----------------------------------------------------------------------------------------------- | ------------------ |
| Public and auth    | `/` (redirect), Fortify routes                                                         | `home`, Fortify names     | –                                                                                               | `web.php`          |
| Onboarding         | `/p/{code}/onboarding`                                                                 | `onboarding.`             | property.access, verified, onboarding.only                                                      | `onboarding.php`   |
| Dashboard          | `/p/{code}/dashboard`                                                                  | `dashboard`               | + live                                                                                          | `web.php`          |
| Suspension notice  | `/p/{code}/suspended`                                                                  | `property.suspended`      | property.access, verified                                                                       | `web.php`          |
| Front desk         | `/p/{code}/front-desk`                                                                 | `front-desk.`             | + live                                                                                          | `front-desk.php`   |
| Reservations       | `/p/{code}/reservations`                                                               | `reservations.`           | + live                                                                                          | `reservations.php` |
| Guests             | `/p/{code}/guests`                                                                     | `guests.`                 | + live                                                                                          | `guests.php`       |
| Registration card  | `/p/{code}/registration`                                                               | `registration.`           | + live (the guest screen and thank-you screen use the bare guest layout)                        | `registration.php` |
| Rates              | `/p/{code}/rates`                                                                      | `rates.`                  | + live                                                                                          | `rates.php`        |
| Finance            | `/p/{code}/finance` (folios, payments, `city-ledger/…`)                                | `finance.`                | + live                                                                                          | `finance.php`      |
| Housekeeping       | `/p/{code}/housekeeping`                                                               | `housekeeping.`           | + live                                                                                          | `housekeeping.php` |
| Night audit        | `/p/{code}/night-audit`                                                                | `night-audit.`            | + live                                                                                          | `night-audit.php`  |
| Reports            | `/p/{code}/reports`                                                                    | `reports.`                | + live                                                                                          | `reports.php`      |
| Channels           | `/p/{code}/channels`                                                                   | `channels.`               | + live, channel-manager, can:channel.view                                                       | `channels.php`     |
| Property settings  | `/p/{code}/settings`                                                                   | `settings.`               | + live, then page permission                                                                    | `settings.php`     |
| Account (user)     | `/account` (`profile`, `security`, `password`, `appearance`, `notifications`, `inbox`) | `account.`                | auth (+ verified for security, password, appearance, notifications, inbox and profile deletion) | `account.php`      |
| Remove this till   | `DELETE /terminal-device`                                                              | `terminal-device.destroy` | auth, throttle, block.impersonation. See [Native POS](34-native-pos/01-overview.md)             | `web.php`          |
| Impersonation stop | `/impersonation/stop`                                                                  | `impersonation.stop`      | web session                                                                                     | `web.php`          |
| View as            | `/view-as/{code}`                                                                      | `view-as.`                | auth, policy `viewAs`, support.2fa on POST                                                      | `web.php`          |
| Platform admin     | `/admin`                                                                               | `admin.`                  | auth, can:admin                                                                                 | `admin.php`        |
| Partner portal     | `/partner`                                                                             | `partner.`                | auth, can:partner                                                                               | `partner.php`      |
| Partner signup     | `/join/{signupCode}`                                                                   | `join`                    | guest                                                                                           | `web.php`          |
| Company portal     | `/portal`, `/portal/properties`, `/portal/{code}`                                      | `portal.`                 | auth, verified (+ portal under `/portal/{code}`)                                                | `portal.php`       |
| Guest-facing       | `/g`                                                                                   | `guest.`                  | signed                                                                                          | `guest.php`        |
| Webhooks           | `/webhooks`                                                                            | `webhooks.`               | no CSRF, provider signature check                                                               | `webhooks.php`     |
| Booking engine API | `/api/booking/v1` (planned)                                                            | `api.booking.v1.`         | Sanctum token, abilities, rate limits. See [API](29-booking-engine/02-api.md)                   | `api.php`          |

After login, an Owner of a non-live property is redirected to `/p/{their code}/onboarding/basics`. Other staff and live Owners go to the property dashboard.

- Fortify's `home` is `/dashboard` (`home.redirect`, `HomeRedirectController`). It sends admins to `/admin`, partners to `/partner`, company users to `/portal`, non-live Owners to Basics, and other staff to their property dashboard.
- `live` wraps every PMS route file, including the dashboard, settings, staff and rates. A property in Onboarding is sent to the current onboarding section. A property in PendingApproval is sent to Review, which shows a waiting notice. Only onboarding and the suspension notice stay outside `live`. The night audit sheet routes add `live` themselves. See [The fence](17-onboarding/02-wizard-steps.md#the-fence).
- `onboarding.only` wraps `onboarding.php`. A Live property is sent to the dashboard. Staff other than the Owner (and view as) see the waiting page.
- Go live is `GET` and `POST /p/{code}/onboarding/go-live` (`onboarding.go-live.show` and `.store`), plus `DELETE /p/{code}/onboarding/go-live/request` (`onboarding.go-live.withdraw`). All need `settings.manage`. `store` takes no date: it runs `GoLive` (today) or `RequestGoLive` when approval is on. Admins review at `/admin/properties/{code}/go-live` (see [Go live](17-onboarding/03-go-live.md#approval)).
- The first Basics route is `/p/{code}/onboarding/basics` (`onboarding.basics.edit` and `.update`). Settings tabs have their own GET routes: `/p/{code}/settings/profile` (`settings.profile`, the first tab, saved by `PUT` to the same URL as `settings.profile.update`), `/p/{code}/settings/business` (`settings.business`, saved by `PUT` to the same URL as `settings.business.update`), `/p/{code}/settings/photos` (`settings.photos`, the [property album](02-property/01-properties.md#photos)), `/p/{code}/settings` (`settings.edit`, General), `/settings/operations`, `/settings/age-groups`, `/settings/meal-periods` and `/settings/support`. Each section saves with `PUT /p/{code}/settings/{section}` (`settings.update`; sections general, operations and support) and redirects to its tab. Age groups saves with `PUT /p/{code}/settings/age-groups` (`settings.age-groups.update`). The registration card has its own pages: `GET /settings/registration-card` (`settings.registration-card.general`, saved by `PUT` to the same URL as `settings.registration-card.update`) and `GET /settings/registration-card/layout` (`settings.registration-card.layout`, saved by `PUT` to the same URL as `settings.registration-card.fields.update`). All four need `settings.manage`. The Terms tab is `GET /settings/registration-card/terms` (`settings.registration-card.terms`, the list of documents). Each document has its editor page at `GET …/terms/documents/{document}` (`terms.documents.edit`, with `?locale=`). The other routes are `POST …/terms/documents` (`terms.documents.store`), `DELETE …/terms/documents/{document}` (`terms.documents.destroy`), `POST …/terms/documents/{document}/versions` (`terms.versions.store`) and `POST …/terms/documents/{document}/preset` (`terms.preset.apply`). They need `registration-card.manage-terms`. The confirmation letter Layout tab is `GET /settings/confirmation-letter` (`settings.confirmation-letter.layout`, saved by `PUT` to the same URL as `settings.confirmation-letter.update`), with `settings.manage`. `GET /settings/confirmation-letter/sample` (`settings.confirmation-letter.sample`, `?locale=`) opens a sample letter PDF. The letter of a reservation is `GET /p/{code}/reservations/{reservation}/confirmation-letter` (`reservations.confirmation-letter`, `?locale=`), with `reservations.view`. Staff edits for one booking save with `PUT` to the same URL (`reservations.confirmation-letter.update`), reset with `DELETE` (`.destroy`, `?locale=`) and become a letter template with `POST …/confirmation-letter/template` (`.template.store`, also `settings.manage`), with `reservations.manage`. `GET /p/{code}/registration/{unitGuest}` (`registration.show`) redirects to the reservation page with `?card={unitGuest}`, which opens the registration card sheet. Confirmation letters use the same routes under `GET /settings/confirmation-letter/letters` (`settings.confirmation-letter.letters`, then `.letters.documents.*`, `.letters.versions.store` and `.letters.preset.apply`), with `settings.manage`. A document of the other kind is a 404 on each set. The Settings page links to Basics until the settings row exists.
- Printing settings use `GET`/`PUT /p/{code}/settings/printing` (`settings.printing.general`, `.update`), `GET`/`PUT /settings/printing/header` (`settings.printing.header`, `.header.update`), and `GET /settings/printing/sample` (`settings.printing.sample`). The logo belongs to the Profile tab: `POST`/`DELETE /settings/logo` (`settings.logo.store`, `.destroy`) and `GET /settings/logo` (`settings.logo`, streams the private logo). All need `settings.manage`. See [Printing settings](02-property/05-printing-settings.md).
- E-invoicing settings have one page per tab: `GET`/`PUT /p/{code}/settings/e-invoice` (`settings.e-invoice.general`, `.update`), `GET`/`PUT /settings/e-invoice/connection` (`.connection`, `.connection.update`) and `GET`/`PUT /settings/e-invoice/business` (`.business`, `.business.update`), plus `POST /settings/e-invoice/test` (`.test`, the MyInvois login check). Each `PUT` saves only its tab's fields. All need `settings.manage` and the `einvoicing` feature. See [LHDN MyInvois](31-einvoice/01-lhdn-myinvois.md#settings-page).
- Reports: one `GET /p/{code}/reports/{slug}` page per report, and one per `TabbedReport` (`reports.guest-list`, `reports.daily-report`) whose `?tab` picks the report, plus shared routes that take `{report}` as a `ReportKey`: `PUT`/`DELETE …/{report}/layout` (`reports.layout.update`, `.destroy`) and `POST …/{report}/layout/preview` (`reports.layout.preview`), which also need `settings.manage`, and `POST …/{report}/pdf` (`reports.pdf`) and `POST …/{report}/spreadsheet` (`reports.spreadsheet`), and `GET …/reports/night-audit-history/{date}/packet` (`reports.night-audit-packet`). All need `reports.view`. See [Core reports](22-reports/01-core-reports.md#routes).
- Reservations list export: `POST /p/{code}/reservations/export/pdf` and `/spreadsheet` (`reservations.export.pdf`, `.spreadsheet`, `reservations.view`). See [List views](12-reservations/18-list-views.md#phase-2-fields-and-export).
- Housekeeping: `GET /p/{code}/housekeeping` (`housekeeping.index`, `housekeeping.view`) with `PUT …/housekeeping/rooms/{room}/status`, `/assignee`, `/priority`, `/dnd`, `/remark` and `/maintenance` (`housekeeping.rooms.*`, `housekeeping.update`; the status route also needs `housekeeping.inspect` to reach Inspected), `POST …/housekeeping/bulk` (`housekeeping.bulk`) and `POST …/housekeeping/pdf` and `/spreadsheet` (`housekeeping.pdf`, `housekeeping.spreadsheet`, `housekeeping.view`). The pen box items are configuration: `GET`/`PUT /p/{code}/settings/housekeeping` (`settings.housekeeping.edit`, `.update`, `housekeeping.manage-checklist`). See [Print, export and layout](19-housekeeping/02-print-and-layout.md).
- Booking sources: `GET /p/{code}/settings/booking-sources` (`settings.booking-sources.index`), `POST` to the same URL (`.store`), `PUT …/booking-sources/order` (`.reorder`), and `PUT` and `DELETE …/booking-sources/{bookingSource}` (`.update`, `.destroy`). All need `settings.manage` and use `scopeBindings`. See [Booking sources](12-reservations/11-booking-sources.md#settings-page).
- Property notification settings use `GET /p/{code}/settings/notifications` and `PUT /p/{code}/settings/notifications/{type}/{channel}` (`settings.notifications.index` and `.update`). Both require `notification.manage`.
- Personal notification preferences use `GET /account/notifications` and `PUT /account/notifications/{type}/{channel}` (`account.notifications.edit` and `.update`). Both require verified property staff; platform admins receive 404.
- The in-app notification sheet uses JSON routes under `/account/inbox` (`account.inbox.*`): `GET /` (the list), `GET count`, `POST read-all`, `PUT features`, and `POST` or `DELETE {notification}/read` and `{notification}/archive`. Verified staff only; admins and users without a property receive 404. See [In-app notifications](04-notifications/05-in-app-notifications.md#routes).
- Platform settings use separate GET and PUT pairs for `/admin/settings` (General), `/admin/settings/channels` and `/admin/settings/storage`. Every write needs `support.2fa` and updates only its section. Saving returns to the same tab. See [Platform settings](01-platform/02-platform-settings.md#routes-and-page).
- `EnsurePropertyAccess` redirects suspended staff to the suspension notice after checking property ownership. The notice redirects to the dashboard when the property is active again. Account routes stay available.
- `GET /p/{code}/logo` (`property.logo`) streams the private property logo for the staff navbar. It uses property.access, verified and live, with no settings permission. Upload and removal remain on the settings routes with `settings.manage`.
- `GET /p/{code}/dashboard/reservations/{reservation}` (`dashboard.reservation`) supplies data for dashboard check-in/out dialogs. It uses scoped bindings and `reservations.view`, without audit permission.
- Shared prop `property` (`PropertySummaryData`: code, name, status, logoUrl): the property in the URL, or the staff user's own property on pages without one (account pages). `logoUrl` is null without a logo and includes the media ID as a cache version otherwise. Null for admins outside `/p`.

## Examples

Guest bulk actions use `POST /p/{code}/guests/bulk/{operation}`: `mark-vip`, `unmark-vip`, `blacklist`, `unblacklist` and `anonymize` (`guests.bulk.*`). Each checks its existing guest permission and resolves the whole selection within the property before writes. See [Bulk selection](11-guests/01-guest-profiles.md#bulk-selection-and-actions).

| URL                                                                 | Name                                                      | Page                                               |
| ------------------------------------------------------------------- | --------------------------------------------------------- | -------------------------------------------------- |
| `GET /p/ES1142/front-desk/timeline`                                 | `front-desk.timeline`                                     | `pages/front-desk/timeline.tsx`                    |
| `GET /p/ES1142/front-desk/rooms`                                    | `front-desk.rooms`                                        | `pages/front-desk/rooms.tsx`                       |
| `GET /p/ES1142/front-desk/stay-view/version`                        | `front-desk.stay-view.version`                            | – (JSON)                                           |
| `GET /p/ES1142/front-desk/room-blocks`                              | `front-desk.room-blocks.index`                            | `pages/front-desk/room-blocks/index.tsx`           |
| `POST /p/ES1142/front-desk/room-blocks/{roomBlock}/end`             | `front-desk.room-blocks.end`                              | – (Action)                                         |
| `POST /p/ES1142/front-desk/room-blocks/bulk/end`                    | `front-desk.room-blocks.bulk-end`                         | – (Action)                                         |
| `POST /p/ES1142/front-desk/room-blocks/bulk/cancel`                 | `front-desk.room-blocks.bulk-cancel`                      | – (Action)                                         |
| `GET /p/ES1142/reservations/create`                                 | `reservations.create`                                     | `pages/reservations/create.tsx`                    |
| `POST /p/ES1142/reservations/{reservation}/units/{unit}/check-in`   | `reservations.units.check-in`                             | – (Action)                                         |
| `GET /p/ES1142/finance/folios/{folio}`                              | `finance.folios.show`                                     | `pages/finance/folios/show.tsx`                    |
| `GET /p/ES1142/finance/city-ledger/companies`                       | `finance.city-ledger.companies.index`                     | `pages/finance/city-ledger/companies/index.tsx`    |
| `GET /p/ES1142/finance/city-ledger/aging`                           | `finance.city-ledger.aging`                               | `pages/finance/city-ledger/aging.tsx`              |
| `GET /p/ES1142/settings/room-types`                                 | `settings.room-types.index`                               | `pages/settings/room-types/index.tsx`              |
| `GET /p/ES1142/settings/room-types/{roomType}`                      | `settings.room-types.edit`                                | `pages/settings/room-types/edit.tsx`               |
| `GET /p/ES1142/settings/room-types/{roomType}/rooms`                | `settings.room-types.rooms.edit`                          | `pages/settings/room-types/rooms.tsx`              |
| `PUT /p/ES1142/settings/room-types/{roomType}/rooms`                | `settings.room-types.rooms.update`                        | Save the room type's rooms and groups              |
| `GET /p/ES1142/onboarding/rooms`                                    | `onboarding.rooms.edit`                                   | `pages/onboarding/rooms.tsx`                       |
| `POST /p/ES1142/onboarding/rooms/preview`                           | `onboarding.rooms.preview`                                | Parsed numbers for the unsaved rows (JSON)         |
| `GET /p/ES1142/onboarding/taxes`                                    | `onboarding.taxes.edit`                                   | `pages/onboarding/taxes.tsx`                       |
| `POST /p/ES1142/onboarding/taxes/preview`                           | `onboarding.taxes.preview`                                | Example night for the unsaved table (JSON)         |
| `PUT /p/ES1142/onboarding/taxes`                                    | `onboarding.taxes.update`                                 | Save the Taxes table                               |
| `DELETE /p/ES1142/onboarding/taxes/{tax}`                           | `onboarding.taxes.destroy`                                | Remove a custom tax                                |
| `GET /p/ES1142/onboarding/payment-methods`                          | `onboarding.payment-methods.edit`                         | `pages/onboarding/payment-methods.tsx`             |
| `PUT /p/ES1142/onboarding/payment-methods`                          | `onboarding.payment-methods.update`                       | Save the Payment methods table                     |
| `GET /p/ES1142/onboarding/companies`                                | `onboarding.companies.edit`                               | `pages/onboarding/companies.tsx`                   |
| `PUT /p/ES1142/onboarding/companies`                                | `onboarding.companies.update`                             | Save the Companies table                           |
| `DELETE /p/ES1142/onboarding/companies/{company}`                   | `onboarding.companies.destroy`                            | Remove a company nothing refers to                 |
| `POST /p/ES1142/onboarding/companies/import`                        | `onboarding.companies.import`                             | Read a CSV or XLSX file into rows (JSON)           |
| `GET /p/ES1142/onboarding/companies/import-template.csv`            | `onboarding.companies.template`                           | Download the empty Simple file                     |
| `GET /p/ES1142/onboarding/basic-rate`                               | `onboarding.basic-rate.edit`                              | `pages/onboarding/basic-rate.tsx`                  |
| `PUT /p/ES1142/onboarding/basic-rate`                               | `onboarding.basic-rate.update`                            | Save the Basic rate table                          |
| `POST /p/ES1142/onboarding/basic-rate/preview`                      | `onboarding.basic-rate.preview`                           | What the guest pays for the rows (JSON)            |
| `GET /admin`                                                        | `admin.dashboard`                                         | `pages/admin/dashboard.tsx`                        |
| `GET /admin/settings`                                               | `admin.settings.edit`                                     | `pages/admin/settings/edit.tsx`                    |
| `GET /admin/settings/emails`                                        | `admin.settings.emails`                                   | `pages/admin/settings/edit.tsx` (Guest emails tab) |
| `DELETE /admin/mail-teams/guests/pause`                             | `admin.mail-teams.pause.destroy`                          | –                                                  |
| `GET /admin/properties`                                             | `admin.properties.index`                                  | `pages/admin/properties/index.tsx`                 |
| `POST /admin/properties`                                            | `admin.properties.store`                                  | –                                                  |
| `GET /admin/properties/ES1142`                                      | `admin.properties.show`                                   | `pages/admin/properties/show.tsx`                  |
| `GET /admin/properties/ES1142/ota-lists`                            | `admin.properties.ota-lists`                              | `pages/admin/properties/show.tsx`                  |
| `GET /admin/properties/ES1142/emails`                               | `admin.properties.emails`                                 | `pages/admin/properties/show.tsx` (Emails tab)     |
| `POST /admin/properties/ES1142/ota-lists/3/reveal`                  | `admin.properties.ota-lists.reveal`                       | –                                                  |
| `PUT /admin/properties/ES1142/ota-lists/3/processed`                | `admin.properties.ota-lists.processed`                    | –                                                  |
| `POST /admin/properties/ES1142/owner/setup-link`                    | `admin.properties.owner.setup-link`                       | –                                                  |
| `GET /blog`                                                         | `blog.index`                                              | `pages/blog/index.tsx` (public, indexed)           |
| `GET /blog/{slug}`                                                  | `blog.show`                                               | `pages/blog/show.tsx` (public, indexed)            |
| `GET /admin/blog`                                                   | `admin.blog.index`                                        | `pages/admin/blog/index.tsx`                       |
| `GET /admin/blog/4`                                                 | `admin.blog.edit`                                         | `pages/admin/blog/edit.tsx`                        |
| `POST /admin/blog/4/images`                                         | `admin.blog.images.store`                                 | Upload an inline image (JSON `{ url }`)            |
| `GET /admin/partners`                                               | `admin.partners.index`                                    | `pages/admin/partners/index.tsx`                   |
| `GET /admin/partners/invited`                                       | `admin.partners.invited`                                  | `pages/admin/partners/index.tsx`                   |
| `GET /admin/partners/bulk`                                          | `admin.partners.bulk.create`                              | `pages/admin/partners/bulk.tsx`                    |
| `GET /admin/properties/AB00001/channels`                            | `admin.properties.channels`                               | `pages/admin/properties/show.tsx` (Channels tab)   |
| `POST /admin/properties/AB00001/channels/sync`                      | `admin.properties.channels.sync`                          | –                                                  |
| `DELETE /admin/properties/AB00001/channels/rate-plans/5`            | `admin.properties.channels.rate-plans.destroy`            | –                                                  |
| `DELETE /admin/properties/AB00001/channels/room-types/5`            | `admin.properties.channels.room-types.destroy`            | –                                                  |
| `DELETE /admin/properties/AB00001/channels/room-types/5/rate-plans` | `admin.properties.channels.room-types.rate-plans.destroy` | –                                                  |
| `GET /admin/channels`                                               | `admin.channels.index`                                    | `pages/admin/channels/index.tsx`                   |
| `POST /admin/channels`                                              | `admin.channels.store`                                    | –                                                  |
| `PUT /admin/channels/order`                                         | `admin.channels.reorder`                                  | –                                                  |
| `PUT /admin/channels/3`                                             | `admin.channels.update`                                   | –                                                  |
| `PUT /admin/channels/3/active`                                      | `admin.channels.active.update`                            | –                                                  |
| `GET /admin/webhooks`                                               | `admin.webhooks.index`                                    | `pages/admin/webhooks/index.tsx`                   |
| `GET /admin/webhooks/deliveries`                                    | `admin.webhooks.deliveries`                               | `pages/admin/webhooks/deliveries.tsx`              |
| `POST /admin/webhooks`                                              | `admin.webhooks.store`                                    | –                                                  |
| `GET /admin/webhooks/3`                                             | `admin.webhooks.show`                                     | `pages/admin/webhooks/show.tsx`                    |
| `PUT /admin/webhooks/3`                                             | `admin.webhooks.update`                                   | –                                                  |
| `DELETE /admin/webhooks/3`                                          | `admin.webhooks.destroy`                                  | –                                                  |
| `PUT /admin/webhooks/3/active`                                      | `admin.webhooks.active.update`                            | –                                                  |
| `POST /admin/webhooks/3/rotate-secret`                              | `admin.webhooks.rotate-secret`                            | –                                                  |
| `POST /admin/webhooks/3/test`                                       | `admin.webhooks.test`                                     | –                                                  |
| `POST /admin/webhooks/deliveries/9/retry`                           | `admin.webhooks.deliveries.retry`                         | –                                                  |
| `GET /partner-invitations/{token}`                                  | `partner-invitations.show`                                | `pages/partner-invitations/accept.tsx`             |
| `GET /command-search?q=ah`                                          | `command-search`                                          | – (JSON, grouped palette results)                  |
| `GET /view-as/ES1142`                                               | `view-as.show`                                            | `pages/view-as/show.tsx`                           |
| `GET /partner`                                                      | `partner.properties.index`                                | `pages/partner/properties/index.tsx`               |
| `GET /join/K7Q2MX`                                                  | `join`                                                    | Redirects to `/register`                           |
| `GET /g/cards/5821?expires=…&signature=…`                           | `guest.cards.show`                                        | `pages/guest/cards/show.tsx`                       |
| `GET /g/owners/82/setup?expires=…&signature=…`                      | `guest.owner-setup.show`                                  | `pages/auth/owner-setup.tsx`                       |
| `POST /g/owners/82/setup?expires=…&signature=…`                     | `guest.owner-setup.store`                                 | –                                                  |
| `GET /p/ES1142/channels`                                            | `channels.index`                                          | `pages/channels/index.tsx`                         |
| `GET /admin/properties/ES1142/channels`                             | `admin.properties.channels`                               | `pages/admin/properties/show.tsx`                  |
| `GET /admin/properties/ES1142/channels/connect/agoda`               | `admin.properties.channels.connect`                       | `pages/admin/properties/channels/connect.tsx`      |
| `POST /webhooks/channex`                                            | `webhooks.channex`                                        | –                                                  |
| `POST /webhooks/curlec`                                             | `webhooks.curlec`                                         | –                                                  |
| `GET, POST /webhooks/curlec/return/{token}`                         | `webhooks.curlec.return`                                  | –                                                  |

The full list of admin channel routes is in [Admin Channels tab](21-channels/07-admin-channels-tab.md#routes).

Frontend import example:

```ts
import { timeline } from '@/routes/front-desk';
```

## Configuration vs operations (decided)

- **Configuration** lives under `/p/{code}/settings/...` with names `settings.*`: property details, room types, rooms and beds, room groups, rate plans, packages, taxes, charge items, payment methods, discounts, meal periods, age groups, boats, housekeeping checklist items, terms documents, registration card fields, staff and roles, notification settings.
- **Daily operations** live under module prefixes: front desk, reservations, guests, housekeeping, night audit, finance (folios, payments, city ledger), reports, channels.
- **Exception:** the rate calendar is used daily, so it lives at `/p/{code}/rates/calendar` (`rates.calendar`, with `rates.calendar.bulk` for bulk edit).
- Onboarding sections have their own pages under `pages/onboarding/` and save through the same Actions as settings.
- Guest links outside `/p`: staff invitations at `/invitations/{token}` (`invitations.*`, `routes/staff.php`, guest only). See [Staff and invitations](03-staff/01-staff-and-invitations.md). Partner invitations at `/partner-invitations/{token}` (`partner-invitations.*`, `routes/partner.php`, guest only, accept throttled 6 per minute). See [Partners](17-onboarding/05-partners.md#invite-by-email).
- Owner setup uses signed guest GET and POST routes under `/g/owners/{user}/setup`. Both are guest-only. The POST is throttled, and the GET supplies the exact signed POST URL because the browser must not reconstruct its signature. Links expire after seven days.
- Each settings page group carries its own `can:` permission middleware (property details: `settings.manage`; staff: `staff.view`, invitations: `staff.manage`), because staff and roles pages under `settings.*` need other permissions. Staff without it get 403.

## Account vs settings (decided)

- **Account** is about the signed-in person, has no property code, and lives in the user menu: `/account/profile`, `/account/security`, `/account/appearance`, `/account/notifications` (names under `account.*`). Code: `App\Http\Controllers\Account`, `pages/account/*`, `layouts/account/layout.tsx`, `routes/account.php`.
- Account pages have their own [account shell](design-system/09-app-shell.md#account-shell), not the staff, admin or partner sidebar. **Back to workspace** uses `home.redirect` to return to the appropriate home.
- **Settings** always means the property, under `/p/{code}/settings`, and appears in the sidebar.
- Account also has `GET` and `PUT /account/set-password` (`account.set-password.edit` and `.update`, `auth` only) for users with a temp password, and `DELETE /account/sessions` (`account.sessions.destroy`, auth and verified) for **Log out other devices**.

## Company portal routes

| URL                                                     | Name                                             |
| ------------------------------------------------------- | ------------------------------------------------ |
| `GET /portal`                                           | `portal.index` (dashboard)                       |
| `GET /portal/properties`                                | `portal.properties`                              |
| `GET /portal/{code}`                                    | `portal.show`                                    |
| `GET /portal/{code}/logo`                               | `portal.logo` (property logo, for the switcher)  |
| `GET /portal/{code}/bookings`                           | `portal.bookings.index`                          |
| `GET /portal/{code}/bookings/new`                       | `portal.bookings.create`                         |
| `POST /portal/{code}/bookings/offers`                   | `portal.bookings.offers` (throttled)             |
| `POST /portal/{code}/bookings`                          | `portal.bookings.store` (throttled)              |
| `GET /portal/{code}/bookings/{id}`                      | `portal.bookings.show` (`whereNumber`)           |
| `GET /portal/{code}/bookings/{id}/guests`               | `portal.bookings.guests` (`whereNumber`)         |
| `POST /portal/{code}/bookings/{id}/units/{unit}/guests` | `portal.bookings.units.guests.store` (throttled) |
| `GET /portal/{code}/bookings/{id}/payments`             | `portal.bookings.payments` (`whereNumber`)       |

`new` and `offers` do not clash with `{reservation}`, which only matches digits. The old `/portal/{code}/book` URLs return 404.

## Owner portal routes

Unit owner logins use `/owner`, not `/p/{code}`. The full table, with names and middleware, is in [Owner portal](36-unit-owners/04-owner-portal.md#routes).

| URL                                | Name                  |
| ---------------------------------- | --------------------- |
| `GET /owner`                       | `owner.index`         |
| `POST /owner/links/{link}/accept`  | `owner.links.accept`  |
| `POST /owner/links/{link}/decline` | `owner.links.decline` |
| `GET /owner/{code}`                | `owner.show`          |
| `GET /owner/{code}/logo`           | `owner.logo`          |
| `GET /owner/{code}/calendar`       | `owner.calendar`      |
| `GET /owner/{code}/bookings`       | `owner.bookings`      |
| `GET /owner/{code}/summary`        | `owner.summary`       |

Staff set unit owners up under `/p/{code}/settings/unit-owners` (`settings.unit-owners.*`, see [Staff pages](36-unit-owners/03-staff-pages.md#routes)).

Owner statements add three owner routes: `GET /owner/{code}/statements` (`owner.statements`), `GET /owner/{code}/statements/{month}` (`owner.statement`) and `GET /owner/{code}/statements/{month}/pdf` (`owner.statement.pdf`). See [Owner portal](37-owner-statements/05-owner-portal.md#routes). Staff routes are under `/p/{code}/finance/owner-statements` and `/p/{code}/finance/property-costs` (`finance.owner-statements.*`, `finance.property-costs.*`), listed in [Staff pages](37-owner-statements/04-staff-pages.md#routes). Staff routes use `unit-owners`. Owner routes use `unit-owner`.

## Back arrow on record pages

A record page's back arrow goes to the page staff opened it from, not always to its list. Record pages: reservation, guest, company, city ledger invoice, e-invoice and POS receipt.

- Before each full GET visit, `app.tsx` notes the page being left: its address bar URL (with the filters Timeline View and Room View keep there) and its title. Partial reloads, prefetches and posts do not count.
- `useCameFrom(base, fallback)` keeps that page in session storage under the record's path (`/p/{code}/reservations/12`). Tabs, sub-pages, saves, redirects and reloads under that path keep it.
- Coming back from a page the record opened (its guest page, for example) keeps the first page, so two pages never point at each other.
- With no page (a link opened in a new browser tab, an email link), the arrow goes to the record's list, as before.
- The browser's Back and Forward are not a click away from a page, so a record entered that way keeps the page it has.
- Session storage keeps the 50 newest records. Only paths from this app are kept: `//host` never counts. The breadcrumb does not change.
- Logic and tests: `resources/js/lib/came-from.ts`.

## Sessions

- Sessions live in Redis. `SESSION_LIFETIME` stays 120 minutes. "Remember me" stays (Laravel's 400-day cookie).
- `AuthenticateSession` is in the `web` group. A session (including a remember-me login) ends when the user's password changes: a password change, a reset by email, a temp password reset or setting a new password after a temp one. The session that made the change stays signed in.
- **Log out other devices** on `/account/security` asks for the current password and calls `Auth::logoutOtherDevices`.
- There is no list of signed-in devices. Redis cannot list one user's sessions; that would need the `database` session driver.
- `migrate:fresh` does not clear Redis. Old sessions fail the password hash check and sign out.

## Sidebar contexts (decided)

The staff app has seven contexts, chosen from the area rail; a rail item opens its menu, and pages open in the same tab. Each context maps to route groups, so navigation follows the routes.

| Context        | Route groups                                                                                                                                                                                                                                                                                                                                           | Items                                                                                                           |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------- |
| **Front desk** | `dashboard`, `front-desk.*`, `reservations.*`, `guests.*`, `housekeeping.*`, `boats.*`, `rates.*`, `night-audit.*`, `reports.house-status`                                                                                                                                                                                                             | Dashboard, Timeline View, Room View, Reservations, Boat Trips, Guests, Housekeeping, Rate calendar, Night audit |
| **Products**   | `settings.room-types.*`, `settings.rooms.*`, `settings.room-groups.*`, `settings.rate-plans.*`, `settings.room-revenue.*`, `settings.discounts.*`, `settings.charge-items.*`, `settings.facilities.*`, `settings.activities.*`, `settings.transportation*`, `settings.boats*`, `settings.transfers*`, `settings.taxes.*`, `settings.payment-methods.*` | Rooms, Rates, Extras, Billing                                                                                   |
| **POS**        | `pos.*`, `restaurant.meal-check-in.*`, `settings.pos*`                                                                                                                                                                                                                                                                                                 | Register, menu, service and POS setup                                                                           |
| **Finance**    | `finance.*`, `settings.bank-accounts.*`, `settings.agent-payments.*`, `settings.e-invoice.*`, `settings.accounting.*`                                                                                                                                                                                                                                  | City ledger, POS, E-invoicing, Unit owners, Payouts, Setup                                                      |
| **Reports**    | `reports.*`                                                                                                                                                                                                                                                                                                                                            | Front desk, Revenue, Finance and Kitchen reports (see Core reports), Night audit history                        |
| **Log**        | `reports.activity-log`, `reports.sent-emails` (exact names, win over `reports.*`)                                                                                                                                                                                                                                                                      | Property (Changelogs, Sent emails)                                                                              |
| **Settings**   | `settings.*` (what the contexts above do not match)                                                                                                                                                                                                                                                                                                    | Property, Guest experience, Documents, Distribution, Team, Integrations, System                                 |

- The active context is derived from the current route name.
- Account is not a context. It lives in the user menu.
- Onboarding, admin and guest pages use their own layouts without contexts.
- Details: [App shell](design-system/09-app-shell.md).

## Later

- **Short guest links**: `example.com/c/K7Q2MX` redirecting to the signed URL, backed by a `short_links` table, when cards are sent by WhatsApp or SMS.
- **Public booking engine**: a separate microsite app at `booking.estatell.com/{slug}`, using `properties.slug` and the `/api/booking/v1` API. See [Booking engine](29-booking-engine/01-overview.md).
