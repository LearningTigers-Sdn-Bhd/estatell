# Design system: App shell

Part of the [design system](../design-system.md). Short contract: [DESIGN.md](../../DESIGN.md).

## Shell layout

The staff shell has three rows: the full-width navbar; the workspace label and breadcrumbs; then the sidebar and content. The staff areas stay as links in the sidebar footer, not a menu.

```
┌──────────────────────────────────────────────────────────────────────────┐
│ ☰  ▣ Pulau Inn · ID ES1142                                    👤  │  navbar
├────────────────┬─────────────────────────────────────────────────────────┤
│ ▣ Front desk   │ Breadcrumbs                                             │
├────────────────┼─────────────────────────────────────────────────────────┤
│ OVERVIEW       │                                                         │
│   Dashboard    │                                                         │
│ RESERVATIONS   │                                                         │
│   All reserv.  │  page                                                   │
│ GUESTS         │                                                         │
│   Guests       │                                                         │
│ OPERATIONS     │                                                         │
│   Rate calendar│                                                         │
│       ⋮        │                                                         │
├────────────────┤                                                         │
│ ▸ Front desk   │  area links                                             │
│   Finance      │                                                         │
│   Reports      │                                                         │
│   Settings     │                                                         │
│ ⚠ Audit pending│  dates (last row)                                       │
│ Business 12 Jun│                                                         │
│ System 13 Jun  │                                                         │
└────────────────┴─────────────────────────────────────────────────────────┘
```

### Navbar (`AppNavbar`)

| Part  | Content                                                                                                                                                                                                                                                                                 |
| ----- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Left  | Sidebar toggle, then the property icon (logo, or initials), name and "ID code". Clicking the identity opens the dashboard.                                                                                                                                                              |
| Right | Help icon (staff pages only), theme shortcut, the notification bell (staff pages only, see [In-app notifications](../04-notifications/05-in-app-notifications.md#bell)), then the user menu (`NavUser`): the avatar only, no name. It opens the name, Account, Help & docs and Log out. |

The navbar is 3.5 rem high. In the staff shell, the navbar and workspace row stay outside the scrolling content. The shell is `h-svh`; the document cannot scroll or overscroll while that shell is mounted. Content and sidebar navigation scroll separately with `overscroll-none`, so reaching an edge does not move the navbar. Fixed grid pages keep their own internal scroll regions. Other layouts keep their existing scroll behavior.

The property icon fits the uploaded logo inside a rounded square without cropping. With no logo, or if loading fails, it shows initials from that property's name. The shared `property.logoUrl` uses the property-scoped read-only `property.logo` route; viewing it does not require settings permission. Uploading and removing a logo still require `settings.manage`.

### Staff workspace row

- `StaffWorkspaceHeader` shows the active server-provided context: Front desk, POS (when enabled), Finance, Reports or Settings. Its icon and label are display only, not a link or dropdown.
- On desktop, the row is 2.5 rem high. The label column uses the sidebar width tokens and follows its collapsed state. The full-height divider aligns with the sidebar divider. Collapsed mode shows only the icon, with the workspace name available to assistive technology and in a title tooltip.
- Breadcrumbs sit to the right and stay fixed with this row. The sidebar starts below both header rows.
- On mobile, the workspace icon and label are hidden. Breadcrumbs sit directly below the navbar in a 2.5 rem row with 1 rem horizontal padding. The sidebar remains a drawer. The property identity stays in the navbar.
- This three-row structure applies to staff pages and the [company portal](#company-portal-shell). Admin, partner and account layouts stay unchanged.
- The staff navbar and workspace/breadcrumb row use the sidebar background, foreground and border tokens in both themes. Content keeps its own background.

### Breadcrumbs

Breadcrumbs show where the page sits, then the open tab. Example: `Reservations › SAR-26100046 › Folio`.

- **Tab crumb.** A page with tabs ends with the open tab. Its chevron (`ChevronsUpDown`) opens a menu of the other tabs, headed "Tabs". The crumb before it links to the record's first tab. The tab bar stays as it is.
- **One tab or same name.** There is no tab crumb when the page has one tab. When the tab has the same name as the crumb before it (the Boats tab of Boats), that crumb gets the tab menu instead: `Boats ⌃⌄`, not `Boats › Boats`.
- **Record switch.** A record crumb can open a menu of its siblings. Room types and rate plans have one. Picking another record keeps the open tab. A rate plan without that tab opens on Details. The server sends the list (`roomTypeSwitch`, `ratePlanSwitch`): the active records, plus the open one when it is archived.
- **Plain names.** A tab shows its plain name in the crumb, not its count or badge ("Rooms", not "Rooms (12)"). Set `title` on the `TabLink` when its `label` is not plain text.
- **How a page does it.** The tab list is a function, for example `roomTypeTabs()`. The tab bar and the page `layout` both call it, and the layout passes it to `withTabCrumb(breadcrumbs, tabs, activeTab)` from `tab-links.tsx`. The crumb is built in the layout, so it shows on the first paint. Do not set it with `setLayoutProps`, which applies only after the first paint.
- A crumb gets a menu by setting `siblings` (`label` and `items`) on its `BreadcrumbItem`. `Breadcrumbs` shows the chevron only when there are two or more items.

### Theme shortcut

`AppearanceToggle` is one icon button that cycles **Light → Dark → System → Light**. Staff and account pages show it beside the navbar avatar. Admin and partner pages show it at the right end of the breadcrumb header. Mobile keeps the same placement.

The icon shows the saved preference: sun, moon or monitor. Its accessible label and tooltip name the current preference and the next action. It uses `useAppearance`, so changes apply immediately and share the saved setting with Account → Appearance. System mode follows the device theme. No request or page reload is needed.

### User menu variants

`NavUser` uses a placement variant, not a role check:

- **Navbar** (default): circular avatar only, for staff and all account pages. The menu opens below and aligns to the right.
- **Sidebar**: admin and partner sidebar footers show a full-width row with the avatar, name, email and chevrons. The menu opens above and aligns to the left. Collapsed sidebars show only the avatar with a name tooltip; mobile drawers show the full row.
- Both variants share the same Account and Log out actions. Long names and emails truncate.

### Help & docs link

The shared `docsUrl` prop points at the English user docs (`config('estatell.docs_url')` + `/en/docs`, env `DOCS_URL`). The docs are for hotel staff, so the link shows only when a `property` is shared (never for portal, partner or admin users without one):

- User menu: **Help & docs**, opens in a new tab.
- Staff navbar: a `CircleHelp` icon button before the theme shortcut.
- Setup wizard: the existing help popover links to `/onboarding` in the docs.

The docs site needs an estatell sign-in. A reader without a docs session is sent to `/docs/auth` (route `docs.auth`, behind `auth`). It signs a 7-day token with `DOCS_AUTH_SECRET` (`DocsAuthToken`) and redirects back to the page they asked for (`return_to`, docs host only). The docs Worker checks the token and keeps it in an HttpOnly cookie.

### Sidebar rows

| Row | Content                        | Behavior                                                                                                                                                            |
| --- | ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| r1  | Menu groups (labels) and items | Takes all remaining height (`flex-1`) and scrolls inside a `ScrollArea`. In the staff sidebar each group label folds its group (see below); items are never nested. |
| r2  | `AreaSwitcher`                 | Footer, above the dates. See below.                                                                                                                                 |
| r3  | `BusinessDateIndicator`        | Footer, the last row, always visible.                                                                                                                               |

- The starter kit sidebar, restyled by the preset. The bold menu accent fills the active item with emerald.
- The staff sidebar sits below the navbar and workspace row (`top-24`). r1 uses `SidebarContent` with `SidebarGroup` + `SidebarGroupLabel` + `SidebarMenu`; r2 and r3 use `SidebarFooter`.
- The Dashboard sits in the Overview group. A group with an empty label would show no label.
- **Collapsible groups (staff sidebar only).** The group label is a button with a chevron that folds the group. All groups start open. The state lives only in memory: it survives page visits because the sidebar stays mounted, and resets on a full reload. A folded group opens again when you move to one of its pages. Icon mode always shows every item. Admin, partner, portal and account sidebars keep plain labels.
- **Footer card.** r2 and r3 sit in one card: `m-2`, rounded, `sidebar-border` border and the darker `sidebar-accent` background, so the fixed footer reads apart from the scrolling menu. It has no inner padding (`p-0`), so its icons line up with the menu icons. Footer items use the lighter `sidebar` color for hover and active. In icon mode the card becomes a full-width band with a top border and `p-2`, because the 3 rem sidebar has no room for the margin.
- Sub-views that would need nesting (for example Arrivals, In-house, Departures) are separate items under a group label, or tabs on the page. Never a collapsible submenu inside an item.

### Area links (`AreaSwitcher`)

Plain items, one per area (Front desk, POS when enabled, Finance, Reports, Settings), each with its icon. The current area is highlighted and opens in the same tab. The other areas open in a **new browser tab** (`target="_blank"`), so the page in use is kept; they show an external-link icon on the right (hidden in icon mode). Each link opens the area's first in-shell page (falling back to the first item when all items open in fullscreen tabs). The list is hidden when the user has only one area.

### Collapsed sidebar (icon mode)

| Row | Shows                                                                           |
| --- | ------------------------------------------------------------------------------- |
| r1  | Item icons with tooltips; group labels become separators                        |
| r2  | Area icons with tooltips                                                        |
| r3  | Date badge ("12 Jun") with a status dot; tooltip shows both dates and the state |

### Area rail and flyout

Built 2026-12-04, not yet in the staff layout: the [rail navigation](../checklist.md) item "move the staff shell onto the rail" swaps it in for the sidebar. Until then the sidebar above stays.

```
┌──────┬────────────────────────┬──────────────────────────────┐
│  ⌂   │ Settings            ✕  │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│ 🛎    │ PROPERTY               │ ░░░░ page, dimmed ░░░░░░░░░░ │
│Front │   Details              │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│ desk │ ────────────────────── │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│  ⋮   │ DOCUMENTS              │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│██⚙██ │   ▓ Print design ▓     │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│      │        ⋮               │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│12 Jun│                        │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
└──────┴────────────────────────┴──────────────────────────────┘
```

- **`AppRail`** (`components/app-rail.tsx`): full height, `--rail-width` (4.5 rem) wide, in the property's primary (`bg-rail`, see [Appearance](../02-property/06-appearance.md#what-a-package-changes)). The Estatell house icon on top (navbar height) opens the dashboard. Each area is an icon with its label under it. The current area, or the area whose flyout is open, is the darker `rail-accent` block. At the bottom: **All properties** for group users (a link with one group, a flyout listing the groups with several) and `RailBusinessDate`, the collapsed-sidebar date badge with its tooltip.
- **One-page areas** (Activity log) link straight to their page. Every other area opens its menu (`lib/rail.ts` `onePageHref`).
- **`AreaFlyout`** (`components/area-flyout.tsx`): the shadcn `Sheet` (side left, `modal="trap-focus"`), starting right of the rail at full height, about 18 rem wide, with the content behind dimmed (`overlayClassName` keeps the rail clear). Area title and ✕, the groups with their small labels and a divider between them, the current page in a primary tint (`aria-current="page"`). It closes on a pick, ✕, Esc and an outside click. A press on the rail is left to the rail (`isRailPress`): the open area's item closes it, another item switches the menu. Run Night Audit closes the flyout, then opens its sheet, so only one overlay shows.
- Neutral flyout and page: only the rail takes the package colour.
- Tests: `lib/rail.test.ts` (states, one-page areas, rail presses), `components/app-rail.test.tsx` (render), `tests/Unit/Property/RailContrastTest.php` (4.5:1 labels). The Base UI behaviour (Esc, outside click, focus trap) is not covered by these tests; check it on the real page with the staff shell item.

## Contexts

| Context          | For                          | Groups: items                                                                                                                                                                                                                                                                                                                                                                                 |
| ---------------- | ---------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Front desk**   | Daily operations             | Overview: Dashboard, Timeline View, Room View. Reservations: All reservations, All non-room reservations (with Facilities feature), Boat Trips (with Boats feature), Transfers (with road transport). Guest Services: Guests, Requests, Chat handovers (with AI assistant feature). Rooms: Room blocks, Housekeeping, House status. Operations: Rate calendar, Night audit                    |
| **POS**          | F&B & outlets (when enabled) | Live: POS register (new tab), Kitchen display (new tab). Menu: Menu, Modifiers, Schedules & combos, Dining options. Service: Meal check-in, Floor plan, Kitchen stations. Inventory: Inventory & recipes. Setup: Outlets, Registers & accounts, Staff & terminals, API access                                                                                                                 |
| **Finance**      | Money after posting          | City ledger: Companies, Invoices, Aging. POS (when enabled): POS receipts, POS shifts, POS API postings. E-invoicing: E-invoices. Unit owners: Owner statements, Property costs. Estatell: Payouts. Setup: Bank accounts, Agent payments, E-Invoice settings, Accounting (Setup pages keep their `settings.*` routes)                                                                         |
| **Products**     | What staff sell or charge    | Rooms: Room types, Rooms. Rates: Rate plans, Room revenue, Discounts. Extras: Charge items, Facilities, Activities, Transportation. Billing: Taxes, Payment methods. Rule: an item with a transaction code. The pages keep their `settings.*` routes                                                                                                                                          |
| **Reports**      | Looking back                 | Front desk: Guest list, Housekeeping (Items and Log tabs), Police report. Revenue: Occupancy (ADR, RevPAR), Revenue, Tax, Non-national guests, Booking performance. Finance: Payments, Folio ledger, Outstanding balance, Deposit liability. Kitchen: Meal counts. Audit: Night audit history. POS (when enabled): POS sales. See [Core reports](../22-reports/01-core-reports.md#categories) |
| **Activity log** | Who changed what             | One page (`reports.activity-log`), no menu                                                                                                                                                                                                                                                                                                                                                    |
| **Settings**     | Setup                        | Property: Details (tabs: General, Operations, Age groups, Meal periods, Support access), Door locks, Kiosks, Unit owners. Guest experience: Concierge, AI assistant, Emails. Documents: Print design, Registration card, Booking summary, Confirmation letter, Invoices. Distribution: Booking website, Booking sources, Market segments. Team: Staff, Roles. System: Notifications           |

Rules:

- **Account is not a staff context.** It lives in the user menu and opens its own account shell.
- **The active context comes from the route name** (see [Routing](../routing.md#sidebar-contexts-decided)).
- **An exact route name wins over a wildcard.** `NavigationContext::forRoute` checks exact names in every context first, then wildcards in menu order. So `reports.activity-log` opens Activity log, not Reports, and Products and Finance Setup routes match before `settings.*`.
- **New tab.** An area link opens that area's first page in a new browser tab, except the current area. There is no last-page memory.
- **Permissions decide visibility.** An item shows only if the user has its permission. A context shows only if it has at least one visible item. With one context, the area links are hidden (for example a housekeeping user).
- **⌘K searches all contexts**, so users rarely need the area links.
- Onboarding (wizard layout), admin and guest pages have their own layouts without contexts.

## Business date and system date

Front desk staff must always know which business date they are posting to. After midnight and before the night audit, the business date and the calendar date differ.

### States

| State         | When                                                  | Display                                                                                                                                                                                                            |
| ------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| In sync       | Business date = system date in the property time zone | Business date prominent, system date and time small. Neutral.                                                                                                                                                      |
| Audit pending | System date is 1 day after the business date          | `warning` tone: "Night audit pending ›" links to the readiness panel                                                                                                                                               |
| Auditing      | Business date status is `Auditing`                    | `info` tone: "Night audit running ›" links to the audit progress                                                                                                                                                   |
| Overdue       | System date is 2 or more days after the business date | `danger` tone: "Business date is 2 days behind ›" links to night audit                                                                                                                                             |
| Ahead         | Business date is after the system date                | `danger` tone: "Business date is ahead of the calendar". It should never happen: no audit closes a day before it ends ([The gate](../20-night-audit/02-readiness-panel.md#the-gate)). It shows a data fix or a bug |
| Not live      | Property is still onboarding                          | "Not live yet". No business date.                                                                                                                                                                                  |

### Data

- **Business date**: shared Inertia prop `businessDate` with `date`, `status`, `timeZone`, `auditTime` and `serverNow`. Built from `CurrentBusinessDate` for the current property.
- **System date and time**: calculated in the browser in the **property time zone** (`@date-fns/tz`), ticking every minute. Uses `serverNow` to correct a wrong device clock (common on front desk PCs), so it never trusts the device time alone.
- **Refresh**: the prop updates on every page visit. While in Audit pending, Overdue or Auditing, `BusinessDatePoller` reloads only this prop with `usePoll`, so the indicator changes when the audit finishes: every 5 seconds in Auditing, every 15 seconds in Audit pending and Overdue. It is mounted only in those states, and survives page visits because the sidebar does. When the Run Night Audit sheet sees the audit finish, it asks for one check at once. When the date moves while a page stays open, `useBusinessDate` reloads that page's data, because the audit also posted charges.

### Placement

- Footer row r3, the last row of the sidebar, always visible in the expanded sidebar.
- Collapsed sidebar: see "Collapsed sidebar" above.
- Mobile: the same footer rows at the bottom of the sidebar sheet.
- The state is never shown by color alone. The text always says it.

## Navigation code

- Navigation is defined once in PHP: `app/Navigation/`, one class per context (`FrontDeskNavigation`, `PosNavigation`, `FinanceNavigation`, `ReportsNavigation`, `SettingsNavigation`) built from route names and `PermissionEnum`. Each class returns `NavGroupData` groups of `NavItemData` items.
- `StaffNavigation` combines the classes, drops empty groups and contexts, and marks the active context. The `NavigationContext` enum holds each context's label, icon and route name patterns.
- The server sets `active` on each item with `routeIs`, so an item stays active on its sub-pages (for example Details on every settings tab).
- `HandleInertiaRequests` shares `navigation` (`StaffNavigationData`: `active` and `contexts`, already filtered by permission and features) and `businessDate`. `navigation` is null for admins and for suspended properties. On account pages, these props remain available but the account shell does not render them. Those pages have no permission team yet, so `HandleInertiaRequests` sets it to the staff user's property before building the navigation.
- The frontend only renders: `AppNavbar` + `AppSidebar` + `AreaSwitcher` + `BusinessDateIndicator`. No navigation lists in React.

### Build status

| Part                        | Status                                                                                                                                              |
| --------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Navbar, sidebar, area links | Built.                                                                                                                                              |
| Front desk, Settings        | Built with the items that have routes (Dashboard; Details). Each module adds its items.                                                             |
| Finance, Reports            | No navigation classes yet. They come with their modules and stay hidden until then.                                                                 |
| Permission filtering        | Built. Each context class leaves out items the user lacks the permission for (Details needs `settings.manage`).                                     |
| r3 `BusinessDateIndicator`  | Built with [Business dates](../20-night-audit/01-business-dates.md). The pending, running and overdue texts become links with the night audit page. |
| ⌘K palette                  | Not built.                                                                                                                                          |

- Labels are plain words. Section names match the table above.
- Admin pages use `layouts/admin-layout.tsx` with `AdminSidebar`. Its groups come from `App\Navigation\AdminNavigation`, shared as `adminNavigation` (a list of `NavGroupData`) with admins only (null for staff). Group labels are plain, never collapsible:

    | Group        | Items                                        |
    | ------------ | -------------------------------------------- |
    | Overview     | Dashboard                                    |
    | Business     | Properties, Partners, Commissions, Enquiries |
    | Content      | Amenities, Nearby places, Website templates  |
    | Integrations | Channels, Webhooks                           |
    | System       | Settings, Mail log, Sign-in log, Horizon     |

- Items marked `external` (Horizon) show in the sidebar footer and open in a new tab. The ⌘K palette lists admin pages as `Admin › {group}`. The admin two-factor banner lives in this layout and remains available in the account shell.

### Account shell

- All account pages use `layouts/account/layout.tsx` on its own, for staff, admins and partners. They do not retain a workspace sidebar or a second menu inside the page.
- The navbar shows the estatell wordmark, sidebar toggle and user menu. The account sidebar has Profile, Security, Appearance and Notifications (property staff only), with icons and the active page highlighted.
- `App\Navigation\AccountNavigation` builds the items and active state on the server, shared as `accountNavigation` on account routes only. Security stays hidden during impersonation. The support-session banner stays visible.
- The sidebar footer has **Back to workspace**. It opens the existing home redirect in the same tab, which chooses the staff, admin or partner home and respects onboarding redirects.
- Account pages show no area links or business dates. Mobile uses the same account items in the sidebar drawer. The page forms and account URLs do not change.

### Company portal shell

Company portal pages (`layouts/portal-layout.tsx`) use the same three rows as staff, with these differences:

- **Navbar:** `AppNavbar` with `identity="app"` and `palette={false}`: sidebar toggle, the estatell logo (links to `/portal`), `AppearanceToggle` and the avatar-only `NavUser`. There is no ⌘K palette, because it searches staff pages.
- **Breadcrumb row:** `PortalBreadcrumbHeader`. It has the same height and tokens as the staff workspace row, with no workspace label column. The sidebar starts below both rows. On mobile the sidebar is a drawer and the row sits under the navbar.
- **Sidebar:** `PortalSidebar` builds its items from `App\Navigation\PortalNavigation`. The footer has no user menu.

| Where                  | Sidebar                                                                                                                                                                                                                           |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/portal`, `/portal/…` | Dashboard (`/portal`), Properties (`/portal/properties`)                                                                                                                                                                          |
| `/portal/{code}/…`     | A property switcher at the top, then Dashboard, Bookings (also active on New booking and a booking), Statements and Company details. There is no Book item: **Book a stay** (dashboard) and **New booking** (Bookings) lead to it |

- **Property switcher:** a `SidebarHeader` dropdown. The button shows the current property name with the company name under it. The menu lists the user's other Active links at Live properties, each with its company name, then a separator and **All properties** (`/portal/properties`). Properties that are not Live and pending invitations are not listed. A collapsed sidebar shows initials with a tooltip. The server shares the list as `portalSwitcher`, scoped to the user's Active links.
- **Breadcrumbs:** `/portal` Dashboard; `/portal/properties` Properties; `/portal/{code}` Dashboard; Bookings; Bookings › New booking; Bookings › {our reference}; Statements; Company details.

## Other shell parts

- A ⌘K command palette on every page.
- During impersonation, a banner that cannot be dismissed shows who is viewed, the partner name for a partner session, the time left and a Stop button (see [Impersonation](../01-platform/04-impersonation.md)).
- A separate guest-facing layout (`GuestLayout`) for the remote registration card: property logo, larger touch targets, no sidebar.

## Lessons from wastays

- Navigation lived in four helpers (711 lines): `navigation_helper`, `settings_navigation_helper`, `reports_navigation_helper`, `financials_navigation_helper`.
- Financials and Reports opened in a new tab so the front desk page was not lost. estatell does the same: the other areas open in a new tab from links in the sidebar footer, and the sidebar shows only the active area.
