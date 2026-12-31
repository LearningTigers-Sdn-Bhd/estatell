# Registration card signing

## Purpose

Capture guest details, ID and signature at check-in, at the desk or remotely.

## Build order

| Step | Commit                                                | Delivers                                                                                                    |
| ---- | ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| 1    | `feat(registration): add the desk signing flow`       | Card table, Actions, staff card page, signature pad, checklist ticks, void, Malay labels                    |
| 1b   | `feat(registration): hand the card to the guest`      | Read-only staff page, guest layout and guest screen, Agree to all, inline pad, guest walk, thank-you screen |
| 2    | `feat(registration): render the signed card as a PDF` | PDF, signature and PDF media, Download button, blank form to print, CJK and symbol fonts                    |
| 3    | `feat(registration): sign the card remotely`          | Signed link, the step 1b guest screen behind it, ID upload, QR code on the staff page                       |
| –    | `feat(registration): pair a signing tablet`           | Parked. See [Signing tablet (parked)](#signing-tablet-parked)                                               |

## Data model

```
registration_cards    id, property_id, unit_guest_id, number, status (RegistrationCardStatus),
                      identity_document_id (nullable), terms_id, vehicle_plate (nullable), remarks (nullable), show_prices (nullable), signed_at, signer_name,
                      void_reason (nullable), voided_at (nullable), snapshot (jsonb, frozen at signing), timestamps
```

- `vehicle_plate` and `remarks` (text, up to 500 characters) belong to the stay, not to the guest, so they live on the card.
- `show_prices` is the staff choice for this card. Null follows the booking's source. See [Hiding prices](01-card-fields.md#hiding-prices).
- `property_id` scopes every query. `unit_guest_id` has a foreign key (restrict). `terms_id` has a foreign key to `registration_card_terms` (restrict), so signed terms can never be removed. `identity_document_id` has a foreign key (null on delete).
- A partial unique index allows one non-void card per `unit_guest_id`.
- `number` comes from `DocumentSequence` with `DocumentType::RegistrationCard`.
- The signature PNG and the rendered PDF are media files on the card (single-file collections `signature` and `pdf`).

## Enums

`RegistrationCardStatus`: Draft, Signed, Void. `canTransitionTo()`: Draft goes to Signed or Void, Signed goes to Void, Void goes nowhere.

## Flow

1. `PrepareRegistrationCard` finds or creates the draft card and pre-fills guest, ID document and stay details.
2. Staff check the card in the staff card sheet and, if needed, pick the ID document and type the vehicle plate and remarks, and choose if the card shows prices (`SaveRegistrationCardDraft`).
3. Hand to guest:
    - This device: staff open the guest screen. The guest checks the details, ticks the terms, signs and taps Sign card (`SignRegistrationCard`).
    - Guest's phone (step 3): the staff card sheet shows a QR code of the signed link. `SendRegistrationCardLink` also emails it. The link lasts 7 days and has a Resend button. The guest completes fields, uploads ID and signs on the same guest screen.
4. `CheckInUnit` (module 18) checks cards against `registration_card_scope` (PrimaryOnly, or EveryAdult, which skips a guest known to be under 18 on arrival) when `card_required_for_check_in` is on. Users with `front-desk.check-in-without-card` can override. The override is logged. `RegistrationCardRequirement` (a Service, step 1) tells it which guests still need a card.

## Actions

| Action                      | Does                                                                                                                                                                                         |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `PrepareRegistrationCard`   | Finds or creates the draft for a unit guest.                                                                                                                                                 |
| `SaveRegistrationCardDraft` | Sets `identity_document_id` (an existing document, or a new one through `AddIdentityDocument`), `vehicle_plate`, `remarks` and `show_prices` on a draft. Refuses a card that is not a draft. |
| `SignRegistrationCard`      | Checks the checklist and the signature, updates the guest with `UpdateGuest`, sets `guests.preferred_locale`, stores the signature, freezes the snapshot and sets the status to Signed.      |
| `VoidRegistrationCard`      | Voids a Draft or Signed card with a reason and logs it.                                                                                                                                      |

`SignRegistrationCardRequest` checks the Required fields by the Layout tab, so errors show on the field. Expected refusals (already signed, closed unit, missing tick, bad signature, changed prices, language with no terms) return false, not an HTTP error. The controller shows a toast.

## Routes

Routes are in `routes/registration.php`. All need `registration-card.sign`, except void. The staff card sheet is on the reservation page, so staff also need `reservations.view` to open it. The default Manager and Front desk roles have both; a custom role needs both.

| Method and URL                           | Name                  | Does                                                                                        |
| ---------------------------------------- | --------------------- | ------------------------------------------------------------------------------------------- |
| `GET /p/{code}/registration/{unitGuest}` | `registration.show`   | Redirects to the reservation with the [card sheet](#staff-card-sheet) open                  |
| `PUT …/{unitGuest}`                      | `registration.update` | Saves the ID document, vehicle plate, remarks and Show prices on the draft                  |
| `GET …/{unitGuest}/guest`                | `registration.guest`  | Guest screen, with `?locale=`                                                               |
| `POST …/{unitGuest}/sign`                | `registration.sign`   | Signs. Success goes to `registration.done`, a refusal back to the guest screen with a toast |
| `GET …/{unitGuest}/done`                 | `registration.done`   | Thank-you screen                                                                            |
| `GET …/{unitGuest}/pdf`                  | `registration.pdf`    | Downloads the signed card as a PDF (rendered on first download, then the stored file)       |
| `GET …/{unitGuest}/blank`                | `registration.blank`  | Prints the draft as a PDF without a signature, with `?locale=`                              |
| `POST …/{unitGuest}/void`                | `registration.void`   | Voids, needs `registration-card.void`                                                       |

## Staff card sheet

Built on 2026-12-03. It replaces the staff card page. Staff check the card in a [preview sheet](../design-system/05-form-containers.md#preview-sheet) on the reservation page. Nobody signs here.

```
 reservation page          ┌ Aisyah Rahman · Draft ──────────────────────────────────── ✕ ┐
 (stays visible)           │ Deluxe King · 204 · 02 Dec – 04 Dec 2026 · Changes save …    │
                           ├────────────────────────┬─────────────────────────────────────┤
                           │ Guest                  │  ┌───────────────────────────────┐  │
                           │ [Aisyah Rahman      ▾] │  │                               │  │
                           │ Before handing over    │  │                               │  │
                           │ ○ MyKad Reader isn't   │  │ Registration card             │  │
                           │   running              │  │ Name     Aisyah Rahman        │  │
                           │ ID document            │  │ Room     Deluxe King · 204    │  │
                           │ [MyKad •••• 1234    ▾] │  │ ID       MyKad •••• 1234      │  │
                           │ Issuing country        │  │ Vehicle  WXY 1234             │  │
                           │ [Malaysia           ▾] │  │ Terms …                       │  │
                           │ Vehicle plate          │  │ Remarks  Late arrival         │  │
                           │ [WXY 1234            ] │  │ Guest signature ____________  │  │
                           │ Remarks                │  └───────────────────────────────┘  │
                           │ [Late arrival…   0/500]│                                     │
                           ├────────────────────────┴─────────────────────────────────────┤
                           │ Void card                        [Print]  [Hand to guest]    │
                           └──────────────────────────────────────────────────────────────┘
```

- The guest row on the reservation page opens it (`guest-table-row.tsx`, where it linked to the page before).
- **Guest** menu: first in the fields column, when the reservation has more than one guest who can have a card. Guests are listed by unit with their card status (`RegistrationCardGuests`). A guest who stays in more than one unit has one card per unit, and the menu adds the room to the name. Units that share a label (two unassigned rooms of one type) are numbered "Unit 1", "Unit 2". Switching saves first, loads the other guest's card, and asks in the footer before anything unsaved is lost, like closing does.
- The status badge is beside the guest name in the header.
- **Fields**: the "Before handing over" form of the page: the MyKad reader status, ID document, document number, issuing country, vehicle plate, remarks and **Show prices**. Only on a draft.
- **Show prices** starts from the booking's source and changes only this card. The preview follows it at once. It is disabled, with the reason, when the Layout shows no price. See [Hiding prices](01-card-fields.md#hiding-prices).
- The chosen ID document, the plate, the remarks and Show prices save by themselves (`use-auto-save` with `keepLocal`) through `registration.update` and `SaveRegistrationCardDraft`, with no toast. A refused save comes back as an error on the field or above the fields, and the typed text stays.
- A **new** ID document has its own **Add ID** button, because saving it by itself would add half-typed numbers to the guest's profile. A MyKad scan fills the fields, and staff press the button. While the sheet is open, a scan does not fill a row of the Guests tab.
- **Print** and **Hand to guest** (opens `registration.guest` in a new tab) wait for the last save, and stay off while a typed ID is not added. Closing the sheet saves first and asks inline in the footer before anything unsaved is lost.
- **Preview**: `RegistrationCardPreview` filled with this card: the visible fields, the stay details and the terms in the card's language. It follows the fields as staff type, and all its text follows the Print configuration font and sizes, with the terms smaller as in the PDF. It shows the logo when **Show logo** is on. The Settings preview has no logo.
- **Print** opens `registration.blank` (the draft without a signature) with what staff typed. It replaces "Print blank form".
- **Void card** asks for the reason inline at the top of the fields, not in an AlertDialog, because the sheet is already the one overlay. Needs `registration-card.void`.
- A **signed** card shows the frozen snapshot in the preview, no fields, and **Download PDF** and **Void card** in the footer. Hand to guest is hidden.
- A unit that is cancelled, a no-show or checked out has no card, and neither has a guest who was merged or anonymized. The sheet shows the reason (`problem`), as it does when no terms are published.
- The sheet gets its data from an optional prop on the reservation page (`registrationCard`, `Inertia::optional()`, `RegistrationCardSheetData`), read with `?card=` when the sheet opens. It is null without `registration-card.sign` or for a guest of another reservation.

### Old links

`GET /p/{code}/registration/{unitGuest}` (`registration.show`) stays as a route and redirects to `reservations.show` with `?card={unitGuest}`. The reservation page opens the sheet for that card when `card` is in the URL, then removes it from the URL. This keeps the guest screen's "Staff: back to desk" link and any saved links working. It is the one overlay that opens from a URL (see [Hard rules](../design-system/05-form-containers.md#hard-rules)).

Tests:

- `registration.show` redirects to the card's reservation with `card` set.
- A unit guest of another property is a 404. A user without `registration-card.sign` is a 403.
- The reservation page sends the card data only when the sheet asks for it with `card`.
- `registration.guest`, `.done`, `.sign`, `.update`, `.blank`, `.pdf` and `.void` keep working.

## Guest screen

`pages/registration/guest.tsx`, in a new bare `layouts/guest-layout.tsx`: the property name, no sidebar, no breadcrumbs, no staff actions. Step 3 shows the same page behind the signed link.

```
┌────────────────────────────────────────────────────────┐
│ Welcome, Aisyah · Guest 1 of 3             [English ▾] │
│ ┌ Your stay ─────────────────────────────── RC-0012 ┐  │
│ │ CHECK-IN         3 nights          CHECK-OUT      │  │
│ │ Sun, 04 Oct      ────────●         Wed, 07 Oct    │  │
│ │ Room · Guests                                     │  │
│ └───────────────────────────────────────────────────┘  │
│ ┌ 1 Personal ───────┐ ┌ 5 Terms ─ 3 of 8 [Agree all] ┐  │
│ ┌ 2 Contact ────────┐ │ text, then its own boxes     │  │
│ ┌ 3 Identity ───────┐ │ ☐ item (in place)            │  │
│ ┌ 4 Preferences ────┐ ┌ 6 Sign ─────── [Clear] [⤢] ──┐  │
│                       │ inline pad                   │  │
│ 5 boxes left · signature needed        [ Sign card ]   │
│                   Staff: back to desk                  │
└────────────────────────────────────────────────────────┘
```

- The page is a set of section cards: Personal, Contact, Identity, Preferences, Terms and Sign. Personal to Preferences are the left column on wide screens, Terms and Sign the right. On a phone they stack in one scroll.
- The stay card at the top has the check-in and check-out dates large, with the weekday, and the night count between them. The booking number is small at the top right. The other visible stay fields sit in an even grid (4 columns, 2 on a phone). A field the Layout tab hides does not show. Prices, when visible, sit in their own row under a divider.
- The sticky footer says what is missing ("5 boxes left", "signature needed") beside Sign card.
- The fields follow the Layout tab. The ID document picked by staff shows masked and read-only. If none is picked and the field is Required, the guest types it.
- Remarks is a textarea in the Preferences section, with a counter ("0/500") and a placeholder asking for requests or notes about the stay. The guest and staff can both write it, and staff see it in the staff card sheet before handing over. A Hidden field does not show.
- The language Select lists the languages from `RegistrationTermsResolver`. Switching resets the ticks and keeps the typed values.
- The signature pad is on the page, not in a dialog. Clear sits above the pad, away from Sign card. ⤢ opens the pad full screen with the strokes so far. Done copies the strokes back to the page. Cancel (or Escape) drops what was drawn full screen and keeps the page as it was.
- Sign card stays disabled until every Required field, every checklist box and the signature are done.
- "Guest X of N": N is the guests of the unit that need a card (`RegistrationCardRequirement::requiredFor`). It shows only when the open guest is one of them.
- The only way out is the small "Staff: back to desk" link to `registration.show`. Staff are present, so it has no PIN.

## Thank-you screen

`registration.done`, in the guest layout. It shows no details of the guest who signed.

- The next guest is the first of `RegistrationCardRequirement::missingFor` on the same unit: primary guest first, then by id. It is derived, not stored, so a card signed elsewhere drops out. "Thank you. Next: Ali Hassan (2 of 3)" with Continue to that guest's screen.
- When no guest is left: "All done. Please return the device." and "Staff: back to desk".

## Terms checklist

- The card page shows the terms text with each checklist item as a checkbox in the section where the author wrote it (see [Terms documents and presets](02-terms-documents-and-presets.md)). Desk and remote signing use the same component.
- A counter beside Agree to all shows how many items are ticked, for example "3 of 8".
- Agree to all ticks every box in the text in one tap. The boxes stay visible and each one can be unticked. When every box is ticked, the button reads Untick all.
- Sign stays disabled until every item is ticked.
- `SignRegistrationCard` resolves the terms version again and refuses unless the submitted ticks cover every item. The browser does not decide this.
- `snapshot` keeps each item's rendered text, its position and the tick time.
- The PDF prints the items as ticked boxes in the signed locale.

## Snapshot

`snapshot` is jsonb, allowed because it is an issued document. It holds the values of the visible fields, the stay details, the filled terms text, the terms parts (the text in reading order with the positions of the checklist items that follow each part, so the PDF draws the boxes in place; a card signed before this falls back to the boxes after the text), the ticked items, the locale, the signer name, and the ID type with a masked number. Remarks is part of the visible fields, so it is frozen with the rest. Prices appear only when their fields are visible and [the card does not hide them](01-card-fields.md#hiding-prices). A signed card never reads the live ID document.

## Labels in Bahasa Malaysia

The card's labels are in `lang/ms.json` (new folder `lang/` at the project root, approved). The keys are the English source strings. The Bahasa Malaysia text is a first draft and needs a native reader. The page gets the labels for the open language as a prop. The phone field and the country search boxes use these labels too, and every country list on the card names countries in the open language.

## Rules

- The guest screen sends the prices it showed (`seen_prices`). When the card's prices are different by then (shown, hidden or another amount), `SignRegistrationCard` refuses without writing. The guest screen scrolls up to the new prices, keeps the typed details and the ticks, empties the signature and asks the guest to check and sign again. The kiosk shows no prices, so it sends none and is not checked.
- Signed cards are never edited. Changes void the card and a new card is signed.
- The PDF is rendered with dompdf in the signed locale, with its content from the snapshot only. The header lines (address, contact, tax numbers), the fonts and the footer come from [Print configuration](../02-property/05-printing-settings.md) and the [header choice](01-card-fields.md#ui) at the first download. The property name is the signed one. `StoreRegistrationCardPdf` keeps it as the `pdf` media on the first download. A signed card never changes, so the stored file is reused.
- The PDF layout follows the preview on the Layout tab: the header with "Registration card" and the number, sections (Guest details, Stay details, Estimated charges at booking) with a small heading and two columns of label over value, the offers line as a checkbox, Terms with each checklist box drawn where the terms put it, then Remarks as a full-width box just before the signature (the blank form shows it empty to write in), then the signature line with "Guest signature" below it.
- The card prints with the font style, font size and footer text of Print configuration (decided 2026-12-03; before, it kept its own fonts). Labels, terms and headings are steps from the body size. The table style changes nothing, because the card has no row tables. The card number line sits under the footer text. The checkboxes use Noto Sans Symbols 2. Chinese text falls back to Noto Sans SC and TC, like every document.
- The signature block never splits across pages and the footer sits in the page margin, so long terms never overlap it.
- Print blank form renders the draft as a PDF without a signature, for a guest who signs on paper. It lists every visible field (empty when unanswered), unticked boxes and a signature line, in the open language.
- `snapshot` jsonb is allowed: it is an issued document.
- Remote ID upload accepts JPEG, PNG or WebP up to 10 MB, on a throttled POST.

## Permissions

`registration-card.sign` (Owner, Manager, Front desk), `registration-card.send-link` (Owner, Manager, Front desk), `registration-card.void` (Owner, Manager).

## Signing tablet (parked)

wastays pairs a counter tablet (QR or 6-character code, 10 minutes, single use), parks it on an idle screen and lets staff press Send to tablet. The tablet never signs in, has a Back button for a wrong reservation, and is switched on per property. If we build it, the idle screen polls every few seconds instead of using Reverb, and it opens the same guest screen. Parked: the guest's phone and this device cover small properties.

## Lessons from wastays

- The signature was a base64 `signature_data_url` text column. `pre_checkins` needed a token table. Signed URLs replace it.
- A staff page that also held the signature pad showed staff actions to the guest. Staff review and guest signing are separate pages, and every hand-over path opens one guest screen.
- Clear next to Sign lost signatures. A cramped pad on a phone needed a full-screen mode.
- After signing, the screen must not keep the last guest's ID number on a counter.
- The "show pricing" setting is already covered here by the Prices visibility on the Layout tab and [Hiding prices](01-card-fields.md#hiding-prices).
