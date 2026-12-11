# Reservations list: views, fields, export and grouping

## Purpose

Rebuild the toolbar and tabs of the [reservations list](06-reservation-page.md#reservations-list-index-archetype) so it shares its rules, fields and export with the reports. Tabs become saved views, and the list can group rows.

**Status:** planned 2026-12-08. Phases 0 to 3 built. Branch `feat/reservations-list`, one branch and one PR. Items are in the [checklist](../checklist.md#reservations-list-redesign).

## Why

| Finding                                                                                                                                                                   | Fix                                         |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| The Arrivals and Departures tabs show only the moves still to do. The Guest list reports show everyone. On the same day the two lists differ.                             | Shared rules, and a To do / Everyone switch |
| The In house tab uses the reservation status over a date range. The In-house report uses the unit status on one date. A group with one room checked in shows differently. | Shared rules                                |
| The list and the reports work out total, paid and balance in two places (`ReservationDirectory::moneyColumns`, `FolioBalance::figuresForReservations()`).                 | One money source                            |
| The Diet tab cannot be printed, and only Arrivals has a Dietary remarks column. The kitchen sees meal counts and diets on two pages.                                      | Fields, export, the Diet view, Group by     |

## Decisions

Agreed with the user on 2026-12-08.

| #   | Decision                                                                                                                                                                                                               |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Fields and saved views belong to the property, like report layouts. Changing them needs `settings.manage`.                                                                                                             |
| 2   | Export is refused while the stay filter is All dates, and is capped at 366 days.                                                                                                                                       |
| 3   | The Departures report keeps its columns. The Tanini columns stay on Arrivals only (docs fixed in `22e31d5`).                                                                                                           |
| 4   | Diet becomes a built-in view: the All rule, every status but Cancelled, and the Remarks filter set to Dietary. It keeps the rule the Diet tab had, so the kitchen also sees guests still to arrive (user, 2026-12-08). |
| 5   | Grouping by a room field lists one row per room. Meal time lists a room under each meal its rate plan includes.                                                                                                        |
| 6   | No personal views.                                                                                                                                                                                                     |

## Permissions

| Action                                                | Who                                                           | Kept in                     |
| ----------------------------------------------------- | ------------------------------------------------------------- | --------------------------- |
| Search, filter, sort, group, export                   | `reservations.view`                                           | The URL                     |
| Filter row open or closed, Cards or List              | `reservations.view`                                           | Each staff member's browser |
| Fields, and create, edit, move, hide or delete a view | `settings.manage`                                             | The property                |
| Group mode                                            | Unchanged: `reservations.view` and `guests.view` per property | –                           |

## Screen

```
Reservations                                                              [+ New ▾]
[▦ All 48 ⋮] [→ Arrivals 6 ⋮] [↦ Departures 4 ⋮] [⌂ In house 21 ⋮] [🍴 Diet 3 ⋮] [+ New view]
[▦ │ ☰] [🔍 Search by ref, guest, phone or email ] [⏷ Filters 2] [Sort: Arrival ↑ ▾] [Fields] [Export ▾]
┌──────────────────────────────────────────────────────────────────────────────────┐
│ [Status 3 ▾] [Source: All ▾] [Remarks: Dietary ▾] [Dates: From today ▾] [📅 From 08 Dec 2026] │
└──────────────────────────────────────────────────────────────────────────────────┘
```

- **Fixed height from `xl` up** (user, 2026-12-08; from `lg` until 2026-12-11, when sideways tablets got the whole-page scroll): on the property list and in group mode, the header, tabs, toolbar and hints stay in place. Only the list or the cards scroll, with the pagination at the end of the scroll. The scroll box runs to the page edges and carries the page padding itself, so it does not cut the card borders. The column titles do not stick. Below `xl` the page scrolls as a whole. The pages keep the `default` layout variant: their column takes `xl:min-h-0`, so it fits the shell, and one inner block scrolls.
- **Filters** is a `CollapsibleTrigger`, as on the [timeline](../18-front-desk/03-stay-view.md) (`StayViewFiltersToggle`). Its badge counts the filters set in the row, one per filter, and only those the open tab shows. Search is not counted. Built.
- **Sort ▾** (user, 2026-12-08): one of 6 fields, then a direction, in place of 12 options. The button reads "Sort: Arrival" with an arrow. It was called View; that word now means only the tabs. List view also sorts by column header, with the same `sort` value, so both always show the same sort.
- **Fields** is a button after Sort (`settings.manage` only). **Group ▾** sits between Sort and Fields, for everyone, and reads "Group: Source" ([Phase 4](#phase-4-group-by)).
- **Cards | List** comes first, before search. On a phone it sits above search.
- Each menu of the filter row reads "{label}: {picked}" (`FilterMenu`), for example **Source: All** and **Dates: From today** (**Day: Today** on Arrivals and Departures). Status, Source, Segment and Remarks are tick lists (`FilterTickMenu`), and Company and Sales person are tick lists with a search box (`FilterSearchMenu`): with two or more ticked they show a count badge. Company, Sales person and Segment show it for one too. The calendar button fits its text: "From 08 Dec 2026" with no end date, or "08 Dec 2026 – 14 Dec 2026 · 7 nights".
- **Export ▾**: PDF, CSV, Excel, then a link to the matching Guest list report ("Arrivals by room ↗").
- Arrivals and Departures get **To do | Everyone**. To do is today's rule (Confirmed units arriving, Checked in units departing). Everyone matches the Guest list report. The mode is in the URL: `filter[movement]=all` for Everyone; To do is the default and adds nothing. The tab counts follow the open mode.

## Phase 0: shared rules and money

### Shared unit rules

Built. `UnitRules` (`app/Services/Reservations/`) returns a `reservation_units` query for a property and a date range. Both ends are inclusive, and a null end is open.

| Rule      | Units                                                                                                                           |
| --------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Arriving  | Units that hold inventory (Confirmed, Checked in, Checked out) arriving in the range                                            |
| Departing | The same units departing in the range                                                                                           |
| Staying   | Checked in and Checked out units with arrival on or before the last date and departure after the first date, or a day use in it |
| All       | Units of any status, by the Staying date rule. Not used yet: saved views use it in Phase 3                                      |

- The Arrivals, Departures and In-house reports list the units, one row each. Police and Non-national guests use Staying through `StayUnits`.
- `ReservationDirectory` keeps the reservations with a matching unit, so a group counts once. The Arrivals and Departures tabs add the To do status (Confirmed, Checked in) on the business date.
- The In house tab uses Staying over the stay filter. The default range starts at the business date, so it matches the In-house report on that date: a unit departing that day is in Departures, and a group with one room checked in shows.

### One money source

Built. The two sources did differ: the list's total was the booked room nights and the reports' total was the posted lines, and the reports counted a city ledger settlement as paid. `ReservationMoney` (`app/Services/Reservations/`) now gives five figures per reservation, and each screen shows the ones it labels.

| Figure       | What it adds up                                                              | Shown as                                                         |
| ------------ | ---------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| `room_total` | `unit_nights.amount` and `unit_day_uses.amount` of units that hold inventory | Room total: list, Stay View peek, group list and group panel     |
| `charged`    | Charge, Tax and Adjustment lines of the folios that are not Voided           | Total: Arrivals, Departures, In-house, Checked out               |
| `paid`       | Payment lines shown positive, net of refunds, except DIRECT_BILL             | Paid: everywhere                                                 |
| `billed`     | DIRECT_BILL lines shown positive (settled to the city ledger)                | Billed to company: list, peeks, a hidden column in those reports |
| `balance`    | Every line of those folios. `charged - paid - billed = balance`              | Balance: everywhere                                              |

- A list joins the sub-queries once (`join()`, `columns()`), so it can sort, filter and later group by a figure. A report or panel looks them up by reservation id (`forReservations()`).
- `FolioBalance::figuresForReservations()` is removed. `FolioBalance::forReservations()` (balance only, for the timeline and webhooks) adds up the same lines.
- Folio-level reports (Outstanding balance, Deposit liability, the folio ledger, balances on a date) stay apart: they work per folio or as of a date.

## Phase 1: toolbar

- The collapsible filter row, the Sort menu, the **Remarks** filter (`filter[remark]`, a comma list of `RemarkKind` values: the reservation has any of those remarks with text) and To do | Everyone.
- Built: the filter row, the Sort menu (the field and its direction, two radio groups), the Remarks filter and To do | Everyone. Every tab count follows the Remarks filter. The Diet tab uses the same remark rule. Everyone drops the pending status from the Arriving or Departing rule.
- The list and its export sort alike, from `ReservationDirectory::filters()`: an unknown `sort` (an old link, an edited URL) falls back to the view's sort, never an error.
- No new table. The open state and the view are kept like the timeline preferences.

## Phase 2: fields and export

- `ReportKey::Reservations`: one row per reservation, category Front desk, 366 days, Portrait. Its columns are the fields of the list: reference, booker, stay, units, rooms, source, status, total, paid, balance, then hidden ones such as market segment, sales person, company, meal plan and the four remarks.
- **Fields** opens `ReportLayoutSheet`. List view shows the visible columns in order. Cards show only card fields (source, rooms, balance, company, meal plan, remarks); the others are `lockedKeys` in the sheet.
- `ReportExportMenu` sends the tab, filters, sort and selected rows, never row data. The report class reuses the `ReservationDirectory` query. Selected rows narrow that query by reservation id, so an export of a few rows reads only those.
- Kitchen extra: the In-house report gains Meal plan and Dietary remarks (hidden by default).
- Built: In-house Meal plan (the meals of the unit's rate plan, `MealPlanLabel`, as on Arrivals) and Dietary remarks (the reservation's dietary remark), both hidden by default, after Company.
- Built: `ReportKey::Reservations` and `ReservationsReport`. `ReservationDirectory::filters()` reads the tab, filters and sort of the URL once into `ReservationListFiltersData`; the list page and the report run the same query with it. The report's date range replaces the stay filter. It keeps the list's sort, so the page and exports do not sort it again (`hasFixedOrder`). It is not in the Reports menu, and its export routes are off until the Export menu is built. Billed is a hidden field too, as in the other reports.
- Built: the **Fields** button and the fields in List view and on cards. One property layout for both views (user, 2026-12-08): List view shows the visible fields in order; cards follow only Source, Rooms, Balance, Company, Meal plan and the remarks, and keep the rest of their design. Company was added as a card field after the first build (user, 2026-12-08). Reference is locked on, like Name on the Guests list. Dietary remarks is visible by default, so cards keep their dietary line. The sheet has no orientation or Preview PDF until the Export menu.
- Built: **Export ▾** (PDF, CSV, Excel) on `reservations.export.pdf` and `.spreadsheet` behind `reservations.view`, then the Guest list link for Arrivals, Departures and In house (`reports.view`). It sends `from` and `to`, `filter[...]` and `sort`; the server reads the filters like the list (`ReservationDirectory::filters()`). Arrivals and Departures export the business date. An open end becomes 366 days from the other end (`exportRange`). The list has no row selection yet, so it always exports every row. The Fields sheet now has orientation and Preview PDF.

## Phase 3: saved views

A view is a tab: a name, an icon, a rule, filters, relative dates, a sort and a grouping.

| Table                                                                                             | Columns                                                                                                                                                                                                                                                                            |
| ------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `reservation_views`                                                                               | `property_id`, `builtin_key` (null for a custom view), `name`, `icon`, `position`, `is_hidden`, `rule`, `date_offset_days` (null: all dates), `date_span_days` (null: open-ended), `shows_everyone`, `sort`, `group_by` (`none`: not grouped), `orientation` (null: no own fields) |
| `reservation_view_statuses`                                                                       | `reservation_view_id`, `status`                                                                                                                                                                                                                                                    |
| `reservation_view_booking_sources`                                                                | `reservation_view_id`, `booking_source_id` (the primary key). No rows: every source. A deleted source stays, so the view never widens.                                                                                                                                             |
| `reservation_view_companies`, `reservation_view_sales_people`, `reservation_view_market_segments` | `reservation_view_id` and `company_id`, `sales_person_id` (a user) or `market_segment_id` (the primary key). No rows: every reservation.                                                                                                                                           |
| `reservation_view_remark_kinds`                                                                   | `reservation_view_id`, `kind`. Unique together. No rows: every reservation.                                                                                                                                                                                                        |
| `reservation_view_columns`                                                                        | `reservation_view_id`, `column_key`, `position`, `is_visible`, `align` (the shape of `report_layout_columns`)                                                                                                                                                                      |

Decided (user, 2026-12-08):

| #   | Decision                                                                                                                                                                                                                                      |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | **No row means the code default**, as for report layouts. The five built-in views (`BuiltinReservationView`) live in code. A property gets a `reservation_views` row for one only when it edits or hides it. Nothing is seeded or backfilled. |
| 2   | A view with no `reservation_view_columns` rows uses the property's fields (`ReportKey::Reservations`, Phase 2).                                                                                                                               |
| 3   | `shows_everyone` keeps To do or Everyone, so a view can save "Arrivals, Everyone". It applies to the Arrivals and Departures rules only.                                                                                                      |
| 4   | `group_by` is added in Phase 4, with the grouping that reads it.                                                                                                                                                                              |

- No jsonb: every filter is a column.
- Dates are relative to the business date, never fixed: from "business date + `date_offset_days`" for `date_span_days` days. Arrivals and Departures use the one date "business date + `date_offset_days`".
- Rules (`ReservationViewRule`): All (the stay range and the Status filter), Arrivals, Departures (the [unit rules](#shared-unit-rules), To do or Everyone) and In house (the Staying unit rule).
- Built-in views for every property: All, Arrivals, Departures, In house and Diet. They can be edited and hidden, not deleted. Diet is the All rule with every status but Cancelled and the Remarks filter set to Dietary.
- **+ New view** (`settings.manage`) opens a Dialog: name, **Start from** and icon. **This screen** (the default) saves the open view's rule with the filters, dates, sort and grouping on screen, read by the server like the list (`ReservationDirectory::filters()`). Any other choice is a view, hidden ones included, copied as saved: the browser sends only its `filter[tab]`. Stay dates become relative to the business date: All dates is no offset, and an open end is no span. A source of another property, or a deleted one, is refused. So is a company, sales person or segment that no booking or view of the property uses.
- Every tab has its own **⋮** button inside its underline (`settings.manage`), and the menu changes that tab, open or not: Rename (a Dialog: name and icon), Move left, Move right, Hide, then **Reset to default** (a changed built-in view) or Delete (custom views only), both through an AlertDialog. **Hidden views** at the end lists each hidden view with **Show**. The button sits beside the tab link, over its end padding, so no control is nested in another (`TabLink.menu`) (user, 2026-12-08).
- **Fields per view** (user, 2026-12-08): **Fields** changes the open view only: which fields show, their order and alignment, and the paper orientation. On All it changes the property's fields (`ReportKey::Reservations`), which every view with no own fields follows. Reset to default in the sheet makes a view follow the property again; on All it returns to the code default. A new view copies the own fields of the view it starts from. Export and Preview PDF use the fields and filters of the open view. **Reset to default** in the ⋮ menu does not touch the fields. Built: `ReservationViewFields` (reads), `UpdateReservationViewFields`, `ResetReservationViewFields`, the routes `reservations.views.fields.*` and `reservations.export.preview` (`settings.manage`).
- **The toolbar is the editor of a view** (user, 2026-12-08): there is no Edit form. While Status, source, company, sales person, segment, remarks, dates, sort, grouping, or To do or Everyone differs from the open view, **Save view** (`settings.manage`) sits beside **Reset**, and saves the screen to the view for everyone. Both stay in sight when the filter row is closed. Reset returns to the view as saved, its sort, grouping and mode included. The name, icon and rule are not touched: Rename changes the first two, and the rule is fixed once the view is created. Search is never saved, and the page keeps it after a save.
- **Only quick dates can be saved**, or the dates the view already has, because saved dates move with the business date. With other dates Save is off and says "Pick a quick date to save", and **+ New view** does not offer This screen. The server checks the same.
- A change to a tab that is not open keeps the page: the browser sends the open tab as `open`. A change to the open tab opens it as saved.
- **Reset to default** puts back the name, icon, rule, filters, dates, sort and grouping of the code default. No built-in view is grouped by default. The tab keeps its position and hidden state. It is refused while another view uses the default name.
- A built-in view gets its row the first time it is renamed, edited or hidden. A move writes the position of every view, so it gives every built-in a row.
- View names are unique in the property, ignoring case. Hiding or deleting the open view opens All, or the first tab while All is hidden. So does a link with no view or an unknown one.
- The routes sit under `reservations/views/{key}` (`reservations.views.*`, `settings.manage`): `{key}` is a built-in key or a custom view id of the property; any other key is 404.
- Built: `CreateReservationView`, `UpdateReservationView`, `MoveReservationView`, `HideReservationView`, `ShowReservationView`, `ResetReservationView`, `DeleteReservationView` and `SaveReservationView` (gives a built-in its row) in `app/Actions/Reservations/`; `ReservationViewScreen` (what a view keeps of the screen, and why it cannot); `ReservationViewController`; `ViewTabMenu`, `SavedViewOverlays`, and `ViewNameDialog` in `components/pms/reservations/`. `TabLinks` takes a `menu` per tab and `trailing` controls. The last view on the tab bar cannot be hidden or deleted. Icons: `ReservationViewIcon`, 13 Lucide icons.
- The open view is in the URL as `filter[tab]`: the key of a built-in view (`arrivals`) or the id of a custom one. `view` already holds Cards or List. An old tab link (`filter[status]=arrivals`, `departures`, `in_house` or `dietary`) opens the matching built-in view.
- **The URL holds only what differs from the open view.** A view's values are the defaults; a URL value replaces one for the visit. A filter cleared where the view sets one is sent as `any` (`filter[source]`, `filter[company]`, `filter[sales_person]`, `filter[segment]`, `filter[remark]`, `filter[statuses]`), and To do where the view saves Everyone as `filter[movement]=todo`.
- **Quick dates** (user, 2026-12-08): the stay filter has a list beside the calendar: From today, Today, Tomorrow, Next 7 days, Next 30 days, All dates, and Custom dates, which opens the calendar. Today is the business date. Arrivals and Departures have a day picker in its place: Today, Tomorrow or a date, sent as `filter[day]` (`Y-m-d`). Both tabs, their counts, the export and the Guest list link follow the day; a value that is not a date is ignored. Picking the view's own dates or day clears the filter. Built: `quick-dates.ts`, with the `presets` of `DateRangePicker` and `DatePicker`.
- Each tab count is the reservations its link would show: the view's values with the URL's, except the Status filter, which only the open tab keeps.
- Built: `reservation_views` and `reservation_view_statuses`, `BuiltinReservationView`, `ReservationViewRule` and `ReservationViewIcon`. `ReservationViews` reads the property's views (code defaults merged with stored rows) and the open one; `ReservationDirectory::filters()` lays the URL over the open view, and `count()` counts each other tab. The page gets `views` (visible tabs with counts) and `openView`; `reservationQuery` and `tabQuery` keep only what differs from the open view. The open tab's count is the page total, so the list adds one query (the views). The dashboard Arrivals and Departures tiles link with `filter[tab]`.

## Phase 4: Group by

Built in four commits (user, 2026-12-08): the list by reservation fields, the grouping saved in a view, room fields with room rows, then the export.

`ReservationGrouping` (room fields reuse the `room_group` and `room_type` values of `StayViewGrouping`):

| Kind                            | Values                                                                                          | Rows                          |
| ------------------------------- | ----------------------------------------------------------------------------------------------- | ----------------------------- |
| Reservation field               | Status, Source, Company, Market segment, Sales person, Arrival date, Balance (owing or nothing) | One per reservation           |
| Room field                      | Room type, Room group, Housekeeping status                                                      | One per room                  |
| Room field, more than one value | Meal time                                                                                       | One per room, under each meal |

- The list is paginated, so the server groups: it sorts by the group first, then by the Sort menu, then pages. One count query fills the headings. A heading that runs onto the next page reads "Deluxe (continued)".
- Headings fold in the browser with no request. Room-field headings show rooms, adults and children.
- Cards are grouped under the same headings.
- Export: a bold heading per group in the PDF, a Group column in CSV and Excel.

Decided for room rows (user, 2026-12-08):

| #   | Decision                                                                                                                                                                             |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | No Room status grouping. The stored status of a room is its housekeeping status.                                                                                                     |
| 2   | A guest who changes rooms counts in the room of the list's date while staying then, otherwise in the room of the first night. On the departure day it is the last night's room.      |
| 3   | The money of a booking with more than one room shows on its first room only. Its other rooms read "Billed to {reference}", so one balance never looks like several.                  |
| 4   | Only the rooms the tab is about are listed: those arriving on Arrivals, departing on Departures and staying on In house. The heading counts are the rooms and guests to prepare for. |

```
[⌂ In house 21]  Group: Meal time
▾ Breakfast   12 rooms · 20 adults · 4 children
   SAR-0012  Aminah Yusof  Deluxe 101  2 / 0  Vegetarian
▸ Lunch        5 rooms · 8 adults · 1 child
▾ Dinner       9 rooms · 15 adults · 2 children
```

- Built: the **Group** menu beside Sort and `group_by` in the URL (`ReservationGrouping`; an unknown value is the view's). The grouping stays when another tab opens, like the sort. `ReservationGroups` gives the SQL key and order of each grouping and the headings (`ReservationGroupData`) of the page. Status follows the enum order, names are A to Z, arrival dates are earliest first (latest first when the list sorts by arrival, latest first), and Owing comes before Nothing owing. A group with no value ("No company") comes last. A balance of 0 or a deposit held is Nothing owing.
- Built: a view keeps its grouping in `reservation_views.group_by`. **Save view**, **+ New view**, Reset and Reset to default include it, like the sort. The URL has `group_by` only when it differs from the open view, and `none` turns off a grouping the view saves.
- Built: the room fields, under **One row per room** in the Group menu. `ReservationRoomRows` joins the units to the list query, so a page has 24 rooms. The tab count stays the number of reservations.
    - A row is the reservation with one unit: the dates, guests, room, meals and status are the unit's. Room type is the type of the assigned room, or the booked type with no room.
    - The list's date is the day of Arrivals and Departures, and the first stay date of the other tabs (the business date on All dates). All lists the units that overlap the stay dates.
    - The money shows on the topmost row of the booking in the list. By meal time a room has a row per meal, so its other rows also read "Billed to {reference}". List view says it in Balance, or in the first money column shown; the other money cells are empty.
    - Room types and room groups follow the property's order, and meals their start time. "No room group" comes before "No room yet". A bed uses its own housekeeping status. Day use has no meals.
    - The heading names beds sold one by one apart from rooms ("2 rooms · 4 beds · 8 adults"). Cancelled and no-show units are listed only for a booking with no other unit, and never counted.
- Built: the export keeps the grouping (user, 2026-12-08). `ReservationDirectory::all()` reads the same rows as the list, in the same order, with no pages, and the browser sends `group_by` when it differs from the open view.
    - PDF: one table per group under a bold heading with the same text as the screen ("Breakfast · 12 rooms · 20 adults · 4 children"). Not grouped, one plain table as before.
    - CSV and Excel: a **Group** column first, with the group's name only. Not grouped, no Group column.
    - Room rows are one row per room. A booking's other rooms read "Billed to {reference}" in Balance, with the other money cells empty, so the money adds up once.
    - Groups folded on screen are still exported. Folding only tidies the screen.

## Phase 5: group mode

[Group › Reservations](../03-staff/05-group-mode.md#reservations) reuses the rules, the built-in views, the toolbar, Group by (Property by default) and the export (PDF and Excel join CSV). Fields are the defaults plus a Property column. No saved views in group mode. Relative dates use each property's own business date.

Built in four commits (user, 2026-12-08): the list service across several properties, the tabs and toolbar in group mode, Group by Property, then the export.

Decided (user, 2026-12-08):

| #   | Decision                                                                                                                                                                                            |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Source, Company, Sales person and Segment show only when one property is picked. Their values belong to one property.                                                                               |
| 2   | Grouped by a field whose values belong to a property (Room type, Room group, Source and the like), the heading names the property: "Harimau Ridge Lodge · Deluxe King". Two properties never merge. |
| 3   | A group heading shows money totals only when every row in it has the same currency. Each row keeps its property's currency.                                                                         |
| 4   | Guest names follow today's rule: where the role does not show guests (`guests.view`), the row and the export show the reference, and a name search does not look there.                             |
| 5   | No Fields button and no saved views: no ⋮ in the tabs, no **+ New view**, no **Save view**. **Cards \| List** stays.                                                                                |
| 6   | Export keeps both limits: refused on All dates, 366 days and 5,000 rows at most.                                                                                                                    |
| 7   | "Today" and a view's relative dates are each property's own business date. A picked day or date range is the same calendar dates everywhere. When the business dates differ, a note names them.     |
| 8   | A row opens the [reservation panel](../03-staff/05-group-mode.md#reservation-panel), as before.                                                                                                     |

```
Group › Reservations
[▦ All 70] [→ Arrivals 9] [↦ Departures 5] [⌂ In house 28] [🍴 Diet 4]
[▦ │ ☰] [🔍 Search ] [⏷ Filters 1] [Sort: Arrival ↑ ▾] [Group: Property ▾] [Export ▾]
│ [Property: All ▾] [Status 3 ▾] [Remarks: All ▾] [Dates: From today ▾] [📅 From 08 Dec 2026] │
▾ Harimau Ridge Lodge · 49 bookings
▾ Harimau River · 21 bookings
```

- Built: `ReservationDirectory` lists any set of properties (`ReservationListScope`). A property is a scope of one, with the same queries as before. Each property can have its own day shift, so relative dates follow its own business date; properties with the same shift share one condition, so the queries do not grow with the properties. The Transportation feature is still read once per property, so the group page loads the features of its properties together.
- Built: Group › Reservations shows the built-in tabs and the property list's toolbar (`GroupReservationList`). Decisions 1, 4, 5, 7 and 8 are in. A row is `ReservationListItemData` with its property and currency (`inGroup()`); List view has a Property column first. Group by and the export follow in the next commits. On the All tab a search still looks at every date, as Group › Reservations did before.
- Built: Group by in group mode, **Property** by default (`ReservationGrouping::Property`, offered only there; the property list refuses it). `group_by=none` turns it off. With more than one property listed, a grouping whose values belong to a property (`belongsToProperty()`: Source, Company, Market segment, Sales person, Room type, Room group, Meal time) gives each property its own groups, by property name, under "Harimau Ridge Lodge · Deluxe King". Status, Arrival date, Balance and Housekeeping status merge across properties. Room fields list room rows as on the property list.
- Decision 3 needs no code: group headings show counts only, no money totals.
- Built: the export (decision 6). `GroupReservationExport` reads the rows through `ReservationsReport::rowsFor()` with the screen's scope, so relative dates keep each property's own business date. The browser sends the list's filters with `filter[property]` and `group_by`, and the stay dates. The PDF is the group table (no letterhead) with a heading row per group; CSV and Excel use `ReportSpreadsheet`. A Currency column shows only when the properties use more than one currency.

## Docs to update while building

| Doc                                              | Phases |
| ------------------------------------------------ | ------ |
| [Reservations list](06-reservation-page.md)      | 0–4    |
| [Core reports](../22-reports/01-core-reports.md) | 0, 2   |
| [Group mode](../03-staff/05-group-mode.md)       | 5      |
