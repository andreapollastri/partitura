# Sonata Admin 4 — Partitura design system

Static, self-contained pictures of a **Sonata Admin 4** back office (checked against SonataAdminBundle 4.46). The bundle
ships **Bootstrap 3 and AdminLTE 2**, so the look is AdminLTE's: dark sidebar, white boxes with a coloured top line,
gray page. A mockup drawn with these classes should pass for a screenshot of a real Sonata admin, on desktop and phone.
The sample product is **Harbor CRM** (contacts, companies, deals), with the same people and numbers on every screen.

## When to use it

- The PRD records **Sonata Admin** as the panel, or the project already runs SonataAdminBundle.
- Back-office screens that Sonata draws natively: dashboard, list, filters, show, create / edit, delete, association
  dialogs, flash messages, and the login box of SonataUserBundle.

Do **not** use it for a public site or a customer-facing app, nor for an EasyAdmin panel (use `easyadmin/`), nor for
AdminLTE 4 on Bootstrap 5 (use `adminlte/`: the class names differ). Do not restyle Sonata into something else: its look
is fixed by the bundle; only the skin, the title and the logo change by configuration.

## How a mockup uses it

1. Copy `tokens.css` next to the mockup as `sonata-tokens.css` and link it: the only stylesheet. No CDN, no web font, no script.
2. `<body class="so-mockup sonata-bc skin-black fixed">`: `so-mockup` is the marker Partitura uses to recognise a Sonata
   mockup, the rest is what the bundle prints. Then the shell: `.wrapper` › `header.main-header` + `aside.main-sidebar` +
   `.content-wrapper` (copy it from `html/dashboard.html`).
3. Compose the page with the classes in `components.md`. Start from the closest screen in `html/` and change the data;
   never invent CSS.
4. Another skin: change the body class to `skin-blue`, `-green`, `-purple`, `-red`, `-yellow`, or add `-light` for a light
   sidebar ⇔ `sonata_admin.options.skin`. Note the choice in the mockup's README.
5. **Sonata has no dark theme.** Pages stay light whatever the system asks. `<html class="dark">` is our own derivation:
   draw it only when the PRD asks for dark, and budget the custom CSS it needs.
6. Interactive states are drawn statically: open menu = `li.open` with its `.dropdown-menu`; hover = `.is-hover`; focus =
   `.is-focus`; open Select2 = `.is-open` + `.select2-dropdown`; open dialog = `.modal`.
7. Sign-in screens draw the credentials: `<span class="mock-label">` + `<div class="mock-field" role="img" aria-label="…">`,
   secret fields add `.mock-field--secret`. No `<form>`, no password input anywhere.

## Screens (`html/`)

| File | What it shows |
| --- | --- |
| `index.html` | Catalog: every screen, palette |
| `dashboard.html` | Four stat boxes, a custom chart block, a table block, two admin list blocks, progress |
| `dashboard-dark.html` | The same page with `html.dark` (our derivation), user menu open |
| `resource-list.html` | Contact list: batch column, sorting, labels, booleans, row actions, export, per page, pagination |
| `filters.html` | Filter box with three filters and their comparisons |
| `resource-view.html` | Show page: groups in two columns, a related table, a timeline, the Actions menu open |
| `resource-form.html` | Edit page: tabs, groups, Select2, "Add new" on a relation, a validation error, the action bar |
| `modal.html` | The create dialog of an association |
| `delete.html` | Confirmation page |
| `notifications.html` | Flash messages above a list |
| `empty-state.html` | "No result" |
| `settings.html` | Custom page: profile, drawn passwords, 2FA, notifications |
| `login.html` | Login box, with an error |
| `components.html` | Every component of `components.md` in its variants and states |

## Mockup → real code

Every screen comes from an admin class (`AbstractAdmin`). The list is `configureListFields()`, the filter box
`configureDatagridFilters()`, the form `configureFormFields()` with `->tab()` and `->with()`, the show page
`configureShowFields()`. The sidebar and the "+" menu come from the `group` and `label` of the `sonata.admin` service tag, or
from `sonata_admin.dashboard.groups`; dashboard boxes from `sonata_admin.dashboard.blocks`. Buttons of the page navbar come from
`configureActionButtons()`, batch actions from `configureBatchActions()`, export formats from
`getExportFormats()`.
Labels with a meaning (lifecycle, stage) need a field template: `['template' => 'admin/list_lifecycle.html.twig']`.
Alex does not write CSS for Sonata screens: the mockup tells which mapper call, option and data to use.

## Fidelity notes (what is approximated, and why)

- **Font.** The bundle ships Source Sans Pro. The mockup cannot load fonts, so it is first in the stack and Helvetica /
  Arial follow: a machine without the font shows slightly wider text.
- **Icons.** Font Awesome Free 6 as inline SVG (the bundle uses the icon font, so `<i class="fas fa-pencil-alt">` there).
- **Checkboxes and selects.** iCheck (square blue) and Select2 (theme bootstrap) are drawn in CSS, not running.
- **Contrast.** AdminLTE's white text on green, cyan and orange is below 4.5:1. The mockup keeps the real colours, so
  that nobody approves a look the bundle does not give. When the PRD asks for WCAG AA, plan a CSS override in the app and
  say so in the story. We changed one value only: the sidebar section title, one step lighter.
- **Chart, progress list, timeline** are AdminLTE pieces or our own: in the app they are custom blocks
  (`AbstractBlockService`) with Symfony UX Chart.js.
- **Phones.** As in the bundle: logo and navbar stack, the sidebar hides, tables scroll sideways. The open sidebar is not drawn.

## Do / don't

- Do keep the wording of the bundle ("Add new", "Update and close", "Return to list"): the team will see exactly that.
- Do group a long form into tabs, then into boxes of 8 + 4 columns.
- Don't draw inline editing, unless the field uses `'editable' => true`.
- Don't mix in Bootstrap 5 classes (`card`, `text-end`, `d-flex`): Bootstrap 3 does not have them.
