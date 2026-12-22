# EasyAdmin 5 — components

Every class below is defined in `tokens.css` and shown in `html/components.html`. Class names are the ones
EasyAdmin 5.12 really prints (checked against its Twig templates and CSS); a few helpers of our own fill the
gaps where the bundle has nothing (`.dash`, `.panel`, `.stat-*`, `.chart`, `.empty-state`, `.mock-*`). Each
entry names the PHP or Twig that produces it, so a mockup translates one-to-one into a backend.

**Ground rules**

- Body: `<body class="ea ea-mockup ea-index">`; the last class is the page type.
- Colour: write `btn-*`, `badge-*`, `alert-*` with `primary|secondary|success|warning|danger|info`. Never write
  a colour by hand: every token is a light and dark pair.
- Icons: Font Awesome Free 6 solid, from the sprite: `<span class="icon"><svg aria-hidden="true"><use href="#i-pen"/></svg></span>`.
  In PHP the same icon is `'fa fa-pen'`. Below, `<!-- icon: pen -->` stands for that span.
- States are drawn statically: `is-active`, `is-hover`, `is-focus`, `is-expanded`, `is-collapsed`,
  `selected-row`, `has-error`, `disabled`.
- Grid: `.row > .col-3 … .col-8` (12 columns, one column below 768 px) ⇔ `->setColumns(6)`, `addColumn(8)`.
- Text is sentence case; EasyAdmin's own labels ("Add Order", "Save changes", "Back to listing") stay as they are.

---

## 1. Shell — sidebar + content panel

Purpose: the layout of every page. A 230 px gray sidebar, and the content in one white rounded panel with a
thin border. There is no full-width top bar: search and the user menu live inside the panel.

Anatomy: `.wrapper > .responsive-header + .sidebar-wrapper > aside.ea-sidebar + section.main-content >
(aside.content-top + .content-wrapper > section.content > header.content-header + .content-body)`.

```html
<div class="wrapper">
  <div class="responsive-header"><button type="button" class="btn btn-ghost btn-icon-only" aria-label="Toggle navigation"><!-- icon: bars --></button><a class="responsive-logo" href="dashboard.html">Northwind Ops</a><a class="user-avatar" href="profile.html" aria-label="Zainab Haddad"><!-- icon: user --></a></div>
  <div class="sidebar-wrapper"><aside class="ea-sidebar"><!-- 2 --></aside></div>
  <section class="main-content">
    <aside class="content-top">
      <div class="content-search"><label class="form-widget"><!-- icon: magnifying-glass --><span class="visually-hidden">Search orders</span><input type="search" placeholder="Search"></label></div>
      <div class="navbar-custom-menu"><div class="user-menu-wrapper"><a class="user-details" href="#"><span class="user-avatar"><!-- icon: user --></span><span class="user-name">Zainab Haddad</span></a></div><a class="dropdown-settings-button" href="#" aria-label="Settings"><!-- icon: gear --></a></div>
    </aside>
    <div class="content-wrapper"><section class="content"><!-- 3, then .content-body --></section></div>
  </section>
</div>
```

Variants: `body.ea-sidebar-width-compact` ⇔ `renderSidebarMinimized()`; `body.ea-content-width-full` ⇔
`renderContentMaximized()`; search only on index pages (`setSearchFields(null)` hides it); a filled search
adds `has-value` and `a.content-search-reset`. Below 768 px `.responsive-header` replaces the sidebar.
Do: keep the page gray and the content panel white. Don't: draw a coloured sidebar or a top bar.

## 2. Sidebar menu — `.ea-sidebar`

`configureMenuItems()` in the dashboard controller.

```html
<nav class="ea-sidebar-content" aria-label="Main menu"><div class="ea-sidebar-group">
  <div class="ea-sidebar-group-label"><span class="ea-sidebar-group-label-text">Shop</span></div>
  <ul class="ea-sidebar-group-items">
    <li class="ea-sidebar-item is-active"><a class="ea-sidebar-item-link" href="resource-list.html" aria-current="page"><!-- icon: cart-shopping, class "icon ea-sidebar-item-icon" --><span class="ea-sidebar-item-label">Orders</span><span class="badge badge-pill badge-primary ea-sidebar-badge">38</span></a></li>
  </ul>
</div></nav>
```

```php
yield MenuItem::section('Shop');
yield MenuItem::linkTo(OrderCrudController::class, 'Orders', 'fa fa-cart-shopping')->setBadge(38, 'primary');
yield MenuItem::subMenu('Products', 'fa fa-box')->setSubItems([/* … */]);
```

Submenu: `li.has-submenu.is-expanded > a[aria-expanded] + .ea-sidebar-submenu > ul.ea-sidebar-submenu-items`,
one level only (`resource-edit.html`). `header.ea-sidebar-header` holds the name or logo (`setTitle()`).
Do: 5 to 12 items, grouped by job. Don't: a third level; hide items by permission, `->setPermission('ROLE_…')`.

## 3. Page header — `.content-header`

```html
<header class="content-header">
  <div class="content-header-title"><h1 class="title">Order <small>(#10486)</small></h1></div>
  <div class="page-actions"><button type="button" class="btn btn-danger"><!-- icon: trash --><span class="btn-label">Delete</span></button><a class="btn btn-secondary" href="resource-list.html"><span class="btn-label">Back to listing</span></a><a class="btn btn-primary" href="resource-edit.html"><span class="btn-label">Edit</span></a></div>
</header>
<p class="content-help">These values apply to every invoice.</p>
```

`setPageTitle()`, `setHelp()`, `configureActions()`. Custom pages: `<twig:ea:PageHeader title="…" description="…">`
and `<twig:ea:Breadcrumb>` (`nav.ea-breadcrumb > ol.ea-breadcrumb-list > li.ea-breadcrumb-item`). CRUD pages have
no breadcrumb. Order: destructive first, primary last, on the right; on phones the actions go under the title.

## 4. Button — `.btn`

`<twig:ea:Button variant="primary" icon="download">`; in a CRUD, `Action::new('ship', 'Mark as shipped', 'fa fa-truck')`.

```html
<button type="button" class="btn btn-primary"><span class="btn-label">Save changes</span></button>
<button type="button" class="btn btn-secondary"><!-- icon: download --><span class="btn-label">Export</span></button>
<button type="button" class="btn btn-danger btn-sm"><span class="btn-label">Revoke</span></button>
<button type="button" class="btn btn-secondary btn-icon-only" aria-label="More"><!-- icon: dots --></button>
<div class="btn-group"><a class="btn btn-secondary" href="#">Filters (2)</a><a class="btn btn-secondary btn-icon-only" href="#" aria-label="Clear"><!-- icon: xmark --></a></div>
```

| Class | Look | PHP |
| --- | --- | --- |
| `btn-primary` | filled, near black (white in dark) | `asPrimaryAction()` |
| `btn-secondary` | white, thin border | the default |
| `btn-success`, `-warning`, `-danger`, `-info` | tinted; add `btn-solid` for filled | `asDangerAction()`, … |
| `btn-ghost`, `btn-light`, `btn-link` | no border; gray fill; link | `asTextLink()` |

Sizes: `btn-sm` 28 px, default 32 px, `btn-lg` 36 px, `btn-block`. States: `is-hover`, `is-focus`, `disabled`.
Do: one primary per page. Don't: fill a delete button on a page header, the tint is the bundle's look.

## 5. Badge — `.badge`

```html
<span class="badge badge-warning">Processing</span>
<span class="badge badge-success badge-variant-dot"><span class="badge-dot"></span>Active</span>
<span class="badge badge-pill badge-secondary">12</span>
<span class="field-boolean"><span class="badge badge-boolean-true">Yes</span></span>
```

`ChoiceField::new('status')->renderAsBadges(['processing' => 'warning'])`; variants `badge-variant-solid`,
`-outline`, `-dot` ⇔ `setBadgeVariant()`; `<twig:ea:Badge>` elsewhere. Use the same tone for a state on every
screen. The label carries the meaning, never the colour alone.

## 6. Avatar and thumbnail — `.ea-avatar`, `.thumb`

```html
<span class="ea-avatar">SR</span> <span class="ea-avatar ea-avatar-lg">SR</span>
<span class="thumb"><!-- icon: image --></span>
```

`<twig:ea:Avatar>`, `AvatarField`, `ImageField`. `ea-avatar-sm` 24 px, default 32 px, `-lg` 40 px.

## 7. Datagrid — `.datagrid`

Purpose: the index page. No card around it: rows are separated by hairlines on the white panel.

```html
<div class="datagrid-scroll"><table class="table datagrid">
  <thead><tr>
    <th class="batch-actions-selector"><input type="checkbox" class="form-check-input" aria-label="Select all rows"></th>
    <th class="header-for-field-text"><a href="#">Number <!-- icon: sort --></a></th>
    <th class="header-for-field-datetime sorted" aria-sort="descending"><a href="#">Placed at <!-- icon: sort-down --></a></th>
    <th><span class="visually-hidden">Actions</span></th>
  </tr></thead>
  <tbody><tr class="selected-row">
    <td class="batch-actions-selector"><input type="checkbox" class="form-check-input" aria-label="Select NW-10490" checked></td>
    <td data-label="Number" class="field-text"><a href="resource-view.html">NW-10490</a></td>
    <td data-label="Placed at" class="field-datetime">Oct 11, 2026, 4:02 PM</td>
    <td class="actions actions-as-dropdown"><a class="dropdown-actions" href="#" aria-label="Actions"><!-- icon: dots --></a></td>
  </tr></tbody>
</table></div>
```

| Mockup | PHP |
| --- | --- |
| columns, in order | `configureFields(Crud::PAGE_INDEX)` |
| `field-money text-right` | `MoneyField::new('total')->setCurrency('USD')`, `->setTextAlign('right')` |
| `sort` / `sort-down` icons | `->setSortable(true)`, `setDefaultSort(['placedAt' => 'DESC'])` |
| `actions-as-dropdown` | the default; `showEntityActionsInlined()` prints links |
| checkboxes, `selected-row` | `addBatchAction()`; the batch buttons take the place of the page actions |
| `<mark>` in a cell | the searched text |

Every `td` needs `data-label`: below 768 px a row becomes a card with the label on the left.
Do: 5 to 8 columns, the name first, the date last. Don't: put buttons in cells, or two lines of text.

## 8. Pagination — `.list-pagination`

```html
<div class="list-pagination"><div class="list-pagination-counter"><strong>1</strong> - <strong>10</strong> of <strong>1,284</strong></div>
<nav class="pager" aria-label="Pagination"><ul class="pagination">
  <li class="page-item page-item-previous disabled"><a class="page-link" role="link" aria-disabled="true"><!-- icon: chevron-left --><span>Previous</span></a></li>
  <li class="page-item active"><a class="page-link" href="#" aria-current="page">1</a></li>
  <li class="page-item"><a class="page-link" href="#">2</a></li>
  <li class="page-item page-item-next"><a class="page-link" href="#"><span>Next</span><!-- icon: chevron-right --></a></li>
</ul></nav></div>
```

`setPaginatorPageSize(20)`, `setPaginatorRangeSize(3)`. The bundle has no "per page" select: do not draw one.

## 9. Filters — `.modal-filters`

The button of the page header opens a modal; each active filter is ticked and shows its comparison and value.

```html
<div class="filter-field"><div class="filter-heading"><input type="checkbox" class="form-check-input" checked id="f1"><label for="f1">Status</label></div>
  <div class="filter-content"><select class="form-select" aria-label="Comparison"><option>is same</option></select><div class="ts-control form-select multi"><span class="item">Shipped <!-- icon: xmark --></span></div></div></div>
```

`configureFilters()`: `ChoiceFilter`, `EntityFilter`, `DateTimeFilter`, `NumericFilter`, `TextFilter`,
`BooleanFilter`. With filters on, the button reads "Filters (2)" and gets an "×" to clear them. There are no
filter tabs or saved views in the bundle: a tab per status is custom work.

## 10. Form layout — `.form-column`, `.form-fieldset`

```html
<div class="row"><div class="form-column col-8">
  <div class="form-fieldset"><fieldset>
    <div class="form-fieldset-header"><div class="form-fieldset-title"><span class="form-fieldset-title-content"><!-- icon: warehouse, class "icon form-fieldset-icon" -->Warehouse</span><div class="form-fieldset-help">What the team sees in the listings.</div></div></div>
    <div class="form-fieldset-body"><div class="row"><!-- fields --></div></div>
  </fieldset></div>
</div><div class="form-column col-4"><!-- side fieldsets --></div></div>
```

`FormField::addColumn(8)`, `addFieldset('Warehouse', 'warehouse')->setHelp('…')`, `->collapsible()`,
`->renderCollapsed()` (`is-collapsed`, with the marker `.form-fieldset-collapse-marker`). Save buttons live in
the page header, not under the form. Do: main data left (8), state and media right (4).

## 11. Form tabs — `.form-tabs-tablist`

```html
<div class="form-tabs-tablist"><ul class="nav-tabs" role="tablist">
  <li><a class="nav-link active" role="tab" aria-selected="true" href="#"><!-- icon: box -->Product</a></li>
  <li><a class="nav-link" role="tab" aria-selected="false" href="#">Prices <span class="badge badge-danger" title="One invalid input">1</span></a></li>
</ul></div>
```

`FormField::addTab('Prices', 'dollar-sign')`. The red count is the number of invalid fields in that tab.
Use tabs only for a form longer than two screens. Custom pages: `<twig:ea:Tabs>`.

## 12. Form field — `.form-group`

```html
<div class="col-6"><div class="form-group field-text has-error">
  <label for="code" class="required">Code</label>
  <div class="form-widget"><input id="code" type="text" class="form-control" value="SEA-02" aria-invalid="true" aria-describedby="code-e">
  <small class="form-help">Printed on the pallets.</small><span class="invalid-feedback" id="code-e">This code is already used.</span></div>
</div></div>
```

| Widget | Classes | PHP |
| --- | --- | --- |
| Text, number, date | `input.form-control` | `TextField`, `IntegerField`, `DateField`, `DateTimeField`, `EmailField` |
| Long text | `textarea.form-control` | `TextareaField` |
| Native select | `select.form-select` | `ChoiceField::renderAsNativeWidget()` |
| Autocomplete | `.ts-control.form-select > .item`, `multi` for several | `AssociationField`, `ChoiceField` |
| Money, slug | `.ea-input-group > .ea-input-addon + input` | `MoneyField`, `SlugField::setTargetFieldName()` |
| Rich text | `.ea-text-editor > -toolbar + -body` | `TextEditorField` |
| File, image | `.ea-fileupload > .thumb + .btn` | `ImageField`, `FileField` |
| Checks, radios | `label.form-check > input.form-check-input + .form-check-label` | `ChoiceField::renderExpanded()` |
| Switch | `label.ea-switch-field > .ea-switch` | `BooleanField` |

`required` prints a red dot after the label. Errors on top of the page: `.global-invalid-feedback`.
States: `is-focus`, `disabled`, `has-error`. Labels sit above the field, always visible.

## 13. Switch — `.ea-switch`

```html
<label class="ea-switch-field"><span class="ea-switch"><input type="checkbox" role="switch" class="ea-switch-input" checked><span class="ea-switch-track" aria-hidden="true"><span class="ea-switch-thumb"></span></span></span><span class="ea-switch-label">Accept orders</span></label>
```

`BooleanField`, `<twig:ea:Switch>`. On an index page a switch saves at once: draw badges there
(`renderAsSwitch(false)`) unless the story wants that.

## 14. Collection — `.accordion`

```html
<div class="accordion"><div class="accordion-item is-open"><div class="accordion-header"><!-- icon: chevron-right --><span>250 g</span><button type="button" class="btn btn-sm btn-ghost btn-link-danger btn-icon-only" aria-label="Remove the item"><!-- icon: trash --></button></div><div class="accordion-body"><div class="row"><!-- fields --></div></div></div></div>
<button type="button" class="btn btn-link"><!-- icon: plus --><span>Add a new item</span></button>
```

`CollectionField::new('variants')->useEntryCrudForm()`, `->allowAdd()`, `->allowDelete()`,
`->setEntryToStringMethod()` for the header. Items cannot be dragged without custom code.

## 15. Detail page — `.ea-detail`

```html
<div class="ea-detail"><div class="row"><div class="form-column col-8"><!-- fieldset, whose body holds: -->
  <div class="field-group field-choice"><div class="field-label">Status</div><div class="field-value"><span class="badge badge-warning">Processing</span></div></div>
  <div class="field-group field-text"><div class="field-label">Tracking number</div><div class="field-value"><span class="badge badge-secondary">Null</span></div></div>
</div></div></div>
```

`Actions::add(Crud::PAGE_INDEX, Action::DETAIL)` enables the page. Null prints a "Null" badge, unless
`hideNullValues()`. An item table or a history needs a field template: `->setTemplatePath('admin/field/items.html.twig')`.

## 16. Dropdown menu — `.dropdown-menu`

```html
<ul class="dropdown-menu"><li><a class="dropdown-item" href="#"><!-- icon: eye --><span>Show</span></a></li><li><a class="dropdown-item is-hover" href="#"><!-- icon: pen --><span>Edit</span></a></li><li class="dropdown-divider"></li><li><a class="dropdown-item dropdown-item-variant-danger" href="#"><!-- icon: trash --><span>Delete</span></a></li></ul>
```

Row actions, `ActionGroup::new()`, the user menu (`li.dropdown-user-details` first), `<twig:ea:ActionMenu>`.
`is-static` puts the menu in the flow, for a catalog. Delete is last, after a divider, in red.

## 17. Modal — `.modal`

```html
<div class="modal" role="dialog" aria-modal="true" aria-labelledby="mt"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-body"><div class="modal-body-content"><h2 class="modal-title" id="mt">Do you really want to delete this item?</h2><p>There is no undo for this operation.</p></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary">Cancel</button><button type="button" class="btn btn-danger">Delete</button></div>
</div></div></div>
```

`Action::askConfirmation('Mark as shipped?')`, `<twig:ea:Modal>`. Sizes `modal-dialog-sm|-lg|-xl`; optional
`.modal-icon` before the text. The page behind is blurred. EasyAdmin has no slide-over: use a page or a modal.

## 18. Alerts and flash messages — `.alert`

```html
<div id="flash-messages"><div class="alert alert-success" role="status"><!-- icon: circle-check, class "icon alert-icon" --><div class="alert-content"><div class="alert-title">Order updated</div><div>NW-10486 was moved to “Processing”.</div></div><button type="button" class="btn btn-ghost btn-sm btn-icon-only btn-close" aria-label="Close"><!-- icon: xmark --></button></div></div>
```

`$this->addFlash('success', '…')` prints above the whole layout, full width, not as a toast; the title is ours
(a flash message is one text). Inside a page: `<twig:ea:Alert variant="warning" title="…">` with an `actions` block.

## 19. Lists and timeline — `.ea-list`, `.ea-timeline`

```html
<ul class="ea-list ea-list-divided"><li class="ea-list-item"><span class="ea-avatar">AO</span><div class="ea-list-item-content"><div class="ea-list-item-title">Amara Okafor</div><div class="ea-list-item-description">Harbor Lane Café</div></div><div class="ea-list-item-actions"><button type="button" class="btn btn-secondary btn-sm">Open</button></div></li></ul>
<ol class="ea-timeline"><li class="is-current"><strong>Shipped</strong><div class="text-muted">Today, 9:20 AM</div></li><li>Paid<div class="text-muted">Oct 9</div></li></ol>
```

`<twig:ea:List divided>` with `<twig:ea:List:Item>`; `<twig:ea:Timeline>` with `<twig:ea:Timeline:Item title="…" time="…">`.

## 20. Dashboard blocks — `.dash` (ours)

```html
<div class="dash"><div class="dash-stats"><div class="panel"><div class="stat-label">Revenue<!-- icon: dollar-sign --></div><div class="stat-value num">$184,240</div><div class="stat-note"><span class="up">↑ 12%</span> vs September</div></div></div>
<div class="panel"><div class="panel-header"><h2 class="panel-title">Revenue</h2><div class="legend"><span><i></i>Last 12 months</span></div></div><div class="chart-scroll"><svg class="chart" viewBox="0 0 720 240" role="img" aria-label="…"><!-- line.grid, rect.bar, rect.bar-2, text --></svg></div></div>
<div class="dash-main"><!-- two panels, 2/3 + 1/3 --></div></div>
```

The bundle's first page is empty: this is Twig of ours, extending `@EasyAdmin/page/content.html.twig`, with
Symfony UX Chart.js. Every number links to the filtered list behind it. Four stats at most.

## 21. Empty and no-result states

```html
<table class="table datagrid datagrid-empty"><tbody><tr class="empty-row"><td><span></span></td></tr><tr class="no-results"><td colspan="5">No results found.</td></tr></tbody></table>
<div class="empty-state"><h3 class="modal-title">No price lists yet</h3><p>A price list gives wholesale customers their own prices.</p><button type="button" class="btn btn-primary">Add price list</button></div>
```

The first is what the bundle prints for any empty index page. `.empty-state` is ours: on an index page it needs
an override of `crud/index`; on custom pages it is free.

## 22. Login and drawn credentials — `.login-wrapper`, `.mock-*`

```html
<body class="ea ea-mockup page-login"><main class="login-wrapper"><header><a class="logo" href="dashboard.html">Northwind Ops</a></header><section class="content">
  <div class="form-group"><span class="mock-label">Username</span><div class="mock-field" role="img" aria-label="Username field, filled in">zainab@northwind.example</div></div>
  <div class="form-group"><span class="mock-label">Password</span><div class="mock-field mock-field--secret" role="img" aria-label="Password field, filled in"></div></div>
  <a class="btn btn-primary btn-lg btn-block" role="button" href="dashboard.html">Sign in</a>
</section></main></body>
```

`mock-field--empty` shows a placeholder, `is-focus` the ring, `has-error` on the group the error. In the app:
`@EasyAdmin/page/login.html.twig` with `username_label`, `forgot_password_enabled`, `remember_me_enabled`.
Never a `<form>`, never `<input type="password">`: password managers must stay quiet on a mockup.

## Utilities used by the screens

`.text-right`, `.text-muted`, `.num` (tabular figures), `.link`, `.with-avatar`, `.visually-hidden`, `code`.
Catalog only: `.mock-section`, `.mock-row`, `.mock-grid`, `.swatch`.
