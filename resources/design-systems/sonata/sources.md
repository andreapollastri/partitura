# Sonata Admin — sources

Version targeted: **SonataAdminBundle 4.x** (checked against 4.46, PHP ≥ 8.2, Symfony 6.4, 7.4, 8). Built 2026-12-22.

## Official sources

| Source | URL | Used for |
| --- | --- | --- |
| Source repository, branch `4.x` | https://github.com/sonata-project/SonataAdminBundle | everything below |
| Templates | https://github.com/sonata-project/SonataAdminBundle/tree/4.x/src/Resources/views | markup and class names of each page |
| Compiled CSS | https://github.com/sonata-project/SonataAdminBundle/tree/4.x/src/Resources/public | colours, sizes, skins (`app.css`, `admin-lte-skins/`) |
| Source CSS | https://github.com/sonata-project/SonataAdminBundle/tree/4.x/assets/scss | what Sonata adds to AdminLTE |
| English labels | https://github.com/sonata-project/SonataAdminBundle/blob/4.x/src/Resources/translations/SonataAdminBundle.en.xliff | every label |
| Configuration | https://github.com/sonata-project/SonataAdminBundle/blob/4.x/src/DependencyInjection/Configuration.php | options named in the docs |
| Documentation | https://docs.sonata-project.org/projects/SonataAdminBundle/en/4.x/ | PHP API |
| AdminLTE 2 | https://github.com/ColorlibHQ/AdminLTE/tree/v2 | the theme the bundle ships |
| Bootstrap 3 | https://getbootstrap.com/docs/3.4/ | grid, base components |
| User bundle | https://github.com/sonata-project/SonataUserBundle | login page |
| Font Awesome Free 6 | https://fontawesome.com | icons |

**Licences.** SonataAdminBundle, AdminLTE 2, Bootstrap 3, Select2, iCheck: MIT. Source Sans Pro: SIL OFL 1.1 (not loaded here).
Icons: Font Awesome Free, CC BY 4.0: keep the comment in the sprite. `tokens.css` is our own code with their values.

## Verified vs assumed

Checked by drawing four pages (list, filters, edit, dashboard) twice in Chromium, once with `tokens.css` and once with the CSS the
bundle ships, and comparing the screenshots.

| Value | Status | Source |
| --- | --- | --- |
| Bootstrap 3 + AdminLTE 2; default skin `skin-black`; the twelve skins | VERIFIED | `app.css`, `Configuration.php` |
| Header 50 px, sidebar 230 px, page `#ecf0f5`, sidebar `#222d32` | VERIFIED | `app.css`, `skin-black.min.css` |
| State colours (`#3c8dbc`, `#00a65a`, `#00c0ef`, `#f39c12`, `#dd4b39`) and button borders | VERIFIED | `app.css` |
| Boxes: 3 px top line, radius 3 px, title 18 px | VERIFIED | `app.css`, rendering |
| List: borders `#f4f4f4`, selected row `#e3f7fe`, sort arrows, footer order | VERIFIED | `base_list.html.twig`, `app.css` |
| Filter box, "Advanced filters", comparison column | VERIFIED | `base_list.html.twig` |
| Form: labels bold above, star, groups, tabs, action bar and its labels | VERIFIED | `base_edit_form.html.twig`, `.en.xliff` |
| Show rows, delete page, no result box | VERIFIED | templates |
| Stat box, admin list block | VERIFIED | `Block/*.html.twig` |
| Phones: header stacked, tables scroll | VERIFIED | `app.css` media queries |
| Other skins (blue, green, purple, red, yellow, light) | VERIFIED values | skin files; not compared by rendering |
| Select2 theme bootstrap, 34 px, radius 4 px | VERIFIED | `admin.js`, `app.css` |
| iCheck square blue: 22 px, `#2489c5` | ASSUMED | the bundle uses an image; drawn in CSS |
| Login box | ASSUMED | AdminLTE's login box as SonataUserBundle uses it; wording to check in the project |
| Dark theme | OURS | Sonata has none |
| Sidebar section title one step lighter | OURS | contrast 2.6:1 in AdminLTE |
| Chart, quarter goal, timeline on the show page, settings page | OURS | the bundle has none |
