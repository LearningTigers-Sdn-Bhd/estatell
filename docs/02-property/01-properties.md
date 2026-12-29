# Properties

## Purpose

A property is the tenant. Every domain record belongs to exactly one property. wastays called this `hotels`.

## Data model

```
properties    id, code (varchar 12, unique), partner_id (nullable), document_prefix (unique, nullable), name, type (PropertyType, nullable), status (PropertyStatus),
              address_line1, address_line2, city, state_code, postal_code, country_code (char 2, nullable),
              contact_email, contact_phone, legal_name (nullable), registration_number, tin, about (text, nullable),
              onboarding_started_at, went_live_at, suspended_at, suspended_from_status, timestamps
property_licences  id, property_id, issuer, number, expires_on (nullable), show_on_documents (default false),
              position, timestamps
              CHECK issuer and number are not blank
```

- `type` and `country_code` are empty after self sign-up. The Basics wizard step fills them (see [Wizard steps](../17-onboarding/02-wizard-steps.md)).
- `partner_id` is the partner who brought the property (restrict on delete). NULL means a direct customer. Only admins change it (see [Partners](../17-onboarding/05-partners.md)).
- CHECK constraints keep `type` and `status` to enum values.
- `legal_name` is the registered business name (for example "Seaview Hospitality Sdn Bhd") when it differs from the trading `name`. Empty text is stored as null.
- `property_licences` holds licences such as a local council business licence (for example Dewan Bandaraya Kota Kinabalu), MOTAC registration or a fire certificate. `issuer` and `number` are free text (at most 150 and 50 characters). `expires_on` is optional and can drive an expiry reminder later. Rows are ordered by `position` and can be deleted.
- `about` is the About text guests read on the booking website and in the Concierge guide. One text for both, edited on the [Profile](#profile) tab. It replaced `property_booking_sites.about_text` and `property_settings.about` (the migration kept the Concierge text when both were filled).
- The labels of `registration_number` and `tin` come from the [country profile](03-seed-property-defaults.md#country-profiles): "SSM registration no." and "TIN (LHDN)" for Malaysia, "Business registration no." and "Tax ID (TIN)" otherwise.

## Property code

- `code` is the public identifier: a 2-letter prefix and a number, for example `ES1101` or `AS1101`. CHECK `^[A-Z]{2}[0-9]{4,}$`.
- `ES` is for direct properties (self sign-up without a partner link, or created by an admin). A partner's properties use the partner's `code_prefix` (see [Partners](../17-onboarding/05-partners.md)).
- Each prefix has its own counter, starting at **1101**. A code gets a fifth digit only after 9999. `ES1101` and `AS1101` can both exist.
- Counters live in `property_code_counters` (`prefix` char 2 primary key, `last_number`). `IssuePropertyCode` takes the next number with one `INSERT … ON CONFLICT (prefix) DO UPDATE SET last_number = last_number + 1 RETURNING last_number` inside the creating transaction, so two sign-ups never get the same code.
- Not fillable. It changes only when the property moves between direct and a partner: `MovePropertyToPartner` issues a new code from the new owner's prefix counter, so the prefix always shows who owns the property now. The old code stops working.
- Used in every staff URL: `app.example.com/p/ES1142/...` (see [Routing](../routing.md)). The route binding upper-cases the code, so `/p/es1142` also works.
- Easy to say on the phone. Admin ⌘K searches by code, name or city.
- Not a secret. Access is always checked by `EnsurePropertyAccess`; a code that does not belong to the user returns `404`.
- Not the [document prefix](#document-prefix), which is a separate column.
- `slug` comes with the [booking engine](../29-booking-engine/07-settings-and-permissions.md#data-model), which also adds `latitude`, `longitude` and `google_maps_url`.
- History: codes were plain numbers from the sequence `property_code_seq` until the partners change. The migration prefixed every existing code with `ES` (10142 → `ES10142`), seeded the `ES` counter with the highest number, and dropped the sequence. A second migration, before launch, renumbered every prefix from 1101 in creation order (`ES10142` → `ES1103`) and reset the counters. It refuses to run when a journal has been pushed to an accounting provider, because journal references include the code.

## Document prefix

- `document_prefix` starts every document reference of the property (for example `GRH-26500042`). It is built from the name when the property is created and does not change when the name changes. A built prefix has at least 3 characters.
- An Estatell admin can change it on request, to 2 to 6 letters or numbers. See [Admin properties](../01-platform/05-admin-properties.md#document-prefix).
- Every prefix is kept in `property_document_prefix_histories`, so a retired prefix is never given to another property.
- Details: [Business dates](../20-night-audit/01-business-dates.md#document-references).

## Enums

- `PropertyType`: Hotel, Hostel, Resort, ServicedApartment, Homestay.
- `PropertyStatus`: Onboarding, PendingApproval, Live, Suspended.

| From            | Can move to                            |
| --------------- | -------------------------------------- |
| Onboarding      | PendingApproval, Live, Suspended       |
| PendingApproval | Onboarding (rejected), Live, Suspended |
| Live            | Suspended                              |
| Suspended       | Onboarding, PendingApproval, Live      |

The admin suspension action stores the current status in `suspended_from_status` and sets `suspended_at`. Reactivation restores that status and clears both fields. Existing suspended records are backfilled to Live when `went_live_at` exists, or Onboarding otherwise.

## Profile

The property's identity, edited on the Details page, **Profile** tab (`/p/{code}/settings/profile`, `settings.manage`). It is the first tab, and the Details sidebar item opens it.

```
┌ Profile ────────────────────────────┬ Logo ─────────────┐
│ Name   [ Sandbay Resort           ] │ ╭─────╮           │
│ About  [ A quiet beach resort…    ] │ │ img │ hover:    │
│ Type [ Resort ] Country [ Malaysia ]│ ╰─────╯ View Edit │
│ Address [ Lot 12, Jalan Pantai… ]   │         Delete    │
│         [ Postcode ] [ City ] [ ▾ ] │                   │
│ Google Maps link [ https://maps… ]  │                   │
│ Coordinates [ 5.9788, 116.0753 ]    │                   │
│ Phone [ +60 88 123 456 ] Email […]  │ PNG/JPEG, square  │
└─────────────────────────────────────┴───────────────────┘
                 [ Discard ] [ Save ]   (floats while changed)
```

- Fields: name, address, contact phone and email, and the About text (up to 3000 characters, empty clears it). The registered name, numbers and licences are on the [Business licence](#business-licence) tab. The name and address use the Basics rules (`SavePropertyBasicsRequest::identityRules()`).
- The logo sits in the right rail. Fields are grouped into Property (name, About, then type and country in one row), Address, Location and Contact. On desktop, postcode, city and state share one row; phone and email share another. Fields stack on mobile, and the logo comes after the form. One **Save** in the floating bar saves everything.
- **Location** (changed 2026-12-12 07:34 GMT+8): the Google Maps link and Coordinates. Every property can set them, with or without the booking engine. The link is read as in [Reading a Google Maps link](../29-booking-engine/06-content-registries.md#reading-a-google-maps-link), with the property's own name when the link has none. Coordinates shows the saved location as "lat, lng". Typed coordinates win over the link only when they differ from the saved ones, so the prefilled value never hides a new link's location. Removing the link clears the coordinates. Before this change the link was on Booking website › General.
- Type and country are shown as disabled fields and are not sent on save. They seeded the currency, taxes and presets. Before Basics is complete, the tab links to Basics like the other tabs.
- `UpdatePropertyProfile` (`app/Actions/Property/`) saves the fields and logs `property.updated` with the changed fields. A save that changes nothing is not logged. It does not change `document_prefix`.
- Printed documents read these values through [Printing settings](05-printing-settings.md). Empty values show "Not set" there with a link back to this tab.

The Details page is a fixed-height `Workspace` like Settings › Concierge: each panel scrolls on its own, and only Profile has a right rail (28rem). The seven Details form tabs show **Discard** and **Save** in a floating bar only while a field has changed. They reuse the shared unsaved-changes guard and dialog when leaving or switching tabs: Cancel, Discard or Save. Save leaves only after a successful response; validation errors keep the form open. Reloading or closing the browser tab shows the browser warning. A successful save clears the dirty state. Logo uploads remain separate and immediate.

### Business licence

The legal details, on the Details page, **Business licence** tab (`/p/{code}/settings/business`, `settings.manage`). It is the second tab.

```
┌ Business licence ────────────────────────────────────┐
│ Registered name [ Sandbay Resort Sdn Bhd ]           │
│ SSM registration no. [ 202301012345 ]                │
│ TIN (LHDN)  [ C1234567890 ]                          │
│ Licences    (table: issued by, number, expires,      │
│              print)                                  │
│                                [ Save business ]     │
└──────────────────────────────────────────────────────┘
```

- `SavePropertyBusiness` (`app/Actions/Property/`) saves the three fields and replaces the licences list in one transaction. A row with an id keeps it, a row without one is new, and a saved licence missing from the list is deleted. List order becomes `position`. It logs `property.updated` with the changed fields (`licences` for the table). A save that changes nothing is not logged. It returns false, without writing, for an id that is not the property's.
- Up to 20 licences. Issuer up to 150 and number up to 50 characters, both required. `expires_on` is optional.
- The empty table shows one row, "No licences yet.", and **Add licence** in the footer.
- The tab shares the labels of the [country profile](03-seed-property-defaults.md#country-profiles). Basics shows the same fields later as its Business details group.
- Printed documents read the registered name and the licences marked **Print** through [Printing settings](05-printing-settings.md).

### Logo

- A single-file `logo` media collection on Property, on the platform media disk (private). PNG or JPEG, up to 1 MB. SVG is refused because dompdf draws it poorly.
- On Settings › Property › Profile the tile sits in a profile card: a soft gradient in the app's primary colour, with the property name and "type · city, country" under it. The settings tile is a rounded square. Empty, it is an **Upload logo** button. With a logo, hover or focus shows **View**, **Edit** and **Delete** (always shown on touch screens). Delete asks first.
- A picked image (PNG or JPEG, up to 10 MB in the browser) opens a crop dialog (`react-easy-crop`). The crop is square. The image always fills it: it cannot zoom out below 1 or move past its edges, so a saved logo has no empty space. **Edit** opens the current logo, with **Choose another image**.
- Save crops in the browser to a square of at most 512 × 512 (`lib/crop-image.ts`) and uploads that file. A PNG keeps its transparency. The server's 1 MB limit applies to the cropped file. It is not part of the profile Save.
- The input is shared with the [booking source logo](../12-reservations/11-booking-sources.md#badge): `useLogoPicker` (file checks, Edit), `LogoTile` and `ImageCropArea`.
- Logos uploaded before cropping existed can be wide. Every place that shows the logo fits it without cutting it.
- `UploadPropertyLogo` replaces the file. `RemovePropertyLogo` deletes it. Each logs `property.updated` with `logo`.
- `settings.logo` streams the file to staff with `settings.manage`, for the browser previews. PDFs embed the file as a data URI, read from its disk.
- The staff navbar shows the uploaded logo in the square beside the property name. It falls back to the property's name initials when no logo exists or the image fails to load. `property.logo` streams the private logo to verified staff of that live property without requiring `settings.manage`. Upload and removal permissions stay unchanged. The guest registration screen can show it later. See [App shell](../design-system/09-app-shell.md).

| Route                                    | Name                                            |
| ---------------------------------------- | ----------------------------------------------- |
| `GET`, `PUT /p/{code}/settings/profile`  | `settings.profile`, `settings.profile.update`   |
| `GET`, `PUT /p/{code}/settings/business` | `settings.business`, `settings.business.update` |
| `POST`, `DELETE …/settings/logo`         | `settings.logo.store`, `settings.logo.destroy`  |
| `GET …/settings/logo`                    | `settings.logo`                                 |

## Photos

The property's own photo album, on the Details page, **Photos** tab (`/p/{code}/settings/photos`, `settings.manage`). It is the third tab.

```
┌ Property photos ─────────────────────────────────────────────┐
│ Your property's own photos, such as the beach, lobby or pool.│
│ JPEG, PNG or WebP, up to 5 MB each. Up to 20 photos.         │
│                                                              │
│ ┌───────┐ ┌───────┐ ┌───────┐ ┌╌╌╌╌╌╌╌╌╌┐                    │
│ │ Cover │ │ lobby │ │ pool  │ ┆[Upload] ┆                    │
│ │ [≡][x]│ │ [≡][x]│ │ [≡][x]│ ┆ 3 of 20 ┆                    │
│ └───────┘ └───────┘ └───────┘ └╌╌╌╌╌╌╌╌╌┘                    │
│ Drag to reorder. The first photo is the cover.               │
└──────────────────────────────────────────────────────────────┘
```

| Photos  | What shows                                                                        |
| ------- | --------------------------------------------------------------------------------- |
| 0       | One dashed card: No photos yet and Upload photos                                  |
| 1 to 19 | The photos and a small dashed upload card. From 2 photos, the drag hint shows too |
| 20      | The photos and "20 of 20 photos", with no upload card                             |

- A `photos` media collection on Property, on the public media disk (`MEDIA_PUBLIC_DISK`), because guests see the photos. Up to 20 photos, each with a `thumb` (400 px) and a `web` (1600 px) conversion. Each is JPEG, PNG or WebP, up to 5 MB.
- Conversions: `thumb` (400 px) is made during the upload, so the grid shows it at once. `web` (1600 px) is queued on Horizon. Until it exists, every `url` (Data classes, booking API, `Property::heroUrl`) gives the original file through `getAvailableUrl(['web'])`. The same applies to room type photos and website image slots. Restart Horizon after a deploy, or `web` copies are not made.
- Upload: `PhotoGrid` sends one photo per request through `uploadWithToast` (`lib/upload-with-toast.ts`). One progress toast shows "Uploading 3 of 8 · 45%" and a bar. It stops at the first refused photo and says how many were saved. Each photo logs its own `property.updated`.
- The tab shares `PhotoGrid` (`components/pms/photo-grid.tsx`) with the room type Photos tab.
- Each action saves at once, so the tab has no Save button. `UploadPropertyPhotos`, `ReorderPropertyPhotos` and `RemovePropertyPhoto` (`app/Actions/Property/`) each log `property.updated`, with `photos` or `photo_order` as the change. An upload of several photos logs once per photo, because each is its own request.
- The album does not depend on the booking website. It has no feature flag and the tab shows in both booking modes.
- Onboarding does not ask for photos, and they are not on the [Recommended checklist](../17-onboarding/03-go-live.md#recommended-checklist). The [Booking website checklist](../29-booking-engine/07-settings-and-permissions.md#general) asks for them before publishing.
- The booking engine API returns these photos on `properties/{code}`.
- The website's image slots keep their own copies. Changing the album never changes a slot. See [Design](../29-booking-engine/07-settings-and-permissions.md#design).

| Route                              | Name                      |
| ---------------------------------- | ------------------------- |
| `GET /p/{code}/settings/photos`    | `settings.photos`         |
| `POST /p/{code}/settings/photos`   | `settings.photos.store`   |
| `PUT …/settings/photos/order`      | `settings.photos.reorder` |
| `DELETE …/settings/photos/{photo}` | `settings.photos.destroy` |

## Rules

- Every domain table has `property_id`, and every query is scoped by it.
- The current property is resolved from the `{property:code}` route parameter by `EnsurePropertyAccess`, and must match `$user->property` (or an active impersonation session).
- `PropertyType` drives defaults (see [Seed property defaults](03-seed-property-defaults.md)).
- PMS routes require `Live` (see [The fence](../17-onboarding/02-wizard-steps.md#the-fence)).
- Suspended staff are redirected from property routes to `/p/{code}/suspended`, a read-only notice. Personal account routes remain available. After reactivation, the notice route redirects to the dashboard.

## Lessons from wastays

- `hotels` had 74 columns mixing identity, tax, AI, training and feature flags. Keep `properties` to identity and address. Operating settings go to [Property settings](02-property-settings.md).
- Tourism tax existed both as columns on `hotels` and as rows in `hotel_taxes`. Taxes live only in `taxes`.
- wastays had four identifiers: `unique_id`, `slug`, `public_id` (UUID) and `hotel_prefix` with a prefix history table. `unique_id` was issued with an advisory lock and `MAX + 1`. estatell keeps one `code` from a counter row per prefix.
