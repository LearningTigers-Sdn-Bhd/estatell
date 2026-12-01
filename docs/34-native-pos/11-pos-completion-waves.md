# Native POS Completion Roadmap (Software Waves)

> **Status:** Planning. Part of [Native POS](01-overview.md). Tracks software-only features needed to bring Estatell's Native POS to full Malaysian market parity (StoreHub, FeedMe, Qashier, Slurp!, Eats365). Physical hardware (`estatell-posport`, ESC/POS printers, cash drawer, TSPL labels, USB scale, LAN ECR) is intentionally deferred to [08-posport-hardware-bridge.md](08-posport-hardware-bridge.md).

---

## Wave 1 — Close Phase 3 Gaps & QA Polish

_Status: **Completed.** Goal: Eliminate all remaining Phase 3 deviations and deferred QA issues so existing POS workflows are rock-solid._

### 1.1 QR Menu Completeness

- [x] **Modifiers on Guest QR Menu** — Support optional and required modifier groups (including `min_select`, `max_select`, `max_per_option`, `free_included_count`, and modifier-level 86) on `/q/table/{token}` and `/q/room/{token}`.
- [x] **Combos on Guest QR Menu** — Support combo slot selection (`pos_combo_slots` / `pos_combo_slot_options` with upcharges) on Table QR and Room QR menus.
- [x] **QR Auto-Accept Toggle** — Per-outlet setting (`qr_auto_accept`) to fire incoming Table/Room QR orders straight to KDS instead of holding as `Draft` lines.
- [x] **Room QR PIN on Welcome Slip & Guest Portal** — Surface the per-stay 4-digit Room QR PIN automatically at check-in so guests don't need Front Desk to click Regenerate.

### 1.2 Kitchen & ODS Completion

- [x] **Resend to Kitchen** — Allow staff to resend fired lines to KDS/stations if a station was misconfigured or a ticket was missed.
- [x] **Public / Kiosk ODS Token** — Add a revocable per-outlet kiosk token URL for `/q/ods/{token}` so lobby/counter pickup TVs do not require a signed-in staff session with `pos.kds`.

### 1.3 Offline Mode Hardening

- [x] **Shift-Close Guard for Unsynced Sales** — Block `BeginCloseShift` / `FinalizeCloseShift` on a register while local IndexedDB still holds unsynced offline orders.
- [x] **Manager PIN Override for Expired Snapshots** — Allow `pos.manage` Manager PIN approval when syncing offline batches against a snapshot older than 7 days (instead of hard-refusing `snapshot_expired`).
- [x] **Closed-Shift Late-Sync Cash Offset** — Offset `synced_late` cash sales against `cash_variance_transaction_code_id` so late-synced cash reverses the prior shift's phantom overage instead of inflating the current shift's expected cash.
- [x] **Offline Slip & Sync Feedback** — Show full estimated total (incl. SC/tax) and change due on provisional `OFF-*` slips, with clear per-batch sync progress and error feedback.

### 1.4 Deferred UI / QA Fixes

- [x] **Room Link Display** — Show `Room + Guest Name` (instead of booking ref) on the order chip, charge sheet, and receipt.
- [x] **CFD Toast Suppression** — Ensure staff-side toasts never render on the Customer-Facing Display (`/pos/cfd/{register}`).
- [x] **Outlet Setup Pre-Flight Checklist** — Surface a guided checklist on outlet settings before the first shift (GL codes, void reasons, kitchen routing, staff PINs, registered terminal).
- [x] **Pay-Later Board Cleanup** — Label or remove the unlabeled number chips row above the Pay-Later table board.

---

## Wave 2 — Malaysian Payments, Reports & Back-of-House Operations

_Status: **Completed.** Goal: Deliver high-frequency daily operational tools expected by Malaysian F&B and hotel managers._

### 2.1 Dynamic DuitNow QR (Cloud / API)

- [x] **Dynamic DuitNow QR Generation** — Integrate with Curlec (`POST /payments/qr_codes`) to generate per-bill Dynamic DuitNow QR codes with exact locked amounts on the CFD and checkout sheet (`pos_dynamic_qrs`, `CreatePosDynamicQr`, `PosDynamicQrController`).
- [x] **Automatic Webhook Verification** — Auto-mark `PosDynamicQr` paid and upgrade `pos_order_payments.reconciliation_status = Verified` on Curlec `qr_code.credited` callback (`ConfirmPosDynamicQr`, `ProcessCurlecEvent`), plus Finance manual verification (`VerifyPosPayment`).

### 2.2 Expanded POS Reports & Exports

_Extends `App\Services\Pos\PosSalesReport` (`reports/pos-sales`)._

POS Sales links to each report tab by URL. Switching tabs keeps the date range, and opening a saved URL restores both the tab and dates.

- [x] **Item-Level Sales Report** — Quantity sold, gross/net sales, and top/bottom performers per item and variant.
- [x] **Food Cost (COGS) & Gross Margin Report** — Compute COGS, gross profit, and food-cost % using stamped `pos_order_lines.unit_cost`.
- [x] **Payment Method Breakdown Report** — Cross-shift totals by Cash, Card, DuitNow QR, E-Wallet, Payment Voucher, and Room Charge (highlighting `PendingVerification` rows with one-click Finance verification).
- [x] **Hourly / Peak-Hour Sales Report** — Revenue, order count, and cover count by local hour of day.
- [x] **Staff Sales Performance Report** — Sales, average check, voids, and discounts per staff actor.
- [x] **SST / Tax Summary Report** — RMCD-ready tax breakdown by tax code, rate, inclusive/exclusive mode, LHDN tax type, and outlet.
- [x] **CSV / Excel Exports** — Streamed UTF-8 BOM CSV downloads with formula-injection protection for all POS sales report sections, shift Z-reports, and stocktake variance sheets (`PosCsvExport`).

### 2.3 Digital Receipts

- [x] **WhatsApp & Email Receipts** — One-tap share/send digital receipt (with the LHDN e-Invoice self-claim link) to walk-in guests from the settlement screen and Finance POS Orders view (`PosDigitalReceipt`, `SendPosReceiptEmail`, `PosReceiptShare`).

### 2.4 Inventory & BOH Completion

- [x] **Modifier-Option Recipe Editor UI** — Expose modifier-option recipe editing in `settings/pos/inventory` (`SavePosRecipe`, `settings.pos.modifier-recipes.update`).
- [x] **Low-Stock Alerts** — Scheduled (`pos:check-low-stock`) and manual email + in-app notifications when an ingredient drops to or below `low_stock_threshold` (`PosLowStockAlert`, `SendLowStockAlerts`).
- [x] **Supplier Directory & Purchase Orders (PO → GRN)** — Manage suppliers (`pos_suppliers`), issue POs (`pos_purchase_orders` / `pos_purchase_order_lines`), and receive deliveries directly into `ReceiveStockPurchase`.
- [x] **Materialized Stock Balance Cache** — Maintain an atomic `pos_outlet_ingredient_balances` table updated in-transaction alongside `pos_stock_movements` (`RecordPosStockMovement`, `PosStockBalances`).
- [x] **Dedicated Printable Closing Stocktake Sheet** — Clean A4 count sheet layout (`hidden print:block`) with signature lines and CSV export separate from the interactive settings panel.

---

## Wave 3 — Guest Experience & Revenue Drivers

_Status: **Completed.** Goal: Unlock self-checkout, automated promotions, and multi-language hospitality UX._

### 3.1 QR Order & Pay (Online Checkout)

- [x] **Guest Self-Payment on Table & Room QR** — Allow diners to settle their QR order online via Curlec Checkout (FPX, DuitNow QR, Card, Touch 'n Go, GrabPay, Boost) directly from `/q/table/{token}` and `/q/room/{token}` (`pos_online_payments`, `StartQrOnlinePayment`, `CompleteQrOnlinePayment`, `QrPaymentController`, `ProcessCurlecEvent` `order.paid` catch-up).
- [x] **Pay-at-Table Flow** — Expose the open check summary (`QrCheckSummary`) on Table QR and Room QR so guests can review live totals, apply promo codes, optionally tip, and pay online — auto-settling the order and revoking the Table QR session.

### 3.2 Automated Promotions Engine

- [x] **Happy Hour / Time-Based Pricing** — Automatic item/category/outlet % or RM discounts by date range, day of week, and local time window (including overnight windows) (`pos_promotions`, `PosPromotionEvaluator`, `SavePosPromotion`, `settings/pos/promotions`).
- [x] **BOGO & Bundle Rules** — Buy X Get Y (free or discounted %) targeting all items, categories, or specific items, discounting the cheapest eligible unit(s) per bundle.
- [x] **Spend Threshold Promos** — Spend RM X, save RM Y or Z% automatically at checkout via `RecalculatePosOrder`.
- [x] **Promo / Coupon Codes** — Alphanumeric case-insensitive promo codes with validity windows, min spend, and usage caps incremented on settlement (`ApplyPosPromoCode`, register discount sheet, and Table/Room QR checkout card).

### 3.3 Hospitality & Onboarding Polish

- [x] **Multi-Language Guest Menu (EN / BM / ZH)** — Translatable category, item, description, and modifier names (`translations` JSONB) with a persistent EN / BM / 中文 language switcher on Table QR and Room QR menus (`QrLanguageSwitcher`, `QrMenu`, `OutletMenuSnapshot`).
- [x] **Tipping / Gratuity** — Per-outlet `tipping_enabled` and `tip_presets` with optional tip capture on register checkout (`PosCheckoutSheet`) and QR online pay, shown on receipts (`PosReceipt`), excluded from SST & service charge, and reported in `PosSalesReport` (`tipSummary` and per-staff `tips` + CSV export).
- [x] **Bulk Menu Import / Export (CSV)** — Export and bulk-import categories, items, variants, SKUs, barcodes, prices, descriptions, active flags, and EN/BM/ZH translations in `settings/pos/menu` (`ImportPosMenuCsv`, `PosMenuController::export`, `PosMenuController::import`).

---

## Bug hunt fixes

Rules fixed or clarified after Waves 1 to 3.

| Area                                    | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Money no bill used                      | An online payment that cannot settle its check, or a second payment for a paid check, becomes `Unapplied`. A paid dynamic DuitNow QR whose check closed without a DuitNow payment of its amount counts too. Staff with `pos.refund` and platform admins are told once. Finance > POS receipts lists them until someone marks each handled with a note. estatell does not refund them: staff use the Curlec dashboard. Only `business_date_auditing` is retried by the webhook |
| Dynamic DuitNow QR                      | A QR verifies only a payment of its own amount                                                                                                                                                                                                                                                                                                                                                                                                                                |
| Menu schedules and overnight promotions | Read in the property time zone. An overnight window belongs to the day it started                                                                                                                                                                                                                                                                                                                                                                                             |
| Offline sync                            | Menu schedules are not checked again at sync. A cash sale with no amount handed over is exact cash, after rounding                                                                                                                                                                                                                                                                                                                                                            |
| Held courses                            | Paying a check releases them to the kitchen                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| Whole-order void with stock return      | Recipe ingredients go back and kitchen screens update                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Bill discounts                          | A new manual discount deletes the old one. Automatic promotions do not block split, move or merge; they are worked out again on each check                                                                                                                                                                                                                                                                                                                                    |
| Tender change                           | The tip moves to the new payment                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| Purchase order receiving                | A refused line writes nothing                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| QR orders                               | A new check locks the shift, as the register does                                                                                                                                                                                                                                                                                                                                                                                                                             |
| Back-office refund                      | Refused when the outlet needs two people; refund at the register                                                                                                                                                                                                                                                                                                                                                                                                              |
| Linking a room                          | The check is priced again                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| Cash tips                               | Stay in the drawer: cash due, change and expected cash include them. They are not in the daily journal, as card tips are not. A tips account is still to be decided                                                                                                                                                                                                                                                                                                           |
| Promo code after a pre-bill             | Needs a manager, as any discount does. Guests cannot add one by QR                                                                                                                                                                                                                                                                                                                                                                                                            |
| Promotion limit                         | Checked under a lock at payment. A used-up promotion refuses the payment and prices the check again                                                                                                                                                                                                                                                                                                                                                                           |
| Offline sales                           | No automatic promotion is added at sync                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Combo refund                            | Refunding the combo line brings back its parts, with the same stock choice                                                                                                                                                                                                                                                                                                                                                                                                    |
| Older online payments                   | A migration marks paid payments no bill used as `Unapplied`. It sends no alert                                                                                                                                                                                                                                                                                                                                                                                                |

## Wave 4 — Optional Standalone F&B Modules

_Goal: Commercial expansion modules needed primarily if targeting standalone cafes/restaurants beyond hotel F&B._

- [ ] **Delivery Aggregator Integrations** — Two-way order ingestion, centralized menu/86 sync, and commission reporting for **GrabFood**, **foodpanda**, and **ShopeeFood**.
- [ ] **Walk-In CRM, Loyalty & Stored Value** — Phone-number customer profiles, points/cashback earning & redemption, tiered memberships, birthday vouchers, and prepaid gift card / store-credit liability ledger.
- [ ] **Restaurant Table Reservations & Waitlist** — Online table booking and WhatsApp/SMS queue management for peak breakfast/dinner periods.
- [ ] **Self-Ordering Kiosk Mode** — Dedicated touchscreen self-checkout flow (or integration with `estatell-kiosk`).
