# Kitchen routing, Web KDS/ODS, QR self-ordering and walk-in offline mode

> **Built (Phase 3).** Part of [Native POS](01-overview.md). Defines kitchen stations, Web KDS (`version` hash polling — no Reverb dependency), ODS pickup boards, per-stay Room QR + PIN ordering, dynamic Table QR ordering, and walk-in-only IndexedDB PWA offline mode.

## Build status (Phase 3, step 11)

| Part                                                                        | State                                                                                                    |
| --------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| `pos_kitchen_stations`, `pos_kitchen_routes`, `kitchen_station_id` on lines | Built                                                                                                    |
| Routing per outlet: item, else category; combo parents route nowhere        | Built (`KitchenDisplay::stationIdFor`)                                                                   |
| Web KDS: Kitchen, Window and All day views, Bump, Recall, Served            | Built (`pos/kds`)                                                                                        |
| Version polling (`/kds/{station}/version`, `/ods/{outlet}/version`)         | Built, random token in the cache, not a Redis hash key by hand                                           |
| Void dockets on the screen (struck through, 30 minutes)                     | Built on screen. Printed void docket not built                                                           |
| ODS pickup board                                                            | Built (`pos/ods` for staff, plus public token-gated `/q/ods/{token}` kiosk URL)                          |
| Resend to kitchen                                                           | Built (`ResendOrderToKitchen` re-routes unrouted lines and refreshes KDS/ODS without re-deducting stock) |
| Browser kitchen docket print                                                | Not built, waits for the print step                                                                      |
| Cooking guide popover                                                       | Built (`Popover` on KDS ticket lines when a dish has a guide)                                            |
| Front desk sidebar link to Kitchen Display (`/p/{code}/pos/kds`)            | Built (`FrontDeskNavigation`, gated on `pos.kds`)                                                        |

## Build status (Phase 3, step 12)

| Part                                                                                                    | State                                                  |
| ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------ |
| `pos_qr_sessions` with kind shape checks, token, hashed stay PIN, failed-try count and lock             | Built                                                  |
| Dynamic table QR: long-press a table on the floor board, one live token per table, revoked on settle    | Built (`IssueTableQrSession`, `RevokeTableQrSessions`) |
| Table QR menu and orders at `/q/table/{token}` (30 views a minute, 10 orders in 15 minutes per IP)      | Built (`qr/table`)                                     |
| Per-stay room QR: issued on `StayCheckedIn`, revoked on `StayCheckedOut` and `StayCheckInUndone`        | Built (`IssueRoomQrSession`, `RevokeRoomQrSessions`)   |
| Room QR at `/q/room/{token}`: stay PIN and primary guest's last name, lock after 5 tries for 15 minutes | Built (`qr/room`, `UnlockRoomQrSession`)               |
| Front desk regenerate room PIN (`front-desk.check-in`)                                                  | Built, the PIN is shown once in the toast              |
| Guest orders become Draft lines through `AddOrderLine`; staff Fire approves them                        | Built                                                  |

Deviations and open items:

- **Table QR image:** Rendered as an inline SVG via `PosReceiptClaimQr::svg()` inside `.pos-print-area` on `pos/table-qr` for 80 mm thermal/browser printing.
- **Auto-accept:** Controlled per outlet via `pos_outlets.qr_auto_accept` for Pay later table QR and room QR. When off (default), guest orders wait as Draft lines until the cashier fires them. When on, `PlaceQrOrder` fires the newly added lines and combo components immediately. The outlet's `allow_qr_customer_remark` controls the note.
- **Room PIN on check-in:** `IssueRoomQrSession` stashes the one-time plain PIN in hidden request context so front-desk check-in automatically flashes `roomQrPin` and opens the printable welcome card in `RoomQrCard`. Front desk can also regenerate it anytime.
- **Last name check** compares with the last word of the primary guest's full name, because a guest has no separate last-name column.
- **Guest menu** supports fixed-price items, optional/required modifiers, combos (filtering out `pos_only` variants/modifiers, weighed items, and variable-price items), and EN / BM / 中文 language switching (`translations` JSONB on categories, items, and modifiers).
- **QR Order & Pay / Pay-at-Table:** When `pos_outlets.qr_online_payment_enabled` is turned on and Curlec is configured, Table QR and verified Room QR pages display the live open check (`QrCheckSummary`), accept promo codes, offer optional tip presets when `tipping_enabled` is on, and open Curlec Checkout (`StartQrOnlinePayment` → `CompleteQrOnlinePayment` via HMAC-verified callback or `order.paid` webhook). Paying settles the check and automatically revokes the Table QR session.
- **Sessions with no open check** expire by time. A table with another open check keeps its link.

## Build status (Phase 3, step 13: walk-in offline)

| Part                                                                                                              | State                          |
| ----------------------------------------------------------------------------------------------------------------- | ------------------------------ |
| Menu snapshot issued by the server, stored by version, kept 7 days (`pos_menu_snapshots`, `IssuePosMenuSnapshot`) | Built                          |
| Service worker caches built assets, and keeps the offline page for reload without a connection (`public/sw.js`)   | Built                          |
| Sales kept in IndexedDB until the server confirms them (`pos-offline-store.ts`)                                   | Built                          |
| Cash and static DuitNow only. Room charges and meal redemptions refused offline                                   | Built (`tender_not_offline`)   |
| Items with a changing price, or a modifier to choose, are not sold offline                                        | Built                          |
| Sync replays each sale once (`client_uuid`), at the snapshot's prices, with drift logged                          | Built (`SyncOfflinePosOrders`) |
| Official number on sync; the device shows `OFF-{register}-{short}`                                                | Built                          |
| DuitNow sales wait as `pending_verification` for bank-slip reconciliation                                         | Built                          |
| Sale from a closed shift joins the open shift and is marked `synced_late`                                         | Built                          |

Deviations and open items:

- **Shift-close guard:** `PosCloseShiftDialog` blocks shift close while unsynced offline sales remain in IndexedDB.
- **Manager PIN approval:** `SyncOfflinePosOrders` and `PosOfflineController` accept Manager PIN approval (`pos.manage`) to override expired snapshots (> 7 days) or offline price drift.
- **Closed-shift late-sync cash offset:** `PosShiftCashTotals` excludes `synced_late` cash payments from the new shift's expected cash, and `PosDailyJournalBuilder` offsets late-synced cash clearing against `cash_variance_transaction_code_id`.
- **Estimated totals.** The server sends each variant priced at quantities 1 to 20 (service charge and tax, default dining option, walk-in guest) and the packaging fee with the offline menu (`PosOfflineEstimate`). The calculator rounds each line on its own, so the till adds lines and gets the server's total while prices are unchanged. One offline sale takes up to 20 of an item, so every line has an exact quote; a larger order is a second sale. The till rounds cash to the outlet's step, refuses to save less cash than the total, and prints the result. The server prices the sale on sync.
- **Provisional slip.** The `OFF-` reference prints on a provisional slip. The official receipt number is given on sync.
- **Offline page entry.** Reached from the register index, next to an open register.

Public ODS pickup signage: outlets may issue a revocable 32-character `ods_token` (`RotateOutletOdsToken`) serving `/q/ods/{token}` and `/q/ods/{token}/version` without a staff session.

## Purpose

Route fired dishes across multi-station hotel kitchens without paper bottlenecks, let guests self-order safely from dining tables or hotel rooms via revocable QR sessions, and keep walk-in Cash/DuitNow counter checkout working through brief Wi-Fi dropouts.

## Data model (Phase 3 migration)

```
pos_kitchen_stations    id, property_id, pos_outlet_id → pos_outlets (restrict),
                        name (varchar 80 -- e.g. "Hot Kitchen", "Bar", "Cold"),
                        mode (PosStationMode: Kds|BrowserPrint|PosportPrinter|Both, default Kds),
                        use_internal_name (bool default false),
                        warn_after_minutes (smallint default 10),
                        alert_after_minutes (smallint default 20),
                        filter_dining_kinds (varchar 120, nullable),
                        sort_order (smallint default 0), active (bool default true), timestamps
                        UNIQUE (pos_outlet_id, lower(name))
                        -- Phase 4 migration adds: primary_printer_id, backup_printer_id

pos_qr_sessions         id, property_id,
                        pos_outlet_id → pos_outlets (restrict, nullable -- required for Table QR; null for property-wide Room QR!),
                        kind (PosQrSessionKind: Table|Room),
                        pos_table_id → pos_tables (restrict, nullable),
                        reservation_unit_id → reservation_units (restrict, nullable),
                        token (varchar 40, UNIQUE -- single source of truth for dynamic & per-stay QR tokens!),
                        stay_pin_hash (varchar 255, nullable -- mandatory 4-digit PIN for Room QR; never reprinted from hash),
                        single_use (bool default true -- active for the current table session until settled or expired),
                        expires_at (timestamp, nullable),
                        revoked_at (timestamp, nullable),
                        created_by_user_id → users (nullOnDelete, nullable),
                        timestamps
                        CHECK ((kind = 'table' AND pos_table_id IS NOT NULL AND pos_outlet_id IS NOT NULL)
                            OR (kind = 'room' AND reservation_unit_id IS NOT NULL AND pos_outlet_id IS NULL))
                        INDEX (property_id, kind, revoked_at)
```

_(Phase 3 migration also adds nullable `kitchen_station_id → pos_kitchen_stations (nullOnDelete)` to `pos_categories`, `pos_items`, and `pos_order_lines`.)_

```
pos_kitchen_routes      id, property_id, pos_outlet_id → pos_outlets (restrict),
                        pos_category_id → pos_categories (cascade, nullable),
                        pos_item_id → pos_items (cascade, nullable),
                        kitchen_station_id → pos_kitchen_stations (cascade), timestamps
                        CHECK exactly one of pos_category_id, pos_item_id
                        UNIQUE (pos_outlet_id, pos_category_id), UNIQUE (pos_outlet_id, pos_item_id)
```

The menu is shared by every outlet, so routing lives per outlet in `pos_kitchen_routes`. Its migration moved the old routing to the outlet of each station. The `kitchen_station_id` columns on `pos_categories` and `pos_items` are no longer read. Each station tab in Kitchen display shows its outlet name.

## Kitchen stations & ticket routing

Saving routing assigns live, unserved lines that have no station or belong to a station at another outlet (`RouteFiredKitchenLines`). The routing migration also moves active tickets that were assigned to the wrong outlet, or clears the assignment if that outlet still needs a route. The kitchen screens only show tickets from the station's own outlet. Rerouting preserves preparation status and does not deduct stock again. Sending with no station shows a warning toast.

When `FireOrderLines` executes:

1. Non-voided `Draft` lines (matching the fired course) group by the station of the order's outlet (`pos_kitchen_routes`: the item's route, else its category's).
2. Combo child lines route to each child component's own station with header `"[COMBO: Set Lunch A]"`.
3. Each station updates its cached Redis version hash (`pos:kds:{station_id}:version`) and (when printing is configured) produces a kitchen docket using `internal_name` when `use_internal_name = true`.
4. **Void Dockets**: `VoidOrderLine` on any `Fired`/`Preparing`/`Ready` line bumps the station version hash, displays a destructive strikethrough on KDS, and emits a **`*** VOID ***`** docket.

## Web KDS & ODS screens (`DESIGN.md` `version` polling — no Reverb)

Runs in fullscreen browser mode on any kitchen tablet or wall monitor without requiring WebSocket/Reverb infrastructure:

- **Lightweight polling**: Every KDS/ODS screen polls `GET /p/{code}/pos/kds/{station}/version` every **3–5 seconds** (served directly from a single Redis string lookup — zero DB query unless the version hash changed!) and runs an Inertia partial reload only on change.
- **Kitchen Mode (BOH Chefs)**:
    - Color-aging SLA headers: `0 → warn_after_minutes` (`success`), `warn → alert` (`warning`), `>= alert` (`destructive` + subtle audio chime).
    - Tap line → toggle `Preparing` / `Ready`; tap **Bump Order** → mark all station lines `Ready` (last 20 bumped tickets recallable).
    - **All-Day / Batch View**: aggregates identical active dishes across open checks (`5× Nasi Lemak (2× No Anchovies)`).
    - **Cooking Guide Popover**: tap any dish with `cooking_guide` for step-by-step plating instructions.
- **Window / Expo Mode (FOH Runners)**: Lists orders with `Ready` items grouped by Table / Room; tapping **Served** marks lines `Served` and records prep-to-serve durations.
- **ODS (Customer Pickup Screen)**: Two-column public/kiosk board (`/p/{code}/pos/ods/{outlet}`): **Preparing** and **Ready for Pickup**.

### What stays on the screens

The kitchen follows the food, not the payment (`KitchenDisplay::onScreen`). A line leaves the screens when it is marked **Served**, paid or not.

| Case                            | Kitchen and Window                                                                  | Pickup board                                                  |
| ------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| Open check                      | Until served                                                                        | Until served                                                  |
| Paid sale (also Pay first)      | Until served, if it is of the current business date or was paid in the last 3 hours | Same, but a ready order leaves 30 minutes after it was bumped |
| Paid sale older than that       | Hidden, and bump and status changes are refused                                     | Hidden                                                        |
| Partly refunded line            | Shows the quantity that is left                                                     | Listed while something is left                                |
| Fully refunded line, not served | Void docket for 30 minutes                                                          | Not listed                                                    |
| Offline walk-in, when it syncs  | Not shown: its lines are saved as Served, because the food was handed over          | Not shown                                                     |
| Voided or merged order          | Not shown, as before                                                                | Not shown                                                     |

Hiding never changes a line. The outlet version also changes every 5 minutes, so a quiet pickup board drops orders that waited too long.

## Dynamic Table QR & Per-Stay In-Room Dining QR

The table and room guest pages show the hotel logo when one is uploaded. The logo is stored privately, so guests read it through `GET /q/logo/{token}` with their QR token. POS receipts show the same logo in grey. Restaurants have no logo of their own.

### 1. Dynamic Table QR (`/q/table/{token}`)

The guest's cart total includes the Dine-In option's service charge (`serviceChargeRate`), so it matches the cashier's bill. Staff can open the table QR slip from the Check actions sheet ("Show table QR") as well as by long-pressing a table.

On phones, guests tap **View order** to review quantities and add a kitchen note when enabled. On desktop, the order summary sits beside the menu. The outlet's **Service style** determines what happens next.

- **Pay first:** Guests place one order, then pay online if available or give their table number at the counter. Staff can use **Table QR** on the register to print a code and **Refresh QR orders** to find checks awaiting payment. The order records the QR session that placed it (`pay_first_qr_session_id`) and stays out of the kitchen until settlement. Manual fire, pre-bill, and item transfers are blocked while it waits. After settlement, the original QR link shows **Payment received**.
- **Pay later:** Guests can send multiple rounds to the same open check and settle at the end. The outlet's auto-accept setting controls whether staff review orders before they go to the kitchen.

After the signed Curlec callback or webhook settles the bill, the table QR page shows **Payment received**. The code is closed to new orders. QR payment verification endpoints accept cross-site POSTs without a browser CSRF token and verify Curlec's signature before settlement.

- Long-press a table on the Floor Plan → **Dynamic QR Code**: creates a `pos_qr_sessions` row (`kind = Table`, TTL = `dynamic_qr_ttl_minutes`, `single_use = true`, revoking any previous open session for that table) and prints a thermal/browser slip.
- **`single_use` semantics**: The token stays active for the table's dining session (allowing the table to submit multiple rounds of orders) and is **automatically revoked upon settlement (`SettlePosOrder`)** or when `expires_at` passes — preventing out-of-store prank orders!
- Static table QR codes (`pos_tables.static_qr_token`) are disabled by default and opt-in per outlet.

### 2. Per-Stay In-Room Dining QR (`/q/room/{token}` — closes wrong-guest room-charge risk!)

- **Never print a static billable token on a permanent room tent card!** A photographed permanent card could charge the next guest checking into that room.
- Instead, **on `StayCheckedIn`** (only when the property has the `pos` feature on; otherwise check-in issues nothing and never needs `POS_PIN_PEPPER`), Estatell generates a **property-wide per-stay `pos_qr_sessions` row** (`kind = Room`, `pos_outlet_id = null`, `reservation_unit_id`, random `token`, and a **4-digit stay PIN** stored hashed in `stay_pin_hash`; the plaintext PIN is shown **once** on the check-in welcome slip / guest portal, and front desk can click **Regenerate Room QR PIN** anytime if lost — never reprinting from hash!). Once authenticated, the guest chooses any outlet offering `RoomService` / `Poolside` ordering.
- **On `StayCheckedOut` or `StayCheckInUndone`**: The listener immediately revokes the session (`revoked_at = now()`). **On `StayRoomChanged`**: Because the session references `reservation_unit_id` (never a copied room string), orders automatically display the guest's new room number!
- **Mandatory guest verification**: Scanning `/q/room/{token}` always requires entering the **4-digit stay PIN + primary guest's last name** (throttled: 5 failed attempts → 15-minute lock on the session) before viewing/submitting a room-charged order.
- Verifies `CheckedIn` status, `reservation_units.no_post === false`, and `FolioPostability` before accepting. Fires to KDS/Kitchen with header **`ROOM 301 — IN-ROOM DINING`**. _(Unaccepted QR orders sit with `pos_shift_id = null` until accepted into an open shift, or auto-attach to the outlet's active shift when online.)_

### 3. Public QR rate limits & acceptance

- `GET /q/*`: `30 requests/minute` per IP; `POST /q/*/orders`: `10 orders / 15 minutes` per QR session & IP.
- `allow_anonymous_qr` defaults to **`false`** for Room QR and configurable for Table QR.
- Outlets choose **Auto-accept** or **Staff-approve** (cashier taps Accept & Fire on the Order Management Bar).

## Walk-In PWA Offline Mode (IndexedDB + UUIDv7)

So a brief internet outage never stops counter cash/DuitNow sales:

1. **Versioned Menu Snapshot Cache (IndexedDB)**: On shift open, the server issues a signed, versioned `OutletMenuSnapshot` (`snapshot_version`, retained server-side for 7 days). Variable-price items (`PosPricingType::Variable`) are disabled offline so every offline item price is verifiable against its signed snapshot!
2. **Walk-in Cash & Static DuitNow QR ONLY**:
    - **Room Charges and Meal Redemptions are strictly disabled offline**.
    - Offline Static DuitNow QR tenders record `reconciliation_status = PendingVerification` on `pos_order_payments` for finance/shift bank-slip reconciliation.
    - Register header displays an **Offline Mode** (`warning`) badge and blocks shift close / logout while unsynced orders remain.
3. **Gap-Free Numbering Rule**:
    - Official gap-free `order_number` values are assigned strictly by PostgreSQL `document_sequences` **on sync**.
    - Any receipt printed while offline prints temporary reference **`OFF-{register_code}-{short_uuid}`** clearly labeled `"OFFLINE RECEIPT — OFFICIAL TAX RECEIPT NUMBER ASSIGNED ON SYNC"`.
4. **Snapshot-Honored Sync & Closed-Shift Reconciliation (`POST /p/{code}/pos/offline-sync`)**:
    - Scoped uniqueness: `UNIQUE (property_id, client_uuid)` absorbs duplicate retries cleanly.
    - **Price-drift & expired-snapshot resolution**: On sync, the server validates `snapshot_version` and honors the verified snapshot's unit prices & tax rules (if live catalog prices changed since, logs `pos.offline_price_drift` without breaking exact-tender rules!). If a tablet stayed offline longer than the 7-day snapshot retention, syncing requires a Manager PIN (`pos.manage`) to approve the recorded offline prices into an audited late-sync batch.
    - **Closed-shift reconciliation (prevents double-shift variance!)**: If the original Shift A was force-closed while the tablet was offline (so the physical RM 10 cash was already counted as an RM 10 overage in Shift A!), syncing does **NOT** inflate Shift B's expected cash — instead, it flags `pos_orders.synced_late = true`, posts the walk-in revenue on the current `OpenPosBusinessDate`, and offsets the cash clearing entry against `cash_variance_transaction_code_id` (reversing Shift A's phantom overage cleanly)!
