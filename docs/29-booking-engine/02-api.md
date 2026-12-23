# Booking engine API

## Purpose

The one API behind the microsite, API only websites and, later, new-wastays. It returns content and offers, and takes holds, payments and cancellations. The server decides availability, prices, tax and refunds.

## Endpoints

| Group           | Endpoint                                               | Microsite     | API only | new-wastays |
| --------------- | ------------------------------------------------------ | ------------- | -------- | ----------- |
| Listing         | `GET /api/booking/v1/properties`                       | Yes (sitemap) | No       | Yes         |
| Marketplace     | `POST /api/booking/v1/search`                          | No            | No       | Yes         |
| Microsite       | `GET /api/booking/v1/sites/{slug}`                     | Yes           | No       | No          |
| Content, search | `GET /api/booking/v1/properties/{code}`                | Yes           | Yes      | Yes         |
|                 | `GET /api/booking/v1/properties/{code}/room-types`     | Yes           | Yes      | Yes         |
|                 | `GET /api/booking/v1/properties/{code}/calendar`       | Yes           | Yes      | Yes         |
|                 | `POST /api/booking/v1/properties/{code}/offers`        | Yes           | Yes      | Yes         |
|                 | `POST /api/booking/v1/properties/{code}/pricing`       | Yes           | Yes      | Yes         |
|                 | `POST /api/booking/v1/properties/{code}/placement`     | Yes           | Yes      | Yes         |
| Checkout        | `POST /api/booking/v1/properties/{code}/holds`         | Yes           | Yes      | Yes         |
|                 | `POST /api/booking/v1/holds/{token}/payment`           | Yes           | Yes      | Yes         |
|                 | `GET /api/booking/v1/holds/{token}`                    | Yes           | Yes      | Yes         |
|                 | `DELETE /api/booking/v1/holds/{token}`                 | Yes           | Yes      | Yes         |
| Manage booking  | `POST /api/booking/v1/properties/{code}/bookings/find` | Yes           | Yes      | Yes         |
|                 | `GET /api/booking/v1/bookings/{token}`                 | Yes           | Yes      | Yes         |
|                 | `GET /api/booking/v1/bookings/{token}/cancellation`    | Yes           | Yes      | Yes         |
|                 | `POST /api/booking/v1/bookings/{token}/cancellation`   | Yes           | Yes      | Yes         |

The marketplace endpoints are built and tested now, and nothing calls them until new-wastays exists. No token has the `booking:search` ability yet.

**Built:** listing, marketplace, microsite, content and search, pricing, placement, holds, `holds/{token}/payment` and manage booking.

## What each returns

| Endpoint                 | Returns                                                                                                                                                                                                                                                                                                                                                                                                                      |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `properties`             | Code, slug, name and city of the properties the token can reach                                                                                                                                                                                                                                                                                                                                                              |
| `search`                 | The lowest price per property for the dates and party                                                                                                                                                                                                                                                                                                                                                                        |
| `sites/{slug}`           | Property code, template key, image slots, main colour, currency, SEO title and description                                                                                                                                                                                                                                                                                                                                   |
| `properties/{code}`      | Name, address, coordinates, Maps link, contact phone and email, album photos (cover first), about text (`properties.about`), amenities, nearby places with their [distance](06-content-registries.md#road-distance), check-in and check-out times as `15:00`, `adults_from_age` (the age from which a guest [counts as an adult](#child-ages), null when every child does), policies                                         |
| `room-types`             | Name, description, photos, amenities, guest limits, how it is sold                                                                                                                                                                                                                                                                                                                                                           |
| `calendar`               | Lowest one-night price before tax and closed dates for each date, at most 62 days at a time                                                                                                                                                                                                                                                                                                                                  |
| `pricing`                | Currency, `online_total`, `pay_at_property` and one offer per line. See [Pricing](#pricing)                                                                                                                                                                                                                                                                                                                                  |
| `placement`              | Who sleeps in each chosen room, who has no room yet, the price so far and one offer per room and rate. See [Party placement](#party-placement)                                                                                                                                                                                                                                                                               |
| `offers`                 | Room types, public rate plans, rooms left, `pay_online` and `pay_at_property` with tax lines, cancellation terms, or a blocked reason                                                                                                                                                                                                                                                                                        |
| `holds` (POST)           | Hold token, expiry, online total, amount to pay at the property                                                                                                                                                                                                                                                                                                                                                              |
| `holds/{token}/payment`  | Curlec `key_id`, `order_id`, `amount` in sen, `currency`, `callback_url`, `timeout` in seconds, and `test_mode` (true when the site takes [test payments](04-payment.md#payment-mode)). Refusals: `hold_not_open`, `return_url_not_allowed`, 404 `property_not_found`, and 503 `payment_unavailable`, which is not stored for replay. An API only client sends `return_url`: see [API only mode](09-api-only-mode.md#access) |
| `holds/{token}` (GET)    | Held, Paid, Confirmed or Expired; the booking token once Confirmed                                                                                                                                                                                                                                                                                                                                                           |
| `holds/{token}` (DELETE) | The hold with its new status, Expired                                                                                                                                                                                                                                                                                                                                                                                        |
| `bookings/{token}`       | Reference, short code, dates, rooms, guest, currency, amount paid, status, refund status, saved cancellation terms. See [Manage booking](#manage-booking)                                                                                                                                                                                                                                                                    |
| `cancellation` (GET)     | `can_cancel`, `refusal`, `message`, `paid`, `fee`, `tax` on the fee, `refund`                                                                                                                                                                                                                                                                                                                                                |
| `cancellation` (POST)    | The new `status` and the `refund`. Takes `expected_refund`, the amount the guest saw                                                                                                                                                                                                                                                                                                                                         |

## Offers

The body of `offers` and `search` is the stay and the party of one room.

| Field         | Rule                                                                     |
| ------------- | ------------------------------------------------------------------------ |
| `arrival`     | Required, `YYYY-MM-DD`. Outside the booking window: 422 `outside_window` |
| `departure`   | Required, after the arrival, at most 365 nights                          |
| `adults`      | Required, 1 to 50                                                        |
| `child_ages`  | Optional, each from 0 to 17                                              |
| `nationality` | Optional in `offers`, a 2-letter country code. `search` ignores it       |

- An offer is the price of one room, or one bed for one adult. A search prices one bed for any party, so a client can show the price per bed.
- With no nationality, a guest is priced as a local guest, from the property's country. The hold prices again with the real one, so a change in the online total refuses with `price_changed`.
- Only plans in the `bookableOnline` scope are sold. Auto-added items are in the total.
- `pay_online` has `subtotal`, `taxes` and `total`. `pay_at_property` has `taxes` and `total`. A tax line has `name`, `amount` and `inclusive`. See [Taxes in the online total](03-checkout-and-hold.md#taxes-in-the-online-total).
- A blocked offer has `blocked` with a stable `code` and a `message`, and no prices. The codes are `too_many_adults`, `too_many_children`, `restricted`, `not_available`, `pricing_unavailable`, a rate quote refusal such as `rate_missing`, and a tax refusal.
- Cancellation terms come from the live `CANCEL` policy until a booking saves its own. See [Saved terms](05-cancel-and-refund.md#saved-terms).
- Cancellation terms have `steps`: a list of `days_before`, `amount` and `percent`, most days first ([Cancellation steps](../06-catalogues/06-room-revenue.md#policies)). The older fields stay for clients that read them: `free_until_days` is the free window of the steps, and `amount` and `percent` are the first step that charges. A client that shows the charge reads `steps`.
- `calendar` is a guide, one night at a time. A package plan opens a date but gives no nightly price. `offers` decides whether a stay can be booked.
- `search` returns the lowest `pay_online` total, and leaves out a property with nothing to sell.

### Child ages

A child whose age is past the property's last [age group](../02-property/04-age-groups.md) counts as an adult when a room's limits are checked, as they do in the price. `GuestAges` splits the party, as it does for the AI assistant.

- With the default groups, 3 adults and children aged 8 and 15 are 4 adults and 1 child. A room for 2 adults and 1 child does not take 2 adults and a 15-year-old, but a room for 3 adults does.
- A `too_many_adults` message then says from which age a guest counts as an adult. A property with no age groups counts every child as an adult.
- The client still sends the age in `child_ages`, and the booking keeps it as a child's age.
- The rule covers `offers`, `search`, `pricing` and holds. Bookings already made do not change. The staff booking form still counts such a child as a child.

## Party placement

`POST properties/{code}/placement` places a whole party in the rooms the guest chose, so the guest enters the party once. It reads only, keeps no rooms and needs no key. The microsite's `boutique-hotel` template will use it. `BookingPlacement` answers it, and `PartyPlacement` decides who sleeps where.

| Field                                          | Rule                                                       |
| ---------------------------------------------- | ---------------------------------------------------------- |
| `arrival`, `departure`, `nationality`          | As in `pricing`                                            |
| `adults`, `child_ages`                         | The whole party, not one room                              |
| `rooms`                                        | Optional. The rooms chosen so far; empty at the first load |
| `rooms.*.room_type_id`, `rooms.*.rate_plan_id` | Required, from an offer                                    |
| `rooms.*.quantity`                             | Required, 1 or more                                        |

| Answer          | What it holds                                                                                                                                                                 |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `lines`         | Who sleeps in each chosen room, in the shape `pricing` and a hold take                                                                                                        |
| `unplaced`      | The `adults` and `child_ages` with no room yet. Both empty, and no `blocked`, means the guest can continue                                                                    |
| `pricing`       | The price of `lines`, as `pricing` answers it. Null with no rooms, or when `blocked` is set                                                                                   |
| `blocked`       | Why the chosen rooms cannot be booked as they are, with a `code` and a `message`, or null                                                                                     |
| `offers`        | Each room type and rate, priced for the guests that one more such room would take, with those `guests`, so a price says who it covers                                         |
| `rooms_allowed` | The most rooms this booking can have now, the chosen ones included: what the [open hold limits](03-checkout-and-hold.md#open-hold-limits) leave, and never more than `adults` |

- **Every room has a real adult.** A child counted as an adult never sleeps alone, because a line needs `adults` of 1 or more. `ConciergeRoomSets` places guests for the AI assistant and does not check this, so the code cannot be reused as it is.
- **Order:** one real adult in every room, then the rooms fill in the order they were sent: adults, children who count as adults, and children in the child places. Adding a room can move an adult, so the price of the other rooms can change. `pricing` has the right total.
- **`blocked` is not a refusal.** A guest who adds rooms one at a time passes through choices that cannot be booked yet, such as 1 room on a rate that needs 5 (`rooms_below_min`). The codes are those of `pricing`. After a change of dates, compare each offer's `rooms_left` with the rooms chosen to name the rooms that are no longer free.
- **Offers once everyone has a room**, or when no adult is left for another room, show the guests the room would take on its own, so a guest can compare rooms.
- `rooms_left` does not subtract the rooms chosen in this request.
- Only the server decides who sleeps where. The client shows it and sends `lines` back in the hold.
- It refuses with 422: `too_many_rooms` (more rooms than adults, so a room would have no adult), `plan_not_available` and `outside_window`.
- A dorm bed takes one adult and no children, as in `pricing`.
- It has its own [rate limits](../28-api-access/04-booking-engine-microsite.md#limits), so guests who change rooms often cannot block searches and holds. Send `X-Guest-IP`, so one guest cannot use up the property's limit.
- `rooms_allowed` is a guide. It is 0 when other guests hold the full limit. Another guest's hold can lower it, and the limit of holds per guest IP is not in it, so the hold still checks and can refuse with `hold_limit_reached`.

## Pricing

`POST properties/{code}/pricing` prices the rooms a guest chose, before a hold. It reads only and needs no key. It uses the same rules as a hold (`BookingBasket`), so its `online_total` is the `total` a hold accepts until prices or availability change.

| Field         | Rule                                                                    |
| ------------- | ----------------------------------------------------------------------- |
| `arrival`     | Required. One stay for all lines                                        |
| `departure`   | Required, after the arrival, at most 365 nights                         |
| `nationality` | Optional, a 2-letter country code in capitals. With none, a local guest |
| `lines`       | Required, 1 to 50, the same shape as a hold's lines                     |

- It answers `currency`, `online_total`, `pay_at_property` and `lines`. Each line is an offer, in line order. The totals are the sum of the lines.
- It refuses with 422 and the same codes as a hold: `outside_window`, `plan_not_available`, `not_available` (including several lines that need more rooms than are left), `rooms_below_min` or `rooms_above_max` (the rate's [Rooms per booking](../08-rates/01-rate-plans.md#rooms-per-booking)), and a blocked offer's code.
- It does not check the open hold limits, and it keeps no rooms.

## Checkout

The body of `POST properties/{code}/holds`:

| Field                                          | Rule                                                                               |
| ---------------------------------------------- | ---------------------------------------------------------------------------------- |
| `arrival`, `departure`                         | As in `offers`                                                                     |
| `total`                                        | Required, the online total the guest saw, with up to 2 decimals                    |
| `guest.name`                                   | Required, up to 150 characters                                                     |
| `guest.email`                                  | Required                                                                           |
| `guest.phone`                                  | Required. Without a country code, it is read as a number of the property's country |
| `guest.nationality`                            | Required, a 2-letter country code in capitals                                      |
| `special_requests`                             | Optional, up to 1000 characters                                                    |
| `lines`                                        | Required, 1 to 50. One line is one room or bed                                     |
| `lines.*.room_type_id`, `lines.*.rate_plan_id` | Required, from the offer                                                           |
| `lines.*.adults`                               | Required, 1 to 50. A bed line takes 1 adult and no children: send one line per bed |
| `lines.*.child_ages`                           | Optional, each from 0 to 17                                                        |

Send the guest's address in the `X-Guest-IP` header. The answer holds `token`, `status`, `expires_at`, `online_total` and `pay_at_property`, and no guest details. Reading or releasing a hold returns the same without `pay_at_property`. See [Checkout and hold](03-checkout-and-hold.md).

## Manage booking

The booking token is the hold's token, so a Confirmed hold opens its booking. Any other hold, or another client's, answers 404 `booking_not_found`. These endpoints do not check the property's reach, because a booking made before the flag went off still works.

`GET bookings/{token}` sends the saved `cancellation_terms`: `charge_mode`, `applies_to`, `free_until_days`, `steps`, `text_en` and `text_ms`, with the same meaning as in an offer. It is null when the booking saved none. `charge_mode` is `free` when cancelling costs nothing, and `applies_to` says what a step's `percent` is of, such as `first_night` or `whole_stay`.

| Refusal             | Meaning                                                                                             |
| ------------------- | --------------------------------------------------------------------------------------------------- |
| `already_cancelled` | No room is left to cancel                                                                           |
| `already_arrived`   | The arrival date has come, or a room has checked in. The guest contacts the property                |
| `contact_property`  | The fee and its tax are more than the amount paid, or the setup is incomplete                       |
| `refund_changed`    | The refund differs from `expected_refund`. The answer has `current_refund`, and nothing was written |

See [Cancel and refund](05-cancel-and-refund.md).

### Find a booking

`POST properties/{code}/bookings/find` finds any booking of the property from a number the guest has. A website booking answers with its booking token. The caller keeps the token on its server; the microsite puts it in its cookie. A booking made on an OTA or by staff answers with [view-only details](#view-only-bookings).

| Field           | Rules                                                                                                    |
| --------------- | -------------------------------------------------------------------------------------------------------- |
| `reference`     | Up to 100 characters: our booking code, our reference or the OTA's number. Case and spaces do not matter |
| `email_or_name` | Required with `reference`, up to 255 characters. Text with an `@` is read as an email                    |

The older pair, `short_code` (up to 12 characters) with `email`, still works and finds website bookings only. Do not send both pairs.

Send the guest's address in the `X-Guest-IP` header. Without a valid one, the limit counts the caller's own address, so all its guests share it.

| Answer                   | When                                                                                                                               |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------- |
| 200 `{ token }`          | A website booking that this client made, with the booker's email. A cancelled booking counts                                       |
| 200 `{ booking }`        | Any other booking of the property, with the booker's email or name                                                                 |
| 404 `booking_not_found`  | Anything else, including a website booking with a name, and a number and name that match two bookings. Every miss answers the same |
| 404 `property_not_found` | The client cannot reach the property. An offline site or a flag that is off leaves the guest the emailed link                      |
| 429 `rate_limited`       | A limit below is passed, with `Retry-After`. It answers the same for right and wrong details                                       |

- **OTA numbers:** Channex saves the number with a channel prefix, such as `BDC-9996013801`. The guest can type it with or without the prefix. An OTA number works only when it is saved on the booking.
- **Names** (`GuestName::isPartOf`): every word typed must be a full word of the booker's name, in any order and any case. Particles such as bin, binti, a/l and a/p are ignored, so "Aisyah" works and "binti" alone does not. An anonymized guest matches nothing.
- **A website booking needs the email**, because its token can cancel the booking.
- **The email is the booker's.** `PurgeBookingHoldGuestDetails` empties the hold's copy after 30 days, and a guest can book up to 6 months ahead.
- **The limits** (`BookingLookupLockout`), at one property. The Concierge page has the same three kinds:

    | Counts                              | Limit            | Stops                                                                   |
    | ----------------------------------- | ---------------- | ----------------------------------------------------------------------- |
    | Failures from one guest address     | 10 in 5 minutes  | Guessing                                                                |
    | Failures for one number typed       | 5 in 15 minutes  | Guessing one booking from many addresses. The channel prefix is ignored |
    | Bookings found by one guest address | 15 in 10 minutes | A scan through our references, which run in order                       |

    An IPv6 /64 network counts as one address, because one guest can use all of it. A lookup that finds a booking does not count as a failure, and it does not clear earlier failures. The lockout leaves the booking, its emailed link and other properties alone.

- **This route skips `api-token`.** All microsite guests share one token, so that limit would let one guest use up a property's whole site.

### View-only bookings

`booking` holds only what a guest who typed a name may see:

| Field                  | Value                                                                                                                  |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `reference`            | The number the guest typed                                                                                             |
| `status`               | `confirmed`, `in_house`, `completed` or `cancelled`                                                                    |
| `arrival`, `departure` | The first arrival and last departure of the rooms that are not cancelled, or of all rooms when every room is cancelled |
| `rooms`                | `room_type` and `status` of each room                                                                                  |
| `source`               | `type`, and `name`: the OTA's name, "Travel agent" for a company booking, or null for Direct and Walk-in               |

It never holds the guest's name, the money, the company's name or our booking code, because the code also opens a stay on the Concierge page. There is no token and no cancel: OTA guests change the booking on the OTA, and others contact the property. The details come once, so a page that reloads asks the guest to search again.

## Access

Laravel Sanctum, on the same [token layer](../28-api-access/01-api-tokens.md) as kiosks, with one token for each client. Sanctum is already installed. The token's `booking:*` abilities decide which endpoints it reaches, and its owner decides which properties. The owner is a `BookingClient` with a type and an optional property: see [Booking engine microsite](../28-api-access/04-booking-engine-microsite.md).

| Token               | Can reach                                                                                                                        | Source of bookings |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------ |
| Microsite app       | Published sites in Microsite mode, flag on                                                                                       | Booking Engine     |
| API only            | One property, from the owner's server                                                                                            | Booking Engine     |
| Demo test token     | Demo properties with a booking site, in either mode, on `demo.estatell.com` only: see [Test mode](09-api-only-mode.md#test-mode) | Booking Engine     |
| new-wastays (later) | Properties opted in; the setting comes later                                                                                     | Decided later      |

A property the token cannot reach, one with the flag off, or a suspended one returns 404 `property_not_found`. A booking made before the flag went off still works through its booking token.

| Ability            | Endpoints                                                                     | Microsite | API only, Demo |
| ------------------ | ----------------------------------------------------------------------------- | --------- | -------------- |
| `booking:listing`  | `properties`                                                                  | Yes       | No             |
| `booking:site`     | `sites/{slug}`                                                                | Yes       | No             |
| `booking:content`  | `properties/{code}` and the routes below                                      | Yes       | Yes            |
| `booking:search`   | `search`                                                                      | No        | No             |
| `booking:checkout` | `holds`, `holds/{token}` and its payment, `bookings/find`, `bookings/{token}` | Yes       | Yes            |

Sanctum matches abilities exactly, so `booking:*` is not a wildcard. The type's abilities are in `BookingClientType::abilities()`. A token made before `booking:checkout` existed does not have it, so it must be made again.

A client reaches only the holds it made. Another client's hold token answers 404 `hold_not_found`.

## Rules

- **Never trusted.** Availability, price, tax and the refund are worked out again on each write. A changed price refuses the hold with `price_changed` and `current_total`, inside `error`.
- **Server only.** Tokens stay on the client's server, and the API allows no browser calls (no CORS). React parts of the microsite call its own server routes.
- **Idempotent writes.** Creating a hold, starting a payment and cancelling take an `Idempotency-Key` header. A repeat returns the first result, including a refusal, so a client sends a new key for each new attempt. See [Idempotency](../28-api-access/03-kiosk-check-in-endpoints.md#idempotency-for-every-kiosk-write).
- **Rate limits.** Per token and property, tighter on writes than reads, with limits on open holds per property and per guest IP. See [Limits](../28-api-access/04-booking-engine-microsite.md#limits).
- **Guest tokens.** Hold and booking tokens are long and random. A booking number alone opens nothing.
- **Not exposed.** Folios, guest search, staff data and commission.
- **Errors.** Refusals return 422 with a stable `code` and a message, like the Action refusal codes elsewhere. Field errors use the same shape, with the code `invalid_fields` and `fields`: `{ "error": { "code": "invalid_fields", "message": "...", "fields": { "guest.email": ["..."] } } }`. A missing, wrong or revoked token returns 401 `unauthorized`, in the [shared error shape](../28-api-access/01-api-tokens.md#errors).

## Code

- Routes in `routes/api.php`, under `/api/booking/v1`, with names under `api.booking.v1.`. They use `api.token:{scope}`, never `auth:sanctum`: see [Traps](../28-api-access/01-api-tokens.md#traps).
- Controllers in `app/Http/Controllers/Api/Booking/`, thin, returning Eloquent API Resources without the `data` wrapper.
- Payment starts in `StartBookingHoldPayment`. See [Payment](04-payment.md).
- Services in `app/Services/BookingEngine/`: `BookingClientReach`, `BookingContent`, `BookingCalendar`, `BookingOffers`, `OnlineStayPrice`, `BookingSearch`, `BookingWindow`, `HeldUnits` and `BookingHoldLimits`.
- Every query is scoped by `property_id`, taken from the path and checked against the token.
