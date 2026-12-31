# Booking summary

## Purpose

A printable proforma of one reservation: who pays, the stay, every charge (posted and still to come), the payments and what is still due. Guests, travel agents and companies ask for it before arrival and during the stay.

An event has the same document: see [Event booking summary](../33-facilities/03-events-and-event-folios.md#booking-summary).

It is not a tax invoice. The tax invoice of a stay is the [folio invoice](../13-folio/06-folio-invoice.md), and a company gets an [AR invoice](../15-city-ledger/02-ar-invoices.md).

## Decisions

| Decision    | Rule                                                                                                                                                                                                                                                                                                                                                                                      |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Number      | None. The reservation `reference` identifies it, with "As at {date}, {time}" in the property time zone. Each print shows the current state, so a number of its own would either change on every print or stay the same while the content changes. A binding quote is a later feature.                                                                                                     |
| Stored      | Nothing. No table, no snapshot, no activity log. The route is a read-only GET, like the [voucher](../13-folio/05-folio-page.md#print-voucher).                                                                                                                                                                                                                                            |
| Title       | Chosen per property on [Settings › Booking summary](#settings): "Proforma invoice" (default for new properties; properties from before 2026-12-03 keep "Booking summary"), "Booking summary" or "Reservation summary". "Not a tax invoice" always prints under it. Free text is not offered, so the document can never be titled "Invoice" or "Tax invoice".                              |
| Permission  | `reservations.view`. It shows nothing the reservation page does not. No new permission.                                                                                                                                                                                                                                                                                                   |
| Scope       | The whole reservation: every unit, every folio that is not Voided. A group prints as one document.                                                                                                                                                                                                                                                                                        |
| Server-made | `BookingSummary` (service, `app/Services/Reservations/`) returns one readonly `BookingSummaryDocument` with every figure. The view only prints. See [How the rows are built](#how-the-rows-are-built).                                                                                                                                                                                    |
| Excel       | **Download Excel** gives the same document as one sheet, for finance to reuse the figures (asked by a hotel's finance team, decided 2026-12-17). `BookingSummarySpreadsheet` (service, `app/Services/Reservations/`) writes the same `BookingSummaryDocument`, so it always matches the PDF. Excel only, no CSV: a proforma is a document, not a list. See [Excel layout](#excel-layout). |
| Editable    | The Excel file can be edited, so "Not a tax invoice" is its own cell under the title. Estatell cannot stop someone deleting it.                                                                                                                                                                                                                                                           |

## Content

```
┌──────────────────────────────────────────────────────────────────────┐
│ [LOGO] Sandbay Resort                           Booking summary      │
│ Lot 12, Jalan Pantai, Kota Kinabalu             WA1-0142             │
│ +60 88 123 456 · stay@sandbay.my                As at 10 Oct 2026,   │
│                                                 14:32                │
│                                                 Not a tax invoice    │
├──────────────────────────────────────────────────────────────────────┤
│ Bill to                   Stay                       Booked on       │
│ Acme Sdn Bhd              12–15 Oct 2026, 3 nights   04 Oct 2026     │
│ Level 5, Menara Acme      Guest                      Your ref        │
│ 88000 Kota Kinabalu       Tan Wei Ming +1 more       PO-7781         │
├──────────────────────────────────────────────────────────────────────┤
│ Rooms                                                                │
│ Date       Room                      Guest              Pax          │
│ 12–15 Oct  Room 103, Deluxe King     Tan Wei Ming       2 adults     │
│ 12–15 Oct  Room 104, Deluxe Twin     Lee Mei Ling       2 adults     │
├──────────────────────────────────────────────────────────────────────┤
│ Charges                                                              │
│ Date       Description                  Qty  Unit price       Total  │
│ Room 103, Tan Wei Ming                                               │
│ 12–14 Oct  Best flexible                  3      250.00      750.00  │
│ 13 Oct     Island hopping trip            1      360.00      360.00  │
│ Room 104, Lee Mei Ling                                               │
│ 12–14 Oct  Best flexible                  3      230.00      690.00  │
│                                     Gross (MYR)            1,800.00  │
│                                     Service tax 8% (MYR)     144.00  │
│                                     Tourism tax (MYR)         60.00  │
│                                     Total amount (MYR)     2,004.00  │
│                                     Payment (MYR)            500.00  │
│                                     Balance due (MYR)      1,504.00  │
├──────────────────────────────────────────────────────────────────────┤
│ Payments                                                             │
│   04 Oct  R-1002  Bank transfer                           (500.00)   │
├──────────────────────────────────────────────────────────────────────┤
│ Cancellation policy                                                  │
│ Free cancellation until 2 days before arrival. After that, one       │
│ night is charged.                                                    │
│ Payment details                                                      │
│ Maybank, Sandbay Resort Sdn Bhd, 5141 2233 4455, SWIFT MBBEMYKL      │
│ DuitNow QR at the front desk                                         │
└──────────────────────────────────────────────────────────────────────┘
```

### Header

The [letterhead](../02-property/05-printing-settings.md#letterhead-and-footer). Its right slot holds the chosen title, the reservation `reference`, "As at {date}, {time}" (now, in the property time zone) and "Not a tax invoice".

### Info strip

**Bill to** stands on the left. The other cells print beside it, two to a row, each a small label with its value under it. A cell with no value is left out and the next one takes its place. There is no column setting.

The proforma joins its texts with commas, not with " · " (decided 2026-12-28, after a hotel found it crowded). `DocumentText` words them when the document is built: the ledger keeps its own text, and the invoices still print the dots.

| Cell      | Value                                                                                                                                                                                        |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Bill to   | The company (`company_id`), else the booker. With **Bill-to address** or **Company tax numbers** on, their lines print under the name (see below)                                            |
| Stay      | Earliest arrival to latest departure of the live units, and the nights between them. A [trip](#rules) prints the dates and nights of the whole trip                                          |
| Booked on | `created_at`, as a date in the property time zone                                                                                                                                            |
| Guest     | Only when a company pays: the main guest of the first room, then how many other guests are named ("Anna Weber +2 more"). A guest in two rooms counts once. Left out when no room has a guest |
| Booked by | In place of Guest, when a company pays and no room has a guest yet: the booker, who may be the company's own staff                                                                           |
| Your ref  | `external_reference` (the OTA booking number or the company reference), only when it is set                                                                                                  |

Two switches on the General tab, under **Bill to**, both default on and independent (decided 2026-12-02; the migration turns them on for existing properties too). `BillToLines` (`app/Services/Reservations/`) builds the lines; the event booking summary uses it for the event payer.

| Switch              | A company payer                                                             | A guest payer (the booker, or an event's guest payer)  |
| ------------------- | --------------------------------------------------------------------------- | ------------------------------------------------------ |
| Bill-to address     | `CompanyBillTo::addressLines()`, the same lines as the AR invoice           | `GuestBillTo::addressLines()` (`app/Services/Guests/`) |
| Company tax numbers | `CompanyBillTo::taxNumberLines()`: Registration no., TIN, SST no., when set | Nothing: a guest has no tax numbers                    |

With both on, the address comes first, then the tax numbers, as on the AR invoice. Each strip cell carries `lines` (`BookingSummaryDocument::$strip`), and the PDF prints them small under the value.

| Bill to    | Address lines                                                                                                                                                       |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A company  | `companies.billing_address_line1`, `billing_address_line2`, `billing_postal_code`, `billing_city`, `billing_state_code`, the country name of `billing_country_code` |
| The booker | `guests.address_line1`, `address_line2`, `postal_code`, `city`, `state`, the country name of `country_code`                                                         |

- Empty lines never print, and a country alone does not print.
- The print without prices shows the lines too: they are the payer's, not a price.

### Rooms

The posted rows come from the shared `FolioDocumentRows` (see [Line grouper](../02-property/05-printing-settings.md#line-grouper)); `BookingSummary` adds the Scheduled rows.

A table with one row per unit, every status, so the document always says what was booked (`BookingSummaryRoom`):

| Column | Value                                                                                                                                                                                                                                                                                            |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Date   | The unit's own dates                                                                                                                                                                                                                                                                             |
| Room   | Tonight's room or bed (the first night's before arrival, left out when none is assigned) and the room type. A Cancelled or NoShow unit ends with its status, "(No-show)". The rate plan prints small under it only at the Summary level and for a day use, where the charge lines do not name it |
| Guest  | The primary guest                                                                                                                                                                                                                                                                                |
| Pax    | The adults and children                                                                                                                                                                                                                                                                          |

### Charges

The rows below go through the shared [line grouper](../02-property/05-printing-settings.md#line-grouper) (`DocumentLines`), which the folio invoice and the AR invoice also use.

- **Rows.** Every charge line of every folio that is not Voided, plus the Scheduled rows. This is the same set the [folio tab](../13-folio/05-folio-page.md) shows, so Total equals the sum of the folios' Projected totals minus their payments.
- **Left out.** Payment lines, and a line together with its reversal (a pair nets to 0). A transfer is a reversal plus a copy, so a transferred charge shows once.
- **Grouped by unit**, through the line source (a child takes its parent's), with the room and the primary guest as the group heading. With one group only, the PDF prints them small under its first line instead. Lines with no unit come last under "Other charges". The [Details tab](#settings) switch **Room and guest on lines** turns the grouping off: then the rows are one list by date with a [Room column](../02-property/05-printing-settings.md#room-column) when the reservation has more than one unit.
- **Room nights.** At the **Standard** detail level (default), the room lines of one unit with the same description and amount collapse into one row, named by the rate plan: "Best flexible" with the date range, Qty 3 and Unit price 250.00. Inclusions and discounts collapse the same way. At **Detailed**, one row per night. At **Summary**, see [Detail level](#detail-level).
- **Taxes.** Tax lines are summed per tax in the [totals block](#totals-block) ("Service tax 8%", "Tourism tax"). With **Tax breakdown** off, one "Tax" total.
- **A Cancelled or NoShow unit** shows only when it has posted lines (its fee), with its status after the room name.
- **Total amount** is the sum of all charge, discount and tax rows. It prints in the totals block, with the currency.
- **No charge rows** (for example every unit a no-show under a Free policy): the section prints "No charges" and no totals block.

### Amount columns

Every printed proforma has the same layout: the PDF, the Excel file, the trip print, the event summary and the guest's copy from the stay link (decided 2026-12-29). Each line prints **Qty**, **Unit price** and **Total**, all before tax, and the [totals block](#totals-block) follows the lines. The folio invoice and the AR invoice keep their own layout.

| Column     | Value                                                                                                                                                                                                       |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Qty        | The nights of a room, the quantity of an add-on, or the guests of a package sold per guest. A package room with children has no single price per guest, so it prints its nights. Empty at the Summary level |
| Unit price | The line total divided by Qty, rounded to the cent. The line total stays exact: 3,510.19 for 2 prints 1,755.10                                                                                              |
| Total      | The charge without tax                                                                                                                                                                                      |

Nights of a package sold per guest merge into one row, also when the package price is split unevenly over them.

### Tax columns

The **Tax columns** switch (Details tab, default off) only adds the tax of each line (asked by Tanini, decided 2026-12-29). Total gives way to these four columns, and nothing else changes:

| Column          | Value                                                                        |
| --------------- | ---------------------------------------------------------------------------- |
| Total excl. SST | The charge without tax                                                       |
| Tax rate        | "8%", or "10% + 8%" for two taxes. Empty when the line has no percentage tax |
| SST             | The percentage taxes of the line                                             |
| Total incl. SST | The two together                                                             |

- A trip follows the switch of the lodge that prints it. An event summary never has the tax columns.
- **Any tax works.** The headings use the tax's own `code` (SST, VAT). With two or more percentage taxes on the lines they say "tax". With none, the tax columns do not print.
- **A flat tax**, such as tourism tax, prints only in the totals block.
- **The rate** is the tax's rate today, because the ledger keeps the amount and not the rate. It prints only when it explains the amount charged, so an old line never shows a wrong rate.
- **Discounts.** The ledger holds one tax for a charge after its discounts. Each discount row prints its share as a negative tax, and the charge row keeps the rest.

### Totals block

It prints Gross, each tax, the [rounding](../13-folio/10-rounding.md) when the folio has one, Total amount, Payment (paid and billed to a company) and Balance due or Credit, with the amount in words beside it in even lines. The Payments table still lists each payment, without the balance. A trip prints one charges table per lodge, then one block that adds them up.

With **Tax breakdown** on, an enabled tax that applies to a charge but was not charged (tourism tax for a Malaysian guest) prints 0.00. A tax left out for a missing nationality prints its note and no row. An event prints only the taxes charged.

`DocumentTaxRows` reads the taxes, `DocumentLineTaxes` works out each line, `DocumentAmountColumns` names the columns and `DocumentTotals` holds the block (`app/Services/Folio/`). They run only `forPrint`, so the reservation page, which reads the same summary for its money, runs no extra query. The guest's copy passes `withNotes: false`: it has no bank accounts and no tax notes.

### One page

The proforma is set tighter than the other documents (`pdf.partials.proforma-styles`), so a normal booking fits one page in every text size and table style. A booking with many rooms, charges or payments, or a long policy, still takes more pages.

### How the rows are built

`BookingSummary` builds the grouper's `DocumentRow`s itself. It does not reuse `FolioStatement`: that service serves the folio tab (one selected folio, actions, permissions) and its rows carry no quantity, reversal link or nightly flag.

| Source         | How                                                                                                                                                  | Nightly                                                                      |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Posted lines   | Every line of the folios that are not Voided, in one query. The unit comes from `LineSourceUnits`; a child line takes its parent's unit.             | Unit night source: yes. Add-on: by its `ChargingUnit`. Reservation unit: no. |
| Scheduled rows | `ScheduledFolioRows::forReservation()`, the rows the folio tab shows. Each block carries its unit id.                                                | Key `night:`: yes. Key `addon:`: by the add-on's `ChargingUnit`.             |
| Facility rows  | `ScheduledFolioRows::forFacilityBookings()` for the Open folios, the same as the folio tab. A booked facility shows before the night audit posts it. | No.                                                                          |

- A child line (discount, tax) takes its parent's nightly flag.
- A facility booking has no unit, so it prints under **Other charges**, before and after it is posted.
- **Room label** (`DocumentRow::$room`): tonight's room number, else the first night's before arrival, else the room type name (room types have no code). The group heading is "Room 103, Tan Wei Ming".
- A posted night and Scheduled nights with the same description and price merge into one row, for example one posted and two to come print "Best flexible" with Qty 3 and Unit price 250.00.

- **Tax waivers**: under the charges, one small note per waived tax of the reservation's units, "Tourism tax paid by Trip.com (ref 1128000012345678)." Only `forPrint` with prices reads them, so the reservation page runs no extra query ([Tax waivers](../06-catalogues/03-taxes.md#tax-waivers)).
- **Guest nationality missing**: the taxes for foreign guests only are left out of the charges and the Total, and every other tax prints. One small note per tax left out: "Tourism tax not included: guest nationality missing." ([Missing nationality](../06-catalogues/03-taxes.md#missing-nationality)). The PDF, the Excel and the event summary print it.
- **Trip**: the PDF prints the tax notes of every stay once, under the totals block.

### Payments

- Every payment line of the folios that are not Voided, net of refunds (a refund is its own row): date, receipt number, method and amount in brackets.
- A city ledger line (`DIRECT_BILL`) prints as "Billed to {company}, invoice {number}" and counts against the balance. The invoice is the AR invoice with that `folio_id` (credit notes left out).
- The receipt number and the method come from the line's `payments` row.
- No payments: the section is left out. It never prints "Total payments 0.00".
- No charge rows and no payments: Balance due is left out too. With payments but no charges (a deposit held on a free no-show), Balance due prints as a Credit, so the refund owed shows.
- **Balance due** prints in the totals block. With payments and no charges there is no block, so it closes the Payments table. It is Total minus payments minus amounts billed to the company. It can be below 0 ("Credit").
- Paid and billed to company match what `ReservationDirectory` computes for the reservations list, and so does the balance once nothing is Scheduled (the list balance counts posted lines only; Balance due also counts the Scheduled rows). The tests compare them, so the list, this document and the summary card cannot drift apart.

### Footer blocks

- **Cancellation policy**: the `CANCEL` and `NO_SHOW` [room revenue policy](../06-catalogues/06-room-revenue.md#policies) texts in `property_settings.default_locale` (`text_ms` for Malay, else `text_en`; an empty Malay text falls back to English). Left out when the General tab switch is off or both texts are empty.
- **Payment details** (when its General tab switch is on): the available [bank accounts](../06-catalogues/07-bank-accounts.md), one per line (bank, account name, number, SWIFT when set), then the **Payment notes** text from Settings › Print configuration › General, through the `pdf.partials.payment-details` partial. Left out when both are empty. `BookingSummary::for(..., forPrint: true)` reads the accounts, so the reservation page, which reads the same summary for its money, runs no extra query.
- **Amount in words** beside the totals block, when the switch is on.
- The property `footer_text` on every page, as on every PDF.

### Excel layout

One sheet, named after the reference. It looks like the PDF and still works as a sheet: amounts are number cells with two decimals, each table cell holds one value, and no cell is merged, so finance can add up, filter and copy the columns.

| Rows       | Content                                                                                                                                                                                                                                                                                                                                                                                       |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Letterhead | Left: the logo (over its own three rows, at most 96 × 64 px), then the property name, registered name, address, contact and registration lines of the [print settings](../02-property/05-printing-settings.md). Right, in the last column: the title, the reference, "As at {date}, {time}", "Not a tax invoice" and the stamp (CANCELLED, NO-SHOW) when there is one. A strong rule under it |
| Info strip | One row per cell: the label, then the value. The Bill to lines go one per row under the value                                                                                                                                                                                                                                                                                                 |
| Rooms      | One table row per unit, as on the PDF, in the first four columns                                                                                                                                                                                                                                                                                                                              |
| Charges    | Date · Group · Room · Description · Qty · Unit price · Total (bold headings). Group shows only with group headings, Room only when the PDF shows it. "No charges" when there are none                                                                                                                                                                                                         |
| Totals     | The [totals block](#totals-block): Gross, each tax, **Total amount**, Payment and **Balance due** or **Credit**, each with the currency, in the last column                                                                                                                                                                                                                                   |
| Payments   | Date · Receipt · Payment · Amount. A payment is negative and a refund positive, as in the ledger, where the PDF prints brackets. With no Group or Room column, Receipt comes after Payment                                                                                                                                                                                                    |
| Balance    | Only with payments and no charges: **Balance due** or **Credit** after the payments. Then the amount in words                                                                                                                                                                                                                                                                                 |
| Below      | The cancellation policy, the payment details and the footer text, each only when the PDF prints it                                                                                                                                                                                                                                                                                            |

- **Looks like the PDF, logo included** (decided 2026-12-17, after a hotel asked; it replaces the first version, which left out the guest parts). Two things differ on purpose, to keep the columns usable: the info strip is stacked, and the group heading is a Group column.
- **Formatted like the Lined PDF**, whatever table style the property picked: the tables are outlined with a thin grey border, their headings are bold on light grey, and Total and Balance due have a strong black rule on top. Excel's own grid lines are hidden. The font is Calibri.
- With [Tax columns](#tax-columns) on, Total gives way to Total excl. SST, Tax rate, SST and Total incl. SST.
- Each column is as wide as its longest table text, from 10 to 50 characters; Description is at least 36. A long text (policy, payment details) takes one row per line, so it stays inside the width of the tables.
- It prints on A4 portrait, one page wide.
- Dates carry the year ("10–12 Oct 2026"), because a sheet can be read long after.
- Always with prices.
- It holds this reservation only, also when the reservation is in a [trip](#rules), where the PDF prints the whole trip.
- Text never becomes a formula: hotel or guest text that starts with "=" stays text.
- An [event](../33-facilities/03-events-and-event-folios.md#booking-summary) downloads the same Excel, with the event number as the reference.

## Rules

- **Empty values never print.** No "-", no "0.00" payment line, no country-only address, no empty cell.
- **Prices for the guest.** A reservation with a `company_id` offers a second print, **without prices**: the same document with the Charges, Payments, Balance due, amount in words and Payment details left out. The header, the info strip, Rooms and the cancellation policy stay. Rooms leaves out the rate plan, because its name can name a negotiated rate ("Room Only –20% (Acme only)"). A negotiated company rate is never handed to the guest by mistake. The registration card has its own rule, by booking source: [Hiding prices](../16-registration/01-card-fields.md#hiding-prices).
- **Outcome stamp** under "Not a tax invoice": CANCELLED when the reservation is Cancelled, NO-SHOW when every unit is NoShow. A mixed reservation gets no stamp; each unit shows its own status in Rooms. Either way it prints the fees and payments it holds.
- **Totals differ from the money strip.** The [money strip](06-reservation-page.md#money-strip) shows **Room total** (room nights only, without tax and add-ons, labelled so). The booking summary Total includes everything that will be charged, and the reservation page [summary card](06-reservation-page.md#summary-card) shows the same Total from `BookingSummary`. This is the wastays lesson: a summary that missed extra charges showed a false credit.
- **Currency** is the property currency, printed in the Amount headings. The Excel keeps it in the Total and Balance due labels.
- **A trip prints whole.** A reservation in a [trip](../09-packages/04-cross-property-packages.md#trip-documents) with another live stay or a third-party hotel prints one **Your trip** table in place of Rooms: a part per stay in date order (dates, lodge, reference or confirmation number, "Included in the package price" for a partner stay, then its rooms with guest and pax). **Charges** follows, with one table per lodge that has charges, then one [totals block](#totals-block) for the whole trip and the payments of every lodge. A partner stay with only 0.00 lines prints no charges (`TripSummary`, from each stay's own `BookingSummary`). Printed without prices, it leaves out every amount at every lodge.

## Settings

Planned on 2026-12-02 (branch `feat/document-settings`). **Booking summary** is a Settings sidebar item in the **Documents** group (`settings.manage`). Before, its switches were shared with the invoices on the Printing › Documents tab. Two tabs with their own URLs:

| Tab     | URL                                  | Content                                                                             |
| ------- | ------------------------------------ | ----------------------------------------------------------------------------------- |
| General | `/p/{code}/settings/booking-summary` | Title, Bill to (address, company tax numbers), Cancellation policy, Payment details |
| Details | `…/booking-summary/details`          | Detail level, Room and guest on lines, Tax breakdown, Tax columns, Amount in words  |

```
┌ General ─────────────────────────────────────┬ Preview (rail) ─────────┐
│ Title                                        │ PROFORMA INVOICE        │
│ ( ) Booking summary                          │ Not a tax invoice       │
│ (•) Proforma invoice                         │ BILL TO                 │
│ ( ) Reservation summary                      │ Tan Wei Ming            │
│ "Not a tax invoice" always prints.           │ 12 Jalan Bunga, 88000   │
│ ● Bill-to address                            │ Kota Kinabalu, Malaysia │
│ ● Cancellation policy                        │ …                       │
│ ○ Payment details                            │ [Open sample PDF ↗]     │
└──────────────────────────────────────────────┴─────────────────────────┘
┌ Details ─────────────────────────────────────┬ Preview (rail) ─────────┐
│ Detail level                                 │ Room 103 · Tan Wei Ming │
│ ┌ Summary ( )┐ ┌ Standard (•)┐ ┌ Detailed ( )┐│  Room, 3 nights  750.00 │
│ │ one row per│ │ nights      │ │ one row per ││  Island trip     360.00 │
│ │ room       │ │ merged      │ │ night       ││  Service tax 8%  144.00 │
│ └────────────┘ └─────────────┘ └─────────────┘│  Total MYR     2,004.00 │
│ ● Room and guest on lines                    │                         │
│ ● Tax breakdown                              │                         │
│ ○ Tax columns                                │                         │
│ ○ Amount in words                            │                         │
└──────────────────────────────────────────────┴─────────────────────────┘
```

- Routes (`settings.manage`, `BookingSummarySettingsController`): `settings.booking-summary.general` and `.details` (GET), `.update` (PUT, each tab sends only its own switches, so every field is `sometimes`), `.sample` (the sample PDF). `UpdateBookingSummarySettings` logs `booking_summary_settings.updated` with the changed fields. The sidebar item is Settings › Documents › Booking summary.
- The [event booking summary](../33-facilities/03-events-and-event-folios.md#booking-summary) is the same document, so it reads these settings too.
- The Title is three radio cards (`BookingSummaryTitle::options()`, label and description), at the top of the General tab. Every change saves by itself (`use-auto-save`), as on the Print configuration page. Built: `booking_summary_settings.title` with a CHECK on the three values.
- **Where the title shows** (decided 2026-12-02): the PDF header and page title, the PDF file name (`BookingSummaryTitle::fileName()`: `proforma-invoice-WA1-0142.pdf`), the staff print menu on the reservation and event pages (**Print proforma invoice**, from the `bookingSummaryTitle` page prop), the guest's [concierge documents](../30-concierge/01-overview.md) list, the settings preview and the sample PDF. The settings page name and the sidebar item stay "Booking summary": they name the feature.
- **Payment details** is a new switch, default on. It still prints only when there is an account or a Payment notes text, so existing summaries do not change. The bank accounts stay in Settings › Bank accounts and the Payment notes text moves to Print configuration › General.
- **Room and guest on lines** is disabled at the Summary level, which always prints one row per room.

### Data model

```
booking_summary_settings      one row per property
  id, property_id (unique FK)
  title                     BookingSummaryTitle, default proforma_invoice
  detail_level              DocumentDetailLevel, default standard
  show_unit_on_lines        bool, default true
  tax_breakdown             bool, default true
  show_tax_columns          bool, default false
  show_amount_in_words      bool, default false
  show_bill_to_address      bool, default true
  show_company_tax_numbers  bool, default true
  show_cancellation_policy  bool, default true
  show_payment_details      bool, default true
  timestamps
```

- **Built so far** (`feat(settings): split document settings into their own pages`): the table with `show_unit_on_lines`, `nightly_breakdown`, `tax_breakdown`, `show_amount_in_words`, `show_cancellation_policy` and `show_payment_details`, all copied from `print_settings` by the migration (`show_payment_details` on for everyone). `title` came with the title item, `show_bill_to_address` and `show_company_tax_numbers` with the bill-to item, and `detail_level` with its item, which drops `nightly_breakdown`.
- `BookingSummaryTitle`: BookingSummary, ProformaInvoice, ReservationSummary, with `label()`.
- `DocumentDetailLevel`: Summary, Standard, Detailed, with `label()` and `description()`.
- A migration created the row for every property from its `print_settings`, and the detail level migration set `detail_level` to Detailed where `nightly_breakdown` was on, else Standard, then dropped `nightly_breakdown`. So every booking summary prints as before. `detail_level` has a CHECK on the three values. `SeedPropertyDefaults` and `PropertyFactory` create it.
- `show_cancellation_policy` leaves `print_settings`: only the booking summary used it.

### Detail level

The grouper reads a `DocumentLineOptions` (unit on lines, nightly breakdown, tax breakdown, one row per unit) instead of `PrintSetting`, so the booking summary and the invoices can pass different options.

| Level             | Charge rows                                                                                                                                           |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Summary           | One row per unit: "Room 103, Deluxe King, 3 nights" with its date range and the sum of its charges and discounts, before tax. "Other charges" one row |
| Standard, default | Grouped by unit, equal room nights merged into one row (Qty 3), every other charge its own row                                                        |
| Detailed          | Grouped by unit, one row per night                                                                                                                    |

- The taxes print in the totals block at every level, per tax or as one "Tax" total by **Tax breakdown**.
- Total and Balance due are the same at every level: only the rows change.
- Built 2026-12-03. The Details tab shows the three levels as radio cards (`DocumentDetailLevel::options()`), like the Title cards. **Room and guest on lines** is disabled at Summary, and its saved value stays.
- **Summary row text**: the room (when one is assigned) and the room type, then the nights, for example "Room 103, Deluxe King, 3 nights", or "Deluxe King, 3 nights" before a room is assigned. Two units of one type stay apart this way. A unit that is not live keeps its status, for example "Deluxe King (Cancelled)". The nights are the unit's nightly dates; a unit with none (a fee only) prints no nights.
- **Other charges** prints only when a line has no unit. It has no nights.
- `DocumentLineOptions::forBookingSummary()` maps the level: Summary sets `oneRowPerUnit`, Detailed sets `nightlyBreakdown`. `FolioDocumentRows::places()` adds the `summary` text, which reaches the grouper as `DocumentRow::$unitSummary`.
- **Events**: an event has no units, so Summary would print one Other charges row. The [event booking summary](../33-facilities/03-events-and-event-folios.md#booking-summary) prints as Standard at Summary (`DocumentLineOptions::forEventBookingSummary()`); Detailed still breaks down nightly lines.

## Route and entry

| Item  | Value                                                                                                                                                                                                                                                                                                                                                               |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Route | `GET /p/{code}/reservations/{reservation}/booking-summary` (`reservations.booking-summary`, `BookingSummaryController::pdf`), `?prices=0` for the print without prices (only for a reservation with a company; otherwise ignored). `GET .../booking-summary/excel` (`reservations.booking-summary.excel`, `BookingSummaryController::excel`) for the Excel download |
| PDF   | Streams inline as `{title}-{reference}.pdf` (for example `proforma-invoice-WA1-0142.pdf`) through `PrintedPdf`, view `resources/views/pdf/booking-summary.blade.php`                                                                                                                                                                                                |
| Excel | Downloads as `{title}-{reference}.xlsx` (for example `proforma-invoice-WA1-0142.xlsx`), written by `BookingSummarySpreadsheet`                                                                                                                                                                                                                                      |
| Menu  | **⋯ More** on the reservation page: a **{title} ›** submenu ("Proforma invoice ›" by default) with **Print**, **Print without prices** when the reservation has a company, and **Download Excel**. The prints open the PDF in a new tab. Shown on closed reservations too, and to a user who can view but not manage reservations                                   |

## Tests

- Total equals the sum of the Projected totals of the folios that are not Voided plus their payments, and Balance due equals Total minus payments minus billed to company, for a single room, a MasterPays group, a group with a third-party folio and a reservation with a transferred charge.
- Paid and billed to company match `ReservationDirectory`, and the balance does once nothing is Scheduled.
- A posted night and Scheduled nights at the same price merge. The Room column shows for two units and hides for one.
- `?prices=0` is ignored without a company. Your ref is left out when empty. The Malay policy text falls back to English.
- A reversed line and its reversal are both left out. A Cancelled unit with a fee shows the fee.
- Every unit a no-show with no fee: NO-SHOW stamp, both units in Rooms with "No-show", "No charges", no Total and no Balance due. The same with a payment held: Balance due as a Credit.
- Without prices prints no amounts.
- A reservation of another property is a 404. A user without `reservations.view` is a 403. The same for the Excel download.
- The Excel holds the logo, the property details, the title, "Not a tax invoice", the rooms, the policy, the payment details, the charges, the Total, the payments and the Balance due of the summary. A description that starts with "=" is written as text, never a formula.

## Later

- **Binding quote**: a quote number and a stored snapshot, only when a hotel needs to prove what was offered.
- **Agent payment schedule** (wastays prints one): estatell has no payment schedule yet.
