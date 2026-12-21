# Content registries

## Purpose

Give both booking modes the same property content: amenities, nearby places and a map. Admins keep shared lists, so properties pick rather than retype.

## Amenities

```
amenity_categories    id, type (AmenityType), name, position, timestamps
                      unique (type, name)
amenities             id, name, type (AmenityType), amenity_category_id, icon,
                      position, active, timestamps
property_amenities    property_id, amenity_id     unique pair
room_type_amenities   room_type_id, amenity_id    unique pair
```

- `AmenityType`: Property, Room.
- The list is global, like `ota_channels`. Link tables replace the jsonb arrays wastays used. The starting data is the wastays seed list, cleaned for Malaysia (no RV, ski or COVID-era rows, duplicates merged), plus rows from Google hotel attributes, Booking.com room amenity codes and Malaysian Muslim-friendly hotel material, such as surau, halal food, prayer mat and qibla direction. `AmenitySeeder` loads `database/seeders/data/amenities.json` (398 rows, 225 Property and 173 Room, in 18 categories) and is safe to run again. Each new row has no icon yet.
- A name is unique per type, ignoring case. The type never changes after an amenity is added, because properties already link to it. `icon` keeps the wastays icon key for the microsite; no screen edits it yet.
- Each type has its own categories, so Property "General" and Room "General" are two rows. A new amenity takes its type from its category, and an amenity can only move to a category of its own type. A category's name is unique per type, ignoring case, and its type never changes. A category can only be deleted when no amenity uses it, retired ones included.
- The list order is the category position, then the amenity position inside it. The pickers and the admin page both follow it.
- Owners pick from the same table as the admin page, without the admin actions: search, a Grouped or List toggle kept in the URL (`?view=list&page=`), category rows that open and close, all closed at first, with a count such as "2 of 8", and 50 rows a page in List. Each row has an **Available** switch that saves at once, with no success toast. A category with nothing to show stays hidden. A retired amenity that is on shows a "Retired" badge and leaves the list once it is turned off.
- A switch refuses an id that is the wrong type, unknown, or retired and not already on, and writes nothing. Asking for the state it already has changes nothing. Room amenities cannot change on an archived room type. Every change is logged (`property.amenities_changed`, `room_type.amenities_changed`, `amenity.*`, `amenity_category.*`).
- A retired amenity (`active` off) leaves the pickers and stays on properties until they turn it off. Admins retire or bring back an amenity with the **Available** switch on its row, which saves at once.

| Who   | Does                                         | Where                          |
| ----- | -------------------------------------------- | ------------------------------ |
| Admin | Adds, edits, orders and retires amenities    | Admin › Amenities              |
| Admin | Adds, renames, orders and deletes categories | Admin › Amenities › Categories |
| Owner | Turns on property amenities                  | Booking website › Amenities    |
| Owner | Turns on room amenities                      | Room type page                 |

Left out for now: per-amenity details, such as opening hours and fees (a concierge page need), and a Channex sync. The Channex `facilities` field is optional. If it is needed later, add `amenities.channex_id`, as wastays had.

## Nearby places

**Built.** The Nearby places tab adds, describes, reorders and removes places, and suggests Approved ones. Admins add and review at `/admin/nearby-places`.

```
nearby_places           id, name, latitude, longitude, google_maps_url,
                        fingerprint (unique), status (NearbyPlaceStatus),
                        created_by_property_id (nullable), timestamps
property_nearby_places  id, property_id, nearby_place_id, display_name (nullable),
                        description (nullable), position, active (default true),
                        road_distance_km (nullable), walk_minutes (nullable),
                        timestamps
                        unique (property_id, nearby_place_id)
```

```
Owner pastes a Google Maps link
        │
        ▼
Read name and coordinates from the link
        │
        ├── Already in the registry ─► link to that place
        │
        └── New ─► add as Pending and link to this property
                        │
                        ▼
                Admin approves ─► suggested to nearby properties
```

| Status (admin only) | On the property's own site                     | Suggested to others |
| ------------------- | ---------------------------------------------- | ------------------- |
| Pending             | Yes                                            | No                  |
| Approved            | Yes                                            | Yes                 |
| Rejected            | No: removed, and the owner gets a short notice | No                  |

- "On the property's own site" applies only while the owner's switch is on. The switch sets `active`: an off place keeps its row and description, and the guest API must return only on places. A rejected place leaves the property even when it is off.
- Owners and guests never see the status.
- Suggestions are Approved places within 25 km of the property, nearest first, at most 10.
- Suggestions show a straight-line distance, such as "3.8 km" with a "Straight line" badge. The property's own places show the [road distance](#road-distance).
- The notice is an in-app notification, `NearbyPlaceRemoved`, sent to the property's first active Owner. It reads: "Pangkor Jetty was removed from your nearby places." It stays in the notification list until read. See [Notification types](../04-notifications/01-notification-types.md).

### Road distance

**Built (2026-12-21).** A property's own places show the driving distance, such as "About 5.8 km by road". Owners fill in nothing: the system looks it up and saves it.

| Topic                    | Decision                                                                                       |
| ------------------------ | ---------------------------------------------------------------------------------------------- |
| Service                  | Geoapify Routing API, free plan, `mode=drive`. The key is `GEOAPIFY_API_KEY`, server only      |
| Direction                | From the property to the place. The way back can differ a lot on one-way and divided roads     |
| Storage                  | `property_nearby_places.road_distance_km` (nullable), because each property has its own        |
| Lookup                   | A queued job, one request for each property and place, with retries                            |
| When                     | The owner adds a place or a suggestion, or the property's coordinates change                   |
| No road distance yet     | "2.5 km in a straight line", from the same straight-line sum as today                          |
| Property has no location | No distance, as today                                                                          |
| Suggestions              | Straight-line only, labelled "in a straight line", so no credit is spent on places nobody adds |
| Credit line              | "Powered by Geoapify" and "© OpenStreetMap contributors", wherever a road distance shows       |

- A route that needs a ferry counts as no road, so island properties show the direct distance. Geoapify adds the sea crossing to its distance (Mabul to Semporna gave 34 km), so the request avoids ferries and any answer that still has one is ignored.
- Code: `RoadDistance` (the Geoapify call), `SaveRoadDistance`, `SaveRoadDistanceJob`, `RefreshRoadDistances` (the property moved) and `PlaceDistance` (the text, on the guest page, both settings pages and in the AI assistant's facts). A timeout, a refused key, a limit or a server error is tried 4 times over about an hour. With no key, nothing is asked. When only the walk gets no answer, the road distance is saved and the walk is tried again. Error messages never hold the request URL, because it holds the key.
- A changed property location clears the saved distances first, so guests never see one from the old location. A late result for the old location is ignored. The new lookups start 2 places a second, like the command below.
- A place's coordinates never change after it is added, so a place needs no refresh.
- `php artisan nearby-places:fill-road-distances` fills in the places properties already have. Run it once after the release. It queues 2 places a second and at most 1,200 a run, because a close place takes two requests. That is under the free limits of 5 a second and 3,000 a day. It is safe to run again: it only takes places with no road distance, and a place that already waits in the queue is not queued twice (`SaveRoadDistanceJob` is unique for a property and place until it starts).
- The booking API sends the same text as `distance_text` on each nearby place, with `distance_kind` (`walk`, `road` or `straight_line`). Both are null when the property has no location. A client that shows a `walk` or `road` distance shows the credit line too.
- Tests fake Geoapify. No test calls the real service.
- **Walking (added 2026-12-21).** A place within 2 km in a straight line also gets `walk_minutes`, from a second request with `mode=walk`. Farther places cost no second request. A place with a path but no road can have a walking time only. Grand Eastern Hotel to ITCC gave 54 minutes, the same as Google Maps.
- A walk of 20 minutes or less replaces the road distance for guests: "About 9 min walk". The staff table shows the km, with outline badges below: "By road" or "Straight line", then "9 min walk" for a short walk. A longer walk is not offered, because we cannot tell whether it is pleasant, lit or has a pavement.
- Badge icons (`DistanceBadge`): footprints for a walk, a car for a road distance and a ruler for a straight line. Staff badges are all outlined; for guests only the straight line is.
- Left out: drive times, a manual override and the typed distances in Getting here.

**Why Geoapify.** The free plan allows commercial use and gives 3,000 credits a day; a short route costs 1 credit. Google Routes does not allow distance results to be stored, so it would need repeated lookups. Our own OSRM server is more upkeep than this needs.

**Accuracy, checked 2026-12-21.** On six drives in Kota Kinabalu, Geoapify was 2% to 6% below Google Maps' first route. Google picks its route by current traffic, so the two never match exactly. That is why the text says "About".

**Keeping saved distances (decided 2026-12-21).** We rely on Geoapify's homepage, which says results can be stored. Its terms do not mention it. We chose not to ask for written confirmation.

Sources: [Geoapify pricing](https://www.geoapify.com/pricing), [Geoapify credits](https://www.geoapify.com/pricing-details), [Geoapify terms](https://www.geoapify.com/terms-and-conditions), [Google Routes policies](https://developers.google.com/maps/documentation/routes/policies).

### Admin adds a place

The Add place dialog takes a Google Maps link. A link it cannot read shows the error in the dialog. Otherwise the dialog closes and admin stays on the open tab.

| Place in the registry | Result                         | Toast                                                 |
| --------------------- | ------------------------------ | ----------------------------------------------------- |
| None                  | Added as Approved, no property | "Pangkor Jetty added."                                |
| Pending               | Becomes Approved               | "Pangkor Jetty was pending. It is now approved."      |
| Approved              | No change                      | "Pangkor Jetty is already in the list."               |
| Rejected              | No change                      | "Pangkor Jetty was rejected. Use Approve on its row." |

"Added by" shows "Admin" for a place with no `created_by_property_id`.

### Owner sets a name for the property

The owner's Edit dialog has an optional "Name on your site". `display_name` shows on that property only and needs no admin review. Other properties and suggestions keep the shared name. Empty, or the same as the shared name, stores null, so the property follows later admin renames. An override stays when an admin renames the place, and it goes when the owner removes the place. The guest API must return `display_name`, then the shared name. The rejection notice uses the name the owner sees.

### Admin renames a place

Google names can be odd, so admins can rename a place in any status from the row's menu. The new name shows on every property that has it. The status, coordinates, link and fingerprint do not change, so pasting the same link again still finds the place and keeps the new name. If Google later changes the name, the same pin becomes a second place, because admins cannot merge or delete a place yet. A permanently closed place should be rejected, not renamed.

### Reading a Google Maps link

`GoogleMapsLink` (a Service) ports the wastays parser and widens it (changed 2026-12-12 07:34 GMT+8). It accepts Google Maps links on `google.com` and country domains (`google.com.my`, `google.co.th`), with `www.`, `maps.` or nothing, over `https` (an `http` link is read as `https`). The path must be under `/maps`, or the host must start with `maps.`. It makes no Google API call and has no fee.

| Input                                                   | Result                                                                                               |
| ------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `/maps/place/{name}/…` or `/maps/search/{name}/…`       | The name from the path                                                                               |
| `?q=` or `?query=` with an address                      | The name is the text before the first comma, with a leading plus code dropped                        |
| Coordinates                                             | The pin (`!3d..!4d..`) first, then `q`, `query` or `ll`, then a path of coordinates, then `@lat,lng` |
| A short `maps.app.goo.gl` link                          | Follow one redirect on the server, for that host only, then read it                                  |
| No coordinates (a phone share that opens to an address) | "This link has no location. Add the coordinates…" The form has an optional Coordinates field         |
| Coordinates typed by the user                           | They win over the link (on the property profile, only when changed)                                  |
| No place name                                           | The caller's fallback name (the property's own name), else "This link has no place name…"            |
| `share.google/…`                                        | Refused: it opens Google Search, not a Maps place                                                    |

A phone share link can open to `maps.google.com/?q={address}&ftid=…` with no coordinates. Google's page for it only holds the country's default map centre, so the location cannot be read; the user types it (checked 2026-12-12 07:34 GMT+8 with a real link).

The fingerprint is the normalized name and rounded coordinates, so the same place is not added twice. Left out from wastays: merge, archive states and the older `nearby_attractions` table.

## Property location and map

`properties` gains `latitude`, `longitude` and `google_maps_url`, set by pasting a Maps link on the [property profile](../02-property/01-properties.md#profile) (changed 2026-12-12 07:34 GMT+8). Booking website › General shows a line that links there. The link is read when it changes; removing it clears the coordinates. The checklist has a **Location set** row, and a site cannot be published without it.

**Map changed on 2026-12-21**, from Google's Maps Embed API to OpenStreetMap data. Google's embed cannot show our numbered places. **Planned**, in the microsite's `boutique-hotel` template first.

| Item             | Plan                                                                                                            |
| ---------------- | --------------------------------------------------------------------------------------------------------------- |
| Map              | MapLibre (`maplibre-gl`) in the microsite, with numbered pins for the property's nearby places                  |
| Map tiles        | OpenFreeMap's public server: free, commercial use allowed, no key and no request limit                          |
| Loading          | Only when the guest opens the map, and never on the payment page                                                |
| Credit           | "OpenFreeMap © OpenMapTiles Data from OpenStreetMap", on the map                                                |
| No guarantee     | OpenFreeMap has no uptime guarantee and can stop without notice. An "Open in Google Maps" link always shows     |
| If it stops      | Change to Geoapify's tiles: 4 tiles use 1 credit of its 3,000 free a day, shared with the road distance lookups |
| Place search box | Left out, to avoid per-use Places fees                                                                          |
| API only mode    | The API returns the same data, and the owner's developer shows the map                                          |

**Why not OpenStreetMap's own tiles.** They have no guarantee, and its policy warns that access for commercial services can be withdrawn at any point.

Sources, read 2026-12-21: [OpenFreeMap](https://openfreemap.org/), [OpenFreeMap terms](https://openfreemap.org/tos/), [OpenStreetMap tile policy](https://operations.osmfoundation.org/policies/tiles/), [Geoapify credits](https://www.geoapify.com/pricing-details).

## Property photos

The property's own album, for both booking modes. It lives on the Details page, not under Booking website, so it does not depend on the booking website: see [Photos](../02-property/01-properties.md#photos). The Design tab's image slots are separate, and can copy a photo from the album: see [Design](07-settings-and-permissions.md#design).

## Room photos

The `photos` collection on room types has an upload UI: the Photos tab of the room type page (see [Room types](../05-rooms/01-room-types.md)). Images the guest sees use the public media disk, because the media library's default disk is private. `MEDIA_PUBLIC_DISK` is `public` locally and in production today (served from `/storage/`, which robots.txt blocks, so they stay out of image search). `r2-public` moves them to a separate public R2 bucket (`R2_PUBLIC_BUCKET`) served on a custom domain (`R2_PUBLIC_URL`, for example `https://media.estatell.com`). It reuses the `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY` and `R2_ENDPOINT` of the private disk, and the endpoint must have no bucket name in it. The `web` copy is queued and the API gives the original file until it exists. Uploads go one photo per request with a progress toast. See [Property photos](../02-property/01-properties.md#photos).

## Admin routes

`/admin/amenities` (`admin.amenities.*`, built: Property, Room and Categories tabs (the open tab is in the URL as `?tab=`, default Property). The Property and Room tabs have search and a Grouped or List toggle. Grouped shows a row for each category that opens and closes, all closed at first, with up and down buttons inside it. Searching opens every group with a match and hides the buttons. List is flat with a Category column and no move buttons, 50 rows a page (`?view=list&page=`), and shows all matches while searching. Changing the view makes no request and goes back to the first page. The whole list still loads once, and the browser cuts the page. A dialog adds or edits, and saving stays on the open tab) and `/admin/nearby-places` (`admin.nearby-places.*`, built: All, Pending, Approved and Rejected tabs (the open tab is in the URL as `?status=`, default All) and search, an Add place dialog, an Approved switch on each row (on approves; off asks to confirm, then rejects), and a row menu with Edit name). Writes need `support.2fa`.
