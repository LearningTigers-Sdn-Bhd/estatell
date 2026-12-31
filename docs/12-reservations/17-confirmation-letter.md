# Confirmation letter

Planned on 2026-12-02. Built on 2026-12-03. The [preview sheet](#preview-sheet) was planned on 2026-12-03. Branch `feat/document-settings`.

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
| Stored        | Only staff edits for one booking: the text and two switches, per reservation and language (`reservation_confirmation_letters`). No PDF snapshot, no number.                               |
| Edit          | In the [preview sheet](#preview-sheet) before printing. Edits stay with the booking until **Reset to template**. **Save as new letter** turns them into a letter template.                |
| Look          | The [Print configuration](../02-property/05-printing-settings.md) look: letterhead, font, size, footer.                                                                                   |
| Email         | Later. The first version prints only.                                                                                                                                                     |

## Content

```
┌──────────────────────────────────────────────────────────────────────┐
│ [LOGO] Sandbay Resort                        Confirmation letter     │
│ Lot 12, Jalan Pantai, Kota Kinabalu          WA1-0142                │
│                                              2 December 2026         │
├──────────────────────────────────────────────────────────────────────┤
│ Tan Wei Ming                                                         │
│ 12 Jalan Bunga, 88000 Kota Kinabalu, Malaysia                        │
│                                                                      │
│ Dear Tan Wei Ming,                                  ← letter text    │
│ Thank you for choosing Sandbay Resort. We are pleased to confirm     │
│ your stay.                                                           │
│                                                                      │
│ Your booking                                                         │
│ Arrival        : Monday, 12 October 2026, from 15:00                 │
│ Departure      : Thursday, 15 October 2026, by 12:00                 │
│ Length of stay : 3 nights                                            │
│ Rooms          : Deluxe King, 2 adults (Tan Wei Ming)                │
│                  Deluxe Twin, 2 adults (Lee Mei Ling)                │
│ Included       : Breakfast                                           │
│ Total          : MYR 2,004.00                                        │
│ Deposit paid   : MYR 500.00                                          │
│                                                                      │
│ Our boat leaves the jetty at 14:00. Please arrive by 13:30.          │
│ We look forward to welcoming you.                   ← letter text    │
│ Front Office Team                                                    │
├──────────────────────────────────────────────────────────────────────┤
│ Cancellation policy                                                  │
│ Free cancellation until 2 days before arrival. …                     │
│ Payment details                                                      │
│ Maybank, Sandbay Resort Sdn Bhd, 5141 2233 4455                      │
└──────────────────────────────────────────────────────────────────────┘
```

- **Header**: the letterhead. Its right slot holds the title (Layout tab), the reservation `reference` and today's date in the property time zone.
- **Recipient**: the booker's name and address (`guests.address_line1` … `country_code`). Empty lines never print.
- **Letter text**: the reservation's edited text when it has one in this language, else the published letter version, placeholders filled. The `{{booking_details}}` line marks where the **Your booking** details go. Without that line, they print after the text.
- **Your booking**: the visible blocks, in the Layout tab order, as plain "label : value" lines. No border and no table. The letter uses no middle dots, because they are too informal: bank accounts and the day use length use commas here (`BankAccountLines::for($property, ', ')`). The booking summary and the invoices keep their dots.
- **Footer blocks**: the cancellation policy and the payment details, when visible.
- **Without a published letter**: the Your booking details print alone.

## Blocks

`ConfirmationLetterBlock` (enum), with `label()`, `defaultVisible()` and `isLocked()`.

| Block              | Prints                                                                                                                                                                                                                                                                | Default | Locked |
| ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- | ------ |
| Recipient          | The booker's name and address                                                                                                                                                                                                                                         | Shown   | –      |
| StayDates          | Arrival and departure with the weekday, and Length of stay (the nights, or the day use length) on its own line                                                                                                                                                        | Shown   | Shown  |
| CheckInOutTimes    | "from 15:00" and "by 12:00" after the dates (`property_settings.check_in_time` / out)                                                                                                                                                                                 | Shown   | –      |
| Rooms              | One line per live unit: room type, guest count, and its dates when they differ from the booking's                                                                                                                                                                     | Shown   | –      |
| MainGuest          | The unit's primary guest in brackets after the guest count                                                                                                                                                                                                            | Shown   | –      |
| RatePlan           | "Rate plan" on its own line when every unit has the same one, else on each room line                                                                                                                                                                                  | Hidden  | –      |
| Inclusions         | "Included" with the rate plan's charge item names on its own line when every unit has the same, else on each room line ("Breakfast included")                                                                                                                         | Shown   | –      |
| ExternalReference  | "Your ref" with `external_reference`, when set                                                                                                                                                                                                                        | Shown   | –      |
| Itinerary          | "Your trip": one line per stay of the reservation's [trip](../09-packages/04-cross-property-packages.md#trip-documents) (lodge, dates, nights, reference or hotel confirmation number, price or "in the package"). Only for a reservation in a trip with another stay | Shown   | –      |
| TotalPrice         | The booking summary Total                                                                                                                                                                                                                                             | Shown   | –      |
| DepositPaid        | Payments so far, net of refunds                                                                                                                                                                                                                                       | Shown   | –      |
| BalanceDue         | The booking summary Balance due                                                                                                                                                                                                                                       | Hidden  | –      |
| CancellationPolicy | The `CANCEL` and `NO_SHOW` policy texts in the letter's language                                                                                                                                                                                                      | Shown   | –      |
| PaymentDetails     | The bank accounts and the Payment notes text                                                                                                                                                                                                                          | Hidden  | –      |

- The figures come from `BookingSummary::for()`, so the letter, the booking summary and the reservation page cannot disagree. Deposit paid is its `paid`.
- A child block (CheckInOutTimes, MainGuest, RatePlan, Inclusions) prints with its parent, right after it, and only when the parent does.
- **Prices are hidden for a company booking**: a reservation with a `company_id` prints no RatePlan, TotalPrice, DepositPaid, BalanceDue or PaymentDetails, whatever the Layout says. A negotiated rate never reaches the guest. The registration card has its own rule, by booking source: [Hiding prices](../16-registration/01-card-fields.md#hiding-prices).
- Cancelled and NoShow units are left out. A reservation with no live unit has no letter (see [Route and entry](#route-and-entry)).
- Empty values never print.
- **A reservation in a trip** with another live stay or a third-party hotel prints the whole trip from any of its lodges (`TripSummary`): Your trip lists every stay, and Total price ("Trip total"), Deposit paid and Balance due are the sums of every stay's booking summary. A trip with a company at any stay prints no prices at any lodge. The Itinerary block was added on 15 Dec 2026 before Total price for every property (migration `add_itinerary_to_confirmation_letter_blocks`).

## Data model

```
confirmation_letter_settings   one row per property
  id, property_id (unique FK)
  title              ConfirmationLetterTitle, default confirmation_letter
  timestamps

confirmation_letter_blocks     one row per block per property, always all 13
  id, property_id, block (ConfirmationLetterBlock), visible (bool), position
  unique (property_id, block)

room_types.letter_document_id  nullable FK to terms_documents, null on delete

reservation_confirmation_letters   staff edits for one booking, one row per language
  id, property_id, reservation_id (FK, cascade on delete)
  locale                 Locale
  terms_document_id      nullable FK to terms_documents, null on delete: the letter the text came from
  body                   text, the letter text with placeholders
  show_recipient         bool, default true
  show_prices            bool, default true
  show_cancellation_policy  bool, default true
  show_payment_details   bool, default true
  updated_by             FK to users
  timestamps
  unique (reservation_id, locale)
```

- A row exists only after the first edit. **Reset to template** deletes it.
- `show_prices` hides TotalPrice, DepositPaid and BalanceDue for this booking. `show_recipient`, `show_cancellation_policy` and `show_payment_details` hide their own block. No switch can show a block that the Layout hides, and a company booking still prints no price.

- `ConfirmationLetterTitle`: ConfirmationLetter ("Confirmation letter", the default), BookingConfirmation ("Booking confirmation"), ReservationConfirmation ("Reservation confirmation").
- `SeedConfirmationLetterLayout` creates the settings row and the 13 block rows, and adds a missing block at the end. `SeedConfirmationLetter` runs it, then creates the "Standard" letter document from the property type's preset. A back-fill migration runs it for existing properties. A second one adds MainGuest right after Rooms. `PropertyFactory` runs only the layout seeder in tests.
- The letter documents and versions live in `terms_documents` and `registration_card_terms` with `kind = confirmation_letter`. See [Kinds](../16-registration/02-terms-documents-and-presets.md#kinds).

## Letter resolution

`ConfirmationLetterResolver::resolve($property, $reservation, $requestedLocale)`, like `RegistrationTermsResolver`. The reservation page only checks that a unit is live (`canPrintConfirmationLetter`); the sheet reads the languages when it opens:

0. **Edits**: when the reservation has a `reservation_confirmation_letters` row in the requested language, its body and switches. Steps 1 and 3 are skipped. A language with only an edit row is still offered.

1. **Document**: when every live unit's room type points to the same letter document, that one. Otherwise the property default letter.
2. **Locale**: the requested locale, else the booker's `preferred_locale`, else `property_settings.default_locale`, each only if the document has a published version in it, else the first available.
3. **Version**: the latest published version for that document and locale.

The block labels ("Arrival", "Your booking") print in the same locale. `ConfirmationLetterPdf` sets the app locale to the letter's while it builds and draws the letter, then puts it back. The cancellation policy uses `CancellationPolicyTexts` in that locale (the booking summary uses the same class with the property default).

## Placeholders

Letters use the terms placeholders plus their own. `TermsPlaceholder::forKind()` returns the allowed set, and the Form Request rejects any other.

| Placeholder           | Source                                       |
| --------------------- | -------------------------------------------- |
| `{{guest_name}}`      | The booker's full name                       |
| `{{reference}}`       | `reservations.reference`                     |
| `{{arrival_date}}`    | Earliest arrival, long date in the locale    |
| `{{departure_date}}`  | Latest departure, long date in the locale    |
| `{{nights}}`          | Nights between them                          |
| `{{booking_details}}` | Not text: marks where the booking details go |

`{{property_name}}` works as in terms. `{{check_in_time}}` and `{{check_out_time}}` print 24-hour times ("15:00"), like the booking details. Values print as typed: a guest's name is never read as markdown. A letter has no tick-box items: the Form Request rejects `- [ ]` lines.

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
│ Title  (●) Confirmation letter   ( ) …       │ Confirmation letter      │
│                                              │ WA1-0142                 │
│ Visibility │ Block                 │ Order   │ Tan Wei Ming             │
│ ●          │ Recipient             │ ↑ ↓     │ Dear Tan Wei Ming, …     │
│ ● (locked) │ Stay dates            │ ↑ ↓     │ Your booking             │
│ ●          │   Check-in/out times  │         │ Arrival : Monday, 12 Oct…│
│ ●          │ Rooms                 │ ↑ ↓     │ Rooms   : Deluxe King, … │
│ ●          │   Main guest          │         │                          │
│ ○          │   Rate plan           │         │                          │
│ …                                            │ [Open sample PDF ↗]      │
└──────────────────────────────────────────────┴──────────────────────────┘
```

- The title is three radio cards (`ChoiceCards`), as on Booking summary › General.
- The table follows the registration card Layout table: Visibility switch first, then the block name, then up and down arrows. A locked block shows its switch disabled with the reason. A price block says "Hidden for company bookings" in its description.
- The rows sit under three section rows: Above the letter (Recipient), Your booking, and After the letter (Cancellation policy, Payment details). A block moves only inside its section (`ConfirmationLetterSection`).
- A block that adds to another block's line has a `parent()`: Check-in and check-out times on Stay dates, and Main guest, Rate plan and Inclusions on Rooms. It shows indented under its parent with no arrows, and moves with it.
- Every change saves by itself 300 ms after the last click (`use-auto-save`). One `PUT /settings/confirmation-letter` sends the title, every block's visibility and the order. `SaveConfirmationLetterLayout` refuses, without writing, a hidden Stay dates, a block out of its section, or a child away from its parent. A CHECK in the database also keeps Stay dates visible.
- The Layout preview (`ConfirmationLetterSample`) places and styles the parts like the PDF, in the Print configuration fonts and sizes, without the logo. Change it together with `pdf/confirmation-letter.blade.php`.
- The Letters tab is the terms documents list and editor with `kind = confirmation_letter`: the same table, **New letter** dialog, language tabs, Publish in the Save bar, Version history and Delete. The editor preview draws the booking details with sample data where `{{booking_details}}` is.
- The room type form shows a **Confirmation letter** Select only when a second letter document exists, like its Terms document Select.

## Preview sheet

**Print confirmation letter** in the reservation **⋯ More** menu opens a [preview sheet](../design-system/05-form-containers.md#preview-sheet). Staff check and edit the letter for this booking, then print it.

```
┌ Confirmation letter                                                    ✕ ┐
│ WA1-0142 · Tan Wei Ming · Changes save automatically                     │
├────────────────────────┬─────────────────────────────────────────────────┤
│ Language               │  ┌───────────────────────────────────────────┐  │
│ [English            ▾] │  │ [LOGO] Sandbay Resort  Confirmation letter │ │
│                        │  │ Tan Wei Ming                              │  │
│ ( Text )  ( Show )     │  │ Dear Tan Wei Ming,                        │  │
│ Letter text            │  │ Thank you for choosing …                  │  │
│ ┌────────────────────┐ │  │ Your booking                              │  │
│ │Dear {{guest_name}},│ │  │ Arrival : Monday, 12 October 2026, …      │  │
│ │Thank you for …     │ │  │ Total   : MYR 2,004.00                    │  │
│ │{{booking_details}} │ │  │                                           │  │
│ └────────────────────┘ │  │ We look forward to welcoming you.         │  │
│ From: Standard letter  │  └───────────────────────────────────────────┘  │
├────────────────────────┴─────────────────────────────────────────────────┤
│ Reset to template   Save as new letter          [Download PDF]  [Print]  │
└──────────────────────────────────────────────────────────────────────────┘
```

- **Language**: the letter's languages, the resolved one first. It replaces the language submenu. Changing it loads that language's text.
- **Letter text**: the editor field of the Letters tab, with the same placeholders and checks: an unknown placeholder or a `- [ ]` line is refused. It starts from the published version in that language. "From: Standard letter" names the letter the text came from.
- **Text** and **Show** are pill tabs (icon and label) under the language, so each gets the full height. The sheet opens on Text. A red mark on Text says the text was refused, so it shows from the Show tab too.
- **Show** has one switch per part, grouped by where it prints: Above the letter (Recipient), Your booking (Prices), After the letter (Cancellation policy, Payment details). They are for this booking and language only, and can only hide. A part the Layout hides, or that has nothing to print, has no switch. Without any switch, there are no tabs. A company booking has no Prices or Payment details switch.
- Dates, rooms and money are read-only. They come from `BookingSummary::for()`, as in the PDF.
- Every change saves by itself after the last keystroke (`use-auto-save` with `keepLocal`), through `SaveReservationConfirmationLetter`. A refused save shows the reason under the field and keeps the text. The server copy never replaces the text while staff type.
- Closing the sheet or changing the language saves a waiting change first. If the server refused it, the footer asks inline before it is lost ("Discard · Keep editing").
- Without `reservations.manage` the sheet is read-only (`canEdit` is false): the language, the preview, **Download PDF** and **Print** only.
- The preview is `ConfirmationLetterPreview`, in the look of the Layout preview, filled with this booking. The server sends the booking rows, the placeholder values and the Print configuration (`look`), with the logo when **Show logo** is on. The Settings preview has no logo. The browser fills the placeholders for display only.
- **Print** opens the PDF in a new tab, and **Download PDF** downloads it. Both use the saved edits, so they wait for the last save and stay off while a change is refused.
- **Reset to template** asks inline in the footer ("Reset this language? Reset · Cancel"), not in an AlertDialog, because the sheet is already the one overlay. `ResetReservationConfirmationLetter` deletes the row for this language.
- **Activity**: the first edit in a language and each reset show on the reservation's Activity tab. Later saves are not logged, because the sheet saves while staff type.
- **Save as new letter**: a name field opens inline at the top of the fields column, with **Save** and **Cancel**. `SaveConfirmationLetterAsTemplate` runs `CreateTermsDocument` (kind `confirmation_letter`) and `PublishRegistrationTerms` with the text in this language, then points this booking's row at the new letter. Its other languages get the property type's template, as a new letter from the Letters tab does. The new letter is linked to no room type, so no other booking changes. A note links to Settings › Confirmation letter › Letters to link room types. The button is off until this language has a saved edit. Needs `settings.manage`; without it the button is hidden.
- **Send to guest** goes next to Print when [email](#later) is built.

The sheet gets its data from an optional prop on the reservation page (`confirmationLetter`, `Inertia::optional()`, `ConfirmationLetterSheetData`), read when the sheet opens and when the language changes (`?letter_locale=`). `ConfirmationLetterSheet` builds it in the letter's language:

- `body` is the raw text with placeholders, and `placeholderValues` fills it in the browser.
- `bookingRows` and `footer` carry each row's `block`. They keep the rows the booking's switches hide (`ConfirmationLetterBuilder::for(…, withEditSwitches: false)`), so the preview shows and hides them as the switches move. `priceBlocks` names the rows the Prices switch hides (`ConfirmationLetterBlock::switchedByPrices()`).
- `offersRecipientSwitch`, `offersPricesSwitch`, `offersCancellationPolicySwitch` and `offersPaymentDetailsSwitch` are false when no such part would print (a company booking, or the Layout hides it).
- `edited`, `sourceName`, `bookingHeading`, `canEdit` (`reservations.manage`) and `canSaveAsTemplate` (also `settings.manage`).

The text checks are `TermsRenderer::bodyErrors()`, shared with publishing a letter version.

## Route and entry

| Item     | Value                                                                                                                                                                                                                                                                    |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Route    | `GET /p/{code}/reservations/{reservation}/confirmation-letter` (`reservations.confirmation-letter`, `ConfirmationLetterController`), `?locale=` to pick the language                                                                                                     |
| PDF      | Inline, named after the title in the letter's language (`confirmation-letter-{reference}.pdf`), through `PrintedPdf`, view `resources/views/pdf/confirmation-letter.blade.php`                                                                                           |
| Menu     | **⋯ More** on the reservation page: **Print confirmation letter** opens the [preview sheet](#preview-sheet). The language is picked inside it                                                                                                                            |
| Edits    | `PUT …/confirmation-letter` (`reservations.confirmation-letter.update`, with `locale`), `DELETE …/confirmation-letter?locale=` (`.destroy`), `POST …/confirmation-letter/template` (`.template.store`). `reservations.manage`; the template route also `settings.manage` |
| Access   | `reservations.view`. Hidden, and the route a 404, when no unit is live (every unit Cancelled or NoShow): the booking summary is the record then                                                                                                                          |
| Settings | `settings.confirmation-letter.layout` (GET) and `.update` (PUT), `.letters` and the letter documents routes, all `settings.manage`. `settings.confirmation-letter.sample` (`?locale=`) opens a sample PDF with the sample booking of the Layout preview                  |

## Tests

- The blocks follow the Layout order and visibility; StayDates cannot be hidden.
- A company reservation prints no price block even when they are visible.
- Resolution: a shared room type letter wins; mixed room types fall back to the default; the locale falls back as listed.
- A rate plan, inclusion or date that differs between the rooms goes on the room lines. Main guest off leaves the name out. No line has a middle dot.
- The back-fill puts Main guest right after Rooms.
- `{{booking_details}}` places the booking details; without it they follow the text. An unknown placeholder or a `- [ ]` line is refused on publish.
- A reservation of another property is a 404. A user without `reservations.view` is a 403.
- Edits: saving creates one row per language and updates it after; the PDF prints the edited text and honours the four switches; Reset deletes the row and the PDF prints the template again; a company booking prints no price even with Prices on.
- Save as new letter creates a published letter in that language, linked to no room type; other bookings print as before; it needs `settings.manage`.
- A user without `reservations.manage` gets `canEdit` false in the sheet data.
- Edit routes refuse a reservation of another property (404) and a user without `reservations.manage` (403).

## Later

- **Email to guest**: send the PDF from the reservation page, in the letter's language.
- **Send on booking**: an automatic send for direct bookings, as a guest email setting.
