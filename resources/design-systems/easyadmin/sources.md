# EasyAdmin — sources

Version targeted: **EasyAdmin 5.x** (checked against the source of 5.12, PHP ≥ 8.2, Symfony 6.4 to 8). Built
2026-12-22.

## Official sources

| Source | URL | Used for |
| --- | --- | --- |
| Source repository, branch `5.x` | https://github.com/EasyCorp/EasyAdminBundle | everything below |
| Theme CSS | https://github.com/EasyCorp/EasyAdminBundle/tree/5.x/assets/css/easyadmin-theme | variables, sizes, colours, states |
| Colour palette | https://github.com/EasyCorp/EasyAdminBundle/blob/5.x/assets/css/easyadmin-theme/color-palette.css | gray and tone values (Tailwind CSS 4 palette) |
| Templates | https://github.com/EasyCorp/EasyAdminBundle/tree/5.x/templates | markup and class names of each page |
| Twig components | https://github.com/EasyCorp/EasyAdminBundle/tree/5.x/templates/components | `<twig:ea:…>` names, props, classes |
| English labels | https://github.com/EasyCorp/EasyAdminBundle/tree/5.x/translations | every label of the bundle |
| Documentation | https://github.com/EasyCorp/EasyAdminBundle/tree/5.x/doc (published at https://symfony.com/bundles/EasyAdminBundle/current/index.html) | PHP API, theming, UI kit |
| Icons | https://fontawesome.com (Free 6.7.2) · https://lucide.dev | sprite symbols |

**Licences.** The bundle is MIT, but its **theme has its own licence**: free in apps built with EasyAdmin, not
allowed in apps built without it
(https://github.com/EasyCorp/EasyAdminBundle/blob/5.x/assets/css/easyadmin-theme/LICENSE.md). `tokens.css` is
our own code with the theme's values, so the same limit applies to what is drawn with it. Icons: Font Awesome
Free, CC BY 4.0 (keep the comment in the sprite); the three sort arrows are Lucide, ISC.

## Verified vs assumed

Checked by drawing five pages (list, edit, detail, flash messages, login) twice in Chromium, once with
`tokens.css` and once with the CSS the bundle ships, and comparing the screenshots.

| Value | Status | Source |
| --- | --- | --- |
| Gray, blue, cyan, green, yellow, red values (OKLCH) | VERIFIED | `color-palette.css` |
| Primary button near black, near white in dark; `Theme` knobs and variable names | VERIFIED | `variables-theme.css`, `Theme.php` |
| Sidebar 230 px, gray 50 / 950; content panel white with a border and a 12 px radius | VERIFIED | theme CSS, rendering |
| Menu item, submenu, badge, section title sizes | VERIFIED | `sidebar.css`, rendering |
| Controls 32 px, small 28, large 36; focus ring 3 px | VERIFIED | theme CSS |
| Title 24 px semibold; text 14 px, weight 435; table head 13 px | VERIFIED | theme CSS |
| Badge tints, borders and text, light and dark; boolean Yes / No | VERIFIED | theme CSS, rendering |
| Datagrid row height, hairlines, hover, selected row, cards under 768 px | VERIFIED | `datagrids.css`, rendering |
| Fieldset frame, columns, tabs, error count | VERIFIED | theme CSS, `templates/crud` |
| Filters modal, delete modal, blurred backdrop | VERIFIED | `templates/crud/filters`, theme CSS |
| Flash messages above the layout; no-results rows | VERIFIED | `layout.html.twig`, `crud/index.html.twig` |
| Login page: gray page, white box, no logo by default | VERIFIED | `page/login.html.twig` |
| English labels (Add, Save changes, Back to listing, Filters, Clear, Apply, No results found.) | VERIFIED | `EasyAdminBundle.en.php` |
| Section titles and placeholders one gray darker than the bundle | OURS | contrast below 4.5:1 in the bundle |
| Dashboard blocks, chart, `.empty-state`, alert titles on flash messages | OURS | the bundle has none |
| Tom Select chips, Trix toolbar, upload row | ASSUMED | drawn from the CSS, not from the running widgets |
| Open sidebar drawer on phones | NOT DRAWN | — |
| Exact Inter rendering | ASSUMED | depends on Inter being installed; system UI fallback |
