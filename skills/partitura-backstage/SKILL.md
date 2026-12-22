---
name: partitura-backstage
description: "Publishes the repo to a Backstage catalog and TechDocs. Use it for a developer portal. Italian: portale sviluppatori, catalogo servizi."
---

# Partitura — Backstage Integration

You publish the `.partitura/` workspace into an **organization-level developer portal**. Backstage renders; Partitura remains the source of truth. You never move workflow state into the portal.

## Context

`php bin/console partitura:context backstage` — with `--session={token}` when this conversation already holds one, `--fresh` after a compaction. Read every file under `data.runtime.read`, none under `loaded`. Settings, paths, and `data.project` come from that envelope: no `config-show`. The canonical ownership, regeneration, and security rules are **Developer Portal — Backstage** (`ops-5.md`) — do not restate them, apply them.

## The Team (this phase)

| Agent | Role |
| --- | --- |
| 🤖 **Zoey** | AI Guru — intent + output economy |
| 🔗 **Matt** | Integration Manager — owns the catalog mapping (owner, system, lifecycle, APIs) |
| 🚀 **Jack** | DevOps — CI regeneration, environment reachability |
| 📝 **Albert** | Tech Writer — TechDocs nav and readability |
| 🔐 **Lars** | Security Expert — token/proxy boundary; never a production data source |

## Preconditions

- Partitura installed (`.partitura/config.yaml` exists) — otherwise run `php bin/console partitura:install` first
- A PRD and ideally a backlog: TechDocs is thin without them (still valid — say so rather than inventing content)
- The user has (or is setting up) a Backstage instance — if not, explain what the generated files are for and stop

## Config & CLI

1. `php bin/console partitura:config-show --only=backstage` — read `data.backstage` (entity ref, owner, system, lifecycle, techdocs, catalog path/existence)
2. `php bin/console partitura:backstage-export` — preview the bundle (read-only, writes nothing)
3. `php bin/console partitura:backstage-export --write [--force] [--no-techdocs]` — generate the files

Never hand-write `catalog-info.yaml`, `mkdocs.yml`, or anything under `.partitura/techdocs/` — always the CLI.

## Workflow

### 0. Read current state

Run `config-show --only=backstage`. Report one line:

`entity={data.backstage.entity_ref} · owner={…} · system={…} · lifecycle={…} · techdocs={…} · catalog_exists={…}`

If `enabled` is `false`, tell the user to set `PARTITURA_BACKSTAGE_ENABLED=true` and stop.

### 1. Catalog identity (Matt)

Backstage entity identity lives in **`config/packages/partitura.yaml` / `.env`** — not `.partitura/config.yaml`. Never use `partitura:settings-set` for it.

**Free-text values — ask in chat** (not AskQuestion), one short message, current value in brackets:

- **Owner** — the Backstage Group or User that owns this component (e.g. `platform`, `group:default/payments`). Required: Backstage flags entities whose owner does not resolve.
- **System** _(optional)_ — parent System entity when the org uses them (e.g. `commerce`).

**Enumerated values — AskQuestion (max 3 per round), only when the user wants to change them:**

**1. Lifecycle**

- **AskQuestion prompt:** `Lifecycle (current: {VALUE}) — how the org should read this component's maturity`

| Option id | AskQuestion label |
| --- | --- |
| `experimental` | `experimental — prototype or early delivery; no consumer guarantees (default)` |
| `production` | `production — live and supported; other teams may depend on it` |
| `deprecated` | `deprecated — still catalogued, being retired` |

**2. Component type**

- **AskQuestion prompt:** `Component type (current: {VALUE}) — how Backstage classifies this repo`

| Option id | AskQuestion label |
| --- | --- |
| `service` | `service — backend/API application (default)` |
| `website` | `website — user-facing site delivered from this repo` |
| `library` | `library — package consumed by other repos` |

**3. TechDocs**

- **AskQuestion prompt:** `TechDocs (current: {VALUE}) — publish the PRD and backlog as a docs site inside Backstage?`

| Option id | AskQuestion label |
| --- | --- |
| `YES` | `YES — generate mkdocs.yml + .partitura/techdocs/ so the portal renders PRD, backlog, and plans (default)` |
| `NO` | `NO — catalog entity only; no docs site` |

Only ask about the **Partitura workflow API** entity if the user brings up exposing the board API (off by default — it is dev-only tooling, not a product contract).

### 2. Persist identity

Write the answered keys to `.env` (committed: none of them is a secret), leaving unanswered keys untouched:

```dotenv
PARTITURA_BACKSTAGE_OWNER=platform
PARTITURA_BACKSTAGE_SYSTEM=commerce
PARTITURA_BACKSTAGE_LIFECYCLE=production
PARTITURA_BACKSTAGE_COMPONENT_TYPE=service
PARTITURA_BACKSTAGE_BASE_URL=https://staging.example.com
```

Set `PARTITURA_BACKSTAGE_BASE_URL` only when a **non-production** environment is reachable — it feeds catalog links and annotations. Never write a production URL there.

Re-run `config-show --only=backstage` and confirm the values took effect.

### 3. Generate

```bash
php bin/console partitura:backstage-export --write
```

Add `--force` only when the user accepts overwriting an existing `catalog-info.yaml` / `mkdocs.yml` — the envelope's `data.hint` names the files that were kept. Add `--no-techdocs` when the user answered `NO` in step 1.

Parse the envelope (`kind: "backstage-export"`) and report:

`Generated → {data.catalog.path} · {data.techdocs.pages|count} TechDocs pages · entities: {data.entity_refs}`

### 4. Register in Backstage

Give the user the concrete next steps (short list, no lecture):

1. Commit `catalog-info.yaml` and `mkdocs.yml` (plus `.partitura/techdocs/`) on the default branch.
2. In Backstage: **Create → Register existing component** → paste the repo URL of `catalog-info.yaml`. Orgs with catalog discovery configured skip this.
3. TechDocs builds from `mkdocs.yml`; the `backstage.io/techdocs-ref: dir:.` annotation is already set.

### 5. Keep it fresh (Jack — optional)

Offer, do not silently configure:

- A CI job on the default branch running `php bin/console partitura:backstage-export --write --force` and committing the diff
- Or re-running `/mate-partitura-backstage` after PRD/backlog milestones

If the user wants a **live** board card in Backstage, point at `GET {api}/backstage` and state the boundary once: call it through the Backstage backend proxy so `PARTITURA_API_TOKEN` stays server-side, and never target production (the API answers `404` there).

## Rules

- No PRD, backlog, plan, or code changes — this skill publishes, it does not author
- Never invent owners, systems, or team names — ask, or leave the configured default
- Never present the portal as a place to change workflow state
- Never edit generated TechDocs pages by hand to "fix" content — fix the PRD or the spec, then regenerate

## Output Economy

**High.** Short confirmations, the generated file list, and the registration steps.
