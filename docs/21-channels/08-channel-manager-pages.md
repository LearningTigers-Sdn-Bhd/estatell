# Channel Manager pages

## Purpose

Show what the channels are told and the bookings they send, in the same layout as Channex's own dashboard. The estatell team sees every property. A hotel sees its own property and changes nothing here: prices, restrictions and rooms stay on their normal pages, and those changes go to the channels (decided 2026-12-11 10:21 GMT+8).

Channex's iframe is not used: it has no read-only mode and shows more than we use.

## Where

| Who           | Pages                                                                                                                                           | Access                                                                 |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| estatell team | Admin › Integrations › Channel Manager, `/admin/channel-manager`. `?property=CODE` picks one property; without it every page covers all of them | `can:admin`                                                            |
| Hotel         | Settings › Distribution › Channel Manager, `/p/{code}/channel-manager`                                                                          | `ChannelManager` on (404 when off) and `channel.view` (Owner, Manager) |

The estatell team has the tabs **Dashboard**, **Inventory**, **Bookings**, **Channels** and **Activity**. The admin page that lists the OTAs is called **OTA list**. The hotel has two tabs, **Overview** and **Bookings**. [OTA reviews](11-reviews.md) is built, but its tab is hidden for now (decided by the user on 2026-12-21).

## Hotel page

View only, kept simple (decided by the user on 2026-12-21). Inventory, Channels and Activity were dropped from the hotel side.

| Part                     | What it shows                                                                                                                                                                                                                    |
| ------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Overview: Connected OTAs | Each OTA the hotel has a connection or an OTA login for: **Channel**, **Hotel ID** (from the connection, else the login) and **Status**: Connected or Not connected, and Mapped or Unmapped (`ChannelDashboardChannels::otas()`) |
| Bookings tab             | The bookings list, with search and the status and channel filters. The panel links to the reservation, except for a [Channel Manager only](../01-platform/12-channel-manager-only.md) property, which has no reservation pages   |

**Connected** means the hotel would see Live under [Hotel statuses](#hotel-statuses): the connection is Active and the property is Synced. **Mapped** means at least one room and rate is linked to the OTA's.

## Admin pages

| Page      | What it shows                                                                                                                                                                                       |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Overview  | **Booking sources** (new bookings by OTA on the dates picked: count, amount, share, as a donut), a line for each property, and **Live feed events** (the latest bookings and alerts, one line each) |
| Inventory | 14 days of what estatell sends: free rooms (AVL), price (RATE) and restrictions (SS, CTA, CTD, ≥, ≤). Needs one property. A mark shows a value Channex holds differently, with the value it holds   |
| Bookings  | One row for each booking, as its newest message has it, with **View**. The panel has **Info** and **Revisions**. **Not saved** rows have **Retry**                                                  |
| Channels  | Each connection: title, hotel ID, status, last error, deletion date, and an **Actions** menu: Edit, View logs, Activate, Deactivate or Resume, Full sync, Check readiness, Import, Remove           |
| Activity  | Open alerts (**Close**) and the last 20 closed, then every update with its error, task and failed tries. Search and dates filter both lists                                                         |

## Admin layout

The admin pages copy the channel manager's own screens, so the team finds things where it already knows them (decided 2026-12-18). Only these five pages; the rest of admin keeps the estatell look. No page shows Channex's name or logo.

| Part      | Where                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Frame     | The tabs on the left of one bar, the property picker on its right. No page title                                                                                                                                                                                                                                                                                                                                                        |
| Dashboard | The dates (last 7, 14, 30 or 90 days, a quarter, this year) and **Compare with last year** on top. Booking sources and Properties (with a search) on the left, Live feed events on the right                                                                                                                                                                                                                                            |
| Inventory | Show (all, availability, rate and availability, or one restriction), Rooms, Rates and Channels filters and a search in the toolbar; Check again and **Actions** on the right; the dates in the grid's corner. Under each rate plan, a row for each channel it is mapped to. A rate plan's day cell opens the hotel's bulk rate edit for that plan and day, through View as (`/view-as/{code}?to=…/rates/calendar/bulk?plan=&from=&to=`) |
| Bookings  | Search, then **Advanced search** (status, channel, dates) and **Refresh**                                                                                                                                                                                                                                                                                                                                                               |
| Channels  | Search, channel and status filters, then **Refresh** and **Create** (needs a property)                                                                                                                                                                                                                                                                                                                                                  |
| Activity  | Search (room, rate, property, error, task), dates and status, then **Refresh**                                                                                                                                                                                                                                                                                                                                                          |

Each OTA shows its logo next to its name: in the live feed, Booking sources, Bookings, Channels and the Inventory channel rows. Until the logo files are added to `public/images/ota/`, an OTA shows its letter on its brand colour (`ota-logo.tsx`).

Full sync re-sends everything for the property, so it reaches every channel of it, not only the one in the row. View logs opens Activity for the property until channel logs are built.

## Rules

- **Inventory check:** the page reads Channex (`GET /availability`, `GET /restrictions`) after it opens, and on **Check again**. One read is kept for 60 seconds, so a property is read once a minute at most for each screen of dates. Nothing is changed. A room or price Channex does not hold is a difference. When Channex holds nothing for the property, the page says it could not check (decided 2026-12-11 14:35 GMT+8). Stop sell is compared with Channex's `stop_sell_manual`: its `stop_sell` is also on for every day with no free room, so a sold-out day would always look different (found on staging 2026-12-14).
- **Per-person plans** show the price at the top number of guests. A channel row shows the price for the adults it is mapped at.
- **Channel rows** show what each channel is sent: the plan's own price, since estatell sends no channel markup. An OTA's own deals (Genius, mobile rates, Agoda promotions) are made on the OTA's extranet and never sent back, so no channel manager can show them before a booking. The booking panel shows the deal a booking used, under **OTA promotion**: Booking.com sends its name (`meta.promotion.title`, for example "Late Escape Deal"), Agoda its text (`meta.promotion_code`). Trip.com's `promotion_code` holds the rate's name ("Room only"), so it is not read (checked on live bookings 2026-12-18).
- **Dashboard dates** count the bookings that arrived on those days, in Malaysia time. A quarter is this year's, or last year's while this year's has not started. Compare adds the same days a year earlier, and lists an OTA that only had bookings then.
- **Search** on the admin Dashboard, Inventory and Channels filters the rows already on the page, so it is instant. Bookings and Activity search the database, after typing stops, with indexes on the property and the day.
- **Booking dates:** the Bookings list shows a **Booked** column (and line in the panel): when the first message came in. The date filter (hotel and admin) reads the **Arrival** date, or the **Booked** day: when the booking's first message came in, in Malaysia time. Both ends are included; a range that ends before it starts is refused (`ChannelBookingsRequest`).
- **Bookings** come from our own `channel_booking_revisions`, so Channex's masking of guest details does not matter. The guest name is the reservation's when there is one, so an anonymised guest stays anonymised.
- **Separate Data classes** for the two sides (`Admin…` and `Hotel…` in `app/Data/Channels/Dashboard`). Hotels never get Channex's name or IDs, OTA room and rate codes, errors, task IDs, alerts or unsaved bookings. The hotel does see its own hotel ID on each OTA. A test checks every hotel page.

## Hotel statuses

`ChannelOwnerStatus`:

| Connection                           | Hotel sees         |
| ------------------------------------ | ------------------ |
| Draft or Mapped                      | Being connected    |
| Active, with the property Synced     | Live               |
| Paused or Error, or property on hold | Paused by the team |

## Not built

- Channel logs (the request and reply for each sync). Channex does not document the endpoint, and the logs hold OTA passwords and guest details.
- Help requests (`channel_help_requests`) and the WhatsApp button. Hotels read "Contact the estatell team".
