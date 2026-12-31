# Stay View

## Purpose

The front desk's main screens: which room or bed each guest is in, with the room status and what needs action. Also called the tape chart.

## Views

Two sidebar items under **Overview**, below Dashboard. Each is its own route. They share one query, one set of Data classes and one filter state.

| View              | Route                 | Shows                                                              | Main use                                               |
| ----------------- | --------------------- | ------------------------------------------------------------------ | ------------------------------------------------------ |
| **Timeline View** | `front-desk.timeline` | Rooms and beds (rows) × nights (columns), with stay and block bars | Planning, assignment, availability                     |
| **Room View**     | `front-desk.rooms`    | One card per room or bed for a single date (`?date=`)              | Today's operations: arrivals, departures, housekeeping |

- Changing view is a normal Inertia visit from the sidebar. There is no in-page mode toggle.
- The sidebar links carry the current filters and Group by choice, so they are kept when you change view.
- Filters, Group by, search and the peek make no request.

## Toolbar

| Control        | Type                                             | Notes                                                                                     |
| -------------- | ------------------------------------------------ | ----------------------------------------------------------------------------------------- |
| Date controls  | Previous, next, **Today**, date range            | Timeline: a window. Room View: one date                                                   |
| **Room group** | Multi-select combobox with counts                | Filter. Items come from `rooms`. Nothing selected means all. Placeholder "e.g. Left wing" |
| **Room type**  | Multi-select combobox with counts                | Filter. Same rules                                                                        |
| **Status**     | Multi-select                                     | Filter by housekeeping status                                                             |
| **Show**       | Multi-select                                     | Room View only: Arriving, In house, Departing, Vacant, Blocked                            |
| **Group by**   | Select, items from `StayViewGrouping::options()` | None, Room group (default), Room type. Remembered in the browser, shared by both views    |
| Search         | Text                                             | Guest, reference or room. Placeholder "e.g. Ahmad or 201"                                 |

- On narrow screens the toolbar scrolls sideways, as the rate calendar toolbar does.
- **Timeline** (decided 2026-12-02, see [Timeline toolbar](#timeline-toolbar)): the toolbar holds the date controls, **Today** and a **Filters** toggle on the left, and **Group by**, **Cell value**, **Settings** and the legend on the right. The filters are in a filter row under the toolbar. Show rates, the rate plan and the other view choices are in the [Settings sheet](#timeline-settings).

### Timeline toolbar

> **Built** (decided 2026-12-02, from Sand Bay feedback). Book and Block are a drag on empty cells, not toolbar modes; see [Pick nights](07-timeline-editing.md#pick-nights). Replaces the Filters sheet in the corner of the date header.

```
┌──────────────────────────────────────────────────────────────────────────────────────────┐
│ ◀ [23 Nov – 2 Dec ▾] ▶ [Today] [⚲ Filters 2]▴  Group by: ≋ Room group ▾  Cell value: ▤ Bars ▾  ⚙ ⓘ │  toolbar
├──────────────────────────────────────────────────────────────────────────────────────────┤
│ [🔍 e.g. Ahmad or 201 ] [Room group ▾] [Room type ▾] [Status ▾]  Clear filters           │  filter row (open)
├──────────────────┬─────┬─────┬─────┬─────┬─────┬─────┬─────┬─────┬─────┬─────┬──────────┤
│                  │Mon23│Tue24│Wed25│Thu26│Fri27│Sat28│Sun29│Mon30│Tue 1│Wed 2│          │  DateHeader
```

| Place | Control                       | Notes                                                                                                                             |
| ----- | ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Left  | Previous, date range, next    | As before                                                                                                                         |
| Left  | **Today**                     | As before                                                                                                                         |
| Left  | **Filters** toggle            | Opens and closes the filter row. Funnel icon while closed, funnel with a cross while open. Its badge is the number of filters set |
| Right | **Group by** menu             | None, Room group, Room type. See [Toolbar menus](#toolbar-menus)                                                                  |
| Right | **Cell value** menu           | Bars, Occupancy, Availability. See [Toolbar menus](#toolbar-menus)                                                                |
| Right | **Settings** (⚙ icon button)  | Opens the [Settings sheet](#timeline-settings)                                                                                    |
| Right | Legend (ⓘ icon button)        | `StatusLegend`, as before                                                                                                         |
| Right | **+ New** menu                | New booking, Trip and Walk-in. See [New menu](#timeline-new-menu)                                                                 |
| Right | **Full screen** (icon button) | See [Full screen](#timeline-full-screen). The rightmost control                                                                   |

- The right side reads, from right to left: Full screen, + New, legend, Settings, Cell value, Group by.
- <a id="timeline-full-screen"></a>**Full screen** (user, 2026-12-11). The button hides the navbar, the breadcrumbs and the rail, so the Timeline fills the browser window; the same button, now **Exit full screen**, brings them back. The support-session and demo banners stay. It lasts until the user leaves the page and is not saved. It is not the browser's own full screen, because there Esc would leave it while Esc also drops a drag and closes a menu here. The button stays at the right edge while the toolbar scrolls sideways (`FullScreenButton` and `useFullScreen`, shared with the rate calendar; the shell's `fullScreen` layout prop).
- **Hides on scroll, phones and tablets only** (below `lg`, 1024 px; user, 2026-12-11). Scrolling down 48 px hides the toolbar and the filter row; scrolling up 12 px, or reaching the first row, brings them back. The date header always stays. A sideways scroll does not count. The toolbar stays as it is during a drag on the grid, while a menu is open or while the keyboard is in it, and when the grid could not scroll without it. The grid changes height once and then slides 200 ms as one layer, none with reduced motion (`HidingToolbar`; the rule is `nextHiding()`, unit tested).
- <a id="timeline-new-menu"></a>**+ New** (decided 2026-12-31, for Tanini). The Reservations list's New menu (`NewBookingMenu`) without Import arrivals, for staff with `reservations.manage`. **Trip** shows under the same rule as there (`TripLodges::offersTrips`). No date is passed; to book set nights, staff pick the cells. The form's back arrow and Cancel return to the Timeline with its window and filters ([Back link](../12-reservations/05-booking-form.md#back-link)). It stays at the right edge with Full screen while the toolbar scrolls sideways. On mobile (below `sm`) it shows only the plus icon. The Room View and the group timeline do not have it.
- <a id="toolbar-menus"></a>**Toolbar menus** (decided 2026-12-02, moved out of Settings). Group by and Cell value are dropdown menus, not selects (`GroupByMenu`, `CellValueMenu` in `view-menus.tsx`). The trigger is an outline button that reads `{label}: {icon} {choice}` with a chevron, for example "Group by: ≋ Room group ▾". It is the same size as the other toolbar buttons. On mobile (below `sm`) the label is hidden and kept for screen readers, so it reads "≋ Room group ▾". The menu lists each choice with its icon and a check on the current one. Icons: None `List`, Room group `Layers`, Room type `BedDouble`; Bars `ChartGantt`, Occupancy `Users`, Availability `DoorOpen`. The Cell value menu ends with the note "Occupancy and Availability fold each row to its count per night. Open a row to see its bars." Where each choice is saved does not change.
- **Filter row.** A collapsible row under the toolbar, closed by default. It holds Search, Room group, Room type and Status side by side, each with its label above it. Search takes the space left over. Room group, Room type and Status each show one badge for what is picked, "Selected (2)", with the names in its tooltip (`summarize` on `MultiCombobox`). **Clear filters** (outline) shows only while a filter is set. The row slides open and closed (a 200 ms height transition on the `Collapsible` panel, none with reduced motion). Group by is a toolbar menu, not in this row, because it changes the headings, not which rooms show. Changes apply as they are made, with no request, as in the sheet before. The row's open or closed state is remembered in the browser (`filtersOpen`). The toggle and the row are one `Collapsible` (`StayViewFiltersToggle`, `StayViewFilterRow`); the fields are `StayViewFilterFields`, shared with the Room View's sheet.
- The **Filters** badge counts each picked room group, room type and status, plus one for a search with text (`activeFilterCount()`). Group by is not counted. The badge shows while the row is closed, so a hidden filter is never forgotten.
- The Filters sheet and its button in the corner of the date header are removed. While prices show, the corner holds the rate plan menu (see [Rate editing](07-timeline-editing.md#which-prices)); otherwise it is empty.
- **Past the range** (decided 2026-12-02). When the nights do not fill the width, the space after the last night is hatched faintly, with no cells, so it does not read as empty nights. Its header holds an **Extend days** menu (calendar icon and label) with **7 days**, **14 days** and **21 days**. A choice keeps the start and moves the end later (`extendWindow()`, unit tested) and reloads only the window's data. A choice that would pass 30 days is disabled, and the menu hides at 30 days. The space comes from `DateGrid`'s `renderAfter`; without it a grid ends at its last night.
- The Room View toolbar does not change: it keeps Show, the Filters sheet and Group by.

### Timeline settings

> **Built** (decided 2026-12-02). Property and browser choices (decided 2026-12-04).

The ⚙ button opens a **Settings** Sheet on the right. It changes how the grid looks, never which rooms show, so nothing in it is a filter. Group by and Cell value are [toolbar menus](#toolbar-menus), not in the sheet. The sheet shows one list with no part headings (decided 2026-12-04); the property's choices come first:

- **Property** choices are saved in `timeline_settings`, so every staff member reads the Timeline the same way. Staff without `settings.manage` see them disabled.
- **Browser** choices are remembered on this device (`estatell:stay-view:timeline`, `useStayViewPreferences`), never in the URL. Blocked storage falls back to the defaults. Cell value is saved with these. Group by keeps its own key and its `group_by` URL value, shared with the Room View (`useStayViewGrouping`).

```
┌ Timeline settings ─────────────── ✕ ┐
│ Occupancy rows                      │
│ [ Σ Total | Split | Both ]          │
│ Occupancy position                  │
│ [ ⬆ Top | ⬇ Bottom ]                │
│ Default prices from [ Room Only ▾ ] │
│ Layout                              │
│ [ ☰ Normal | ☷ Compact ]            │
│ Show room status             [●  ]  │
│ ┌ Show rates                 [●  ]┐│
│ │ Rate plans [Room Only ×][TG ×]  ││
│ │ Edit rates                 [  ●]││
│ └─────────────────────────────────┘│
│ Show activities & facilities [●  ]  │
│ [Collapse all]  [Expand all]        │
└─────────────────────────────────────┘
```

| Setting                          | Saved    | Options                   | Default     | Notes                                                                                                                                                                                                                                                                                                                          |
| -------------------------------- | -------- | ------------------------- | ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Occupancy rows**               | Property | Total, Split, Both        | Split       | A toggle group (`Sigma`, `Rows2`, `Rows3`). Only when the property sells rooms and beds. See [Occupancy rows](#occupancy-rows)                                                                                                                                                                                                 |
| **Occupancy position**           | Property | Top, Bottom               | Bottom      | A toggle group (`OccupancyPosition` enum). Where the occupancy rows stay while the rooms scroll. See [Occupancy rows](#occupancy-rows)                                                                                                                                                                                         |
| **Default prices from**          | Property | The property's rate plans | First plan  | The plan the prices show when the Timeline opens. Picking the first plan saves null, so a reorder keeps "first plan"                                                                                                                                                                                                           |
| **Layout**                       | Browser  | Normal, Compact           | Normal      | A toggle group, each choice with an icon (`Rows3`, `Rows4`). See [Compact layout](#compact-layout)                                                                                                                                                                                                                             |
| **Show room status**             | Browser  | Switch                    | On          | Shows or hides the housekeeping and do-not-disturb icons in the row labels                                                                                                                                                                                                                                                     |
| **Show rates**                   | Browser  | Switch                    | On          | Shows or hides the rate row                                                                                                                                                                                                                                                                                                    |
| **Rate plans**                   | Visit    | The property's rate plans | The default | Inside the Show rates card. One or more plans; changes them until the page reloads, not saved. The rate row's plan menu changes the same choice. On a phone this is the only place, because the corner has no room for the menu. When several room types are on screen and no price shows, the card says to group by Room type |
| **Edit rates**                   | Browser  | Switch                    | Off         | Click a price to change it. Inside the Show rates card. Only for `rates.manage`. See [Rate editing](07-timeline-editing.md#rate-editing)                                                                                                                                                                                       |
| **Show activities & facilities** | Browser  | Switch                    | On          | Shows only when the Facilities feature is on                                                                                                                                                                                                                                                                                   |
| **Collapse all / Expand all**    | Browser  | Two buttons               | —           | Folds or opens every row and heading. See [Collapsible rows](#collapsible-rows)                                                                                                                                                                                                                                                |

- **Saving.** A property choice saves at once through `PUT settings.timeline.update` (`can:settings.manage`, `UpdateTimelineSettings`), shown before the server answers (an optimistic update) and reloading only `timelineSettings`. A success shows no toast. Each change is logged (`timeline_settings.updated`).
- **Table.** `timeline_settings`: `property_id` (unique), `occupancy_position` (`top` or `bottom`, default `bottom`), `occupancy_rows` (`total`, `split` or `both`, default `split`), `default_rate_plan_id` (nullable, null on delete), timestamps. No row means the defaults, so nothing is seeded; the first save creates it. The default plan must be an active plan of the property.
- **Props.** The Timeline gets `timelineSettings` (`TimelineSettingsData`), `occupancyPositionOptions`, `occupancyRowsOptions` and `canManageTimelineSettings`.
- The occupancy position and plan once saved in the browser are no longer read.
- Browser choices are per device, not per user. Two staff on one desk PC share it.

### Compact layout

> **Built** (decided 2026-12-02).

Compact shows more rooms on screen. Every label and stay bar is one line. Normal is the grid as before.

| Size        | Normal | Compact |
| ----------- | ------ | ------- |
| Row         | 48 px  | 36 px   |
| Heading     | 56 px  | 36 px   |
| Label width | 288 px | 224 px  |
| Night width | 88 px  | 64 px   |

- **Phones and tablets** (below `lg`, 1024 px; user, 2026-12-11) always show Compact, whatever the choice, so the Layout setting hides there. The label column is narrower: 160 px on a tablet, 112 px on a phone (`timelineSizes()`, unit tested). On a phone a heading takes up to two lines and a folding row drops its (n). The group Timeline keeps its own sizes, its (n) and its unit counts.
- **A phone held sideways** (`useShortScreen`, the `short` variant) shows one slim Occupancy row, 28 px with only the percent of every unit, whatever the Occupancy rows choice.
- Nights are narrower, so more days fit, and still wide enough for a name on a 2-night bar. The group Timeline keeps its own month size (`compact` in `SIZES`); the property's Compact is `oneLine`.
- **Labels.** The muted detail sits beside the name, not under it, with no middle dot. It is cut short first, so the name always shows (`roomLabelText()` and `foldDetail()` in `row-label.ts`, unit tested).

| Row                  | Group by Room type                  | Room group or None              |
| -------------------- | ----------------------------------- | ------------------------------- |
| Room                 | `301`                               | `301` then muted `Family Suite` |
| Dorm bed             | `Bed A`                             | `Bed A` then muted `D1`         |
| Folding row          | `› 301 (1)`                         | `› 301 (1)` then muted type     |
| Activity or facility | `Meeting Room` then muted `5 items` | same                            |

- **Stay bars.** One line: source badge, group ◆, name, then the muted adults, children and unit counts, then the status. The status shows from 3 nights (2 in Normal). On a short bar the name is cut first, then the counts. The hover card still has everything.
- Block, day use and facility day bars are already one line. Occupancy and Availability, folding and the rate row work the same.
- **Occupancy rows.** With one row, the occupancy bar fills the night, with 6 px on each side (40 px wide in Normal), and the label reads "Available / Occupancy". With two or three rows, each row is one line with only the percent. See [Occupancy rows](#occupancy-rows).

## Occupancy rows

> **Built** (decided 2026-12-03). Total, Split and Both, and the new labels (decided 2026-12-04).

A property that sells both private rooms and shared dorms chooses its rows with **Occupancy rows** in the [Timeline settings](#timeline-settings) (a property choice, `timeline_settings.occupancy_rows`, `TimelineOccupancyRows` enum). The room type's sell unit decides which row a room or bed counts in. The choice shows only for such a property; any other property always has one row.

| Choice              | Rows                                   |
| ------------------- | -------------------------------------- |
| **Total**           | All units                              |
| **Split** (default) | Private rooms, Shared dorms            |
| **Both**            | All units, Private rooms, Shared dorms |

| Row               | Counts                                              | Label                             |
| ----------------- | --------------------------------------------------- | --------------------------------- |
| **All units**     | Every room and bed as one unit, as before the split | All units, and how many units     |
| **Private rooms** | Rooms of Private room types (`sell_unit = room`)    | Private rooms, and how many rooms |
| **Shared dorms**  | Beds of Shared dorm types (`sell_unit = bed`)       | Shared dorms, and how many beds   |
| One row           | Every unit, when there is only one row              | Available / Occupancy             |

- **Order.** The All units row sits on the outer edge: first at the Top, under the dates, and last at the Bottom, above the bottom edge (`orderForPosition()`, unit tested). Private rooms is always above Shared dorms.
- **Position.** Top keeps the rows under the dates. Bottom (the default) keeps them above the bottom edge. They never show in both places. At the top, they sit above the pinned rate row.
- **Cell.** Normal: a bar, then percent and free / total on one line (`21% (30/38)`), 40 px a row. Compact: only the percent, 28 px a row, with the counts on hover. Group mode: percent over free / total.
- **Occupancy** is occupied ÷ (total − blocked). A night with no room yet counts as sold in the row of its room type, and in All units.
- The counts follow the filters. The property's rooms decide which rows there are, so a filter that hides every dorm keeps the Shared dorms row and shows "–".
- A Shared dorm bought out by one group counts in Shared dorms, because its beds are sold.
- **All units mixes rooms and beds.** A room and a bed each count as one unit, so the percent is of units, not of rooms or guests. The label says "units" for that reason. This reverses the 2026-12-03 decision that there is no total.

## Cell values

> **Built** (decided 2026-12-02). Checked against the Sandbay Resort local data.

**Cell value** decides what a folded row shows in its date cells.

| Cell value       | A folded row shows                   |
| ---------------- | ------------------------------------ |
| **Bars**         | Nothing is folded. The grid as today |
| **Occupancy**    | What is used on that night           |
| **Availability** | What is still free on that night     |

| Row                        | (n) after the name | Occupancy                                          | Availability                                |
| -------------------------- | ------------------ | -------------------------------------------------- | ------------------------------------------- |
| Room sold by room          | 1                  | 1 when a stay holds the night, else blank          | 1 when free, else 0                         |
| Dorm (room sold by bed)    | Beds               | Beds a stay holds                                  | Beds with no stay and no block              |
| Activity                   | No (n)             | The most Confirmed seats at one time; blank when 0 | How many − Occupancy; 0 in the warning tone |
| Facility                   | No (n)             | The most Confirmed items at one time; blank when 0 | How many − Occupancy; 0 in the warning tone |
| Room type or group heading | Rooms or beds      | Sum of its room and dorm rows                      | Sum of its room and dorm rows               |
| Activities or Facilities   | Row count          | No total: the capacities do not add up             | No total                                    |

- **A room counts as a room, not as guests.** A room with 2 guests of 4 is sold, so it shows 1 used and 0 free. (Sandbay: room 101 on Fri 27 Nov has 2 guests.)
- **Activities and facilities use the busiest time**, the number the facility cell already shows (see [Facilities section](../33-facilities/05-timeline-and-report.md#facilities-section-on-the-timeline-view)). Only Confirmed bookings count. So Occupancy + Availability is always How many. (Sandbay: Meeting Room on Mon 23 Nov has 3 bookings, two of them at 07:00, so 2 used and 3 free.)
- A night counts when a stay holds it in `unit_nights`, the same rule as the footer. A day use holds no night, so it does not count.
- **0 is blank in Occupancy** (decided 2026-12-02), for rooms, dorms and headings, so the nights in use stand out. A folded dorm with Bars shows beds used the same way. Availability keeps its 0.
- **Blocks.** A row blocked on a night shows `–` there, in both modes. A block is never counted as used, and a blocked bed is not free. A dorm with some beds blocked shows its numbers for the other beds.
- Units with no room (the Unassigned lane) are not counted in any row or heading. The footer still counts them, as before.
- A heading shows its total only when Cell value is Occupancy or Availability, and also while it is folded. With Bars it shows its name and row count, as before.
- The numbers come from the loaded `stays`, `blocks`, `rooms`, `facilities` and `facilityCells` in the browser (`cellValues()` and `headingTotals()`, pure functions, unit tested). They use the rooms and stays the filters leave on screen, like the footer. No new prop and no request.
- With Group by Room type and Show rates on, a room type heading shows its total on top and the price under it.
- Weekend and today shading, past columns and the rate row do not change.

```
Occupancy, Group by Room type (Sandbay local data)
                           │Mon│Tue│Wed│Thu│Fri│Sat│Sun│Mon│Tue│Wed│
                           │ 23│ 24│ 25│ 26│ 27│ 28│ 29│ 30│  1│  2│
▾ Garden Room        (10)  │   │   │   │   │ 1 │ 1 │   │   │   │   │  heading total
  › 101              (1)   │   │   │   │   │ 1 │ 1 │   │   │   │   │
▾ Water Villa         (4)  │   │   │ 1 │ 1 │   │   │   │   │ 1 │ 1 │
  › V1               (1)   │   │   │ 1 │ 1 │   │   │   │   │ 1 │ 1 │
▾ Aquapolis Dorm (36 beds) │   │   │   │   │   │   │   │   │   │   │
  ⌄ 600 (6)          A     │   bars of bed A on the same row       │  open: bars, no numbers
                     B … F │   bars, one short row per bed         │
▾ Activities               │                                       │  no total
  Public onsen             │   │   │   │   │   │   │   │   │ 1 │   │  no fold, blank when 0
  25 people                │                                       │
▾ Facilities               │                                       │
  Meeting Room             │ 2 │ 1 │   │   │   │   │   │   │   │   │
  5 items                  │                                       │
```

With Availability the same V1 row reads `1 1 0 0 1 1 1 1 0 0` and Meeting Room `3 4 5 5 5 5 5 5 5 5`.

### Collapsible rows

- With Occupancy or Availability, every room and dorm row starts folded (`›`) and shows its number. Opening it (`⌄`) shows the bars on the same row, in place of the numbers. The name is not repeated on a second row.
- Activity and facility rows never fold and show no (n): they show their number in their own cell, and with Bars a day bar (see [Facilities section](../33-facilities/05-timeline-and-report.md#facilities-section-on-the-timeline-view)).
- An open room keeps its housekeeping and do-not-disturb icons in the label.
- An open dorm puts its first bed on its own row, with the bed name on the right of the label. Each other bed gets a row with only its bed name, and a dashed line separates the beds of one dorm.
- With Bars, a dorm can still fold its beds, open by default. A folded dorm shows the beds used per night. A room sold by room has nothing to fold.
- Headings keep their totals while their rows are open.
- Folding or opening a row or heading is animated (200 ms): the rows below slide to their new place and new rows fade in (`DateGrid` `animateRows`). Scrolling never animates, and reduced motion turns it off.

```
Folded                          Open
› 101 (1)        │ 1 │ 1 │      ⌄ 101 (1)        🧹 │ [Ali …    ] │
  Garden Room                     Garden Room
› 600 (6)        │ 2 │ 2 │      ⌄ 600 (6)      A 🧹 │ [Tan …    ] │
  Aquapolis Dorm                  Aquapolis Dorm    ┊- - - - - - -┊
                                               B ✓ │ [Lee …    ] │
```

- Which rows are open is remembered in the browser with the other settings. **Collapse all** and **Expand all** in Settings fold or open every row and heading. Changing Cell value starts again from the defaults. The rows come from `foldRows()` in `fold-rows.ts`, unit tested.
- Drag and drop works only on open rows, because a folded row has no bars.
- Room group and Room type are multi-select comboboxes with a room count on each item; Status lists the housekeeping statuses. The choices, Group by and search are written to the URL without a request.
- Group by sets the row or card headers only. Filters decide which rooms appear.
- Group by is remembered in the browser (`estatell:stay-view:group-by`, `useStayViewGrouping`), one choice for the Timeline and Room View. A `group_by` in the URL wins, then the stored choice, then Room group, so a shared link keeps its grouping. Picking one saves it and writes the URL, with no request. Blocked storage falls back to Room group. The filters are not remembered: they live in the URL only, so a forgotten filter never hides rooms.
- Beds stay under their dorm in every option. With Room type, dorm beds group under the dorm's room type. With None, beds list under their room's number.
- Each header shows its row count. On the Timeline a header can collapse, as in the rate calendar.

## Timeline View screen

The page is a Grid calendar: no `PageHeader`, the toolbar on top and the grid filling the window. It uses the `fixed` layout variant, like the [rate calendar](../08-rates/02-daily-rates-and-restrictions.md).

```
┌ Timeline View ───────────────────────────────────────────────────────────────────┐
│ ◀ 12 Jun – 25 Jun ▶  [Today]  [⚲ Filters 3]          [↖│＋│⦸│⊘]  ⚙  ⓘ │  StayViewToolbar
├───────────────┬───────┬───────┬───────┬───────┬───────┬───────┬───────┬──────────┤
│               │ Fri 12│ Sat 13│ Sun 14│ Mon 15│ Tue 16│ Wed 17│ Thu 18│   …      │  DateHeader
│ Deluxe ⌄      │ RM240 │ RM280 │ RM280 │ RM240 │ RM240 │ RM240 │ RM240 │          │  NightlyRateRow
│ Walk-in ⌄     │       │       │       │       │       │       │       │          │
├ Left wing ────┴───────┴───────┴───────┴───────┴───────┴───────┴───────┴──────────┤  GroupHeader
│ 201 Deluxe  ● │▐ Ahmad Faris · 2A ████████▌   │▐ Lim Wei ███████▌                │  RoomRow + StayBar
│ 202 Deluxe  ◐ │       │▐◆ ABC Corp · Tan Mei ██████████████████▌                 │
│ 203 Deluxe  ✕ │░░░░░░ Maintenance ░░░░░░░░░│       │       │       │       │      │  BlockBar
├ Dorm A ───────┴───────┴───────┴───────┴───────┴───────┴───────┴───────┴──────────┤
│   Bed A1      │▐ Sarah T ███▌ │       │▐ Tom K ██████████▌                       │
│   Bed A2      │       │   +   │       │       │       │       │       │          │  empty cell → CellActions
├───────────────┼───────┼───────┼───────┼───────┼───────┼───────┼───────┼──────────┤
│ Private rooms │  3/8  │  1/8  │  2/8  │  4/8  │  5/8  │  6/8  │  5/8  │          │  InventoryCells
│ Shared dorms  │  1/4  │  0/4  │  0/4  │  2/4  │  2/4  │  3/4  │  3/4  │          │
└───────────────┴───────┴───────┴───────┴───────┴───────┴───────┴───────┴──────────┘
 ● clean  ◐ dirty  ✕ out of service   ▌ balance due   ◆ group   ⓘ legend             StatusLegend
```

- A stay bar is one segment: the nights in the same room or bed. A room move starts a new bar in the new row. A bar clipped by the window shows an open edge: a dashed left border when the stay began before the window.
- **Half cells.** A stay bar runs from the middle of the arrival column to the middle of the departure column, so a departure and an arrival on one day share that column (left half out, right half in). A room move uses the same edges at the handover day. A bar cut by the window is flush at the cut edge. Block bars stay full-cell.
- **Day use.** A cell has four quarters. A departure takes the first two, and an arrival takes the last two. A day use takes the third quarter, and then the arrival on that date takes the fourth quarter only. A day use is placed by date, never by its hours: the hours are in the hover card. A room with more than one day use on a date shows one marker with the count, and the hover card lists each with its hours. A room that sells beds shows the marker on each of its beds. With `reservations.view`, a marker of one day use opens its reservation, and the hover card links the reference of each day use. Without it the marker is only a label and a hover card. There is no peek sheet for day use yet. Only live day use blocks with a room are drawn: a cancelled or no-show block and a block with no room are left out. The server sends them as `dayUses` (`DayUseData`).
- **Row label.** A room row reads the room number over its room type. A bed row reads "Bed D1" over "D4 · 4-Bed Dorm" (room number and room type), with the housekeeping icon on the right.
- The bar label is the guest and pax, with the unit status as a `StatusBadge`.
- **Group bookings.** One bar per unit, each in its own room or bed. Every bar of a group has the `◆` marker and the group name. A label reads `ABC Corp · Tan Mei`, or `ABC Corp · Unit 2` with no named guest. Hovering a bar softly highlights the other bars with the same `reservationId`. A group booking is a reservation with a group name, so there is no separate group id. Status is per unit. The balance-due flag is the reservation's.
- **Sticky group heading.** While the rooms of a group scroll, its heading stays under the date header, with its price cells, and the next heading pushes it up. `DateGrid` has an optional `stickyGroups` prop for this; the Timeline View turns it on.
- The occupancy rows count only the visible rows, so it matches the screen.
- **Nightly rates.** A price is shown only next to the rooms it is for. A **Rate plans** multi-select sits inside the **Show rates** card in the [Settings sheet](#timeline-settings) (default: the property's **Default prices from** plan). Each price is that plan's price for a room type and night, or "–" when the plan has no price, does not sell that room type, or is closed that night. Derived plans use the same calculation as the rate calendar, so the numbers match. Package and day use plans are not listed: their price is not for one night.
    - **Group by Room type:** each group heading shows its own room type's prices in its date cells. With several plans picked, each plan gets its own row under the heading instead ([Several plans](07-timeline-editing.md#several-plans)).
    - **Other grouping, with all rooms on screen of one room type** (for example a Room type filter with one type): one row under the date header. Its label reads "Nightly rate · {currency}" over the room type and plan.
    - **Other grouping, with several room types on screen:** no price is shown, because one price would not be right for every room. The pinned row shows the hint instead.
    - **Edit rates** (built 2026-12-02): with the switch on and `rates.manage`, a click on a price opens the rate sheet, and each plan in the price's hover card opens that plan's sheet. The date header's corner holds a plan menu that changes **Rate plans**, and with several room types on screen that menu is disabled, with a tooltip saying to group by Room type. See [Rate editing](07-timeline-editing.md#rate-editing).
    - Changing the plans or the **Show rates** toggle makes no request. The plans last for the visit; **Show rates** is remembered in the browser. Neither is in the URL.
    - **Hover card.** Hovering a price shows every rate plan of that room type for that night, with the chosen plan in medium weight, "–" for no price and a struck-through price for a stop sell night. It reads the loaded rates, so it makes no request.
- **Bar second line.** Under the guest name a stay bar shows icons with counts, with no "4P" or "2A" text: adults (person icon), children (baby icon, only when there are any) and units of the reservation (layers icon, only for a group of 2 or more). The counts are also in the bar's accessible label.
- **Booking source badge on the bar.** Each stay bar starts with the source badge in `sm` size, before the group marker and the guest name. The name is in the bar's accessible label ("via Walk-in"), and the badge has no tooltip of its own, since the hover card names it.
- **Bar hover card.** Hovering a bar for 300ms shows a card from the loaded data, with no request. A stay bar shows the source badge (`BookingSourceBadge`, large, no tooltip), the guest name, "{reference} · {n} unit(s)" (the units the whole reservation holds), "via {booking source}", then Status, Booked on (the day the reservation was made, in the property time zone), Stay (arrival – departure, nights), Room, Guests (adult and child icons with counts) and Payment ("Balance due" or "Nothing due", the flag only; the amount stays in the peek sheet). With `reservations.view`, a full-width button under the details opens the reservation ("Open group booking" for a group). A block bar shows "Blocked", the reason, the dates and the room. `StayData` carries `unitCount`, `bookedOn` and `source` (`BookingSourceBadgeData`), read with one extra eager load, so the query count does not grow with the stays.
- Clicking a stay bar opens **`StayPeekSheet`**. With `reservations.view`, double-clicking a bar opens its reservation page, so a single click waits 250 ms for a second click before the sheet opens (`clickOrDoubleClick`). A keyboard click, a touch tap and a user without `reservations.view` open the sheet at once. Starting a drag drops a waiting click. Clicking an empty cell opens **`CellActions`**: New booking and Block room (see [Empty cell](07-timeline-editing.md#empty-cell)).
- **Editing.** Dragging a bar to another room, dragging its edges to change dates, the Unassigned lane and the empty cell click are in [Timeline editing](07-timeline-editing.md).

## Room View screen

```
┌ Room View ───────────────────────────────────────────────────────────────────────┐
│ ◀ Fri 12 Jun 2026 ▶ [Today]  Show ⌄  Filters  Group by [None|Room group|Type]  ⓘ │
│ (Arriving 5) (Departing 3) (In house 7) (Vacant 4) (Blocked 1)                    │  day summary badges
├ Left wing  4 ────────────────────────────────────────────────────────────────────┤
│ ┌────────────────────┐ ┌────────────────────┐ ┌────────────────────┐             │
│ │ 201       (✓Clean) │ │ 202    !  (◐Dirty) │ │ 203       (✓Clean) │             │
│ │ Deluxe             │ │ Deluxe             │ │ Deluxe             │             │
│ │ ╭────────────────╮ │ │ ╭────────────────╮ │ │ ╭────────────────╮ │             │
│ │ │ In house       │ │ │ │ Departing      │ │ │ │ Vacant         │ │             │
│ │ │ Ahmad Faris·2A │ │ │ │ ◆ Tan Mei · 1A │ │ │ ╰────────────────╯ │             │
│ │ │ Out 14 Jun     │ │ │ │ Out 12:00      │ │ ├────────────────────┤             │
│ │ │ Balance due    │ │ │ ╰────────────────╯ │ │  + New  │  ⦸ Block │             │
│ │ ╰────────────────╯ │ │ ╭────────────────╮ │ └────────────────────┘             │
│ ├────────────────────┤ │ │ Arriving       │ │                                     │
│ │  🔕 Do not disturb │ │ │ Raj K · 2A     │ │                                     │
│ └────────────────────┘ │ │ In 14:00       │ │                                     │
│                        │ ╰────────────────╯ │                                     │
│                        ├────────────────────┤                                     │
│                        │      ◐ Clean       │                                     │
│                        └────────────────────┘                                     │
└──────────────────────────────────────────────────────────────────────────────────┘
```

- The day summary is a row of `StatusBadge`s, one for each state with its count, in the tone of the state.
- A card is a plain `bg-card` box with three parts:
    - **Header**: the room or bed, the type, `!` for priority, 🔕 for do-not-disturb and the housekeeping chip (icon and label).
    - **State box**: an inner rounded box tinted with the tone of the state (`RoomDayState::tone()`): Arriving info, In house success, Departing warning, Blocked danger, Vacant muted. It shows the state label in the tone color, then the guest and pax, the arrival or departure time and "Balance due" in warning text. A blocked box shows the reason and the last night.
    - **Footer**: the actions that apply, side by side with equal width and a border between them. A card with no action has no footer.
- A room with a departure and an arrival on the date shows two state boxes, Departing first.
- Cards in one grid row have the same height: the state box grows to fill the card, and is at least 64px high (`min-h-16`).
- A dirty room that must be ready today shows `!`, from the housekeeping `priority`.
- Clicking a state box with a stay opens the same `StayPeekSheet`.
- There is no rate row, no bars and no footer under the board. The day summary replaces the board footer.
- Cards are ordered by the Group by choice, then by room number.

### Vacant card

A card is **Vacant** when the room or bed has no stay and no block on the date. A guest who leaves on the date makes it **Departing**, and a block makes it **Blocked**.

| Case                          | The card shows                                                                                     |
| ----------------------------- | -------------------------------------------------------------------------------------------------- |
| Vacant                        | Room, type, housekeeping status icon, "Vacant"                                                     |
| `reservations.manage`         | **New** in the footer: the booking form with the room or bed, the date and `back=rooms`            |
| `rooms.block`                 | **Block** in the footer: the Block room Dialog with the room fixed and the date as the first night |
| Date before the business date | No New and no Block, the same rule as the Timeline cell                                            |
| Dorm room                     | One card per bed                                                                                   |

- Clicking the card body of a vacant card does nothing. There is no stay to show.

### Quick changes

- The quick changes are footer buttons. **Clean** (mark clean) shows on a dirty card, on any date. **Do-not-disturb** shows on a card with a guest in house, and only when the date is the housekeeping date, because `SetDoNotDisturb` always sets it for the housekeeping date. A vacant card has no do-not-disturb toggle, because there is no guest to disturb.
- Both need `housekeeping.update`. Without it the card shows the status and the 🔕 icon only.
- Both use the housekeeping routes (`housekeeping.rooms.status`, `housekeeping.rooms.dnd`) with an Inertia 3 optimistic update. The routes redirect `back()`, so the Room View keeps its date and filters, and the Housekeeping board still returns to itself.
- A refusal is not an error response: the route flashes an error `toast` and redirects back. The reload sends the real `rooms`, which puts the card back.

## Peek sheet

`StayPeekSheet` is a Sheet on the right, so the grid stays visible.

```
┌ Tan Mei ──────────────────── ✕ ┐
│ Res. R-10517                     │
│ [Checked in] Balance due         │
│ ─ Stay ──────────────────────    │
│  Booked on, Arrives, Departs,    │
│  Nights, Guests, Room            │
│ ◆ ABC Corp             3 units   │
│ ╭ ◉ 202 Deluxe   Checked in ╮    │
│ │   Tan Mei                 │    │
│ ╭ ○ 203 Deluxe   Checked in ╮    │
│ │   Raj K                   │    │
│ ╭ ○ 204 Deluxe   Confirmed  ╮    │
│ │   Siti A                  │    │
│ ──────────────── footer, fixed ─ │
│ ╭──────────────────────────────╮ │
│ │ Room total ⓘ        1,629.00 │ │
│ │ Paid                1,946.22 │ │
│ │ ──────────────────────────── │ │
│ │ Balance [Deposit held]       │ │
│ │                    -1,233.22 │ │
│ ╰──────────────────────────────╯ │
│ [Open group booking]             │
└──────────────────────────────────┘
```

- The summary and the group list come from `stays`. Stay comes first, then the group list. The money box loads on open with `useHttp` and a `Skeleton`.
- The footer holds the money box and one link: **Open reservation**, or **Open group booking** for a group (a group is one reservation, so both go to the reservation page). Check in, Check out, Move and Record payment are done there for now, because the project allows one overlay level and their dialogs would sit on top of the Sheet. The footer needs `reservations.view`; without it the Sheet shows the summary only.
- The money box shows the same figures as the reservation card: Room total (room nights only, see the tooltip), Paid, "+ X billed to company" when a company is billed, and Balance. The balance is red when above 0, and "Deposit held" shows when it is below 0. Folio lines are not shown; they are on the reservation page. The figures come from `GET front-desk/stays/{reservation}/folio` (`front-desk.stays.folio`, `StayFolioPeek`), which needs `front-desk.view` and `reservations.view`. `StayFolioPeek` reads them through `ReservationDirectory::money()`, the query of the reservations list, so the two always agree.
- The group list (`GroupUnitCards`) shows the group name with ◆ and the unit count, then one radio card per unit: room, guest and status. The checked card is the unit on show; pick another to show it in the Sheet. It holds only units loaded for the dates on screen. The list has a max height and scrolls inside with the open unit kept in view. While the list shows, the group name is not repeated in the badge row.
- New booking from an empty cell goes to the booking form page with the room and date filled in. Block room opens a Dialog with the shared `RoomBlockForm`. See [Empty cell](07-timeline-editing.md#empty-cell).

## Data loading

The server sends compact, normalized data. The browser derives everything it shows. See [Data loading](../design-system/08-data-loading-and-grids.md).

### Props

| Prop                  | Content                                                                                                                                                                                                                                                                                       | Loaded                   |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ |
| `window`              | from, to, today, business date                                                                                                                                                                                                                                                                | Immediate                |
| `rooms`               | All rooms and beds: id, label, room group, room type, sell unit, room status (`HousekeepingStatus`; out of service comes from `blocks`), priority, do-not-disturb                                                                                                                             | Immediate (bounded list) |
| `stays`               | Units overlapping the window: unit id, reservation id and reference, room type, guest label, pax, unit status, tone, balance-due flag (the reservation's), group name, arrival and departure time, **segments** (row key `room-{id}` or `bed-{id}` + first and last night, cut to the window) | Immediate                |
| `blocks`              | id, room or bed, first and last night, reason                                                                                                                                                                                                                                                 | Immediate                |
| `rates`               | Price per room type, rate plan and date for the active rate plans, and the plan list in order. Timeline View only                                                                                                                                                                             | Immediate                |
| `version`             | Hash of the latest change for this property and window                                                                                                                                                                                                                                        | Immediate                |
| `canViewReservations` | Whether the user has `reservations.view`: it shows the money box and the link in the peek sheet                                                                                                                                                                                               | Immediate                |
| `filters`, `options`  | Current filters, Group by and date (from the URL) and `EnumSelect` items                                                                                                                                                                                                                      | Immediate                |

- Segments come from `unit_nights`. Consecutive nights in the same room or bed form one segment. A room move creates a new segment.
- Timeline default window: 14 days. Maximum: 31 days (a whole month, for the group timeline's Month view).
- Room View uses the same query with `from = to = date`, and leaves out `rates`. `window`, `blocks` and the rows use the date. `stays` start one night earlier, because a guest who leaves on the date holds no night on it and the card still shows the departure.
- The balance-due flag comes from one grouped query for all stays in the window, not one query per stay.

### Done in the browser (no request)

| Work                                                       | Function or component                                                        |
| ---------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Place bars: column start, span, clipped left or right edge | `projectBars()` (pure function, unit tested)                                 |
| Filter by room group, room type, status, search text       | `filterStays()` (pure function, unit tested)                                 |
| Group rows or cards by room group or room type             | `StayViewTimeline`, `RoomsBoard`                                             |
| Footer availability and occupancy per date                 | `inventoryByKind()` and `summarizeInventory()` (pure functions, unit tested) |
| Group highlight, group list, peek summary                  | From `stays`                                                                 |

### Done on the server

| Work                           | How                                                                                                                                                                                                                                                         |
| ------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Load another date or window    | Inertia visit with the new date in the URL. Previous and next windows (or days) are **prefetched**. Visited windows are cached for the session. The Timeline reloads every prop that depends on the dates, day use and facilities included (`WINDOW_ONLY`). |
| Change view                    | Sidebar visit to the other route, with the current filters in the URL                                                                                                                                                                                       |
| Money box in the peek sheet    | Loaded on open with `useHttp`, shown with a `Skeleton`                                                                                                                                                                                                      |
| Every write                    | Existing Actions (`AssignRoom`, `AssignBed`, `MoveUnit`, `ChangeUnitDates`, `CreateRoomBlock`, `UpdateRoomStatus`) and `MoveUnitStay`; the rest through the reservation page                                                                                |
| Availability for a new booking | `AvailabilityService` in the booking flow. Footer counts are display only.                                                                                                                                                                                  |

## Liveness

| Mechanism         | When                                                          | How                                                                                                               |
| ----------------- | ------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Version polling   | Planned, not built. Every 15 seconds while the tab is visible | `useHttp` GET `stay-view/version?from=…&to=…`. If the hash changed, partial reload of `stays`, `blocks`, `rooms`. |
| After an Action   | Block, room status change from the Sheet or card              | The Action redirects back; partial reload of `stays`, `blocks`, `rooms`                                           |
| Optimistic update | Quick changes (mark room clean, do-not-disturb)               | Inertia 3 optimistic update, rolled back if the server rejects                                                    |
| Conflict          | Two staff assign the same room or bed on the same night       | Database constraint rejects; `toast` "Bed A1 was just taken"; partial reload                                      |

Future, only if 15-second polling is not enough: a `StayViewChanged` broadcast per property channel that triggers the same partial reload. Needs Laravel Reverb and Echo (new dependencies).

## Code layout

```
resources/js/
├── pages/front-desk/
│   ├── timeline.tsx
│   └── rooms.tsx
└── components/pms/
    ├── grid/                               shared with the rate calendar (DateGrid, date-columns, use-viewport-fit, full-screen-button, hiding-toolbar)
    └── stay-view/
        ├── stay-view-toolbar.tsx           shared by both views
        ├── stay-view-filters.tsx           the filter fields; a Sheet on the Room View, the filter row on the Timeline
        ├── stay-view-settings.tsx          the Timeline Settings sheet
        ├── view-menus.tsx                  the Timeline Group by and Cell value menus
        ├── cell-values.ts                  Occupancy and Availability per row and heading, tested
        ├── fold-rows.ts                    count rows, folded rows and headings, tested
        ├── stay-view-url.ts                window and filter query, tested
        ├── group-rows.ts                   rows by Group by, tested
        ├── nightly-rate.ts                 rate plan choice and prices by room type, tested
        ├── use-stay-view-preferences.ts    the Timeline settings and open rows, in the browser
        ├── stay-view-timeline.tsx
        ├── room-row.tsx
        ├── stay-bar.tsx
        ├── block-bar.tsx
        ├── cell-actions.tsx
        ├── nightly-rate-row.tsx            room type and rate plan selects, prices
        ├── inventory-footer.tsx
        ├── stay-peek-sheet.tsx
        ├── rooms-board.tsx
        ├── room-card.tsx
        ├── status-legend.tsx
        ├── project-bars.ts
        ├── filter-stays.ts
        ├── summarize-inventory.ts
        └── use-stay-view-version.ts
```

```
app/
├── Enums/StayViewGrouping.php                            None, RoomGroup, RoomType
├── Http/Controllers/FrontDesk/StayViewController.php     timeline, rooms, version
├── Services/StayView/StayViewQuery.php                   loads rows, stays (with segments), blocks and rates
├── Services/StayView/StayViewVersion.php                 hash of latest change in the window
└── Data/StayView/
    ├── StayViewWindowData.php
    ├── RoomRowData.php
    ├── StayData.php
    ├── StaySegmentData.php
    ├── BlockData.php
    └── DateRateData.php
```

TypeScript types come from the Data classes through `spatie/laravel-typescript-transformer`.

## Grid engine

- Built first for the [rate calendar](../08-rates/02-daily-rates-and-restrictions.md), then reused here (`DateGrid`).
- CSS grid with one column per night and a sticky first column, header and footer. Rows and columns are virtualized with `@tanstack/react-virtual`.
- **Pin the left column** (user, 2026-12-11). On every screen size, a pin button in the grid's top-left corner, right of the Rate plans menu, lets the room names scroll away with the nights, or keeps them in view. Pinned by default; each browser remembers it for each calendar (`useColumnPinned`).
    - The button is outlined, with a tooltip, in its own 40 px cell in the date header (`PIN_WIDTH`). Pinned shows a filled pin in the primary colour, unpinned a crossed-out pin. With the names scrolled away it stops at the left edge, so one click brings the names back. It shows only while the nights do not all fit.
    - The grid changes once, then slides to its new place for 200 ms as one layer (a transform on the whole grid, never a per-frame scroll or `left`, which lagged). It jumps when the user prefers reduced motion. The choice lives in `DateGrid` (`pinKey`), so a click does not render the page again. The first night in view stays the same (`scrollLeftAfterPin`).
    - **Today** puts today first in view, right after the names or the button's cell, so no date is covered.
    - The Timeline and the [rate calendar](../08-rates/02-daily-rates-and-restrictions.md) have it. The group Timeline and saved prices do not.
- **Hover.** The row under the pointer is tinted in CSS and its date by one strip behind the cells (`ColumnHoverStrip`), so moving the pointer renders no cell. Do not keep hover in `DateGrid` state.
- **React Compiler** skips `DateGrid`, because it uses `useVirtualizer`. It compiles the Timeline page, `StayViewTimeline` and `useTimelineDrag`. It skips a whole component without a warning for a disabled React lint rule, a `for` loop with no condition or a computed object key with a condition, so keep those out.
- Fixed row height. `DateGrid` places cells with absolute offsets, so a stay bar is an overlay layer in each row. It uses the same column width and offsets, and `projectBars()` clips it to the window. `DateGrid` gets an optional `renderRowOverlay` prop that draws this layer inside each row. The rate row stays in view under the date header, so `DateGrid` may also need an optional pinned row prop (to verify: it has a sticky footer today, not a sticky row under the header). Both props are additive. Run the rate calendar tests after the change.

## Rules

- Stay bars use `StatusBadge` tones from `UnitStatus::tone()`. The label is always shown; color never carries meaning alone.
- Balance-due is a single flag on `StayData`: the reservation's balance is above 0, from `FolioBalance::forReservations`. It is shown as an edge marker and in the peek sheet.
- Props are built per permission. Guests' contact details and ID data are never in `stays`.
- Filters, Group by and the date live in the URL so views can be bookmarked and the back button works.
- Forms opened from the Stay View use a **Sheet** (see [Form containers](../design-system/05-form-containers.md)), so the grid stays visible. The confirm Dialog after a drag is the exception (see [Confirm Dialog](07-timeline-editing.md#confirm-dialog)).
- Every input gets an "e.g. …" placeholder.

## Permissions

`front-desk.view` guards both views and the version route. It is a new permission, granted by default to Owner, Manager and Front desk (see [Roles and permissions](../03-staff/02-roles-and-permissions.md)). Add it with a migration that calls `SyncPermissions`.

Other permissions decide what the Sheets and cards show: `rooms.block` (Block room), `reservations.manage` (New booking here, dragging bars), `rates.manage` (Edit rates), `housekeeping.update` (mark clean, do-not-disturb) and `reservations.view` (Open reservation). Actions without permission are hidden.

## Budgets

| Measure                         | Budget                               |
| ------------------------------- | ------------------------------------ |
| Page props response time (p95)  | under 200 ms                         |
| Version poll response time      | under 50 ms                          |
| Payload for 100 rooms × 14 days | under ~60 KB gzipped                 |
| Queries for the page            | Fixed count, asserted in a Pest test |
| Filter, Group by, open peek     | zero requests                        |

## Tests

- Pest: `StayViewQuery` returns correct segments for moves, groups and bed stays; query count is fixed and does not grow with the number of stays; version hash changes after an Action; props exclude data the user may not see; a user without `front-desk.view` gets 403.
- Browser unit tests (`vp test`) for `projectBars()`, `filterStays()`, `summarizeInventory()`, `cellValues()` (room, dorm with a blocked bed, facility busiest time, heading totals, unassigned left out), `foldRows()` (folded by default with numbers, dorm folding with Bars, Collapse all and Expand all, facilities never fold) and `facilityCellView()` and `facilityCellNumber()` (the day bar text, Full, Tentative, Occupancy blank at 0).

## Out of scope for now

- Check in, Check out, Move and Record payment inside the peek sheet.
- Real-time push.
- Overbooking resolution tools beyond the night audit readiness panel.

## Lessons from wastays

wastays' Stay View was about 6,500 lines: 15 services (`BuildBoard`, `LoadInventory`, `ProjectBooking`, `ResolveFinancialSignals`, …), 15 ViewComponents, 5 Stimulus controllers (`interaction_controller.js` 494 lines) and a 349-line helper.

- Every filter change called `requestSubmit()` and the server rebuilt the whole board as HTML.
- Side sheets were fetched as Turbo frames on each open.
- There was no live update.
- `ResolveFinancialSignals` (272 lines) is replaced by one balance-due flag.
