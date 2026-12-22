# Symfony UX Toolkit — sources

Version targeted: **symfony/ux-toolkit 3.10**, shadcn kit, read from the branch `3.x` of `symfony/ux` on **2026-12-22**.

## Official sources

| Source | URL | Used for |
| --- | --- | --- |
| Kit | https://github.com/symfony/ux/tree/3.x/src/Toolkit/kits/shadcn | Class strings of every component (`*/templates/components/*.html.twig`), usage (`*/README.md`) |
| Kit CSS and setup | https://github.com/symfony/ux/blob/3.x/src/Toolkit/kits/shadcn/INSTALL.md (and `kit.css`) | Colour variables, radius scale, imports |
| Kit pages | https://ux.symfony.com/toolkit/kits/shadcn | Previews |
| Same kit, UX 2 | https://github.com/symfony/ux/tree/2.x/src/Toolkit/kits/shadcn | Which components are missing there |
| shadcn/ui | https://ui.shadcn.com | The design the kit follows |
| UX packages | https://ux.symfony.com | Twig and Live Components, Icons, Chart.js, Dropzone, Autocomplete |
| Icons | https://lucide.dev | Inline SVG paths, copied path for path. The kit uses the same set through UX Icons (`lucide:`) |

**Licences.** symfony/ux and the kit: MIT. shadcn/ui: MIT. Lucide: ISC. `tokens.css` is our own code with their values.

## Verified against the source

| Value | Where it comes from |
| --- | --- |
| All `:root` / `.dark` colour variables, `--radius: 0.625rem`, scale sm ×0.6, md ×0.8, lg ×1, xl ×1.4 | `kit.css` |
| Sidebar 16rem, icon rail 3rem, sheet below 768px; inset: content `m-2 ms-0 rounded-xl shadow-sm` | `sidebar`: `Sidebar`, `Provider`, `Inset` |
| Menu button h-8 (sm h-7 text-xs, lg h-12) p-2 rounded-md, active = accent + medium; group p-2, label h-8 text-xs /70 | `Sidebar/MenuButton`, `Group`, `GroupLabel` |
| Header h-16 px-4, trigger size-7, vertical separator, breadcrumb, content p-4 pt-0; user button with name and e-mail | `sidebar-08` block |
| Button h-8 px-2.5 rounded-lg, xs h-6, sm h-7 (0.8rem), lg h-9, icon size-8; outline, ghost, tinted destructive; hover `primary/80` | `Button` |
| Badge h-5 px-2 pill, tinted destructive | `Badge` |
| Card rounded-xl, spacing 4, `ring-1 ring-foreground/10`, title text-base medium, footer `border-t bg-muted/50` | `Card*` |
| Input, NativeSelect, Textarea, InputGroup: h-8 px-2.5 rounded-lg, no shadow, dark `bg-input/30`; ring 3px `ring/50` | same names |
| Field gap-2, group gap-5, error text-sm destructive | `Field*` |
| Checkbox size-4 rounded-[4px]; radio filled with a dot; switch 32 × 18.4px | `Checkbox`, `RadioGroup/Item`, `Switch` |
| Table head h-10 px-2, cell p-2, hover `muted/50`, selected `muted` | `Table*` |
| Tabs h-8 p-[3px] on `muted`; pagination gap-0.5, active = outline | `Tabs/List`, `Tabs/Trigger`, `Pagination*` |
| Menu rounded-lg p-1 ring shadow-md, items px-1.5 py-1 rounded-md | `DropdownMenu/Content`, `Item` |
| Dialog max-w-sm p-4 rounded-xl ring, footer `bg-muted/50`, backdrop `black/10` | `Dialog/Content`, `Footer` |
| Alert px-2.5 py-2 rounded-lg; progress h-1; empty media size-8, title text-sm; avatar `bg-muted` | same names |
| Toasts top right, 360px region | `Sonner` |
| Sign-in blocks: widths, titles, order of the fields | `login-02`, `-03`, `-05`, `signup-03` |
| UX 3: PHP 8.4, Symfony 7.4; UX 2: PHP 8.1, Symfony 6.4, no sidebar, menu, radio group, Sonner, blocks; no TogglePassword in UX 3 | `composer.json`, folders of both branches |

The class strings were read, then drawn by hand and looked at in Chromium. The kit itself was not installed and compared.

## Assumed, or ours

| Value | Why |
| --- | --- |
| Sonner toast: 13px text, 1rem padding, shadow | The kit builds the toast in JavaScript; Sonner's usual look |
| Page heading, header layout, settings layout, danger box, bulk bar, theme choice, passkeys, recovery codes | The kit has none |
| Status tints, green income amounts, amber review alert | Ledgerly conventions |
| Chart geometry; two series from `--chart-2` and `--chart-5` (dark: `--chart-1`) | `--chart-1` on a white card is 1.5:1 |
| Muted text on muted surfaces at oklch 0.52 in light | The kit's 0.556 is 4.3:1 there |
| Ledgerly logo, data and copy | Fictional |
