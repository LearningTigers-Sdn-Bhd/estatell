# Booking sources

## Purpose

Record where every booking came from, in the property's own words (Phone, WhatsApp, Booking.com), so the dashboard Channel mix is right even before the channel manager is on.

**Status: all four commits built** (the table, the enums, the seed, the backfill, the booking form and the reservation readers, the badge and swatch tokens, the settings page with its Actions, and the OTA rows from the onboarding lists). It replaced the `ReservationSource` enum and `reservations.channel_name`. It lands before the dashboard Performance tab.

## Data model

```
booking_sources   id, property_id (FK, cascade), name (string 60), type (BookingSourceType),
                  ota_channel_id (FK ota_channels, restrict, nullable), uses_channel_logo (bool, default false), is_system (bool, default false),
                  hides_card_prices (bool, default false),
                  is_active (bool, default true), sort_order (int),
                  badge_icon (BookingSourceIcon, nullable), badge_letters (string 2, nullable),
                  badge_color (SwatchColor), timestamps
                  UNIQUE (property_id, lower(name))
                  UNIQUE (property_id, type) WHERE is_system
                  CHECK (type = 'ota') = (ota_channel_id IS NOT NULL)
                  CHECK type NOT IN ('company', 'walk_in', 'booking_engine') OR is_system
                  CHECK NOT uses_channel_logo OR type = 'ota'
                  CHECK (badge_icon IS NULL) <> (badge_letters IS NULL)
reservations      + booking_source_id (FK booking_sources, restrict, not null), indexed
                  − source, − channel_name
```

- Each property has its own list. A reservation points to one row, so renaming a source renames it on every booking.
- The row's type carries the rules. Nothing else in the code branches on the name.
- Company, Walk-in and Booking Engine are one system row each. The code finds them by type alone. System rows have `sort_order` 1000, 1001 and 1002, so they sit after the rows staff add (lists order by `is_system`, then `sort_order`).
- `hides_card_prices` starts the registration cards of its bookings without prices. It is set on the registration card's Layout tab, not here. See [Hiding prices](../16-registration/01-card-fields.md#hiding-prices).
- An OTA row points to an [OTA channel](../21-channels/01-connections-and-feature-gate.md#ota-channels). Each real channel has at most one row per property. The **Other** channel can have many rows, one per name (for example Traveloka), so this rule lives in the Actions, not in an index.

## Enums

`BookingSourceType`: label, tone and the rules.

| Case          | Label                  | Tone    | Staff can add | Rule                                                                        |
| ------------- | ---------------------- | ------- | ------------- | --------------------------------------------------------------------------- |
| Direct        | Direct                 | neutral | Yes           | None                                                                        |
| Ota           | OTA                    | info    | Yes           | Needs an OTA channel. The External reference is optional.                   |
| Company       | Company / Travel agent | warning | No (system)   | The booking needs a company.                                                |
| WalkIn        | Walk-in                | success | No (system)   | Only in Walk-in mode. Every unit needs a room or bed.                       |
| BookingEngine | Booking Engine         | info    | No (system)   | Only the booking engine books on it. Staff forms and imports cannot use it. |

- `options()` lists the types staff can add: Direct and OTA.
- `requiresOtaChannel()`, `requiresCompany()`, `isWalkIn()` and `isBookingEngine()` hold the rules.

`BookingSourceIcon`: the icons a badge can show. The value is the Lucide name, and `label()` is the picker's accessible name. The frontend maps each case to its Lucide component in one typed `Record`, so a missing icon fails `tsc`.

| Case              | Lucide               | Label    |
| ----------------- | -------------------- | -------- |
| Phone             | `phone`              | Phone    |
| MessageCircle     | `message-circle`     | Chat     |
| Mail              | `mail`               | Email    |
| Globe             | `globe`              | Website  |
| Users             | `users`              | People   |
| Handshake         | `handshake`          | Partner  |
| BriefcaseBusiness | `briefcase-business` | Business |
| Building2         | `building-2`         | Office   |
| Footprints        | `footprints`         | Walk-in  |
| Ticket            | `ticket`             | Voucher  |
| Megaphone         | `megaphone`          | Campaign |
| Star              | `star`               | Star     |

`SwatchColor`: Gray, Red, Orange, Amber, Green, Teal, Blue, Indigo, Violet, Pink, with `label()` and `options()`. Each case is a pair of [swatch tokens](../design-system/02-tokens-and-typography.md#tokens) (`bg-swatch-blue text-swatch-blue-foreground`), never a hex value or a palette class. `forOtaChannelCode(string)` gives the default color of a new OTA row: `booking_com` Blue, `agoda` Red, `expedia` Amber, `airbnb` Pink, `hostelworld` Orange, anything else Gray.

## Badge

Every source has a badge: a small rounded square with **an icon or one or two letters** on a **background color**, or an **uploaded logo** that fills it. The property picks them.

```
[☎]  Phone          (B)  Booking.com       [💼]  Company / Travel agent
gray, icon          blue, letter           amber, icon
```

- Letters are upper case, one or two characters, letters or digits (`B`, `AG`, `T1`).
- A new Direct source starts with the Globe icon on Gray. A new OTA source starts with the first letter of its name on `SwatchColor::forOtaChannelCode()`.
- **Logo:** any source, also a system row, can have one. It is a single-file `booking_source_logo` media collection on the public media disk (PNG or JPEG, at most 1 MB and 2000 × 2000 after the crop), with a 128 × 128 WebP `thumb` for the badge. No column holds it.
- The icon or letters and the color stay saved under a logo, so the check on `badge_icon` and `badge_letters` still holds. They show again when the logo is deleted. Channel mix still uses the color, and shows it as a swatch beside the logo.
- Each property uploads its own logos. An OTA source on a real channel starts with the [channel logo](#channel-logo), over its letter.
- Color never carries meaning alone: the badge always has the source name as its accessible name and tooltip, and the List view shows the name beside it.
- `components/pms/booking-source-badge.tsx` (`BookingSourceBadge`, sizes `sm` and `default`) draws it from `BookingSourceBadgeData` (name, type, icon, letters, color, `logoUrl`). A list must eager load the source's `media` and `otaChannel.media`. The settings page and the reservations list use the same component.

### Channel logo

A platform admin uploads one logo per [OTA channel](../21-channels/01-connections-and-feature-gate.md#channel-logo). An OTA source shows it unless the property chooses its own badge.

| `uses_channel_logo` | The badge shows                                                       |
| ------------------- | --------------------------------------------------------------------- |
| true                | The channel's logo, or the icon or letters while the channel has none |
| false               | The property's own logo, or else its icon or letters                  |

- The source reads the channel's logo and never copies it, so a new channel logo shows in every property that uses it.
- The column is needed because every OTA source has a letter saved. Without it, a default letter and a letter the property chose look the same.
- **Other** never has a channel logo, because it covers many OTAs. The Actions keep the column false for a source on Other.
- `EnsureOtaBookingSource` and a new OTA source in the Dialog start with it on, except on Other. The letter and color are still saved, as the fallback.
- **Existing sources:** the migration turns it on for an OTA source on a real channel, unless the property uploaded a logo, chose an icon or changed the default letter (the first letter or digit of the source's name, or of the channel's name).
- **Override:** the Dialog has a fourth Badge choice, **Channel logo**, first in the group and only for an OTA source on a real channel. Icon, Letter or Logo turns the column off. Channel logo turns it on again and removes the property's own logo, as Icon and Letter do.
- While the channel has no logo, the choice stays and says "No channel logo yet. The letter shows until one is added.", or "The icon shows" when the source has an icon.
- Changing an unused source to Direct or to Other turns the column off. A new `badge_logo` file turns it off too, once it is stored. When the upload fails, the source keeps the channel logo.
- The color stays with the property, because Channel mix uses it.
- `BookingSource::logoUrl()` makes the choice, so `BookingSourceBadgeData` and the badge component do not change. A list must also eager load `otaChannel.media`, and a query that selects columns must include `ota_channel_id` and `uses_channel_logo` (the stay view does).

```
│ Badge    [●Channel logo | Icon | Letter | Logo ] │
│          ┌──────┐                                │
│          │  B.  │  From Estatell. Updates        │
│          └──────┘  automatically.                │
```

### Where it shows

| Place                                                       | Shows                                                                                                       |
| ----------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| [Reservation card](06-reservation-page.md#reservation-card) | The badge in the badges row, after `StatusBadge`, in place of the old source icon. Tooltip: the source name |
| [List view](06-reservation-page.md#list-view) Source column | The badge, then the source name. OTA bookings add `external_reference` under the name                       |
| Settings → Booking sources                                  | The badge before the name in each row, and a live preview in the Dialog                                     |

The reservation page header keeps the source name as text.

## Defaults

`SeedBookingSources` runs inside [`SeedPropertyDefaults`](../02-property/03-seed-property-defaults.md). It is idempotent: a repeat run restores a missing system row by type and keeps property changes. Phone, WhatsApp and Email are created only when the property has no booking source rows, so a source the owner deleted does not come back.

| Name                   | Type          | System | Badge                     |
| ---------------------- | ------------- | ------ | ------------------------- |
| Phone                  | Direct        | No     | Phone icon, Gray          |
| WhatsApp               | Direct        | No     | MessageCircle icon, Green |
| Email                  | Direct        | No     | Mail icon, Blue           |
| Company / Travel agent | Company       | Yes    | BriefcaseBusiness, Amber  |
| Walk-in                | WalkIn        | Yes    | Footprints icon, Teal     |
| Booking Engine         | BookingEngine | Yes    | Globe icon, Violet        |

OTA rows come from the onboarding [OTA lists](../17-onboarding/02-wizard-steps.md#channel-manager-table). Basics seeds the defaults before the OTA lists step, so `SaveOtaCredentials` calls `EnsureOtaBookingSource` for each saved row: a real channel gets a row with the channel's name, and Other gets a row with the typed channel name. Removing a credential row never removes its source.

## Rules

- A Company / Travel agent booking needs `company_id`. A Direct or OTA booking may still have a company.
- Staff and the [company portal](../23-company-portal/01-company-portal.md) both use the one Company / Travel agent row. A portal booking is the one whose `created_by` is a company user.
- `external_reference` is optional, for an OTA booking too: staff may not have the number yet. [Ingestion](../21-channels/05-booking-ingestion.md) fills it from the OTA.
- Ingestion puts each booking on the OTA row of its channel and creates the row when it is missing. Manual and automatic bookings for the same OTA share one row.
- A source on Other whose name was a real channel's name or Channex code ("BookingCom") was moved to that channel once, by a migration on 2026-12-21. When the property already had a source on the real channel with no bookings and no changes, that one was soft deleted and the used one took its place, turned on when either one was on. Otherwise the property keeps both, because merging them would change bookings. New bookings go to the real one, so it took the OTA commission of the other when its own was 0. A channel an admin adds later does not move sources from Other.
- Renaming an OTA channel on the admin Channels page does not rename the property's source.
- **Delete** is a soft delete ([Soft delete](../soft-delete.md)), from the row's ⋯ menu with a confirm. It is off while a Confirmed or In house booking has the source (`BookingSourceUsage::isUsedByOpenBooking()`); staff turn such a source off instead. A deleted source leaves Settings and the booking form, stays on its bookings (`Reservation::bookingSource()` includes deleted rows), stays in the reservations and guests list filters while a booking has it, and frees its name. An inactive source leaves the booking form and stays on its bookings and in the list filter.
- A deleted OTA source is not found by ingestion, so the next booking from that channel makes a new row.
- The type and OTA channel of a source are locked once a booking uses it.
- System rows cannot be renamed, turned off, reordered or deleted. Their badge can change.
- Each row has a ⋯ menu with **Edit** and **Delete** (not on system rows). Delete opens an AlertDialog; the edit Dialog has no Delete.
- Names are unique within a property, ignoring case.

## Change the details of a booking

`PUT …/{reservation}/booking-details` (`reservations.booking-details.update`, `reservations.manage`) runs `UpdateBookingDetails`. It saves the source, External reference, company, [sales person](12-sales-person.md) and [market segment](15-market-segments.md) together. When one field is refused, nothing is saved. A field that is not sent does not change.

**Edit** beside the **Booking details** heading of the summary card opens the Sheet (`BookingDetailsSheet`), with `reservations.manage`. The page loads its lists and locks when it opens: `bookingDetailsOptions` (the sources and `BookingDetailLocks`), `companies`, `salesPeople` and `marketSegments`. A locked field is disabled and says why. The Sheet sends only the fields the user changed, so it does not undo a change someone else made to another field while the page was open. Company / Travel agent is offered only when the booking has a company or can still get one.

| Case                                                 | Rule                                                                                                                          |
| ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Booking Engine booking                               | The source is locked, because the commission reads it                                                                         |
| Channel manager booking                              | The source and External reference are locked, also after the property leaves the channel manager                              |
| New source                                           | An active Direct, OTA or Company / Travel agent source. A walk-in can change to one of them, but no booking becomes a Walk-in |
| Company / Travel agent source                        | Needs a company. Leaving this source keeps the company                                                                        |
| Closed (Cancelled or Completed)                      | The company is locked. The other fields can change                                                                            |
| Company change                                       | The rules of `UpdateReservationCompany`, with the credit limit reason                                                         |
| Staff without `company.view`                         | Cannot change the company or pick the Company / Travel agent source                                                           |
| [Trip](../09-packages/04-cross-property-packages.md) | Only this lodge's reservation changes, because each lodge has its own sources                                                 |

The Activity logs tab shows the old and new source and reference (`reservation.booking_source_updated`, `reservation.external_reference_updated`). Reports use the new source for past dates too. An issued owner statement is a saved copy, so it does not change.

## Settings page

`GET /p/{code}/settings/booking-sources` (`settings.booking-sources.index`), needs `settings.manage`. It follows the [Charge items](../06-catalogues/02-charge-items.md#pages) list.

```
Settings › Booking sources
Booking sources                                                   [+ New booking source]
Where your bookings come from. Staff pick one on every booking.

Search booking sources
[ e.g. WhatsApp                                   ]

┌───────────┬────────────────────────────────┬─────────┬─────────────┬──────┬──────────────────┐
│ Available │ Booking source                 │ Type    │ OTA channel │ Used │                  │
├───────────┼────────────────────────────────┼─────────┼─────────────┼──────┼──────────────────┤
│   [●]     │ [☎] Phone                      │ Direct  │ –           │ 12   │  ↑  ↓       Edit │
│   [●]     │ [💬] WhatsApp                  │ Direct  │ –           │ 0    │  ↑  ↓       Edit │
│   [●]     │ (B) Booking.com                │ OTA     │ Booking.com │ 3    │  ↑  ↓       Edit │
│   [ ]     │ [✉] Email                      │ Direct  │ –           │ 0    │  Inactive   Edit │
│   [●]🔒   │ [💼] Company / Travel agent  System │ Company │ –      │ 4    │             Edit │
│   [●]🔒   │ [👣] Walk-in                 System │ Walk-in │ –      │ 1    │             Edit │
└───────────┴────────────────────────────────┴─────────┴─────────────┴──────┴──────────────────┘
```

New or Edit booking source Dialog:

```
┌ Edit booking source ─────────────────────────────┐
│ Name         [Booking.com                      ] │
│ Type         OTA 🔒        OTA channel  Booking.com 🔒 │
│ Badge        ( Icon | ●Letter | Logo )  Letters [B ] │
│              icon grid when Icon: ☎ 💬 ✉ 🌐 👥 🤝 💼 🏢 👣 🎫 📣 ★ │
│ Color        ● ● ● ● ● ● ●(✓) ● ● ●              │
│ Preview      (B) Booking.com                     │
│ In use by 3 bookings. Turn it off with Available.│
│                               [Cancel]  [Save]   │
└──────────────────────────────────────────────────┘
```

| Part                   | Behaviour                                                                                                                                                                                                                                                                                                                                                                                     |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Available** switch   | First column. Saves at once with an optimistic update, and rolls back with an error toast when refused. Disabled while it saves.                                                                                                                                                                                                                                                              |
| Order                  | Active staff rows first, in `sort_order`, with ↑ ↓. Then inactive staff rows with an **Inactive** badge and no arrows. System rows are always last. Turning a row back on puts it at the end of the active list.                                                                                                                                                                              |
| Search                 | Name, type and OTA channel.                                                                                                                                                                                                                                                                                                                                                                   |
| Used                   | The number of reservations on the source (`BookingSourceUsage`).                                                                                                                                                                                                                                                                                                                              |
| **New booking source** | A Dialog: **Name** ("e.g. WhatsApp"), **Type** (Direct or OTA), and for OTA an **OTA channel** select of the active channels. Other also asks for a **Channel name**, which becomes the name. Toast: "WhatsApp created."                                                                                                                                                                      |
| Badge                  | **Channel logo** (only for an OTA source on a real channel, see [Channel logo](#channel-logo)), **Icon**, **Letter** or **Logo**, a `ToggleGroup`. Icon shows a grid of the `BookingSourceIcon` cases (one `ToggleGroup`, each item with its label as `aria-label`). Letter shows **Letters** (max 2, "e.g. B"). Switching keeps the other value until Save, which sends only the chosen one. |
| Color                  | A radio group of the ten `SwatchColor` swatches, each with its label as accessible name and a check on the chosen one. Also shown for a logo, because Channel mix uses it.                                                                                                                                                                                                                    |
| Logo                   | The last choice of Badge. It uses the property logo's input ([Logo](../02-property/01-properties.md#logo)): `useLogoPicker`, `LogoTile` with Edit and Delete, and the same square crop. Unlike the property logo, the crop is a step inside the Dialog (**Back**, **Use logo**), and the logo is saved with the form. ✕ and Esc on the crop step go back to the form.                         |
| **Edit**               | The same Dialog for the row. Type and OTA channel are locked once the source is used. **Delete** shows only while no booking uses it. It closes the Dialog and opens an AlertDialog on the page, so only one overlay is open at a time. A used source says "In use by N bookings. Turn it off with Available."                                                                                |
| System rows            | **System** badge, switch locked on with the tooltip "Always available", no arrows. **Edit** opens the Dialog with only Badge and Color editable. They sit at the end.                                                                                                                                                                                                                         |
| Empty search           | "No matching booking sources", with "Change the search or add a new booking source."                                                                                                                                                                                                                                                                                                          |

| Route                                               | Name                               |
| --------------------------------------------------- | ---------------------------------- |
| `POST …/settings/booking-sources`                   | `settings.booking-sources.store`   |
| `PUT …/settings/booking-sources/order`              | `settings.booking-sources.reorder` |
| `PUT …/settings/booking-sources/{bookingSource}`    | `settings.booking-sources.update`  |
| `DELETE …/settings/booking-sources/{bookingSource}` | `settings.booking-sources.destroy` |

All need `settings.manage` and use `scopeBindings`. The controller is `Reservations/BookingSourceController`, the page `pages/settings/booking-sources/index.tsx`.

## Actions and Services

| Class                                 | Kind    | Does                                                                                                                                                                                                                                                                               |
| ------------------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Reservations/SeedBookingSources`     | Action  | The defaults above                                                                                                                                                                                                                                                                 |
| `Reservations/CreateBookingSource`    | Action  | Adds a Direct or OTA row at the end of the active list. Logs `booking_source.created`                                                                                                                                                                                              |
| `Reservations/UpdateBookingSource`    | Action  | Name, Available and badge, and type or OTA channel while unused. On a system row only the badge changes; anything else returns false. Logs `booking_source.updated`                                                                                                                |
| `Reservations/SaveBookingSourceLogo`  | Action  | Stores, replaces or removes the logo. Create and Update call it after their transaction. Logs `booking_source.updated` with `badge_logo`. When it fails, it keeps the old logo and throws `BookingSourceLogoFailedException`; the source stays saved and staff get a warning toast |
| `Reservations/ReorderBookingSources`  | Action  | Like `ReorderChargeItems`: returns false unless the ids are exactly the active rows that are not system rows ("The booking sources changed. Reload the page and try again.")                                                                                                       |
| `Reservations/DeleteBookingSource`    | Action  | Returns false when the source is used or a system row. Logs `booking_source.deleted`                                                                                                                                                                                               |
| `Reservations/EnsureOtaBookingSource` | Action  | `(Property, OtaChannel, ?name): BookingSource`. Finds or creates the OTA row under a lock. Used by `SaveOtaCredentials` and, later, `IngestChannelBooking`. Logs `booking_source.created` on create                                                                                |
| `Reservations/BookingSourceOptions`   | Service | The [booking form](05-booking-form.md#sections) list and the [list filter](06-reservation-page.md#controls) options                                                                                                                                                                |
| `Reservations/BookingSourceUsage`     | Service | Reservations per source, for the Used column and the delete check                                                                                                                                                                                                                  |

Expected refusals return false and the controller shows an error toast, as in `.ai/rules/actions.md`.

## Backfill

One migration, with plain DB writes (no Actions), in this order:

1. Create `booking_sources`. Insert the defaults for every property, with their badges, and one OTA row for each `property_ota_credentials` row (first letter, `forOtaChannelCode` color).
2. Add `booking_source_id` as nullable and map the old values:

| Old `source`               | New row                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `phone`                    | Phone                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| `walk_in`                  | Walk-in                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| `portal`                   | Company / Travel agent                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| `direct`                   | A Direct row named "Direct" (Globe icon, Indigo), created only in properties with such bookings. Staff can rename it (for example "Website") or turn it off. `company_id` is not used to guess.                                                                                                                                                                                                                                                                                 |
| `channel` + `channel_name` | In this order: (a) an existing OTA row of the property with that name, ignoring case; (b) a real `ota_channels` row with that name, ignoring case: a new OTA row on that channel, with the first letter and the `forOtaChannelCode` color; (c) an OTA row on Other with that name; (d) no name: an OTA row on Other named "OTA". An OTA row whose name another row of the property already uses gets " (OTA)" added. If `ota_channels` has no Other row, the migration adds it. |

3. Make `booking_source_id` not null. Drop `source` and `channel_name`.
4. `down()` maps back from the type: a Direct row named Phone gives `phone`, any other Direct row `direct`, Company gives `portal`, Walk-in `walk_in`, and an OTA row gives `channel` with the name as `channel_name`. It is lossy for other Direct names and for Company bookings that staff made.

Before running it in production or demo, check `select source, channel_name, count(*) from reservations group by 1, 2`. On local data (2026-10-18): direct 54 (4 with a company), walk_in 1, phone 1, channel 1 ("Booking.com"), portal 0.

## Build order

Four commits after the docs commit, as in the [checklist](../checklist.md#next):

1. **Replace the reservation source with booking sources.** `BookingSourceType`, `BookingSourceIcon`, `SwatchColor` (the swatch tokens come with commit 2), `booking_sources`, `BookingSource` with its factory, `SeedBookingSources` and the backfill, with tests. `ReservationFactory` gets a source of the same property, with `walkIn()`, `ota()` and `company()` states. `NewReservationData` and `NewBookingData` take a `BookingSource` (no `source`, no `channelName`). `CreateReservation` checks that the source belongs to the property and logs its id and name. `StoreBookingRequest`, `ReservationBookingController` and the booking form. `ReservationData` (`sourceName`), `ReservationListItemData`, `ReservationDirectory`, the list filter, the subtitle and the reservation page. The seeders (Sandbay, Boreno, BookingScenarios). Delete `ReservationSource`. Regenerate Wayfinder and the TypeScript types. This commit drops `source` and `channel_name`, so every reader and writer changes in it.
2. **Show the booking source badge.** The swatch tokens with a contrast check, `BookingSourceBadge` and `BookingSourceBadgeData` (`ReservationListItemData.source`) on the card and the List view.
3. **Manage booking sources.** The settings page and its Actions. Built; the navigation item sits in the Property group.
4. **Add OTA lists to booking sources.** `EnsureOtaBookingSource` in `SaveOtaCredentials`.

## Booking engine source

Built for the [booking engine](../29-booking-engine/01-overview.md).

- `BookingSourceType::BookingEngine`, label "Booking Engine". One system row per property, named "Booking Engine", in both modes. The code finds it by type.
- The CHECK that limits `company` and `walk_in` to system rows also covers `booking_engine`.
- Staff can change its badge, but cannot rename, turn off, reorder or delete it, like the other system rows.
- The staff booking form does not offer it, `StoreBookingRequest` refuses it, and an arrival import cannot match it, so reports count only real online bookings. The list filter and the Channel mix show it.
- `SeedBookingSources` and the backfill migration create it for every property. A property that already has a source with this name keeps that row, and the new row's name gets " (Online)" added, as OTA rows do in the existing [backfill](#backfill).

## Lessons from wastays

- wastays had one global `booking_sources` list, managed by admins (`kind` = manual or ota). Hotels could not add WhatsApp or a business invitation.
- `bookings.source` copied the source key as a string, not a foreign key. estatell links each booking to its row.
- wastays badges stored hex colors (`badge_color`, `badge_text_color`) and an initial. estatell keeps the idea with a fixed set of swatch tokens, so every pair passes contrast in light and dark.
