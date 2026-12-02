# Confirmation letter

Planned on 2026-12-02. Built on 2026-12-03. Branch `feat/document-settings`.

## Purpose

A printable letter that confirms a stay to the guest: the greeting, the stay, the rooms, what is included, the deposit and the hotel's own words. Hotels send it after booking and before arrival.

It is not the [booking summary](08-booking-summary.md). The booking summary is about money (every charge, payment and balance) for companies and agents. The letter is about the stay, for the guest. Neither is a tax invoice.

## Decisions

| Decision      | Rule                                                                                                                                                                                      |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Customization | Like the [registration card](../16-registration/01-card-fields.md): a Layout tab (which blocks show, in what order) and a Letters tab (text templates with versions, languages, presets). |
| Text engine   | The terms engine, not a second one. `terms_documents` gets a `kind`. See [Terms documents](../16-registration/02-terms-documents-and-presets.md#kinds).                                   |
| Per room type | Yes, like terms. `room_types.letter_document_id`, else the property default letter.                                                                                                       |
| Number        | None, like the booking summary. The reservation `reference` identifies it.                                                                                                                |
| Stored        | Nothing. A read-only GET. No snapshot, no activity log.                                                                                                                                   |
| Look          | The [Printing](../02-property/05-printing-settings.md) look: letterhead, font, size, footer.                                                                                              |
| Email         | Later. The first version prints only.                                                                                                                                                     |

## Content

```
┌──────────────────────────────────────────────────────────────────────┐
│ [LOGO] Sandbay Resort                        Booking confirmation    │
│ Lot 12, Jalan Pantai, Kota Kinabalu          WA1-0142                │
│                                              2 Dec 2026              │
├──────────────────────────────────────────────────────────────────────┤
│ Tan Wei Ming                                                         │
│ 12 Jalan Bunga, 88000 Kota Kinabalu, Malaysia                        │
│                                                                      │
│ Dear Tan Wei Ming,                                  ← letter text    │
│ Thank you for choosing Sandbay Resort. We are pleased to confirm     │
│ your stay.                                                           │
│ ┌ Your booking ─────────────────────────────────────────────────┐    │
│ │ Arrival   Sat 12 Oct 2026, from 15:00                         │    │
│ │ Departure Tue 15 Oct 2026, by 12:00 · 3 nights                │    │
│ │ Rooms     Deluxe King · 2 adults · Breakfast included         │    │
│ │           Deluxe Twin · 2 adults · Breakfast included         │    │
│ │ Total     MYR 2,004.00   Deposit paid  MYR 500.00             │    │
│ └───────────────────────────────────────────────────────────────┘    │
│ Our boat leaves the jetty at 14:00. Please arrive by 13:30.          │
│ We look forward to welcoming you.                   ← letter text    │
│ Front Office Team                                                    │
├──────────────────────────────────────────────────────────────────────┤
│ Cancellation policy                                                  │
│ Free cancellation until 2 days before arrival. …                     │
│ Payment details                                                      │
│ Maybank · Sandbay Resort Sdn Bhd · 5141 2233 4455                    │
└──────────────────────────────────────────────────────────────────────┘
```

- **Header**: the letterhead. Its right slot holds the title (Layout tab), the reservation `reference` and today's date in the property time zone.
- **Recipient**: the booker's name and address (`guests.address_line1` … `country_code`). Empty lines never print.
- **Letter text**: the published letter version, placeholders filled. The `{{booking_details}}` line marks where the **Your booking** box goes. Without that line, the box prints after the text.
- **Your booking**: the visible blocks, in the Layout tab order.
- **Footer blocks**: the cancellation policy and the payment details, when visible.
- **Without a published letter**: the Your booking box prints alone.

## Blocks

`ConfirmationLetterBlock` (enum), with `label()`, `defaultVisible()` and `isLocked()`.

| Block              | Prints                                                                                  | Default | Locked |
| ------------------ | --------------------------------------------------------------------------------------- | ------- | ------ |
| Recipient          | The booker's name and address                                                           | Shown   | –      |
| StayDates          | Arrival and departure with weekday, and the nights                                      | Shown   | Shown  |
| CheckInOutTimes    | "from 15:00" and "by 12:00" after the dates (`property_settings.check_in_time` / out)   | Shown   | –      |
| Rooms              | One line per live unit: room type, guest count, primary guest                           | Shown   | –      |
| RatePlan           | The rate plan name on each room line                                                    | Hidden  | –      |
| Inclusions         | The rate plan's inclusions by charge item name on each room line ("Breakfast included") | Shown   | –      |
| ExternalReference  | "Your ref" with `external_reference`, when set                                          | Shown   | –      |
| TotalPrice         | The booking summary Total                                                               | Shown   | –      |
| DepositPaid        | Payments so far, net of refunds                                                         | Shown   | –      |
| BalanceDue         | The booking summary Balance due                                                         | Hidden  | –      |
| CancellationPolicy | The `CANCEL` and `NO_SHOW` policy texts in the letter's language                        | Shown   | –      |
| PaymentDetails     | The bank accounts and the Payment notes text                                            | Hidden  | –      |

- The figures come from `BookingSummary::for()`, so the letter, the booking summary and the reservation page cannot disagree. Deposit paid is its `paid`.
- A child block (CheckInOutTimes, RatePlan, Inclusions) adds to its parent's line, so it prints only when the parent does.
- **Prices are hidden for a company booking**: a reservation with a `company_id` prints no RatePlan, TotalPrice, DepositPaid, BalanceDue or PaymentDetails, whatever the Layout says. This is the [registration card rule](../16-registration/01-card-fields.md#booking-summary): a negotiated rate never reaches the guest.
- Cancelled and NoShow units are left out. A reservation with no live unit has no letter (see [Route and entry](#route-and-entry)).
- Empty values never print.

## Data model

```
confirmation_letter_settings   one row per property
  id, property_id (unique FK)
  title              ConfirmationLetterTitle, default booking_confirmation
  timestamps

confirmation_letter_blocks     one row per block per property, always all 12
  id, property_id, block (ConfirmationLetterBlock), visible (bool), position
  unique (property_id, block)

room_types.letter_document_id  nullable FK to terms_documents, null on delete
```

- `ConfirmationLetterTitle`: BookingConfirmation ("Booking confirmation"), ConfirmationLetter ("Confirmation letter"), ReservationConfirmation ("Reservation confirmation").
- `SeedConfirmationLetterLayout` creates the settings row and the 12 block rows, and adds a missing block at the end. `SeedConfirmationLetter` runs it, then creates the "Standard" letter document from the property type's preset. A back-fill migration runs it for existing properties. `PropertyFactory` runs only the layout seeder in tests.
- The letter documents and versions live in `terms_documents` and `registration_card_terms` with `kind = confirmation_letter`. See [Kinds](../16-registration/02-terms-documents-and-presets.md#kinds).

## Letter resolution

`ConfirmationLetterResolver::resolve($property, $reservation, $requestedLocale)`, like `RegistrationTermsResolver`. `locales()` gives the reservation page its menu languages without loading the text:

1. **Document**: when every live unit's room type points to the same letter document, that one. Otherwise the property default letter.
2. **Locale**: the requested locale, else the booker's `preferred_locale`, else `property_settings.default_locale`, each only if the document has a published version in it, else the first available.
3. **Version**: the latest published version for that document and locale.

The block labels ("Arrival", "Your booking") print in the same locale. `ConfirmationLetterPdf` sets the app locale to the letter's while it builds and draws the letter, then puts it back. The cancellation policy uses `CancellationPolicyTexts` in that locale (the booking summary uses the same class with the property default).

## Placeholders

Letters use the terms placeholders plus their own. `TermsPlaceholder::forKind()` returns the allowed set, and the Form Request rejects any other.

| Placeholder           | Source                                          |
| --------------------- | ----------------------------------------------- |
| `{{guest_name}}`      | The booker's full name                          |
| `{{reference}}`       | `reservations.reference`                        |
| `{{arrival_date}}`    | Earliest arrival, long date in the locale       |
| `{{departure_date}}`  | Latest departure, long date in the locale       |
| `{{nights}}`          | Nights between them                             |
| `{{booking_details}}` | Not text: marks where the Your booking box goes |

`{{property_name}}`, `{{check_in_time}}` and `{{check_out_time}}` work as in terms. A letter has no tick-box items: the Form Request rejects `- [ ]` lines.

## Presets

Markdown files in `resources/letters/{preset}/{locale}.md`, with the same `TermsPreset` cases and versioning as terms. Each preset ships in English and Bahasa Malaysia: a greeting, `{{booking_details}}`, what to expect on arrival for that property type (boat transfer for Resort, lockers for Hostel, access cards for ServicedApartment and Homestay), and a sign-off. The Bahasa Malaysia text is a first draft and needs a native reader before real use.

## Settings UI

**Confirmation letter** is a Settings sidebar item in the **Documents** group (`settings.manage`). Two tabs with their own URLs, built like the registration card tabs:

- **Built so far (2026-12-03):** the Layout tab and the Letters tab. The sidebar item opens Layout. The sample PDF comes with printing the letter.
- `TermsDocumentController` (abstract) holds the list and editor routes of both kinds. `RegistrationTermsController` and `ConfirmationLetterLettersController` name the kind, the route names and the editor page.
- On the frontend, `terms-document-kinds.ts` gives each kind its routes and words.
- The list, the editor and `TermsDocumentPage` take the kind from the data.

| Tab     | URL                                      | Content                                                      |
| ------- | ---------------------------------------- | ------------------------------------------------------------ |
| Layout  | `/p/{code}/settings/confirmation-letter` | Title cards, the blocks table, live preview in the rail      |
| Letters | `…/confirmation-letter/letters`          | The letter documents list; each opens the shared editor page |

```
┌ Layout ──────────────────────────────────────┬ Preview (rail) ──────────┐
│ Title  (●) Booking confirmation  ( ) …       │ Booking confirmation     │
│                                              │ WA1-0142 · 2 Dec 2026    │
│ Visibility │ Block                 │ Order   │ Tan Wei Ming             │
│ ●          │ Recipient             │ ↑ ↓     │ Dear Tan Wei Ming, …     │
│ ● (locked) │ Stay dates            │ ↑ ↓     │ ┌ Your booking ───────┐  │
│ ●          │ Check-in/out times    │ ↑ ↓     │ │ Arrival  Sat 12 Oct │  │
│ ●          │ Rooms                 │ ↑ ↓     │ │ Rooms    Deluxe King│  │
│ ○          │ Rate plan             │ ↑ ↓     │ └─────────────────────┘  │
│ …                                            │ [Open sample PDF ↗]      │
└──────────────────────────────────────────────┴──────────────────────────┘
```

- The title is three radio cards (`ChoiceCards`), as on Booking summary › General.
- The table follows the registration card Layout table: Visibility switch first, then the block name, then up and down arrows. A locked block shows its switch disabled with the reason. A price block says "Hidden for company bookings" in its description.
- The rows sit under three section rows: Above the letter (Recipient), Your booking box, and After the letter (Cancellation policy, Payment details). A block moves only inside its section (`ConfirmationLetterSection`).
- A block that adds to another block's line has a `parent()`: Check-in and check-out times on Stay dates, and Rate plan and Inclusions on Rooms. It shows indented under its parent with no arrows, and moves with it.
- Every change saves by itself 300 ms after the last click (`use-auto-save`). One `PUT /settings/confirmation-letter` sends the title, every block's visibility and the order. `SaveConfirmationLetterLayout` refuses, without writing, a hidden Stay dates, a block out of its section, or a child away from its parent. A CHECK in the database also keeps Stay dates visible.
- The Letters tab is the terms documents list and editor with `kind = confirmation_letter`: the same table, **New letter** dialog, language tabs, Publish in the Save bar, Version history and Delete. The editor preview draws the Your booking box with sample data where `{{booking_details}}` is.
- The room type form shows a **Confirmation letter** Select only when a second letter document exists, like its Terms document Select.

## Route and entry

| Item     | Value                                                                                                                                                                                                                                                   |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Route    | `GET /p/{code}/reservations/{reservation}/confirmation-letter` (`reservations.confirmation-letter`, `ConfirmationLetterController`), `?locale=` to pick the language                                                                                    |
| PDF      | Inline, named after the title in the letter's language (`booking-confirmation-{reference}.pdf`), through `PrintedPdf`, view `resources/views/pdf/confirmation-letter.blade.php`                                                                         |
| Menu     | **⋯ More** on the reservation page: **Print confirmation letter**. When the letter has more than one published language, it is a submenu of the languages, the resolved one first                                                                       |
| Access   | `reservations.view`. Hidden, and the route a 404, when no unit is live (every unit Cancelled or NoShow): the booking summary is the record then                                                                                                         |
| Settings | `settings.confirmation-letter.layout` (GET) and `.update` (PUT), `.letters` and the letter documents routes, all `settings.manage`. `settings.confirmation-letter.sample` (`?locale=`) opens a sample PDF with the sample booking of the Layout preview |

## Tests

- The blocks follow the Layout order and visibility; StayDates cannot be hidden.
- A company reservation prints no price block even when they are visible.
- Resolution: a shared room type letter wins; mixed room types fall back to the default; the locale falls back as listed.
- `{{booking_details}}` places the box; without it the box follows the text. An unknown placeholder or a `- [ ]` line is refused on publish.
- A reservation of another property is a 404. A user without `reservations.view` is a 403.

## Later

- **Email to guest**: send the PDF from the reservation page, in the letter's language.
- **Send on booking**: an automatic send for direct bookings, as a guest email setting.
