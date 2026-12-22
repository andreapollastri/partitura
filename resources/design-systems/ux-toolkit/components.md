# Symfony UX Toolkit — components

Every `.ux-*` class in `tokens.css`, with its markup and the Twig component it stands for. Components come from the shadcn
kit: `php bin/console ux:install <name> --kit=shadcn` copies them to `templates/components/`, and they are ours from then on.
"Ours" means the kit has no such component. Icons are inline Lucide SVGs: `<svg class="ux-icon" viewBox="0 0 24 24"
aria-hidden="true">…paths…</svg>` (sizes `ux-icon--3`, `--5`, `--6`); in the app, `<twig:ux:icon name="lucide:plus" />`.

## 1. App shell — sidebar layout

**Purpose:** the default signed-in shell. **Twig:** the `sidebar-08` block: `<twig:Sidebar:Provider>` > `<twig:AppSidebar />` + `<twig:Sidebar:Inset>`.
**Anatomy:** `.ux-shell.ux-shell--inset` > `aside.ux-sidebar` > `.ux-sidebar__inner` > `__header` / `nav.ux-sidebar__content` / `__footer`; `main.ux-inset#main` > `header.ux-inset__header` + `.ux-content`.
**Variants:** `--inset` (`variant="inset"`: page on `--sidebar`, content in a rounded card), no modifier (`variant="sidebar"`, border on the right), `--floating`; `.ux-sidebar--collapsed` (`collapsible="icon"`, 3rem rail). Below 768px the sidebar is hidden and the header trigger is the menu button.

```html
<div class="ux-shell ux-shell--inset">
  <aside class="ux-sidebar" aria-label="Sidebar"><div class="ux-sidebar__inner">…</div></aside>
  <main class="ux-inset" id="main">
    <header class="ux-inset__header">
      <button class="ux-sidebar-trigger" type="button" aria-label="Toggle sidebar"><svg class="ux-icon">…panel-left…</svg></button>
      <nav class="ux-breadcrumb" aria-label="Breadcrumb"><ol><li><span aria-current="page">Dashboard</span></li></ol></nav>
    </header>
    <div class="ux-content">…page…</div>
  </main>
</div>
```
Do keep the trigger and the breadcrumb as the only header content. Don't put a second sidebar inside.

## 2. Sidebar brand, menu, footer, user

**Twig:** `Sidebar:Header`, `Sidebar:Menu` > `Sidebar:MenuItem` > `Sidebar:MenuButton` (`size="lg"` for brand and user, `size="sm"` for the links at the bottom, `isActive`), `Sidebar:Group` + `Sidebar:GroupLabel`, `Sidebar:Footer`, the block's `NavUser` (`Avatar` + `DropdownMenu`).
**States:** `.ux-sidebar__item.is-active` + `aria-current="page"`; `.ux-sidebar__item--muted` for the small links; `.ux-sidebar__user[aria-expanded="true"]`.

```html
<div class="ux-sidebar__header"><a class="ux-sidebar__brand" href="dashboard.html"><span class="ux-logo-mark"><svg>…logo…</svg></span><span class="ux-sidebar__brand-name">Ledgerly</span></a></div>
<nav class="ux-sidebar__content" aria-label="Main"><div class="ux-sidebar__group">
  <div class="ux-sidebar__group-label">Platform</div>
  <ul class="ux-sidebar__menu"><li><a class="ux-sidebar__item is-active" aria-current="page" href="#"><svg class="ux-icon">…</svg><span>Dashboard</span></a></li></ul>
</div></nav>
<div class="ux-sidebar__footer">
  <div class="ux-sidebar__group ux-sidebar__group--footer"><ul class="ux-sidebar__menu"><li><a class="ux-sidebar__item ux-sidebar__item--muted" href="#"><svg class="ux-icon">…</svg><span>Help center</span></a></li></ul></div>
  <button class="ux-sidebar__user" type="button" aria-haspopup="menu"><span class="ux-avatar">MO</span><span class="ux-sidebar__user-meta"><span class="ux-sidebar__user-name">Maya Okafor</span><span class="ux-sidebar__user-email">maya@okafor.family</span></span><svg class="ux-icon ux-icon--chevrons">…</svg></button>
</div>
```
Do mark the current item from the route (`app.current_route`). Don't nest more than one level (`Sidebar:MenuSub`).

## 3. Header layout

Ours, for apps with few sections. **Twig:** `NavigationMenu` (`:List`, `:Item`, `:Link`), ghost `Button size="icon"`, `DropdownMenu` on the avatar.
**Anatomy:** `.ux-header-shell` > `header.ux-header` > `.ux-header__inner` (`.ux-header__menu` mobile button, `.ux-header__brand`, `nav.ux-header__nav` with `li.is-active` + `.ux-header__link.is-active`, `.ux-header__actions` with `.ux-icon-link` and `.ux-header__avatar`); `.ux-header__crumbs` (only when there are 2+ crumbs); `main.ux-header__content`.

```html
<header class="ux-header"><div class="ux-header__inner">
  <button class="ux-btn ux-btn--ghost ux-btn--icon ux-header__menu" type="button" aria-label="Open navigation menu">…menu…</button>
  <a class="ux-header__brand" href="#"><span class="ux-logo-mark">…</span><span class="ux-sidebar__brand-name">Ledgerly</span></a>
  <nav class="ux-header__nav" aria-label="Main"><ul><li class="is-active"><a class="ux-header__link is-active" aria-current="page" href="#"><svg class="ux-icon">…</svg>Accounts</a></li></ul></nav>
  <div class="ux-header__actions"><a class="ux-icon-link" href="#" aria-label="Help center">…</a><button class="ux-header__avatar" type="button" aria-label="Account menu"><span class="ux-avatar">MO</span></button></div>
</div></header>
```

## 4. Breadcrumb

**Twig:** `Breadcrumb` > `Breadcrumb:List` > `Breadcrumb:Item`, `:Link`, `:Separator`, `:Page`.

```html
<nav class="ux-breadcrumb" aria-label="Breadcrumb"><ol>
  <li><a href="resource-list.html">Transactions</a></li>
  <li class="ux-breadcrumb__sep" role="presentation"><svg class="ux-icon">…chevron-right…</svg></li>
  <li><span aria-current="page">Summit Outfitters</span></li>
</ol></nav>
```

## 5. Heading and page header

Ours: a small Twig component, `<twig:PageHeader>`.
**Variants:** `.ux-heading` (text-xl semibold), `.ux-heading--small` (text-base medium); `.ux-page-header` puts actions on the right.

```html
<div class="ux-page-header">
  <header class="ux-heading"><h1 class="ux-heading__title">Transactions</h1><p class="ux-heading__desc">248 transactions across 4 accounts</p></header>
  <div class="ux-page-header__actions"><a class="ux-btn" href="#"><svg class="ux-icon">…plus…</svg>Add transaction</a></div>
</div>
```

## 6. Card

**Twig:** `Card` with `:Header`, `:Title`, `:Description`, `:Action`, `:Content`, `:Footer` (rounded-xl, spacing 4, a 1px ring, no shadow; the footer sits on `muted/50`).
**Variants:** `.ux-card__header--row` (title left, action right), `.ux-card--flush` (content without padding).

```html
<section class="ux-card" aria-labelledby="t1">
  <div class="ux-card__header ux-card__header--row"><div class="ux-stack ux-stack--xs"><h2 class="ux-card__title" id="t1">Recent transactions</h2><p class="ux-card__desc">12 this month</p></div><a class="ux-btn ux-btn--outline ux-btn--sm" href="#">View all</a></div>
  <div class="ux-card__content">…</div>
</section>
```

## 7. Button

**Twig:** `<twig:Button variant="outline" size="sm">`; a link is `<twig:Button as="a" href="…">`.
**Classes:** `.ux-btn` + `--secondary|--outline|--ghost|--destructive|--link`, sizes `--xs|--sm|--lg|--icon|--icon-sm` (24, 28, 36, 32, 28px; default 32px), `--block`, `--danger-text`; states `:disabled`, `.is-loading` (+ `.ux-spinner` icon), `.is-focus` (focus ring demo), `.is-open`.

```html
<button class="ux-btn" type="button">Save</button>
<button class="ux-btn ux-btn--outline" type="button"><svg class="ux-icon">…download…</svg>Export</button>
<button class="ux-btn ux-btn--ghost ux-btn--icon-sm" type="button" aria-label="Actions"><svg class="ux-icon">…ellipsis…</svg></button>
<button class="ux-btn ux-btn--destructive" type="button">Delete account</button>
```
Destructive is tinted, never solid red. Don't put two primary buttons side by side; the second is `--outline`.

## 8. Badge and status badge

**Twig:** `<twig:Badge variant="outline">` (a pill, 20px high).
**Variants:** default, `--secondary`, `--outline`, `--destructive`; Ledgerly tints `--success`, `--warning`, `--info`; `--status` (outline, muted text, coloured icon: `.ux-status-icon--ok|--warn|--muted`).

```html
<span class="ux-badge ux-badge--outline">Groceries</span>
<span class="ux-badge ux-badge--outline ux-badge--status"><svg class="ux-icon ux-status-icon--ok">…circle-check…</svg>Cleared</span>
<span class="ux-badge ux-badge--warning">Near limit</span>
```

## 9. Avatar

**Twig:** `Avatar` > `Avatar:Image` + `Avatar:Fallback` (initials on `muted`), `Avatar:Group`.
**Sizes:** `.ux-avatar--sm`, default 32px, `--lg`; `.ux-avatar-group` overlaps them.

```html
<span class="ux-avatar">MO</span>
<div class="ux-avatar-group"><span class="ux-avatar">MO</span><span class="ux-avatar">JL</span><span class="ux-avatar">+2</span></div>
```

## 10. Field: Label, Input, Error

**Twig:** `Field` > `Field:Label` + `Input` + `Field:Description` + `Field:Error`; several in a `Field:Group`. A Symfony form gets them from a form theme: write it once, in the first story with a form.
**States:** placeholder, `.ux-input--focus` (drawn focus), `aria-invalid="true"` + `.ux-error`, `.ux-field.is-disabled` + `disabled`, `.ux-label__required`, `.ux-helper`.

```html
<div class="ux-field">
  <label class="ux-label" for="category">Category <span class="ux-label__required" aria-hidden="true">*</span></label>
  <input class="ux-input" id="category" value="Grocerys" aria-invalid="true" aria-describedby="category-error">
  <p class="ux-error" id="category-error">Choose a category from the list.</p>
</div>
<div class="ux-input-wrap"><svg class="ux-icon">…search…</svg><input class="ux-input ux-input--search" type="search" placeholder="Search payee or note" aria-label="Search"></div>
```

## 11. InputGroup

One bordered box with an inline addon (currency, unit, icon). **Twig:** `InputGroup` + `InputGroup:Addon` + `InputGroup:Input`.

```html
<div class="ux-input-group"><span class="ux-input-group__prefix">$</span><input class="ux-input" id="amount" inputmode="decimal" value="129.95"></div>
```

## 12. Select, Textarea, date picker trigger

**Twig:** `NativeSelect` (what a `ChoiceType` prints; `Select` or UX Autocomplete when the list needs search), `Textarea`, `DatePicker`.

```html
<div class="ux-select-wrap"><select class="ux-select" id="account"><option>Rewards Visa — Cobalt Card ••7731</option></select><svg class="ux-icon">…chevron-down…</svg></div>
<textarea class="ux-textarea" id="notes" rows="3">Rain shell for the Mount Hood trip.</textarea>
<button class="ux-btn ux-btn--outline ux-date-btn" type="button"><svg class="ux-icon">…calendar…</svg><span>October 6th, 2026</span></button>
```

## 13. Checkbox, Radio, radio cards

**Twig:** `Checkbox`, `RadioGroup` + `RadioGroup:Item`; a choice card is a `Field` inside a `Field:Label` (checked = `border-primary/30 bg-primary/5`).

```html
<div class="ux-check"><input class="ux-checkbox" id="remember" type="checkbox" checked><label for="remember">Remember me</label></div>
<div class="ux-radio-cards">
  <label class="ux-radio-card"><input class="ux-radio" type="radio" name="type" checked><svg class="ux-icon">…</svg><span>Expense</span></label>
  <label class="ux-radio-card"><input class="ux-radio" type="radio" name="type"><svg class="ux-icon">…</svg><span>Income</span></label>
</div>
```

## 14. Switch and switch row

**Twig:** `Switch` in a `Field orientation="horizontal"`.

```html
<div class="ux-switch-row"><div class="ux-check__text"><label class="ux-label" for="recurring">Repeats monthly</label><p class="ux-helper">Adds it again on the 6th.</p></div><input class="ux-switch" id="recurring" type="checkbox" role="switch"></div>
```

## 15. Drop zone and file list

App-level. **Twig:** `DropzoneType` (`symfony/ux-dropzone`) with our styles; the list is ours.

```html
<button class="ux-dropzone" type="button"><span class="ux-dropzone__icon"><svg class="ux-icon">…upload…</svg></span><span><strong>Click to upload</strong> or drag and drop</span><span class="ux-small">PDF, JPG or PNG up to 10 MB</span></button>
<ul class="ux-file-list"><li><svg class="ux-icon">…file-text…</svg><span>summit-receipt-1006.pdf</span><span class="ux-muted ux-small">182 KB</span><button class="ux-btn ux-btn--ghost ux-btn--icon-sm" type="button" aria-label="Remove file">…x…</button></li></ul>
```

## 16. Form layout and sticky actions

`.ux-form` (gap 1.25rem), `.ux-form-grid.ux-form-grid--2`, `.ux-field--span`, `.ux-form-layout` (main column + `.ux-form-side` on lg), `.ux-form-actions` (sticky footer with `__note` and `__spacer`), `.ux-actions` (the "Save" row).

```html
<div class="ux-form-actions"><span class="ux-small ux-muted ux-form-actions__note">Last edited Oct 6, 2026</span><span class="ux-form-actions__spacer"></span><a class="ux-btn ux-btn--outline" href="#">Cancel</a><button class="ux-btn" type="button">Save transaction</button></div>
```

## 17. Table

**Twig:** `Table` with `:Header`, `:Body`, `:Row`, `:Head`, `:Cell` (head 40px, cells p-2, hover `muted/50`, selected `muted`).
**Classes:** `.ux-table-wrap` (border + horizontal scroll), `.ux-col-check`, `.ux-num` (right, tabular), `.ux-col-actions`, `tr.is-selected`, `.ux-table__sort.is-sorted`, `.ux-cell-payee` + `.ux-cat-icon`, `.ux-amount` / `--in` / `--out`.

```html
<div class="ux-table-wrap"><table class="ux-table">
  <thead><tr><th class="ux-col-check"><input class="ux-checkbox" type="checkbox" aria-label="Select all"></th><th scope="col"><button class="ux-table__sort is-sorted" type="button">Date<svg class="ux-icon ux-icon--3">…arrow-down…</svg></button></th><th scope="col" class="ux-num">Amount</th></tr></thead>
  <tbody><tr class="is-selected"><td class="ux-col-check"><input class="ux-checkbox" type="checkbox" checked aria-label="Select row"></td><td class="ux-muted">Oct 11</td><td class="ux-num ux-amount">&minus;$84.12</td></tr></tbody>
</table></div>
```

## 18. Toolbar, bulk bar, pagination

`.ux-toolbar` (`__search`, `__select`, `__right`), `.ux-bulk-bar` (`__sep`, `__actions`), `.ux-table-footer` (`__per-page`), `.ux-pager` (`__btn`, `.is-active`, `.is-disabled`, `__label`, `__ellipsis`) = `Pagination` (`:Content`, `:Item`, `:Link`, `:Previous`, `:Next`, `:Ellipsis`: ghost links, active outline). The bulk bar is ours.

```html
<div class="ux-bulk-bar" role="region" aria-label="Bulk actions"><strong>3 selected</strong><div class="ux-bulk-bar__actions"><button class="ux-btn ux-btn--outline ux-btn--sm" type="button">Categorize</button><button class="ux-btn ux-btn--destructive ux-btn--sm" type="button">Delete</button></div></div>
<nav aria-label="Pagination"><ul class="ux-pager"><li><a class="ux-pager__btn is-active" href="#" aria-current="page">1</a></li><li><a class="ux-pager__btn" href="#">2</a></li></ul></nav>
```

## 19. Tabs and theme choice

**Twig:** `Tabs` > `Tabs:List` > `Tabs:Trigger` + `Tabs:Content`; `.ux-segmented` is ours, from `ToggleGroup`.

```html
<div class="ux-tabs" role="tablist" aria-label="Period"><button class="ux-tabs__tab is-active" role="tab" aria-selected="true" type="button">October</button><button class="ux-tabs__tab" role="tab" aria-selected="false" type="button">September</button></div>
<div class="ux-segmented" role="radiogroup" aria-label="Theme"><button class="ux-segmented__btn is-active" type="button" role="radio" aria-checked="true"><svg class="ux-icon">…sun…</svg><span>Light</span></button></div>
```

## 20. Dropdown menu

**Twig:** `DropdownMenu` > `:Trigger` + `:Content` > `:Label`, `:Item` (`variant="destructive"`), `:Separator`, `:Shortcut`.
**Classes:** `.ux-menu-anchor` > trigger + `.ux-menu.ux-menu--open` (`--up`, `--static`, `--user`), `.ux-menu__label`, `.ux-menu__item` (`.is-highlighted`, `--destructive`), `.ux-menu__sep`, `.ux-menu__shortcut`.

```html
<div class="ux-menu-anchor"><button class="ux-btn ux-btn--ghost ux-btn--icon-sm is-open" type="button" aria-haspopup="menu" aria-expanded="true" aria-label="Actions">…</button>
  <div class="ux-menu ux-menu--open" role="menu"><a class="ux-menu__item" role="menuitem" href="#"><svg class="ux-icon">…pencil…</svg>Edit</a><div class="ux-menu__sep" role="separator"></div><button class="ux-menu__item ux-menu__item--destructive" role="menuitem" type="button">Delete</button></div>
</div>
```

## 21. Dialog

**Twig:** `Dialog` (`:Trigger`, `:Content`, `:Header`, `:Title`, `:Description`, `:Footer`; a native `<dialog>`), `AlertDialog` when the user must answer. Narrow (24rem), footer on `muted/50`, light backdrop.

```html
<div class="ux-dialog-demo"><div class="ux-dialog" role="dialog" aria-modal="true" aria-labelledby="d1">
  <button class="ux-dialog__close" type="button" aria-label="Close">…x…</button>
  <div class="ux-dialog__header"><h3 class="ux-dialog__title" id="d1">Are you sure you want to delete your account?</h3><p class="ux-dialog__desc">…</p></div>
  <div class="ux-dialog__footer"><button class="ux-btn ux-btn--outline" type="button">Cancel</button><button class="ux-btn ux-btn--destructive" type="button">Delete account</button></div>
</div></div>
```

## 22. Toast, Alert, status line, danger box

**Twig:** `Sonner` + `Sonner:Toast` (top right) or `Toaster`, filled from `app.flashes`; `Alert` > `Alert:Title` + `Alert:Description`. The green status line and the danger box are ours.

```html
<div class="ux-toast-stack" role="status"><div class="ux-toast ux-toast--success"><svg class="ux-icon ux-toast__icon">…circle-check…</svg><div class="ux-toast__body"><p class="ux-toast__title">Profile updated.</p></div></div></div>
<div class="ux-alert ux-alert--icon ux-alert--destructive" role="alert"><svg class="ux-icon">…</svg><p class="ux-alert__title">Unable to import file</p><div class="ux-alert__desc"><p>Row 14 has no date.</p></div></div>
<div class="ux-danger-box"><div class="ux-danger-box__text"><strong>Warning</strong><p>Please proceed with caution, this cannot be undone.</p></div><button class="ux-btn ux-btn--destructive" type="button">Delete account</button></div>
```
`.ux-alert--warning` is a Ledgerly tint for review notices.

## 23. Empty, Skeleton, Progress

**Twig:** `Empty` > `Empty:Header` (`Empty:Media variant="icon"`, `Empty:Title`, `Empty:Description`) + `Empty:Content`; `Skeleton`; `Progress` (4px).

```html
<div class="ux-empty ux-empty--fill"><span class="ux-empty__icon"><svg class="ux-icon">…piggy-bank…</svg></span><h2 class="ux-empty__title">No budgets yet</h2><p class="ux-empty__desc">Start with the categories you spend the most on.</p><div class="ux-row ux-row--center"><button class="ux-btn" type="button">Create from September</button></div></div>
<div class="ux-progress" role="progressbar" aria-valuenow="70" aria-valuemin="0" aria-valuemax="100" aria-label="Budget used"><div class="ux-progress__bar" style="width:70%"></div></div>
```

## 24. Dashboard widgets

`.ux-grid-3`, `.ux-dash-2`, `.ux-stats` (`--3`); stat card `.ux-card.ux-stat` (`__label`, `__value`, `__delta--up|--down`) with `.ux-sparkline` (`__line--accent`, `__area`); bar chart `.ux-chart-frame` > `.ux-chart-y` + `.ux-chart-plot` > `svg.ux-chart-svg` (`.ux-chart__grid`, `__baseline`, `__bar--1|--2`) + `.ux-chart-x`; `.ux-chart-legend` (`i.is-1|is-2`); `.ux-kpis`; `.ux-meter-list` (`.ux-meter__row`, `__track`, `__fill`); `.ux-list` (`__item`, `__icon`, `__title`, `__meta`, `__value`); `.ux-mini-list`. In the app: `Card` + UX Chart.js (`render_chart()`), colours read from the CSS variables.

```html
<section class="ux-card ux-stat"><div class="ux-stat__label"><h2>Net worth</h2><svg class="ux-icon">…</svg></div><p class="ux-stat__value">$48,213.90</p><p class="ux-stat__delta ux-stat__delta--up"><svg class="ux-icon">…trending-up…</svg><strong>+2.7%</strong> since September</p></section>
```
Do label both series in a legend; the kit's chart scale is gray, so two series take `--ux-series-1|2` (3:1 on the card in both themes); more need brand colours in `--chart-*`.

## 25. Settings layout

Ours. **Twig:** a layout with the page heading, ghost `Button as="a" size="sm"` links with `bg-muted` on the current one, a `Separator` on phones.

```html
<div class="ux-settings"><aside class="ux-settings__aside"><nav class="ux-settings__nav" aria-label="Settings"><a class="ux-btn ux-btn--ghost ux-btn--sm is-active" aria-current="page" href="settings.html">Profile</a><a class="ux-btn ux-btn--ghost ux-btn--sm" href="settings-security.html">Security</a></nav></aside>
<hr class="ux-separator ux-settings__sep"><div class="ux-settings__content"><section class="ux-settings__stack">…</section></div></div>
```

## 26. Auth layouts and drawn credentials

`.ux-auth` (block `login-05`), `.ux-auth--card` + `.ux-auth__card` (`login-03`, `signup-03`), `.ux-split` (`login-02`: `__side`, `__brand`, `__form`, `__panel`, `__quote`); `.ux-auth__brand`, `__titles`, `__title`, `__desc`, `__form`, `__footer`, `__legal`; `.ux-passkey-verify` + `.ux-or-divider` (`Field:Separator`); `.ux-text-link`; `.ux-status`. Fields are pictures: `.mock-label`, `.mock-field` (`--secret`, `--focus`, `--error`, `--empty`), `.ux-password` + `.ux-password__toggle`.

```html
<div class="ux-field"><span class="mock-label">Email address</span><div class="mock-field" role="img" aria-label="Email field, filled in">maya@okafor.family</div></div>
<div class="ux-field"><div class="ux-field__row"><span class="mock-label">Password</span><a class="ux-text-link ux-text-link--sm" href="#">Forgot your password?</a></div>
  <div class="ux-password"><div class="mock-field mock-field--secret" role="img" aria-label="Password field, filled in">••••••••••••</div><span class="ux-password__toggle" aria-hidden="true">…eye…</span></div></div>
<a class="ux-btn ux-btn--block" href="dashboard.html" role="button">Log in</a>
```
On the server: SecurityBundle `form_login`, `symfonycasts/reset-password-bundle`, `symfonycasts/verify-email-bundle`. The eye toggle is ours (Stimulus).
Never a `<form>`, a text input or a password input on these screens.

## 27. Passkeys and recovery codes

Ours. On the server: `web-auth/webauthn-symfony-bundle` (passkeys), `scheb/2fa-bundle` (TOTP, backup codes). Classes: `.ux-passkey-list`, `.ux-passkey` (`__main`, `__icon`, `__text`, `__name`, `__chip`, `__meta`, `__slash`, `__remove`), `.ux-recovery-codes`.

```html
<div class="ux-passkey-list"><div class="ux-passkey"><div class="ux-passkey__main"><span class="ux-passkey__icon">…key-round…</span><div class="ux-passkey__text"><p class="ux-passkey__name">MacBook Air<span class="ux-passkey__chip">iCloud Keychain</span></p><p class="ux-passkey__meta">Added 2 months ago<span class="ux-passkey__slash" aria-hidden="true">/</span>Last used today</p></div></div><button class="ux-btn ux-btn--ghost ux-btn--sm ux-passkey__remove" type="button">…trash…<span class="visually-hidden">Remove</span></button></div></div>
```

## 28. Placeholder boxes and live state

`.ux-placeholder` (`--fill`): the empty `bg-muted/50` boxes of a fresh sidebar block. Live Component re-rendering, as in `dashboard-live.html`: `aria-busy="true"` on the region, `.ux-is-busy` on what stays (`data-loading="addClass(ux-is-busy)"`), `.ux-skeleton` (`--text`, `--chart`, `--avatar`, `--w60`, `--w80`) for what is missing, a `role="status"` line with `.ux-spinner`.

## Utilities

`.ux-muted`, `.ux-small`, `.ux-mono`, `.ux-row` (`--between`, `--wrap`, `--center`), `.ux-stack` (`--xs`, `--tight`, `--loose`, `--start`), `.ux-w-full`, `.ux-section` + `__title`, `.visually-hidden`, `.ux-skip`. Catalog only: `.ux-gallery*`, `.ux-demo*`, `.ux-swatch*`, `.ux-sidebar-demo`.
