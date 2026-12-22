# Symfony UX Toolkit (mockup reference)

A signed-in Symfony app built with the **shadcn kit of the Symfony UX Toolkit**: Twig components on Tailwind 4, Stimulus for
behaviour, Turbo and Live Components where the page changes in place. Checked against `symfony/ux` **3.10** on 2026-12-22.
Every screen is drawn for **Ledgerly**, a fictional personal-finance app (accounts, transactions, budgets).

`tokens.css` is the only stylesheet. It carries the variables of the kit's `app.css` (oklch, neutral, radius 0.625rem), the
sizes of its components, and the `.ux-*` classes the screens use. Every class with its markup and its Twig counterpart:
`components.md`. Sources, and what was verified or assumed: `sources.md`.

## When to use it

- The PRD records **UX Toolkit** as the panel or the front end, and the screen lives behind a sign-in: dashboard, lists,
  forms, settings, empty states, and the sign-in pages.
- Not for an EasyAdmin or Sonata panel, not for a marketing site (use `tailwind/`, `nordic-saas/` or `shadcn/landing.html`),
  not for an app whose screens are React, Vue or Svelte on shadcn/ui (use `shadcn/`).

## What the kit ships, and what Ledgerly adds

The kit is copied into the project, component by component: there is no package to update afterwards, and nothing to override.
It ships some sixty components and page blocks: `sidebar-01` to `-16`, `login-01` to `-05`, `signup-01` to `-05`. The sidebar
blocks show **empty gray boxes**: no stats, no chart, no table (`.ux-placeholder` in `components.html`). `dashboard.html`
shows what a real app puts there. Ours, not the kit's: page heading, header layout, settings layout, bulk bar, drop zone
styles, passkeys, status colours.

**Versions.** UX 3 needs PHP 8.4 and Symfony 7.4. On UX 2 (PHP 8.1, Symfony 6.4) the same kit has the basic components
(button, card, dialog, field, input, table, tabs…), but no sidebar, dropdown menu, radio group, Sonner, or page blocks:
plan them as our own components in the first UI story.

## How a mockup uses it

1. Copy `tokens.css` next to the mockup as `ux-toolkit-tokens.css` and link only that file.
2. `<body class="ux-mockup">`. Start from the closest screen in `html/` and keep its shell markup; compose the content
   only with classes listed in `components.md`.
3. Sign-in, sign-up, reset and password-change blocks **draw** their fields: `.mock-label` + `.mock-field`
   (`--secret`, `--focus`, `--error`, `--empty`) inside `.ux-password` for the eye toggle. No `<form>`, no password
   input. Other forms may use real `<input>`, `<select>`, `<textarea>`.
4. Dark mode follows the OS; add `class="dark"` on `<html>` to force it (the kit's dark variant is that class).
5. Brand: change `--primary`, `--sidebar-primary`, `--chart-*` and `--radius` at the top of the copied file, and note it
   in the mockup's README. The same lines go in `assets/styles/app.css`.

## Screens (`html/`)

| Screen | Shows |
| --- | --- |
| `index.html` | Catalog, palette |
| `dashboard.html`, `dashboard-dark.html` | Inset sidebar, stat cards, bar chart, budget meters, recent transactions, accounts; the same forced dark |
| `dashboard-live.html` | The dashboard as a Live Component while it re-renders: filters, skeletons, dimmed chart, status line |
| `header-layout.html` | Top navigation, breadcrumb bar, user menu open, account page |
| `settings.html`, `settings-security.html`, `settings-appearance.html` | Settings navigation; profile, delete account, toast; drawn passwords with an error, recovery codes, passkeys; Light / Dark / System |
| `login.html`, `auth-split.html`, `auth-register.html` | The `login-05`, `login-02` and `signup-03` blocks, with passkey button, failed login, taken e-mail |
| `resource-list.html` | Transactions: search, filters, sort, selection + bulk bar, row menu, badges, pagination |
| `resource-form.html` | Edit form in cards: required marks, error, disabled field, radio cards, switches, upload, sticky actions |
| `empty-state.html` | First-run budgets page and a search without results |
| `components.html` | Every component in its variants and states |

## Mockup → real code

```shell
composer require symfony/ux-twig-component symfony/ux-icons symfony/stimulus-bundle symfonycasts/tailwind-bundle
composer require --dev symfony/ux-toolkit
php bin/console ux:install sidebar-08 --kit=shadcn   # then login-05, table, field, native-select, sonner…
```

The kit's page tells which CSS to import and which Composer packages a component needs. Then: `AppSidebar` gets the menu
of the app; a layout `templates/app.html.twig` holds the shell; each page is a controller and a template made of
`<twig:Card>`, `<twig:Table>`, `<twig:Button>`. Forms are Symfony forms: one form theme maps the rows to `Field`,
`Field:Label`, `Input`, `Field:Error`. Charts: `symfony/ux-chartjs`. A list filters by query string inside a Turbo Frame; use
a Live Component only when the page must answer without a submit.

## Fidelity notes (what is approximated)

- Font: the kit sets none, so the system sans is drawn. If the project picks one, put it first in `--font-sans`.
- Charts are inline SVG; the app draws a canvas. The kit's chart colours are grays: say so before anyone expects a colour.
- Open menus, dialogs, toasts and focus rings are drawn statically; on phones the sidebar is closed (a sheet in the app).
- Contrast: the kit's red text on its red tint is about 4:1. If the PRD asks for WCAG AA, darken `--destructive`.
- Status colours (green, amber, blue) are Ledgerly's: the kit's `Badge` has none.

## Do / don't

- Do keep the shell and the sign-in blocks as they are; put the app's content inside `.ux-content`.
- Do draw the waiting and the empty state of every block that loads on its own.
- Don't add colours outside the tokens, shadows on cards, or a second primary button in a row.
- Don't draw a real password input, a `<form>`, a web font or a script in a mockup.
