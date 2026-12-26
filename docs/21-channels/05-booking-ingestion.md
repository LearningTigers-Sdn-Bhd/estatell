# Booking ingestion (inbound)

## Purpose

Turn OTA bookings into estatell reservations, exactly once, and acknowledge them to Channex only after they are saved.

## Data model

```
channel_booking_revisions    id, channel_property_id, channel_connection_id (nullable, no foreign key until
                             channel_connections exists), external_booking_id (Channex booking_id),
                             revision_id (unique), kind (RevisionKind), payload (jsonb, raw),
                             processed_at, acknowledged_at, reservation_id (nullable), error, created_at
channel_alerts               id, channel_property_id, event (ChannelAlertEvent), external_booking_id,
                             revision_id (nullable), payload (jsonb, raw), resolved_at, created_at
```

`payload` is the revision as the feed returns it (its attributes and `id`). `processed_at` is set when the reservation is saved. `acknowledged_at` is set after Channex took the acknowledgement. A saved revision that is not acknowledged only repeats the acknowledgement on the next pull, so nothing is booked twice.

## Enums

`RevisionKind`: New, Modified, Cancelled (values `new`, `modified`, `cancelled`, as Channex sends them). `ChannelAlertEvent`: the five alert webhooks below.

## Flow

```
Channex webhook (booking event) ──▶ store revision (unique revision_id)
scheduled pull of the booking revisions feed (fallback)
        ▼
IngestChannelBooking ── CreateReservation(fromChannel: true), booking source, unit_nights
        ├─ saved  → acknowledge to Channex → acknowledged_at → notify reservation staff
        └─ failed → keep error, no acknowledgement → admin Alerts
                    → Fix mapping or Retry → saved → acknowledge
```

1. A `booking` webhook (`POST /webhooks/channex`) queues `PullChannelRevisionsJob` for the property. The scheduled `channels:pull-revisions` (every 5 minutes) reads the feed of the whole account once and queues the same job for each property in it, as a fallback. The job reads every page of `GET /booking_revisions/feed?filter[property_id]=…&order[inserted_at]=asc` (100 a page), and `StoreChannelRevision` keeps each revision. Duplicates are ignored by the unique `revision_id`. Only one pull per property waits or runs at a time. A rate limit puts the job back after the wait Channex asked for.
2. `IngestChannelBooking` maps the revision:
    - One OTA booking with 3 rooms = 1 reservation with 3 units.
    - The room's Channex `rate_plan_id` maps to the rate plan and room type through `channel_rate_plan_mappings`. A room with no `room_type_id`, or a `rate_plan_id` we have no mapping for, fails the revision.
    - A room with a `room_type_id` but no `rate_plan_id` is on an OTA rate that is not mapped at Channex (Channex: "Unmapped Rate"). It is saved on the connection's [plan for unmapped rates](#unmapped-ota-rates) when the connection has one on that room type. Otherwise it fails the revision.
    - The booker is an existing guest of the property with the same name and contact (email, phone or ID number via `GuestMatcher`), or a new guest. An OTA booking never attaches to a profile with a different name. OTA support emails (such as `@trip.com` lodging support) and call center phone numbers are ignored so they do not pollute guest profiles or merge unrelated guests. The booker is attached (`AttachGuest`) as the primary guest of each unit of a new booking and of each unit a Modified revision adds or replaces, so the Timeline bar shows a name. The other guests of the OTA booking are not attached.
    - With `auto_assign_rooms` on, each new, added or replaced unit gets a room or bed from `AutoAssignRooms`. A Confirmed unit whose date change left a night without a room is assigned again for the whole stay. With nothing free the booking is still saved, with no room. See [Room and bed assignment](../18-front-desk/02-room-and-bed-assignment.md).
    - Guests: `adults` (at least 1), then `children` with their `ages` when the OTA sends one age per child. A child with no age is recorded as 5, so it pays the Child price of a per-guest item such as the jetty fee (50% at Sand Bay); staff fix a wrong age with Change guests. Each of `infants` is a child of 0, so it is free under an Infant price and still counts on the manifest.
    - Prices are stored on `unit_nights`: the room `amount` is the unit's stay total, saved as `override_total` spread over the nights. A stay the rate quote cannot price (no rate on a date, over capacity) is still saved this way, with no calculated price on its nights.
    - A booking in another currency than the property's fails the revision.
    - The revision's `ota_name` is matched to an OTA channel by name, then by `channex_code`, ignoring case. Channex sends both "Booking.com" and "BookingCom". Anything else goes on Other, under the name Channex sent.
    - `EnsureOtaBookingSource` gives the property's OTA [booking source](../12-reservations/11-booking-sources.md) for the revision's channel, and creates it when missing. The reservation gets its `booking_source_id` and `external_reference`. Manual and ingested bookings for the same OTA share one source.
    - The OTA is found by its adapter code (`ota_channels.channex_code`), because live revisions send `CTrip`, not `Trip.com`. Our name for it is tried next, then **Other**. Bookings saved before this keep the source they have (decided 2026-12-11 13:39 GMT+8).
    - The reservation's `external_reference` is the Channex `unique_id` (for example `BDC-9996013801`). A later revision finds the reservation through the earlier revision of the same `external_booking_id`. A Modified revision whose earlier revision is not saved fails until that one is saved.
    - Modified: the rooms of the revision are matched to the live units (see [Matching rooms](#matching-rooms)). A unit with other dates changes dates (`ChangeUnitDates`), a room with no unit is added, and a unit with no room is cancelled. So a room with another type or rate plan replaces its unit. New rooms are added before old ones are cancelled, because cancelling the last unit closes the reservation. Nothing is charged for these changes. A kept unit with other adults or children takes the revision's guests through `ChangeUnitParty` (`channelRevision`), so the manifest, meals and per-guest add-ons such as a jetty fee follow; see [Change guests](../12-reservations/14-change-guests.md#channel-bookings).
    - Modified prices: a kept unit is then priced as the OTA says, so the reservation total matches the OTA. Each night of the unit takes the revision room's `days` amount for its date, when the revision has an amount for every night. Otherwise the room `amount` is spread over the nights, as a new booking does (the last night takes the remainder). A night that already has that price is skipped. The other nights are changed through `ChangeNightPrice` (reason "Changed on {channel}"), so a night the night audit has already charged is reversed and posted again at the new price, and the change shows in the activity log. This covers nights added by a longer stay and nights whose price the OTA changed. A night that `ChangeNightPrice` refuses (for example a property with no room revenue code) keeps its price and the revision is still saved and acknowledged. A replaced or added unit is priced like a new one (override total spread over the nights).
    - Cancelled: every Confirmed unit is cancelled with no fee (`CancelUnits`, do not charge). A cancellation is always accepted, because the OTA has already cancelled (decided 2026-12-11 10:21 GMT+8). When estatell cannot apply it (the booking is not here, the guest is checked in or has stayed, or the cancel is refused), nothing else changes, a **Cancellation not applied** alert opens and reservation staff get `ChannelCancellationNotApplied` with what to check.
    - OTA collected: see [OTA collected payments](#ota-collected-payments).
3. Only a saved revision is acknowledged. An acknowledged booking is in estatell.
4. A revision that fails never stops the others: an unexpected error is logged and kept as `error`, and one that cannot be read (no id, no booking, unknown status) opens a **Not acknowledged booking** alert. A feed Channex refuses (a bad key) is logged and shown as the property's last error.
5. A failed revision is skipped and acknowledged when a newer revision of the same booking is saved, because the newer one holds the whole booking and the old one would put old dates or prices back (decided 2026-12-11 10:04 GMT+8).
6. A failed revision keeps `error`, is not acknowledged, and shows on the admin Channels tab. Channex then also sends `non_acked_booking`.

## Matching rooms

Channex gives a room no id that stays the same: `booking_room_id` changes on every revision. So `ChannelRoomMatcher` finds the unit of each room by what it is (decided 2026-12-26). Before this, rooms were matched in order only, so removing the first of two rooms cancelled the second.

| Step | A unit fits a room when it has the same            |
| ---- | -------------------------------------------------- |
| 1    | Room type, rate plan, dates and price              |
| 2    | Room type, rate plan and dates (the price changed) |
| 3    | Room type and rate plan (the dates changed)        |

- Each step runs for all rooms before the next one. The price is the unit's night total against the room `amount` or the total of its `days`.
- When units fit equally well, the unit in the room's own place is kept. When there are more units than rooms, a checked-in unit is kept first, then the first in order.
- **Guess:** a cancelled unit that fits a kept room just as well as the kept unit was a guess. The booking is saved, and reservation staff get `ChannelCancellationNotApplied` with the cancelled room to check. No alert is sent when only one room fits.
- A room with `is_cancelled` true counts as removed. When every room of a Modified revision has it, the revision is handled as Cancelled. Not seen on live data yet (checked 2026-12-26).

## Unmapped OTA rates

Agoda Dynamic Rates (ADR) creates its own rate plan, named "Automatic offer replication", when a hotel opts in. Agoda sets its price and refuses every price or availability update for it (SetARI error 2212), so a channel manager must not map it. Agoda still sells it, and its bookings reach Channex with no rate plan.

| Setting on the connection                             | A booking on an unmapped rate                                                       |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Plan for unmapped rates: none (default)               | Fails the revision, as any unmapped booking.                                        |
| Plan for unmapped rates: a plan, for example OTA Rate | Saved on that plan for the room's room type, at the OTA's price (`override_total`). |

- The admin chooses the plan on the connection's map page (`unmapped_rate_plan_id` on `channel_connections`, `SetChannelUnmappedRatePlan`). Only plans on Channex for the property can be chosen. Nothing is sent to Channex, so no ARI goes to the unmapped rate.
- The revision's `channel_id` picks the connection (`ChannelUnmappedRates`). The plan must be on the booked room type; otherwise the revision fails. A dorm room is split one bed per guest, as a mapped one.
- A new booking saved this way gets a note after the guest's notes, for example "Agoda rate 23818967 is not mapped on the Channel Manager. Saved on OTA Rate at the Agoda price." The OTA rate code comes from the room's `meta.rate_plan_code`.
- The price is the OTA's. The plan only files the booking, so reports by rate plan mix the OTA's price into that plan.

## Rules

- Use the booking revisions feed and acknowledgement. Never the `GET /bookings` endpoints.
- The webhook is verified with Channex's HMAC-SHA256 signing: `x-hmac-signature-256` over `<x-hmac-timestamp>.<raw body>` with `CHANNEX_WEBHOOK_SECRET`. One or two signatures are accepted (key rotation), a timestamp more than 5 minutes off is refused, and with no secret set every webhook is refused. Events for an unknown property or a property with `ChannelManager` off, and event kinds we do not use, are answered 200 and dropped. The route has no session or CSRF (`routes/webhooks.php`).
- OTA bookings are always accepted. Over-capacity nights are flagged as overbooked.
- No card details are stored. OTA-collected payments use the `OtaCollected` payment method.
- `payload` jsonb is allowed: it is a raw provider payload.
- `IngestChannelBooking` creates reservations through `CreateReservation` (see [Group bookings](../12-reservations/02-group-bookings.md#creating-reservations-and-units)) with `fromChannel: true`, which skips the past-arrival, restriction and availability checks. `AddUnit` also accepts a stay the rate quote refuses when `override_total` is set (decided 2026-10-21).
- `created_by` and the activity log causer are the property's owner (`PropertyOwners::firstFor`). There is no system user. A property with no owner fails the revision.
- A refusal that estatell cannot skip fails the revision with its code, for example a date change that needs a business date (`no_business_date`), or a closed reservation.
- A room of a dorm booking is one bed per guest (BedAsUnit, changed 2026-11-25): `ChannelRevisionMapper::rooms()` splits a dorm room with N adults and children into N rooms of one adult, each with an equal share of the room amount and of each night's price (a cent more on the first beds) and one guest name. Infants take no bed. A room of one guest is unchanged. New bookings, Modified matching and the OTA payment shares all read the split list, so a bed keeps its place across revisions. Before this, a room with 3 guests took one bed at the price of three (staging, `OFL-DORMMULTI-084116`). A revision for an unmapped room fails and alerts.

## Booking details kept

Decided 2026-12-18. Checked on the local copy of live data: Booking.com sends `ota_commission` on every booking (MYR 30.98 on MYR 223.08) and a "VAT (8%)" tax on each room; Agoda, Trip.com and Tiket.com send neither; no booking had add-ons or an arrival time.

| Channex field                           | In estatell                                                                                                                                                                                                                                                                                  |
| --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ota_commission`                        | `reservations.ota_commission`, set on a new booking and kept current by every Modified revision (`UpdateReservationOtaCommission`, logged). Shown on the reservation and the Channel Manager booking panel. 0 or missing is null. Owner statements still use the booking source's percentage |
| `arrival_hour`                          | The arrival time of each new unit. Without it, the property's check-in time as before                                                                                                                                                                                                        |
| `services`, and `services` on a room    | Listed in the notes of a new booking ("Add-ons booked on Booking.com: Breakfast (2 persons, 1 night) MYR 20.00") and on the booking panel. Never charged: the OTA's amount already carries them                                                                                              |
| `taxes` and `collected_taxes` on a room | Shown on the booking panel only. estatell works out its own taxes                                                                                                                                                                                                                            |

## OTA collected payments

A New or Modified revision with `payment_collect` = `ota` (the guest already paid the OTA) posts the money to the folio through `PostOtaCollectedPayment`, inside the save. `payment_collect` = `property` or no value posts nothing. `payment_type` and the virtual card never decide whether to post or how much (decided 2026-10-28).

- **Amount:** the booking `amount`, the booking total as the channel sends it. Channex calls it "Total booking amount"; whether it includes tax and the OTA commission depends on the OTA's settings (for example Expedia's Payout or Total amount, Agoda's Inclusive or Inclusive with commissions). Room charges come from the same booking, so the folio still balances. `ota_commission` and the virtual card balance are not used.
- **What is posted:** only what is still due: the booking amount minus the OTA collected money already on the reservation (Completed payments minus their refunds). Money staff recorded by hand is not posted again. A Modified revision with a higher amount posts the difference; a lower amount posts nothing, and staff refund the difference by hand.
- **Folio:** with nothing collected yet, each room's `amount` goes to its unit, with rooms paired to units as in [Matching rooms](#matching-rooms), when the revision has one amount per live unit. The rest of the booking amount goes to the first unit. Otherwise the first unit takes it all. A unit's money goes to the folio that takes its Room charges: the Master folio (MasterPays group), or the unit's own folio. Money for the same folio is one payment.
- **Payment:** `RecordPayment` with the property's OTA collected method, purpose Advance, the business date, and the key `ota-collected:{revision_id}:{n}`. It takes no surcharge and has no receipt number (`issueReceipt` off, see [Payments](../14-payments/01-payments-and-refunds.md#rules)).
- **Reference:** `Virtual card · charge from {virtual_card_effective_date}` (or `Virtual card`) when `guarantee.is_virtual` is true, `Bank transfer` when `payment_type` is `bank_transfer`, otherwise empty. It tells staff how the OTA pays the property. No card details are read.
- **Refused payment:** the booking is still saved and acknowledged. The payment is skipped and an **OTA payment not posted** alert opens with the amount and the refusal code (for example `no_business_date`, or `method_not_available` when the OTA collected method is off). Staff record it in the Record payment Dialog.
- **Cancelled:** nothing is posted or reversed. The payment stays as a credit on the folio, and staff refund it or use it against a fee.
- The OTA collected method starts active, and a migration switched it on for existing properties (2026-10-28).

## Alert webhooks

| Channex event           | Admin alert                                    |
| ----------------------- | ---------------------------------------------- |
| `non_acked_booking`     | Not acknowledged booking (with the booking ID) |
| `booking_unmapped_room` | Unmapped room, with **Fix mapping**            |
| `booking_unmapped_rate` | Unmapped rate, with **Fix mapping**            |

| `sync_error` | Sync error on the connection |
| `rate_error` | Rate error, with the dates |
| `channel_removal_warning` | Connection will be deleted, with the date |
| `property_removal_warning` | Property will be deleted, with the date |

A new unmapped room or rate alert also sends the property's staff with `reservations.manage` an in-app notification, because the booking was not saved. So does a new `non_acked_booking` alert (Channex sends it when a booking is not acknowledged 30 minutes after it arrived), unless estatell saved the revision and only its acknowledgement is late (decided 2026-12-18).

estatell also opens **OTA payment not posted** (`ota_payment_not_posted`) itself when an OTA collected payment is refused (see [OTA collected payments](#ota-collected-payments)). It is not tied to a revision, so an admin closes it with **Close**.

`channels:check-connections` (daily, 09:00 MYT) compares each connection with Channex and opens **Connection changed** when it is gone or switched off there, and **Connection will be deleted** when Channex gives it an `expected_removal_date`: Channex deletes a connection and its mapping after 30 days switched off. It does not depend on the webhook's event list. Open alerts that stop updates or a connection also show on the admin dashboard.

Alerts are stored in `channel_alerts` by `RecordChannelAlert` and show on the admin Channels tab only. Owners do not see them. The same event for the same revision is kept once while it is open, and so is the same event and error type of one OTA connection (Channex repeats a sync error on every update). A deletion warning takes the newest payload. An alert tied to a revision (`booking_revision_id` in the payload) closes when that revision is acknowledged. An admin can close any alert with **Close**. A failed revision shows as **Booking not saved** with **Retry** (`RetryChannelRevision`).

**Fix mapping** on the alert comes with the mapping screen in [Connect and map OTAs](02-mappings-and-capability.md#ota-mapping-channel-api). Until then, fix the mapping by syncing the structure again, then press **Retry**.

## Notifications

`ChannelBookingReceived` (New) and `ChannelBookingCancelled` (Cancelled) go to the property's reservation staff after the save, once per revision (see [Notification types](../04-notifications/01-notification-types.md)). A Modified revision sends nothing.

## Import future bookings

Booking.com and Expedia support `load_future_reservations`. **Import future bookings** on an active connection pulls bookings made before the connection through the same flow. To verify on staging.

## To verify on staging

- The signature headers and the secret on a real webhook (`CHANNEX_WEBHOOK_SECRET`).
- Whether an OTA sends a multi-bed booking as one room entry or N. Both are handled now; the Booking.com test hotel sells the dorm as a one-person Single Room, so N entries is expected (see [Dorm checks](06-staging-verification.md#dorm-checks-wip)).
- The room `amount`: tax inclusive or not per OTA (see [Open checks](06-staging-verification.md#open-checks)).
- Whether Booking.com virtual card bookings arrive with `payment_collect` = `ota`, or with `property` and `guarantee.is_virtual` = true.
- How the virtual card balance compares with the booking `amount`.
- Whether `amount` includes tax and the OTA commission, per OTA.

## Cancelling from estatell

Cancelling here never cancels the booking on the OTA. For an OTA booking the cancel forms show a note to cancel it there, and a link for a booking whose cancellation did not arrive: see [OTA bookings](../18-front-desk/01-check-in-and-check-out.md#ota-bookings).

## Open

- A night that cannot be repriced on a Modified booking (a refusal from `ChangeNightPrice`) keeps its old price without any alert, so the total can differ from the OTA. A refusal needs a property with no room revenue code, a folio that cannot take the correction, or a tourism tax property and a guest with no nationality (`nationality_required`, seen on staging 2026-11-25: an OTA guest often has none).

## Out of scope

OTA financial snapshots, settlements and commission reconciliation.
