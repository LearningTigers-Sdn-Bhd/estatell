# estatell UI contract

The short rules for every estatell screen. Read this before any UI work. The full reference, with examples and reasons, is split into parts listed in [docs/design-system.md](docs/design-system.md). Open only the part you need.

## Stack

- shadcn/ui, **Nova** style, **Base UI** base, preset **`b3ZzDdiJy4`** (olive base, emerald primary, Instrument Sans body, Geist headings, Lucide icons).
- Inertia 3 + React 19 + TypeScript. Tailwind 4.

## 1. Components first

1. Use a shadcn component from `resources/js/components/ui/`. Add missing ones with `npx shadcn@latest add`.
2. Otherwise use a PMS component from `resources/js/components/pms/`.
3. Create a new component only when neither fits. It needs a real use, light and dark mode, and keyboard support.

Never build basic components (select, dialog, date picker, table) ourselves.

## 2. Where code lives

| Folder                      | Holds                                                                  |
| --------------------------- | ---------------------------------------------------------------------- |
| `components/ui/`            | shadcn Base UI components                                              |
| `components/pms/`           | Shared PMS components (2+ modules)                                     |
| `components/pms/{engine}/`  | Shared engines (`grid/`)                                               |
| `components/pms/{feature}/` | Components used only by one domain-heavy page (`stay-view/`, `folio/`) |
| `pages/{module}/{page}.tsx` | Pages only. Never put components here.                                 |

Imports: `pages` → `pms/{feature}`, `pms/`, `ui/`. `pms/{feature}` → `pms/`, `ui/`. `pms/` → `ui/`. Feature folders never import each other.

## 3. Styling

- Semantic tokens only (`bg-background`, `text-muted-foreground`, `bg-primary`) plus status tokens `success`, `warning`, `info`.
- A property's **theme package** recolours the semantic tokens on its staff pages (`data-base` and `data-theme` on `<html>`). Use tokens, never a package's colour name, so every package works. See docs/02-property/06-appearance.md.
- Category tokens `category-1` to `category-12` fill items told apart by position (room types on a grid). Swatch tokens are colours someone picks for a badge, and the colours of the AI template blocks by kind (icon, border and a 10% header tint). Neither is used for status.
- No palette classes, no manual `dark:` overrides, no arbitrary values, no manual `z-index` on overlays.
- `flex`/`grid` with `gap-*`, never `space-y-*`. `size-*` for equal sizes. `truncate` for overflow.
- `className` on components is for layout, never for recoloring.
- Nova default sizes. Headings use Geist through `PageHeader`.
- Money, dates and tables use `tabular-nums`.
- A money column in a table puts the currency in its header (`ADR (MYR)`) and shows plain amounts (`MoneyText plain`). A single amount (a summary card, a balance) and a table that mixes currencies keep the code on the value.

## 4. Pages

Every page uses one archetype: **Index, Detail, Form, Settings, Wizard, Board, Grid calendar**. The shell owns page width and padding. Forms are never inline in tables or dashboards.

Page tabs (Detail and Settings) are links, never client-only state. Each tab has its own route and controller method (`/…/{id}`, `/…/{id}/staff`; `/settings`, `/settings/operations`). A refresh keeps the open tab, and the server sends only that tab's data. Render them with `TabLinks` (inside `DetailLayout` on Detail pages). Every tab has an icon before its label. The open tab is also the last breadcrumb, with a menu of the other tabs (`withTabCrumb`; see docs/design-system/09-app-shell.md).

**Style workshop** is the team's name for the settings page style from #261 (Settings › Property): a fixed-height `Workspace` (`variant: 'fixed'`, `PageHeader` + `TabLinks`), one `PanelHeading` or `SettingsSection` with an icon per section, the floating `SaveBar` with the unsaved changes guard, `rounded-xl` tables, `OptionalBadge` on optional fields, and previews in a 28rem rail (`asideWidth="wide"`) under a "Preview" heading. Pages that save on their own show `AutoSaveStatus` in the heading and have no Save bar. Details: docs/design-system/04-page-archetypes.md (Detail workspace).

The staff app has these areas, in rail order: **Front desk, Products, POS, Finance, Reports, Log, Settings** (POS only when the property's POS feature is on; Account is in the user menu). The shell (see docs/design-system/09-app-shell.md):

- **Rail** (`AppRail`, from `lg` up): full height, 5 rem, in the property's primary (`rail-*` tokens, never `sidebar-*`). Logo on top, each area as an icon over a one-line label, the current area one step darker. At the foot: **Properties** (group users), **Night audit** (when the user may run it) and the business date. Labels keep 4.5:1 on every package.
- **Flyout** (`AreaFlyout`): a rail item opens its menu in a sheet beside the rail, over dimmed (not blurred) content. Groups keep their small labels with a divider between them; the current page has a primary tint. Picking a page closes it, and pages open in the same tab.
- **Right column:** the navbar (property identity left; search, help, theme, bell and user menu right), then the breadcrumb row, whose first crumb is the area.
- **Phones and upright tablets** (below `lg`): no rail. ☰ opens `MobileAreaSheet`: Search (phones only; tablets keep it in the navbar), one tab per area (icon over a one-line label, the selected tab with a rounded border in the current-page tint) and that area's menu. The navbar keeps the identity, which truncates, and the user menu.
- **Group mode** (`/g/{group}`): the same rail with two areas, Front desk and Reports, in the Estatell primary; Properties stays marked; no business date.
- Navigation is defined in PHP (`app/Navigation/`), never as lists in React. Admin, partner and account shells keep their sidebars for now.

## 5. Form containers

| Container   | Fields                           |
| ----------- | -------------------------------- |
| AlertDialog | 0–1 (confirm destructive action) |
| Dialog      | 1–5, one section, no scroll      |
| Sheet       | 4–12, page behind stays visible  |
| Full page   | 13+                              |

Always a full page for repeating rows, uploads, multiple steps, needing a URL, or long editing (two exceptions: the portal Pay dialog takes one slip, and the booking source and OTA channel Dialogs take one logo). One overlay level only. Mobile handled by `FormOverlay`.

**Preview sheet** (`DocumentPreviewSheet`): a Sheet about 75% of the window wide, with the fields on the left and a live preview of the printed document on the right. Only for editing a document before it prints or an email before it is sent: the confirmation letter, the registration card and Send email. See docs/design-system/05-form-containers.md#preview-sheet.

## 6. Base UI rules

- Triggers: `render={<Button />}`, never `asChild`.
- Navigation: `<Link className={buttonVariants()}>`, never `Button render={<a />}`.
- Every Select and Combobox has `items` (otherwise the raw value shows) and `name` in forms.
- Enum options come from PHP enum `options()`. Display enums through `label()` or `StatusBadge`.
- Icon-only buttons have `aria-label`. Loading buttons use `Spinner` + `disabled` + `focusableWhenDisabled`.
- Toasts use the Base UI `toast` component, not Sonner.

## 7. Data loading

- The server sends data. The browser derives views.
- Filtering, sorting, grouping and mode switches on loaded data make **no request**.
- Bounded lists (rooms, rate plans, charge items) load once. Unbounded lists (reservations, folio lines) paginate on the server.
- Live pages poll a `version` hash and reload partially only on change. Own Actions update optimistically.
- The server decides prices, availability, tax and balances. Browser calculations are display only.

## 8. Before merging

- [ ] Components first; no near-duplicates.
- [ ] Semantic tokens only.
- [ ] Select/Combobox have `items` (+ `name` in forms).
- [ ] No `asChild`, no `sonner`, no `Button render={<a />}` for navigation.
- [ ] Form container matches the field count rules.
- [ ] No requests for filtering or sorting loaded data.
- [ ] Page tabs are `TabLinks` with their own routes, not client-only state.
- [ ] Checked on the real page in light and dark mode, keyboard only.
