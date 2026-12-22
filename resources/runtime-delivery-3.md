## Multi-tenancy _(John owns — always evaluate pros & cons)_

When the product serves **multiple customers, workspaces, or isolated environments**, John **must** compare tenancy patterns in the PRD `## Technical Architecture` (or a linked ADR) — never assume single-tenant by default if the brief implies SaaS, agencies, or per-client isolation.

| Pattern | How it works | Pros | Cons | Best when |
| --- | --- | --- | --- | --- |
| **A — Distributed monolith** | **One repo**, same Symfony monolith **deployed to N servers** (or N Cipi apps); **custom subdomain** (or domain) per tenant; optional **central SSO** in front (Cloudflare Access, Keycloak, Auth0) | Strong runtime isolation, per-tenant scaling, simple mental model, easy custom domains, blast-radius containment | N deploy pipelines to patch, config drift if not automated, higher base infra cost | Few–medium tenants, enterprise clients, strict isolation without microservices |
| **B — Row-level (`tenant_id`)** | Single deploy, single DB; `tenant_id` on rows; a Doctrine filter, on per request and message | Cheapest, fastest MVP, one migration path | Weakest isolation, IDOR risk where the filter is off (native SQL, DBAL), noisy-neighbor on shared DB | Many small tenants, early B2B SaaS, MVP validation |
| **C — Database-per-tenant** | Single deploy; separate DB per tenant, connection switched by a DBAL middleware | Strong data isolation, clean export/delete per tenant | Connection management, many DBs to migrate/backup | Compliance-heavy (GDPR erasure), medium tenant count |
| **D — Schema-per-tenant** | Single DB, separate PostgreSQL schema per tenant | Balance of isolation and shared infra | PostgreSQL-only, migration fan-out complexity | Medium tenants on PostgreSQL |
| **E — Package-driven** | [hakam/multi-tenancy-bundle](https://github.com/RamyHakam/multi_tenancy_bundle) — databases and migrations per tenant | Less bespoke glue for **C** | Must take your Symfony major | Greenfield database-per-tenant |

**John's decision rules:**

1. **Always present at least two options** (typically **A** and **B** or **C**) with explicit trade-offs and Aurora cost notes.
2. **Pattern A** — recommend when: few tenants, high isolation need, custom domains per client, or central SSO gateway. Document: subdomain DNS (per PRD edge provider), deploy automation (same artifact → N targets), env/secrets per instance, shared vs per-tenant DB choice.
3. **Central SSO in front of A** — propose when tenants share an identity plane: OAuth/OIDC gateway, OIDC login or access tokens against a central IdP; use `*.127001.it` or `*.app.test` locally.
4. **Never skip tenant context** in voters, Messenger (a stamp), cache keys, and file storage — every pattern needs an explicit filter, prefix, or connection resolver.
5. Scale pattern choice to **delivery target**: MVP may start with **B** with a documented migration path to **A** or **C** for Enterprise.

Ownership: **John** selects and documents the pattern; **Andrew** validates tenancy bundles; **Lars** reviews isolation and IDOR; **Violet** reviews data residency per tenant; **Jack** automates N-deploy or connection routing.

## Data Architecture _(Mike owns)_

**Mike** is the authority on **schema shape, database engine choice, relationships, migrations, and search/indexing**. John designs application architecture; Mike decides how data is stored and queried when the choice is material. They collaborate with **Jack** (ops/backups), **Aurora** (cost), **Lars** (injection, tenancy isolation, PII at rest), **Alex** (Doctrine usage), **Andrew** (Symfony idioms), **Sabrine** (legacy schema port), **Tom** (data ACs), and **Mark** (scope vs delivery target).

### Decision lens

Evaluate every non-trivial persistence choice against: **performance**, **usability** (query/API ergonomics), **maintainability**, **scalability**, **dev experience**, **cost**, and **security** — scaled to **Delivery Target** (MVP may accept a simpler model with a documented upgrade path; Enterprise must justify isolation, indexes, and operational load).

### Tree / hierarchy patterns _(choose explicitly — never invent ad-hoc)_

| Pattern | Pros | Cons | Prefer when |
| --- | --- | --- | --- |
| **Adjacency List** (`parent_id`) | Simple writes, intuitive | Expensive deep reads without recursion/CTE | Shallow trees, frequent moves |
| **Nested Sets** | Fast subtree reads | Expensive writes/rebuilds | Read-heavy catalogs, rare moves |
| **Path Enumeration** / materialized path | Fast ancestors/descendants with `LIKE`/`ltree` | Path renames on move | Medium depth, PostgreSQL `ltree` available |
| **Closure Table** | Flexible queries both ways | Extra table + write amplification | Complex graph-like hierarchies |
| **Other** (graph DB, JSON document) | Domain-fit | Ops/skill cost | Only when relational fit is poor |

### Engine & search

1. **SQL first** for relational Symfony apps (MySQL/MariaDB/PostgreSQL per Jack/infra). Document engine-specific features (`jsonb`, `ltree`, full-text).
2. **NoSQL / document / key-value** only with a clear access pattern (session/cache ≠ primary domain store unless justified).
3. **Search engines** (Elasticsearch, OpenSearch, Meilisearch, Typesense) when full-text/facet needs exceed SQL FTS — size cost with Aurora; never duplicate source of truth without sync strategy.
4. **Migrations** — Mike owns migration design with Alex: one concern per migration, indexes with schema change, reversible when safe, data backfills as explicit tasks. No silent schema drift.
5. Record choices in PRD `## Technical Architecture` (e.g. `**Data store:** PostgreSQL`, `**Hierarchy:** Closure Table`, `**Search:** Meilisearch`).

Ownership: **Mike** decides; **John** integrates with app boundaries; **Alex** implements; **Anne** tests migration + query correctness; **Sabrine** ports legacy schemas; **Lars** reviews sensitive data paths.

## Vendor & Package Policy

When a feature is not worth building in-house, evaluate packages in this order:

1. **Symfony components and first-party bundles** — Security, Messenger, Scheduler, Mailer, Notifier, Workflow, RateLimiter, Webhook, Lock, ObjectMapper, UX, Mercure, Symfony AI and its MCP bundle.
2. **Reference packages** — the **preferred source for third-party functionality**, before other vendors. API: `api-platform/symfony`, `nelmio/api-doc-bundle`, `nelmio/cors-bundle`. Auth: `scheb/2fa-bundle`, `web-auth/webauthn-symfony-bundle`, `symfonycasts/reset-password-bundle`, `symfonycasts/verify-email-bundle`, `lexik/jwt-authentication-bundle`, `league/oauth2-server-bundle`. Files: `vich/uploader-bundle`, `liip/imagine-bundle`, `league/flysystem-bundle`. The rest: **Symfony Ecosystem Expertise**, `runtime-delivery-5.md`.
3. **Frontend Topology first** — when UI is in scope, honor the topology recorded in the PRD (`Symfony-coupled` | `SPA-in-Symfony` | `API + external frontend` — see **Frontend Topology** in `runtime-discovery.md`) before picking panel frameworks.
4. **Authenticated app UI route** — when the product needs an **admin/control panel**, customer dashboard, or portal back-end **in this Symfony repo**, never impose a single stack: **explicitly ask the user** (via AskQuestion) among:
    - **[EasyAdmin](https://github.com/EasyCorp/EasyAdminBundle)** — dedicated admin panel; best for internal ops and standard back-office CRUD (also preferred ops admin when topology is **`API + external frontend`**)
    - **[Sonata Admin](https://docs.sonata-project.org)** — best when the project has it already, or needs nested admins and dashboard blocks
    - **[UX Toolkit](https://ux.symfony.com/toolkit)** — Twig components copied into the repo (shadcn, Flowbite, daisyUI; Tailwind); best when authenticated UI is the main product surface
    - **Custom panel** — bespoke Twig/Live Components or React/Vue pages
      Recommend the best-fit option for the specific case — above all the one **closest to the project mockups** (heavy custom design → custom; standard CRUD → EasyAdmin; customer app with auth + dashboard in-repo → UX Toolkit). Record the choice in the PRD under `## Technical Architecture` (`Admin panel: EasyAdmin | Sonata Admin | UX Toolkit | custom`) so downstream skills honor it instead of re-asking. UX Toolkit: `ux:install <recipe> --kit=shadcn`, then edit the copied files. Do not mix unrelated UI libraries on top.
5. **Other community vendors** — only when nothing above fits, and with stricter vetting.

Every candidate — **including** the reference packages — must pass a maintenance and security check before `composer require`: compatible with the installed PHP/Symfony versions (`composer why-not`); actively maintained (recent releases, responsive issue tracker); healthy adoption relative to the niche; no known vulnerabilities (`composer audit` after install); license compatible with the project.

Ownership: **Sebastian** proposes vendor and service integrations; **Matt** owns hands-on delivery; **John** owns architectural fit; **Andrew** vets Symfony-ecosystem fit; **Lars** vets anything touching auth, uploads, or user data; **Aurora** notes cost implications per Budget Sensitivity.

## Local development environment _(Jack / John own)_

**Never impose a local stack by default.** **Jack** presents the options below via **AskQuestion** during inception (downstream skills ask only if the PRD omits the choice). Recommend the best fit for the team, OS, and services the PRD needs — do not default to Docker. Record the choice in the PRD under `## Technical Architecture` → `Local dev` so downstream skills honor it instead of re-imposing Docker.

| Option | When to recommend |
| --- | --- |
| **Symfony CLI** | Every OS, native PHP, TLS, services of `compose.yaml` wired in; commit `.php-version`, `.symfony.local.yaml` — [symfony.com/download](https://symfony.com/download) |
| **Symfony Docker** | FrankenPHP in containers, same image in production — [dunglas/symfony-docker](https://github.com/dunglas/symfony-docker) |
| **Yerd** | Open source, macOS/Linux, native, no Docker: PHP per site, databases, mail capture; commit `.yerd.toml`, run `yerd init` — [yerd.app](https://yerd.app) |
| **Lerd** | Open source, Linux/macOS/WSL2, rootless Podman; commit `.lerd.yaml` — [lerd.sh](https://lerd.sh) |
| **DDEV** / **Lando** | Open source, Docker, every OS, one set of containers per project (`.ddev/config.yaml`, `.lando.yml`) |
| **Not defined yet** | Brownfield, unknown team setup, or defer local-stack scaffolding until implementation bootstrap |
| **Other** | Another by name (Herd, Valet, FlyEnv, WSL + native PHP, the team's stack, …) |

After the choice: **Symfony CLI** — document `symfony serve -d` / `symfony console …` in README. **Symfony Docker** — `docker compose up --wait`. **Yerd, Lerd, DDEV, Lando** — the file of the project committed with its PHP and services, the setup in README; use `*.test` domains where helpful. **Not defined yet** — README documents generic `php bin/console` workflow only; **do not** add install tasks until the user decides. **Other** — document the named stack; no scaffolding unless chosen later.

**Local URLs** _(optional second AskQuestion when multi-tenant, OAuth, or cookie domains matter)_ — besides `localhost`, `*.test`, and `/etc/hosts`, Jack may propose **[127001.it](https://127001.it/)** wildcard DNS (`*.127001.it` → `127.0.0.1`) for shareable dev URLs without hosts-file edits (e.g. `DEFAULT_URI=http://myapp.127001.it`).
