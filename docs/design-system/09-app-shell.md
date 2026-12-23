# Design system: App shell

Part of the [design system](../design-system.md). Short contract: [DESIGN.md](../../DESIGN.md).

## Shell layout

The staff shell has two columns. On the left, the full-height area rail (`AppRail`) in the property's primary colour. On the right, three rows: the navbar, the breadcrumbs, then the content. The impersonation and demo banners run across the top of both columns, so the rail starts below them. Built 2026-12-04 in `layouts/app/app-sidebar-layout.tsx`; it replaced the staff sidebar for every property, with no layout option.

```
┌──────┬───────────────────────────────────────────────────────────┐
│  ⌂   │ ▣ Pulau Inn · ID ES1142 ⌃⌄      ⌘K        ? ◐ 🔔 👤 │  navbar
│ 🛎    ├───────────────────────────────────────────────────────────┤
│Front │ Front desk › Reservations › SAR-26100046                  │  breadcrumbs
│ desk ├───────────────────────────────────────────────────────────┤
│  🧾   │                                                           │
│Finan.│  page                                                     │
│  ⋮   │                                                           │
│  ⚙   │                                                           │
│ ⌗    │  Properties (group users only)                            │
│12 Jun│  business date                                            │
└──────┴───────────────────────────────────────────────────────────┘
```

A rail item opens its area's menu in the `AreaFlyout` (see [Area rail and flyout](#area-rail-and-flyout)). Areas open in the same tab.

**Phones and upright tablets** (below `lg`, 1024 px; user, 2026-12-11): no rail, so a tablet page gets its 5 rem. ☰ in the navbar opens `MobileAreaSheet`, a left sheet with Search at the top on phones only (it closes the sheet and opens the ⌘K palette; from `md` up the navbar keeps its search), one tab per area (the current area selected when it opens, so a page that loads while it slides shut does not switch tabs), that area's menu and the business date at the foot. The tabs sit on the sheet with no box behind them, each an icon over a one-line label; the selected tab has a rounded border in the same primary tint as the current page. Properties (the All properties menu) is the last tab for group users.

### Navbar (`AppNavbar`)

| Part  | Content                                                                                                                                                                                                                                                                                                                                                                          |
| ----- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Left  | In the staff shell: ☰ below `lg` only (opens `MobileAreaSheet`), then the property switcher. Other layouts: the sidebar toggle (`menu="sidebar"`, the default). Then the property icon (logo, or initials), name and "ID code". Clicking the identity opens the dashboard. On small screens the name shrinks and truncates, so the right side and the user menu stay on screen. |
| Right | Help icon (staff pages only), theme shortcut, the notification bell (staff pages only, see [In-app notifications](../04-notifications/05-in-app-notifications.md#bell)), then the user menu (`NavUser`): the avatar only, no name. It opens the name, Account, Help & docs and Log out.                                                                                          |

The navbar is 3.5 rem high. In the staff shell, the navbar and workspace row stay outside the scrolling content. The shell is `h-svh`; the document cannot scroll or overscroll while that shell is mounted. Content and sidebar navigation scroll separately with `overscroll-none`, so reaching an edge does not move the navbar. Fixed grid pages keep their own internal scroll regions. Other layouts keep their existing scroll behavior.

The property icon fits the uploaded logo inside a rounded square without cropping. With no logo, or if loading fails, it shows initials from that property's name. The shared `property.logoUrl` uses the property-scoped read-only `property.logo` route; viewing it does not require settings permission. Uploading and removing a logo still require `settings.manage`.

### Staff workspace row

- `StaffWorkspaceHeader` is the breadcrumb row under the navbar, 2.5 rem high, 1 rem horizontal padding, in the right column only. It is hidden on a phone held sideways (the `short` variant in `app.css`: under 1024 px wide and under 500 px high), where the page needs the height (user, 2026-12-11). ☰ and the page's own tabs still reach the same pages.
- **Full screen** (user, 2026-12-11): a page can hide the rail, the navbar and this row with the layout prop `fullScreen` (`useFullScreen`). They stay mounted, so ⌘K still works. The notification bell is in the navbar, so staff see it again only when they leave full screen. The banners always show. It ends on the next page. The [Timeline](../18-front-desk/03-stay-view.md#timeline-full-screen) and the [rate calendar](../08-rates/02-daily-rates-and-restrictions.md#the-rate-calendar) use it.
- **The first crumb is the area** (Front desk, Products, POS, Owners, Finance, Reports, Log, Settings), from the server's `navigation.active`. It is plain text, not a link: the rail item opens the area's menu. On a page without crumbs it is the current page. Pages do not add the area to their own crumbs (`Breadcrumbs` takes it as `lead`).
- The navbar and this row use the sidebar background, foreground and border tokens in both themes. Content keeps its own background.
- The [company portal](#company-portal-shell) keeps its own sidebar shell. Admin, partner and account layouts stay unchanged.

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

### Sidebar rows (admin, partner, account and portal shells)

The staff shell has no sidebar (see [Shell layout](#shell-layout)). The other shells keep the starter kit sidebar, restyled by the preset: menu groups with plain labels and items, scrolling inside `SidebarContent`. The bold menu accent fills the active item. Items are never nested; sub-views are separate items or tabs on the page.

### Area rail and flyout

Built 2026-12-04 and mounted in the staff shell. The rail shows from `lg` up; it stays mounted (hidden) on smaller screens, so its business date keeps polling.

```
┌──────┬────────────────────────┬──────────────────────────────┐
│  ⌂   │ Settings            ✕  │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│ 🛎    │ PROPERTY               │ ░░░░ page, dimmed ░░░░░░░░░░ │
│Front │   Details              │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│ desk │ ────────────────────── │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│  ⋮   │ DOCUMENTS              │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│██⚙██ │   ▓ Print configuration ▓     │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│      │        ⋮               │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
│12 Jun│                        │ ░░░░░░░░░░░░░░░░░░░░░░░░░░░░ │
└──────┴────────────────────────┴──────────────────────────────┘
```

- **`AppRail`** (`components/app-rail.tsx`): full height, `--rail-width` (5 rem) wide, in the property's primary (`bg-rail`, see [Appearance](../02-property/06-appearance.md#what-a-package-changes)). The Estatell house icon on top (navbar height) opens the dashboard. Each area is an icon with its label under it, on one line (truncated if it ever does not fit). The current area, or the area whose flyout is open, is the darker `rail-accent` block. After a plain click on a page in the flyout, that page's area stays marked until the visit ends (`opensInPlace`), so the old area does not light up while the page loads. At the bottom: **Properties** for group users (a link with one group, a flyout listing the groups with several), **Night audit** when the Front desk menu has Run Night Audit (`lib/rail.ts` `nightAuditItem`: live property and the night-audit run permission; it opens the same Run Night Audit sheet), and `RailBusinessDate`, the collapsed-sidebar date badge with its tooltip. In group mode (`/g/{group}`) the rail shows the two group areas from `GroupNavigation`, Front desk and Reports, in the Estatell primary (no property, so no theme package), with Properties marked as well as the area, no business date, and the house icon opening the group dashboard ([Group mode](../03-staff/05-group-mode.md#navigation)).
- **Every area opens its menu**, Log included, even while it has one page (decided 2026-12-04: more logs are coming).
- **`AreaFlyout`** (`components/area-flyout.tsx`): the shadcn `Sheet` (side left, `modal="trap-focus"`), starting right of the rail at full height, about 18 rem wide, with the content behind dimmed but not blurred (`overlayClassName` keeps the rail clear and turns the blur off, which browsers drew late and made the dim pop). Area title and ✕, the groups with their small labels and a divider between them, the current page in a primary tint (`aria-current="page"`). It closes on a pick, ✕, Esc and an outside click. While it slides out it keeps showing the last area, so it never goes blank. A press on the rail is left to the rail (`isRailPress`): the open area's item closes it, another item switches the menu. Run Night Audit closes the flyout, then opens its sheet, so only one overlay shows.
- Neutral flyout and page: only the rail takes the package colour.
- **Above the flyout while it moves.** The flyout slides in from under the rail, so the rail is raised (`z-60`) from the moment a flyout opens until its close transition ends (`onOpenChangeComplete`). At other times dialogs cover the rail as usual.
- Tests: `lib/rail.test.ts` (states, plain clicks, the Night audit item, rail presses), `components/app-rail.test.tsx` (render), `tests/Unit/Property/RailContrastTest.php` (4.5:1 labels). `components/staff-workspace-header.test.tsx` (the area crumb). The Base UI behaviour (Esc, outside click, focus trap) is not covered by these tests; check it on the real page.

## Contexts

| Context        | For                            | Groups: items                                                                                                                                                                                                                                                                                                                                                                                 |
| -------------- | ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Front desk** | Daily operations               | Overview: Dashboard, Timeline View, Room View. Reservations: All reservations, All non-room reservations (with Facilities feature), Boat Trips (with Boats feature), Transfers (with road transport). Guest Services: Guests, Requests, Chat handovers (with AI assistant feature). Rooms: Room blocks, Housekeeping, House status. Operations: Rate calendar, Night audit                    |
| **Products**   | What staff sell or charge      | Rooms: Room types, Rooms. Rates: Rate plans, Room revenue, Discounts. Extras: Charge items, Facilities, Activities, Transportation. Billing: Taxes, Payment methods. Rule: an item with a transaction code. The pages keep their `settings.*` routes                                                                                                                                          |
| **POS**        | F&B & outlets (when enabled)   | Live: POS register (new tab), Kitchen display (new tab). Menu: Menu, Modifiers, Schedules & combos, Dining options. Service: Meal check-in, Floor plan, Kitchen stations. Inventory: Inventory & recipes. Setup: Outlets, Registers & accounts, Staff & terminals, API access                                                                                                                 |
| **Owners**     | Owners of units (when enabled) | Manage: Unit owners, Statements, Property costs. Setup: Configuration. The pages keep their `settings.unit-owners.*` and `finance.*` routes                                                                                                                                                                                                                                                   |
| **Finance**    | Money after posting            | City ledger: Companies, Invoices, Aging. POS (when enabled): POS receipts, POS shifts, POS API postings. E-invoicing: E-invoices. Estatell: Payouts. Setup: Bank accounts, Agent payments, E-Invoice settings, Accounting (Setup pages keep their `settings.*` routes)                                                                                                                        |
| **Reports**    | Looking back                   | Front desk: Guest list, Housekeeping (Items and Log tabs), Police report. Revenue: Occupancy (ADR, RevPAR), Revenue, Tax, Non-national guests, Booking performance. Finance: Payments, Folio ledger, Outstanding balance, Deposit liability. Kitchen: Meal counts. Audit: Night audit history. POS (when enabled): POS sales. See [Core reports](../22-reports/01-core-reports.md#categories) |
| **Log**        | Who changed what               | Property: Changelogs (`reports.activity-log`, the Property Changelogs page) and Sent emails (`reports.sent-emails`, with `reservations.view`)                                                                                                                                                                                                                                                 |
| **Settings**   | Setup                          | Property: Details (tabs: General, Operations, Age groups, Meal periods, Support access). Guest experience: Concierge, Emails. Documents: Print configuration, Registration card, Booking summary, Confirmation letter, Invoices. Distribution: Booking website, Booking sources, Market segments. Team: Staff, Roles. Integrations: Door locks, Kiosks, AI assistant. System: Notifications   |

Rules:

- **Account is not a staff context.** It lives in the user menu and opens its own account shell.
- **The active context comes from the route name** (see [Routing](../routing.md#sidebar-contexts-decided)).
- **An exact route name wins over a wildcard.** `NavigationContext::forRoute` checks exact names in every context first, then wildcards in menu order. So `reports.activity-log` opens Log, not Reports, and Products, Owners and Finance Setup routes match before `settings.*`.
- **Same tab.** A rail item opens its area's menu; picking a page opens it in the same tab (decided 2026-12-04, replacing the new-tab area links). Every area opens its menu, Log included.
- **Permissions decide visibility.** An item shows only if the user has its permission. A context shows only if it has at least one visible item. With one context, the rail shows that one area (for example a housekeeping user).
- **⌘K searches all contexts.**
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
- **Refresh**: the prop updates on every page visit. While in Audit pending, Overdue or Auditing, `BusinessDatePoller` reloads only this prop with `usePoll`, so the indicator changes when the audit finishes: every 5 seconds in Auditing, every 15 seconds in Audit pending and Overdue. It is mounted only in those states, and survives page visits because the rail does. When the Run Night Audit sheet sees the audit finish, it asks for one check at once. When the date moves while a page stays open, `useBusinessDate` reloads that page's data, because the audit also posted charges.

### Placement

- Desktop: `RailBusinessDate` at the foot of the rail, a date badge ("12 Jun") with a status dot; its tooltip shows both dates and the state.
- Below `lg`: `BusinessDateIndicator` (both dates and the state in words) at the foot of the menu sheet.
- The state is never shown by color alone. The text always says it.

## Navigation code

- Navigation is defined once in PHP: `app/Navigation/`, one class per context (`FrontDeskNavigation`, `PosNavigation`, `UnitOwnersNavigation`, `FinanceNavigation`, `ReportsNavigation`, `SettingsNavigation`) built from route names and `PermissionEnum`. Each class returns `NavGroupData` groups of `NavItemData` items.
- `StaffNavigation` combines the classes, drops empty groups and contexts, and marks the active context. The `NavigationContext` enum holds each context's label, icon and route name patterns.
- The server sets `active` on each item with `routeIs`, so an item stays active on its sub-pages (for example Details on every settings tab).
- `HandleInertiaRequests` shares `navigation` (`StaffNavigationData`: `active` and `contexts`, already filtered by permission and features) and `businessDate`. `navigation` is null for admins and for suspended properties. On account pages, these props remain available but the account shell does not render them. Those pages have no permission team yet, so `HandleInertiaRequests` sets it to the staff user's property before building the navigation.
- The frontend only renders: `AppNavbar` + `AppRail` + `AreaFlyout` + `MobileAreaSheet`. No navigation lists in React.

### Build status

| Part                 | Status                                                                                                                                              |
| -------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Navbar, rail, flyout | Built.                                                                                                                                              |
| Front desk, Settings | Built with the items that have routes (Dashboard; Details). Each module adds its items.                                                             |
| Finance, Reports     | No navigation classes yet. They come with their modules and stay hidden until then.                                                                 |
| Permission filtering | Built. Each context class leaves out items the user lacks the permission for (Details needs `settings.manage`).                                     |
| Business date        | Built with [Business dates](../20-night-audit/01-business-dates.md). The pending, running and overdue texts become links with the night audit page. |
| ⌘K palette           | Not built.                                                                                                                                          |

- Labels are plain words. Section names match the table above.
- Admin pages use `layouts/admin-layout.tsx` with `AdminSidebar`. Its groups come from `App\Navigation\AdminNavigation`, shared as `adminNavigation` (a list of `NavGroupData`) with admins only (null for staff). Group labels are plain, never collapsible:

    | Group        | Items                                                           |
    | ------------ | --------------------------------------------------------------- |
    | Overview     | Dashboard                                                       |
    | Business     | Properties, Partners, Commissions, Enquiries                    |
    | Content      | Amenities, Nearby places, Blog, Website templates, AI templates |
    | Integrations | Channels, Webhooks                                              |
    | System       | Settings, Mail log, Sign-in log, Horizon                        |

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
- Financials and Reports opened in a new tab so the front desk page was not lost. Estatell did the same until 2026-12-04; the rail now opens areas in the same tab, and ⌘K or the browser's own new tab still keep a page open.
