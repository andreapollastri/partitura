# EasyAdmin — Figma sources

EasyAdmin publishes **no official Figma kit**, and we know of no community kit for the design introduced in
5.9. Kits that show a blue or white sidebar with bold headers were drawn from EasyAdmin 2 to 4: do not copy
their frames, the shell, buttons, forms and tables all changed.

## What to use instead

| Need | Use |
| --- | --- |
| A frame to start from | A screenshot of a screen in `html/`, at 1280 px and 390 px |
| Colours, radii, spacing | `tokens.css`, sections 1 to 3 (same variable names as the bundle) |
| The live components | `/admin/_ea_ui_kit` in the app, dev environment only |
| Icons | Font Awesome Free 6 (CC BY 4.0), the set the bundle ships |

When a frame and `tokens.css` disagree, `tokens.css` wins; when `tokens.css` and the running backend
disagree, the backend wins: report it, so the kit is corrected.

## Attribution

- EasyAdmin design © Javier Eguiluz: free for apps built with EasyAdmin, not for others (see `README.md`).
- Font Awesome Free icons by Fonticons, CC BY 4.0: keep the comment in the icon sprite.
