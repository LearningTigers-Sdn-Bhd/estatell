# Feature flags

## Purpose

Turn optional capabilities on or off per property, without code changes. The first flag is `ChannelManager`.

## Package

`laravel/pennant` (v1.26, supports Laravel 13), database driver (`features` table).

## Design

- The `Property` model uses the `HasFeatures` trait and implements `FeatureScopeSerializeable`, so the stored scope is `property:{id}` instead of the class name. Feature classes still receive the `Property` model.
- `Feature::resolveScopeUsing()` (in `AppServiceProvider`) returns the `{property}` in the URL, or the signed-in staff user's own property. Admins outside a property have no scope. So every check is per property by default.
- `Feature::discover()` registers every class in `app/Features`.
- Features are class-based, one class per feature, for example `App\Features\ChannelManager`, with a `#[Name]` (`channel-manager`) so a class rename keeps the stored rows.
- A feature's `resolve(Property)` returns the default (off). Later it can resolve from a plan or tier.
- `PlatformFeature` enum lists the features admins manage: `label()`, `description()`, `featureClass()`.
- A feature whose routes must return 404 when off uses its own small middleware, because `EnsureFeaturesAreActive::whenInactive()` is global. First case: `Transportation`, one middleware per mode (`boats`, `transfers`; see [Transportation](../24-transportation/01-overview.md#feature-flag)). `ChannelManager` does the same for its owner and admin routes. `BookingEngine` does the same for Settings › Booking website (`booking-engine` middleware). There is no upsell page.

## Admin UI

- **Features** tab on the admin property page (see [Admin properties](05-admin-properties.md)): one `Switch` per `PlatformFeature`, with an optimistic update that rolls back on failure.
- `PUT /admin/properties/{code}/features/{feature}` (`admin.properties.features.update`), middleware `auth`, `can:admin`, `support.2fa`. `{feature}` binds to `PlatformFeature`, so an unknown feature is `404`. Body: `active` (bool), and for a feature with parts (`PlatformFeature::choiceOptions()`: Door locks providers, Transportation modes) `providers`, the ticked parts. Left out means every part; values outside the feature's options are refused.
- The **Product** cards above the switches choose Full PMS or Channel Manager only. See [Channel Manager only](12-channel-manager-only.md).
- `SetPropertyFeature` Action activates or deactivates and logs `feature.activated` or `feature.deactivated` (subject: property, causer: admin, property `feature`). Setting the same value again does nothing.
- Partners see the same tab read-only on their property page: On or Off per feature, no switches (see [Partners](../17-onboarding/05-partners.md#property-page)).
- The tab does not show who changed a flag last. The activity log has it; an Activity tab can show it later.

## Rules

- Pennant stores **flags only**. Configuration and credentials live in their own tables.
- Only platform admins activate or deactivate features.
- Activation and deactivation are logged.

## Current features

| Feature                                              | Default | Unlocks                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ---------------------------------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ChannelManager`                                     | Off     | [Channels](../21-channels/) module                                                                                                                                                                                                                                                                                                                                                                                                                 |
| `Transportation`                                     | Off     | [Transportation](../24-transportation/) module. The value lists the modes: `boat` (Boats), `road` (Land transfers). Replaces `Boats` and `Transfers` (2026-11-30)                                                                                                                                                                                                                                                                                  |
| `AccountingIntegration`                              | Off     | [Accounting](../26-accounting/) daily journal sync                                                                                                                                                                                                                                                                                                                                                                                                 |
| `DoorLocks`                                          | Off     | [Door locks](../27-door-locks/) TTLock PINs                                                                                                                                                                                                                                                                                                                                                                                                        |
| `Kiosks`                                             | Off     | [Kiosks](../28-api-access/02-kiosks.md): the Kiosks settings page, kiosk pairing and the kiosk API. While off, the settings routes answer 404, a pairing code is refused and a paired kiosk's token gets `401 kiosk_unauthorized`                                                                                                                                                                                                                  |
| `BookingEngine`                                      | Off     | [Booking engine](../29-booking-engine/) module                                                                                                                                                                                                                                                                                                                                                                                                     |
| `EInvoicing`                                         | Off     | [E-invoicing](../31-einvoice/): LHDN MyInvois e-invoicing for folios and AR invoices                                                                                                                                                                                                                                                                                                                                                               |
| `BedRoomTypes` (admin label "Dormitory features")    | Off     | Dorm beds: the Sold as field in [Room types](../05-rooms/01-room-types.md#rules), Per bed in New rate plan ([Rate plans](../08-rates/01-rate-plans.md#sell-unit-and-pricing-basis)) and the [bed routes](../05-rooms/03-beds.md#permissions) (`beds` middleware, 404 while off). Existing bed room types and Per bed plans keep working. Turned on by migration where beds were in use, and for the Kopi Lane Hostel and booking scenarios seeders |
| `MykadReader` (admin label "MyKad Reader")           | Off     | The [MyKad Reader](../11-guests/05-mykad-reader.md#feature-flag) chip and the guest-row MyKad toggles. UI only: typed IC numbers work the same. Turned on by migration for every property that existed on 2026-12-21, and by the demo property seeders                                                                                                                                                                                             |
| `MarketCalendar` (admin label "Holidays and events") | Off     | [Holidays and events](../08-rates/05-market-calendar.md#feature-flag): the tab beside the rate calendar, the dates on it and the reminders. Off for every property, old and new, until an admin turns it on. The demo property seeders turn it on                                                                                                                                                                                                  |
| `DynamicRates`                                       | Off     | [Dynamic rates](../08-rates/06-dynamic-rates.md#feature-flag): the tab beside the rate calendar, and prices that follow the occupancy. Off for every property until an admin turns it on. The hotel also has its own switch.                                                                                                                                                                                                                       |
| `ExtraBeds`                                          | Off     | [Extra beds](../39-extra-beds/01-overview.md#feature-flag): Products › Extra beds, Front desk › Extra beds and the section on the reservation. Beds already assigned stay and are still charged while it is off.                                                                                                                                                                                                                                   |
