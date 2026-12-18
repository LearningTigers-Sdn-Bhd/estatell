# Channel Manager pages

## Purpose

Show what the channels are told and the bookings they send, in the same layout as Channex's own dashboard. The estatell team sees every property. A hotel sees its own property and changes nothing here: prices, restrictions and rooms stay on their normal pages, and those changes go to the channels (decided 2026-12-11 10:21 GMT+8).

Channex's iframe is not used: it has no read-only mode and shows more than we use.

## Where

| Who           | Pages                                                                                                                                           | Access                                                                 |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| estatell team | Admin › Integrations › Channel Manager, `/admin/channel-manager`. `?property=CODE` picks one property; without it every page covers all of them | `can:admin`                                                            |
| Hotel         | Settings › Distribution › Channel Manager, `/p/{code}/channel-manager`                                                                          | `ChannelManager` on (404 when off) and `channel.view` (Owner, Manager) |

Both have the tabs **Overview**, **Inventory**, **Bookings**, **Channels** and **Activity**. The hotel also has **Reviews** after Bookings (see [OTA reviews](11-reviews.md)). On the admin side the first tab is called **Dashboard**. The admin page that lists the OTAs is called **OTA list**.

## Pages

| Page      | estatell team                                                                                                                                                                                     | Hotel                                                                                              |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Overview  | **Booking sources** (new bookings of the last 30 days by OTA: count, amount, share, as a donut), a line for each property, and **Live feed events** (the latest bookings and alerts)              | One sentence: up to date, sending, some updates are waiting, or being connected. Then its channels |
| Inventory | 14 days of what estatell sends: free rooms (AVL), price (RATE) and restrictions (SS, CTA, CTD, ≥, ≤). Needs one property. A mark shows a value Channex holds differently, with the value it holds | The same, but the mark says "updating". **Edit rates** opens the rate calendar                     |
| Bookings  | One row for each booking, as its newest message has it, with **View**. The panel has **Info** and **Revisions**. **Not saved** rows have **Retry**                                                | The same without Not saved. The panel links to the reservation                                     |
| Channels  | Each connection: title, hotel ID, status, last error, deletion date, and an **Actions** menu: Edit, View logs, Activate, Deactivate or Resume, Full sync, Check readiness, Import, Remove         | Each connection: status, live since, bookings, and the rooms and rates on it                       |
| Activity  | Open alerts (**Close**) and the last 20 closed, then every update with its error, task and failed tries                                                                                           | Every update: what, which room, which dates, Sent or Waiting. A refused update says Waiting        |

## Admin layout

The admin pages copy the channel manager's own screens, so the team finds things where it already knows them (decided 2026-12-18). Only these five pages; the rest of admin keeps the estatell look. No page shows Channex's name or logo.

| Part      | Where                                                                                                                                                                                           |
| --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Frame     | The tabs on the left of one bar, the property picker on its right. No page title                                                                                                                |
| Dashboard | Booking sources and Properties on the left, Live feed events on the right                                                                                                                       |
| Inventory | Show, Rooms filter and Rates filter in the toolbar; Check again and **Actions** (Show logs, Full sync) on the right; the dates in the grid's corner. The date columns stretch to fill the width |
| Bookings  | Search, then **Advanced search** (status, channel) and **Refresh**                                                                                                                              |
| Channels  | Search, then **Refresh** and **Create** (needs a property)                                                                                                                                      |
| Activity  | The filter on the left, **Refresh** on the right                                                                                                                                                |

Full sync re-sends everything for the property, so it reaches every channel of it, not only the one in the row. View logs opens Activity for the property until channel logs are built.

## Rules

- **Inventory check:** the page reads Channex (`GET /availability`, `GET /restrictions`) after it opens, and on **Check again**. One read is kept for 60 seconds, so a property is read once a minute at most for each screen of dates. Nothing is changed. A room or price Channex does not hold is a difference. When Channex holds nothing for the property, the page says it could not check (decided 2026-12-11 14:35 GMT+8). Stop sell is compared with Channex's `stop_sell_manual`: its `stop_sell` is also on for every day with no free room, so a sold-out day would always look different (found on staging 2026-12-14).
- **Per-person plans** show the price at the top number of guests.
- **Bookings** come from our own `channel_booking_revisions`, so Channex's masking of guest details does not matter. The guest name is the reservation's when there is one, so an anonymised guest stays anonymised.
- **Separate Data classes** for the two sides (`Admin…` and `Hotel…` in `app/Data/Channels/Dashboard`). Hotels never get Channex's name or IDs, hotel IDs, OTA codes, errors, task IDs, alerts or unsaved bookings. A test checks every hotel page.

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
