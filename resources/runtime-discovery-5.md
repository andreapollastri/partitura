## Frontend Topology _(John + Joe co-own)_

During **`mate-partitura-inception`**, **John** and **Joe** **must** ask **Frontend Topology** via **AskQuestion** whenever the product has a user-facing UI (most **Website** and **Application** projects; skip only for pure CLI/API-worker **Personal** tools with no UI). Ask **before** the EasyAdmin / UX Toolkit / custom panel question so the panel route stays coherent.

### Options (never assume)

| Value | Meaning | Typical stack in this Symfony repo |
| --- | --- | --- |
| **`Symfony-coupled`** | UI lives in the same Symfony repo | Twig, Turbo, Live Components, UX React/Vue, EasyAdmin, Sonata |
| **`SPA-in-Symfony`** | SPA (or SPA islands) built with Vite **inside** this Symfony repo | React / Vue / Angular / Svelte (Symfony Reprise, Vite bundle) served by Symfony |
| **`API + external frontend`** | Symfony exposes **API (+ optional admin)** only; the primary UI is another repository | API Platform or controllers, OpenAPI; optional EasyAdmin for ops |

Record in PRD `## Technical Architecture`:

```markdown
**Frontend Topology:** Symfony-coupled | SPA-in-Symfony | API + external frontend
**Frontend stack (in-repo):** {{Twig / UX Live / UX React+… / Vite SPA … / N/A}}
**External frontend repo:** {{repository name or URL — the local path lives in PARTITURA_FRONTEND_REPO_PATH, never here}}
**External frontend stack:** {{React / Vue / Angular / Svelte / Other — when external}}
**Frontend projects:** {{workspace projects of this product when the repository is a monorepo (Nx, Angular CLI, pnpm / yarn workspaces, Turborepo) — or N/A}}
**Frontend delivery:** {{driven — Partitura writes the frontend | handoff — the frontend team builds from a brief}}
```

### When topology is `API + external frontend`

1. **Symfony repo** is the **only** Partitura cockpit — PRD, backlog, plans, mockups, and all `/mate-partitura-*` commands.
2. **Link the FE repo** — ask for the **absolute path** at inception; persist with `php bin/console partitura:frontend-set --path=… [--stack=…]` (in `.env.local`). The PRD records the repository's name, never the path.
3. **Name the projects when it is a monorepo** — run `php bin/console partitura:frontend-scan`; when it answers `targets.needs_project`, **AskQuestion** which of its applications belong to this product (`suggested` first) and persist them with `frontend-set --project=<name>` (repeat). A monorepo shared with other products is the normal case, not an exception: never pick for the user.
4. **Ask who writes the frontend** — `driven` (default: Partitura writes it from this workspace) or `handoff` (the frontend team builds it in its own repository from `partitura:frontend-brief`); persist with `frontend-set --mode=…`.
5. **Scan before planning** — `frontend-scan` gives the workspace, the target projects, the agent rules of the frontend repository, the conventions measured on its code, the commands that verify it, and the API client. The protocol for all of it is **Frontend Companion** (`frontend.md`).
6. **Implement from Symfony** — plan/implement use `repo: frontend` (plus `project:` in a monorepo) for UI tasks; files write under `data.frontend.repo_path`, under the frontend repository's own rules.

### Downstream honor rules

- **`mate-partitura-plan` / `mate-partitura-implement`**: when topology is external, Symfony tasks focus on API, auth, messages, admin (`repo: backend` or default); UI tasks use `repo: frontend` and write under `data.frontend.repo_path` from the `context` envelope — do not invent a Twig UI in Symfony unless the user changes topology.
- **`mate-partitura-design`**: mockups stay the shared UX contract in Symfony `.partitura/mockups/`; Joe implements them in the FE repo.
- **PRD edits** happen on Symfony only — the FE repo never holds a mirrored PRD.

Ownership: **John** owns topology and API boundaries; **Joe** owns in-repo or external web FE stack choice and companion skill usage; **Ricky** owns mobile shells that may also be separate repos (same companion pattern when they consume the Symfony API).
