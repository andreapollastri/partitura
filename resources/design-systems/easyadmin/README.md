# EasyAdmin (mockup reference)

A static, offline replica of an **EasyAdmin 5** backend (the look introduced in 5.9, checked against 5.12).
Use it to draw admin mockups that pass for screenshots of the real backend, light and dark, on desktop and
on phones, and that a developer can translate one-to-one into a dashboard, CRUD controllers, fields,
filters and actions. Sample product throughout: **Northwind Ops**, a wholesale coffee and kitchen-goods
distributor (orders, customers, products, shipments).

## When to use it

Use it when the screen is an **admin / back-office panel** and the PRD's Technical Architecture chose
EasyAdmin (or the app already runs it). Do **not** use it for public pages, storefronts, or a hand-built
Twig UI: pick another packaged system for those.

**Licence limit.** The bundle's design may be used freely in apps built *with EasyAdmin*, and not in an app
built without it (`assets/css/easyadmin-theme/LICENSE.md`). A mockup drawn here commits the project to
EasyAdmin. If the panel is dropped later, redraw the screens with another system.

## How a mockup uses it

1. Copy `tokens.css` next to the mockup as **`easyadmin-tokens.css`** and link only that:
   `<link rel="stylesheet" href="easyadmin-tokens.css">` (the dashboard rewrites the link to the packaged file).
2. Body class **`ea-mockup`** is the marker (keep it): `<body class="ea ea-mockup ea-index">` for a list,
   `ea-detail-page`, `ea-new`, `ea-edit`, `ea-dashboard`, `ea-content` (custom page), `page-login`.
3. Start from the closest screen in `html/` (open `html/index.html`), keep the shell, swap the content.
   Compose with the classes in `components.md` only; never add a second stylesheet, CDN, font or script.
4. Icons are Font Awesome Free 6, inline: one `<svg class="ea-sprite">` of symbols per page, then
   `<span class="icon"><svg aria-hidden="true"><use href="#i-truck"/></svg></span>`.
5. Sign-in screens draw the credentials with `.mock-field` (never `<input type="password">`).

### Palette and dark mode

- The default look is neutral: near-black primary button, gray surfaces, colour only in badges and alerts.
- Brand colour: override `--ea-primary` and `--ea-primary-foreground` ⇔
  `Dashboard::new()->setTheme(Theme::new()->primaryColor('#0f766e'))`. The other knobs map the same way:
  `--ea-radius` ⇔ `radius()`, `--ea-spacing` ⇔ `spacing()`, `--gray-*` ⇔ `grays()`, `--font-family-*` ⇔ `font()`.
  Record the values: Alex registers them in the dashboard controller.
- Dark mode: tokens use `light-dark()`; the OS preference applies, `<html class="dark">` forces dark and
  `<html class="light">` pins light ⇔ `setDefaultColorScheme()`; `disableDarkMode()` removes the choice.
  Show at least one key screen in dark.

## Screens (`html/`)

| File | What it shows | EasyAdmin PHP |
| --- | --- | --- |
| `index.html` | Catalog, palette, links to every screen | — |
| `dashboard.html` | Four stats, bar chart, latest orders, list of things to do | `AbstractDashboardController::index()` with our own Twig |
| `dashboard-dark.html` | The same page forced dark, user menu open | `configureUserMenu()` |
| `resource-list.html` | Orders: search, filters button, sortable columns, badges, booleans, row menu open, pagination | `AbstractCrudController`, `Crud::PAGE_INDEX` |
| `batch-actions.html` | Three rows selected: batch actions replace the page actions | `Actions::addBatchAction()` |
| `filters.html` | Filters modal over a filtered list | `configureFilters()` |
| `resource-view.html` | Detail: columns, fieldsets, null value, item table, history | `Crud::PAGE_DETAIL` |
| `resource-create.html` | New warehouse: two columns, errors, associations, checks, switch | `Crud::PAGE_NEW` |
| `resource-edit.html` | Edit product: tabs with an error count, submenu, text editor, collection, upload, collapsed fieldset | `Crud::PAGE_EDIT` |
| `modal.html` | Delete confirmation | `askConfirmation()` |
| `notifications.html` | Flash messages above the page | `addFlash()` |
| `empty-state.html` | A search with no results | index page |
| `settings.html`, `profile.html` | Custom pages in EasyAdmin fieldsets; drawn passwords, 2FA, sessions | `@EasyAdmin/page/content.html.twig` |
| `login.html` | Login page of the bundle, with an error | `@EasyAdmin/page/login.html.twig` |
| `components.html` | Every component in variants and states | — |

## Mockup → code mapping

- Sidebar → `configureMenuItems()`: `MenuItem::section()`, `linkTo()`, `subMenu()`, `->setBadge()`.
- `.datagrid` → `configureFields(Crud::PAGE_INDEX)`: `TextField`, `AssociationField`, `ChoiceField` with
  `renderAsBadges()`, `MoneyField`, `BooleanField` with `renderAsSwitch(false)`, `DateTimeField`.
- `.form-column` / `.form-fieldset` / tabs → `FormField::addColumn(8)`, `addFieldset('Customer', 'user')`,
  `addTab()`; `col-6` → `->setColumns(6)`; `.form-help` → `->setHelp()`.
- `.page-actions` and `.dropdown-actions` → `configureActions()`; `Action::new()` with `createAsGlobalAction()`.
- `.field-group` → the same fields on the detail page.
- Badges, alerts, lists, timelines, headers on custom pages → `<twig:ea:Badge>`, `<twig:ea:Alert>`,
  `<twig:ea:List>`, `<twig:ea:Timeline>`, `<twig:ea:PageHeader>`. `components.md` names the PHP for each class.

## Fidelity notes (what is approximated)

- EasyAdmin has no dashboard widgets: `.dash`, `.panel`, `.stat-*` and `.chart` are ours. Budget them as custom
  Twig, with Symfony UX Chart.js for the chart.
- Tom Select, the Trix editor and the collection accordion are drawn, not running.
- Inter is the panel font (served by the bundle). Mockups do not load it: Inter is first in the stack,
  system UI fonts otherwise.
- Two grays are one step darker than the bundle, for AA contrast: sidebar section titles and placeholders.
- Below 768 px the sidebar disappears, the header shows the menu button, and each table row becomes a card,
  as in the bundle. The open drawer is not drawn.

## Do / don't

- Do keep one primary action per page; the rest are secondary.
- Do use badges for statuses only. Colour means state, never decoration.
- Don't draw what EasyAdmin cannot do without custom work (inline row edit, drag and drop, kanban) unless the
  story budgets for it.
- Don't use `<form>` or password inputs on auth screens; draw them.

Sources and the verified / assumed table: `sources.md`. Figma: `figma-sources.md`.
