# Sonata Admin 4 — components

Every class below is defined in `tokens.css` and shown in `html/components.html`. Names are those of Bootstrap 3, AdminLTE 2
and the bundle's own templates (`sonata-ba-*`), so a block can be moved into an overridden Twig template as it is. Icons:
`<svg class="fas" aria-hidden="true"><use href="#i-pencil"/></svg>` with the sprite of the page; below, `<!-- icon: pencil -->`.
In the app the same icon is `<i class="fas fa-pencil-alt" aria-hidden="true"></i>`.

## Mapping table — mockup → Sonata

| Block | Class | Sonata |
| --- | --- | --- |
| Sidebar group | `li.treeview` | `group` of the `sonata.admin` service tag, `sonata_admin.dashboard.groups` |
| Page navbar | `nav.navbar-default` | `configureActionButtons()`, `configureTabMenu()` |
| List | `table.sonata-ba-list` | `configureListFields(ListMapper $list)` |
| Filter box | `.sonata-filters-box` | `configureDatagridFilters(DatagridMapper $filter)` |
| Form group | `.box.box-primary` | `$form->with('Contact', ['class' => 'col-md-8'])` |
| Form tab | `.nav-tabs-custom` | `$form->tab('General')->with(…)->end()->end()` |
| Show row | `tr.sonata-ba-view-container` | `configureShowFields(ShowMapper $show)` |
| Stat box | `.small-box` | block `sonata.admin.block.stats` |
| Admin list box | `.box` + table | block `sonata.admin.block.admin_list` |
| Label | `.label` | boolean fields; a template for enums |
| Flash message | `.alert` | `$this->addFlash('sonata_flash_success', …)` |

## 1. Shell — header, sidebar, content

A fixed 50 px header (logo 230 px, then breadcrumb and menus), a fixed 230 px sidebar, the content on a gray page.

```html
<body class="so-mockup sonata-bc skin-black fixed"><div class="wrapper">
<header class="main-header"><a class="logo" href="dashboard.html"><span>Harbor CRM</span></a>
  <nav class="navbar navbar-static-top">
    <a href="#" class="sidebar-toggle" role="button" title="Toggle Navigation"><!-- icon: bars --></a>
    <div class="navbar-left"><ol class="nav navbar-top-links breadcrumb"><li><a href="dashboard.html"><!-- icon: house --></a></li><li class="active"><span>Contact List</span></li></ol></div>
    <div class="navbar-custom-menu"><ul class="nav navbar-nav"><li class="dropdown"><a class="dropdown-toggle" href="#" aria-label="Add"><!-- icon: square-plus --> <!-- icon: caret-down --></a></li><li class="dropdown user-menu"><a class="dropdown-toggle" href="#" aria-label="Priya Raman"><!-- icon: user --> <!-- icon: caret-down --></a></li></ul></div>
  </nav></header>
<aside class="main-sidebar"><section class="sidebar"><!-- 2 --></section></aside>
<div class="content-wrapper"><section class="content-header"><!-- 3 --></section><section class="content"><!-- boxes --></section></div>
</div></body>
```

`sonata_admin.title`, `title_logo`, `options.logo_content`. The user menu is empty until `templates.user_block` is overridden.
Do: keep the breadcrumb, it is the only page title on lists. Don't: add an `h1` above the boxes, the bundle prints none.

## 2. Sidebar menu

```html
<div class="sidebar-form" role="search"><input type="text" class="form-control" placeholder="Search" aria-label="Search"><button type="button" class="btn btn-flat" aria-label="Search"><!-- icon: magnifying-glass --></button></div>
<ul class="sidebar-menu"><li class="treeview active menu-open"><a href="#" aria-expanded="true"><!-- icon: address-book --> <span>Contacts</span><span class="pull-right-container"><!-- icon: angle-left, class "fas fa-angle-left" --></span></a>
  <ul class="treeview-menu"><li class="active"><a href="resource-list.html" aria-current="page"><!-- icon: angle-right --> Contacts</a></li><li><a href="#"><!-- icon: angle-right --> Companies</a></li></ul></li></ul>
```

One group is open: the current one (`keep_open: true` keeps others open). `on_top: true` prints a link without submenu.
`search: false` removes the search field. Two levels only.

## 3. Page navbar

```html
<nav class="navbar navbar-default" aria-label="Page">
  <div class="navbar-header"><a class="navbar-brand" href="#">Edit "Amara Okafor"</a></div>
  <ul class="nav navbar-nav navbar-right"><li class="dropdown sonata-actions"><a href="#" class="dropdown-toggle">Actions <b class="caret"></b></a><ul class="dropdown-menu"><li><a href="#"><!-- icon: list -->Return to list</a></li></ul></li></ul>
</nav>
```

List: no title, "Filters" and "Add new" on the right. Show and edit: the title, and an "Actions" menu (a single action is printed
as a plain link). Child admins add tabs on the left (`navbar-nav` in `.navbar-left`).

## 4. Box — `.box`

```html
<div class="box box-primary"><div class="box-header"><h3 class="box-title">Deals</h3></div><div class="box-body">…</div><div class="box-footer">…</div></div>
```

Top line: none (gray), `box-primary`, `-info`, `-success`, `-warning`, `-danger` ⇔ option `box_class` of `with()`. A table fills the
box with `box-body table-responsive no-padding`. Primary is the default of Sonata; danger is for deletion.

## 5. Buttons — `.btn`

```html
<button type="button" class="btn btn-success"><!-- icon: floppy-disk --> Update</button>
<button type="button" class="btn btn-default">Reset</button>
<div class="btn-group"><a class="btn btn-sm btn-default" href="#" title="Show"><!-- icon: eye --><span class="sr-only">Show</span></a><a class="btn btn-sm btn-default" href="#" title="Edit"><!-- icon: pencil --><span class="sr-only">Edit</span></a></div>
```

`btn-success` saves, `btn-primary` filters and runs batch actions, `btn-danger` deletes, `btn-default` is the rest. Sizes: default,
`btn-sm`, `btn-block`. States: `is-hover`, `active`, `disabled`. Always the icon the bundle prints, before the text.

## 6. List — `.sonata-ba-list`

```html
<div class="box box-primary"><div class="box-body table-responsive no-padding"><table class="table table-bordered table-striped table-hover sonata-ba-list">
<thead><tr class="sonata-ba-list-field-header"><th class="sonata-ba-list-field-header-batch"><input type="checkbox" aria-label="Select all rows"></th><th class="sonata-ba-list-field-header-order-desc sonata-ba-list-field-order-active" aria-sort="descending"><a href="#">ID</a></th><th><a href="#">Name</a></th><th>Actions</th></tr></thead>
<tbody><tr class="sonata-ba-list-row-selected"><td class="sonata-ba-list-field sonata-ba-list-field-batch"><input type="checkbox" checked aria-label="Select Amara Okafor"></td><td>248</td><td><a class="sonata-link-identifier" href="resource-view.html">Amara Okafor</a></td><td><div class="btn-group"><!-- row buttons, 5 --></div></td></tr></tbody>
</table></div><div class="box-footer"><!-- 7 --></div></div>
```

```php
$list->addIdentifier('name')
    ->add('lifecycle', null, ['template' => 'admin/list_lifecycle.html.twig'])
    ->add('vip')
    ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['show' => [], 'edit' => [], 'delete' => []]]);
```

Sortable headers are links; the sorted one shows ↓ or ↑. Row buttons print icon and text by default: icons only with
`options.list_action_button_content: icon`, as drawn. Do: 5 to 8 columns. Don't: forget `aria-label` on icon buttons.

## 7. List footer and pagination

```html
<div class="form-inline clearfix"><div class="pull-left"><label class="checkbox"><input type="checkbox"> All elements (248)</label><select class="form-control" aria-label="Batch action"><option>Delete</option></select><button type="button" class="btn btn-primary">OK</button></div>
<div class="pull-right"><div class="btn-group"><button type="button" class="btn btn-default dropdown-toggle"><!-- icon: share-from-square --> Download <span class="caret"></span></button></div> - 1 / 25 - 248 results - <label class="control-label" for="pp">Per page</label><select class="per-page small form-control" id="pp"><option>10</option></select></div></div>
<hr><div class="text-center"><ul class="pagination"><li class="active"><a href="#" aria-current="page">1</a></li><li><a href="#">2</a></li><li><a href="#" title="Next">›</a></li><li><a href="#" title="Last">»</a></li></ul></div>
```

"First" and "Previous" («, ‹) appear from page 2. "Download" lists `getExportFormats()`; an empty array removes it.

## 8. Filters

```html
<div class="sonata-filter-form form-horizontal"><div class="row"><div class="col-sm-9">
  <div class="form-group"><label class="col-sm-3 control-label">Company</label><div class="col-sm-4 advanced-filter"><div class="select2" role="combobox" tabindex="0">contains</div></div><div class="col-sm-4"><input type="text" class="form-control" value="Freight" aria-label="Company"></div><div class="col-sm-1"><a href="#" aria-label="Remove the filter Company"><!-- icon: circle-minus --></a></div></div>
</div><div class="col-sm-3 text-center"><p><button type="button" class="btn btn-primary"><!-- icon: filter --> Filter</button> <button type="button" class="btn btn-default">Reset</button></p><p><a href="#"><!-- icon: gears --> Advanced filters</a></p></div></div></div>
```

The box sits above the list and appears when a filter is ticked in the "Filters" menu (badge = how many). The comparison column
shows after "Advanced filters". `$filter->add('company', null, ['show_filter' => true])` keeps one always visible.

## 9. Form group and fields

```html
<div class="form-group has-error"><label class="control-label required" for="email">Email</label>
  <div class="sonata-ba-field sonata-ba-field-standard-natural"><input id="email" type="email" class="form-control" value="amara@" aria-invalid="true" aria-describedby="email-e">
  <div class="help-block sonata-ba-field-error-messages" id="email-e"><ul class="list-unstyled"><li><!-- icon: circle-exclamation --> This value is not a valid email address.</li></ul></div>
  <p class="help-block">Used for invoices.</p></div></div>
```

| Widget | Mockup | Form type |
| --- | --- | --- |
| Text, long text | `input.form-control`, `textarea.form-control` | `TextType`, `TextareaType` |
| Date | `.input-group` + `.input-group-addon` with the calendar | `DatePickerType` (sonata-project/form-extensions) |
| Choice, relation | `.select2`, `.select2.is-multiple > .select2-selection__choice` | `ChoiceType`, `ModelType`, `ModelAutocompleteType` |
| "Add new" under a relation | `.field-actions .btn.btn-success.btn-sm` | `ModelType`, `ModelListType` |
| Check, radio | `.checkbox > label > input + .control-label__text` | `CheckboxType`, `ChoiceType` expanded |
| Money | `.input-group` with `$` first | `MoneyType` |

The star after a required label is printed by CSS. States: `is-focus`, `disabled`, `has-error`. `options.form_type: horizontal`
puts labels on the left: draw it only if the project sets it.

## 10. Tabs and form actions

```html
<div class="nav-tabs-custom"><ul class="nav nav-tabs" role="tablist"><li class="active"><a href="#" role="tab" aria-selected="true"><!-- icon: circle-exclamation, class "fas has-errors" --> General</a></li><li><a href="#" role="tab" aria-selected="false">Address</a></li></ul><div class="tab-content"><div class="row"><!-- groups --></div></div></div>
<div class="sonata-ba-form-actions well well-small form-actions stuck"><button type="button" class="btn btn-success"><!-- icon: floppy-disk --> Update</button> <button type="button" class="btn btn-success"><!-- icon: floppy-disk --> <!-- icon: list --> Update and close</button> or <a class="btn btn-danger" href="delete.html"><!-- icon: circle-minus --> Delete</a></div>
```

A tab with an invalid field shows the red icon. New records: "Create", "Create and return to list", "Create and add another". The bar
sticks to the bottom of the window (`options.use_stickyforms`).

## 11. Show page

```html
<div class="col-md-7"><div class="box box-primary"><div class="box-header"><h4 class="box-title">Contact</h4></div><div class="box-body table-responsive no-padding"><table class="table"><tbody><tr class="sonata-ba-view-container"><th>Name</th><td>Amara Okafor</td></tr></tbody></table></div></div></div>
```

`$show->with('Contact', ['class' => 'col-md-7'])->add('name')`. Related tables and the timeline need a field template, or a block
on the event `sonata.admin.show.bottom`.

## 12. Labels and badges

```html
<span class="label label-success">Customer</span> <span class="label label-danger">no</span> <span class="badge">3</span>
```

Booleans print green "yes" or red "no" (`'inverse' => true` swaps the colours). One colour per state, the same on every screen:
success = won or active, info = new, primary = in progress, warning = needs attention, danger = failed, default = closed.

## 13. Alerts

```html
<div class="alert alert-success alert-dismissable" role="status"><button type="button" class="close" aria-label="Close">×</button>Item "Amara Okafor" has been successfully updated.</div>
```

`alert-success`, `-info`, `-warning`, `-danger`; above the first box. Sonata has no toasts.

## 14. Menus

```html
<ul class="dropdown-menu"><li class="dropdown-header"><!-- icon: address-book --> Contacts</li><li><a href="#">Contact</a></li><li class="divider"></li><li><a href="#">Deal</a></li></ul>
```

Used by the "+" menu of the header, the user menu, "Actions", "Filters" (squares ticked or not) and "Download". `is-static` puts it in the flow.

## 15. Stat boxes, info box, progress

```html
<div class="small-box bg-aqua"><div class="inner"><h3>248</h3><p>Contacts</p></div><div class="icon"><!-- icon: address-book --></div><a href="resource-list.html" class="small-box-footer">View more <!-- icon: circle-arrow-right --></a></div>
```

```yaml
sonata_admin:
    dashboard:
        blocks:
            - { type: sonata.admin.block.stats, position: top, class: col-md-3 col-sm-6, settings: { code: admin.contact, icon: fas fa-address-book, text: Contacts, color: bg-aqua } }
```

The stats block counts the rows of a list, with optional filters. A sum, a rate or a trend needs a custom block. `.info-box` is what an empty list
prints ("No result" + "Add new"). `.progress > .progress-bar.bg-green` for goals.

## 16. Chart and timeline (custom blocks)

`svg.chart` with `.grid`, `.line-1`, `.area-1`, `.dot-1` (this period) and `.line-2` (the previous one, dashed); give it `role="img"` and a full
`aria-label`. `ul.timeline > li > .timeline-icon.bg-green + .timeline-item > .time + strong`. Both are blocks to write.

## 17. Association dialog and deletion

`.modal > .modal-dialog > .modal-content > .modal-header + .modal-body`: the form of another admin, opened by "Add new" next to a relation
(`html/modal.html`). Deletion is a page, not a dialog: a `box-danger` with "Yes, delete" or "Edit" (`html/delete.html`). Batch actions confirm the same way.

## 18. Login and drawn credentials

```html
<body class="so-mockup sonata-bc login-page"><main class="login-box"><div class="login-logo"><a href="dashboard.html">Harbor CRM</a></div><div class="login-box-body"><p class="login-box-msg">Authentication</p>
<div class="form-group"><span class="mock-label">Password</span><div class="mock-field mock-field--secret" role="img" aria-label="Password field, filled in"></div></div>
<a class="btn btn-primary btn-block btn-flat" role="button" href="dashboard.html">Log in</a></div></main></body>
```

`mock-field--empty` shows a placeholder, `is-focus` the focus, `has-error` on the group the error. SonataAdminBundle has no login page:
this is SonataUserBundle's. Without it, plan a login of our own in the same box.

## 19. Grid and utilities

`.row > .col-xs-6`, `.col-sm-1|3|4|6|9` (from 768 px), `.col-md-3…8` (from 992 px); `.pull-left`, `.pull-right`, `.text-center`, `.text-right`, `.text-muted`,
`.small`, `.no-padding`, `.list-unstyled`, `.sr-only`, `.clearfix`. Catalog only: `.mock-section`, `.mock-row`, `.mock-grid`, `.swatch`.
