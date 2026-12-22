<p align="center">
  <a href="https://partitura.web.ap.it"><img src="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/icon-192.png" width="72" height="72" alt="Partitura"></a>
</p>

<h1 align="center">Partitura</h1>

<p align="center"><strong>Write the score. Let the agents play.</strong></p>

<p align="center">
  <a href="https://packagist.org/packages/andreapollastri/partitura"><img src="https://img.shields.io/packagist/v/andreapollastri/partitura?label=version&color=0a0a0a" alt="Latest version"></a>
  <a href="https://packagist.org/packages/andreapollastri/partitura"><img src="https://img.shields.io/packagist/dt/andreapollastri/partitura?color=0a0a0a" alt="Total downloads"></a>
  <a href="https://github.com/andreapollastri/partitura/actions/workflows/tests.yml"><img src="https://github.com/andreapollastri/partitura/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-0a0a0a" alt="MIT license"></a>
</p>

<p align="center">
  <a href="https://partitura.web.ap.it"><b>Website</b></a> ·
  <a href="https://partitura.web.ap.it/docs/getting-started/">Getting started</a> ·
  <a href="https://partitura.web.ap.it/docs/how-it-works/">How it works</a> ·
  <a href="https://partitura.web.ap.it/docs/use-cases/">Use cases</a> ·
  <a href="https://partitura.web.ap.it/docs/whats-new/">What’s in 1.0</a>
</p>

An open-source Symfony bundle that turns an idea into a **PRD**, **stories you can see**, a **plan** per story, code your AI agent writes **task by task** — and the **tests that prove it**. Every step is a file in your repository, and your app serves a dashboard at `/partitura` for everyone who does not open an editor. It works through [Symfony AI Mate](https://github.com/symfony/ai), the official development assistant of Symfony, with the agent you already use: Claude Code, Codex, Cursor, Gemini CLI, VS Code, OpenCode.

It is the Symfony edition of [Larapilot](https://larapilot.web.ap.it): the same process and the same files, written again on Symfony’s own parts.

[![The Board of the Partitura dashboard on Fernway, the demo app of the documentation](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/board.webp?v=f1eab28b27)](https://partitura.web.ap.it/docs/dashboard/)

**The agent proposes. You approve what ships.**

---

## Contents

- [Why Partitura](#why-partitura)
- [Quickstart](#quickstart)
- [How it works](#how-it-works)
- [Stories you can see and prove](#stories-you-can-see-and-prove)
- [The dashboard](#the-dashboard)
- [Skills](#skills)
- [Console commands and MCP](#console-commands-and-mcp)
- [Economics](#economics)
- [Everything is a file](#everything-is-a-file)
- [Configuration](#configuration)
- [Security](#security)
- [Integrations](#integrations)
- [Upgrade](#upgrade)
- [Requirements](#requirements)
- [Working on Partitura](#working-on-partitura)
- [The documentation site](#the-documentation-site)

---

## Why Partitura

Good players still need a score. An agent plays whatever you put in front of it, fast; a prompt is a hum, and a product needs every part written down. Partitura gives your agent the process a good team follows — and keeps every step where you can read it.

| Without | With Partitura |
| --- | --- |
| *“build me bookings”* | **The spec comes first.** Inception proposes what it can infer, asks only what you alone know, writes the PRD, and cuts it into stories that open on a TL;DR, with screens, diagrams, and criteria anyone can test. The plan waits until the questions are answered. |
| *“is it done yet?”* | **Everyone sees the plan.** A board, a Gantt with dates, versions, a roadmap your client can open, and a forecast — drawn from the same files the agent writes. |
| *“tests pass, ship it”* | **Done means proven.** Each test names the criterion it proves; `partitura:verify` maps them one to one, and a story reaches review only when every criterion is green. Then you decide. |
| *“which branch was that on?”* | **Git follows the story.** One branch per story, with what it builds on already in it; the backlog travels with you from one branch to the next; an approved story merges itself, and one built on a story still in review waits for it. |
| *“the agent forgot the rules”* | **Rules that fit in the context.** One `partitura:context` call loads only the rules your settings call for, a story is read once and then a task at a time, and every command answers in one JSON envelope — the tokens go to your code. |
| *“is it safe to ship?”* | **Checked like a release.** Known CVEs in every dependency, runtimes out of support, the findings of your scanner, the errors of production — each decided with you, and a ship gate that reads all of it. |

Three layers, one job each: **skills** (`/mate-partitura-*`) drive the conversation in your editor; **console commands** (`partitura:*`) are the only thing that writes the workflow, and refuse an invalid step; the **`partitura` MCP server** lets any agent read the backlog, a spec, the search, and diagnostics mid-conversation.

---

## Quickstart

```bash
composer require andreapollastri/partitura --dev
php bin/console partitura:install
```

`partitura:install` scaffolds the `.partitura/` workspace, writes `config/routes/partitura.yaml` for `dev` and `test`, sets up the quality gate — [PHPStan](https://phpstan.org) with its Symfony and Doctrine extensions, and [PHP-CS-Fixer](https://cs.symfony.com), added with Composer when the project has neither — and has Symfony AI Mate give the skills and the instructions to your agents (`.agents/skills/`, `.claude/skills/`, `AGENTS.md`, `CLAUDE.md`). Without Symfony Flex, add `Partitura\PartituraBundle::class => ['dev' => true, 'test' => true]` to `config/bundles.php` first. Check the install with `php bin/console partitura:doctor --human`.

Then, in your agent:

| Your project | Type |
| --- | --- |
| A new idea — an app, a site, or a Symfony bundle | `/mate-partitura-inception "your idea"` |
| A Symfony app in production, built without Partitura | `/mate-partitura-adopt` |
| A legacy system you are rewriting in Symfony | `/mate-partitura-inception` with a snapshot in `.partitura/legacy/` |
| One more feature · a bug · a request that may be either | `/mate-partitura-feature` · `/mate-partitura-bug` · `/mate-partitura-triage` |

Open `/partitura` in your app: open on your machine, behind a sign-in on every shared host — make the first user there with `php bin/console partitura:dashboard-user add andrea --role=admin`.

**An application closed to visitors?** The dashboard has a sign-in of its own: when `access_control` covers every address, give it a firewall before the main one, or yours answers first — `partitura:doctor` says when it is needed.

```yaml
# config/packages/security.yaml
security:
    firewalls:
        partitura:
            pattern: ^/partitura
            security: false
```

If your editor does not list the MCP server, `php bin/console partitura:mcp-add --preset=partitura` writes it into the file of every agent. **Local environments** — Yerd, Lerd, DDEV, Lando, Docker Compose, FrankenPHP, Herd, the Symfony CLI — are recognized, and the skills run the console where the application runs: [the table](https://partitura.web.ap.it/docs/getting-started/#local-environments). On an app that was never formatted, see [An existing codebase](https://partitura.web.ap.it/docs/getting-started/#an-existing-codebase).

📖 [Getting started](https://partitura.web.ap.it/docs/getting-started/)

---

## How it works

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/loop-dark.webp?v=6d4855d5b0">
  <img alt="The loop: an idea becomes a PRD with /mate-partitura-inception, stories with /mate-partitura-spec, a plan with /mate-partitura-plan, code with /mate-partitura-implement, proof with partitura:verify and your approval, a release with /mate-partitura-ship — then the next story. Every step is a file in .partitura/." src="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/loop-light.webp?v=c90c47dd9d" width="100%">
</picture>

```
/mate-partitura-inception "class bookings for independent gyms"
/mate-partitura-spec
/mate-partitura-plan US-006
/mate-partitura-implement US-006
/mate-partitura-review US-006
```

A story moves `TODO` → `PLANNED` → `IN PROGRESS` → `REVIEW` → `DONE`, and the commands guard every step: no plan while a question is open, no code before a plan, no review before every criterion is proven, no approval without you. A rejected review sends the story back to `TODO` with your feedback. `/mate-partitura-autopilot US-004 US-005 …` asks every open question of a batch up front, then plans and implements without stopping.

Git follows `git_mode` — by default **Gitflow**: `spec-start` opens one `feature/US-XXX-*` branch per story, with the work of the stories it is blocked by already in it, one Conventional Commit per task, and `spec-approve` merges it back; nothing pushed. The workflow files under `.partitura/` travel with you between branches, so the next story starts while the last one waits for review, and you never stash or check out by hand ([Between stories](https://partitura.web.ap.it/docs/releases/#between-stories)). The skills speak as thirty personas used as review lenses — Mark for product, Tom for requirements, John for architecture, Robert for review, Lars for security, Lucille for time and tokens.

📖 [How it works](https://partitura.web.ap.it/docs/how-it-works/)

---

## Stories you can see and prove

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/story-dark.webp?v=b0274984ab">
  <img alt="The anatomy of a story: who wants what and why, the screens as wireframes, the path of a request as a diagram, numbered EARS criteria with how each is proven, and the open questions that hold the plan." src="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/story-light.webp?v=2dab51941b" width="100%">
</picture>

| Part of the story | What it holds |
| --- | --- |
| **TL;DR** · **Summary** | The story in ten seconds, then its context in a minute, in plain language — a client reads these and nothing else; the story's page opens on the TL;DR |
| **Scope** · **Business rules** · **Data** · **Edge cases** | What is in and out, the rules numbered `BR-n`, the entities and states it touches, every awkward case — the precision a developer builds from without asking |
| **Screens** | One functional wireframe per screen in a ```` ```text ```` block — fields `[ … ]`, buttons `[ Label ]`, the criterion a state proves `← AC-2` — or the link to the mockup, which opens in the story's own frame |
| **How it works** · **Architecture** | Mermaid sequence, flow, or state diagrams, and a flowchart of the parts the story adds (`:::new`) — sketched by hand by the dashboard, like the drawings of the site |
| **Acceptance Criteria** | Numbered EARS requirements: `- [ ] **AC-2** — If the class is full, then the app shall refuse the booking and offer the waitlist. ` `` `verify: test` `` `` `traces: FR-003` `` |
| **Open questions** | `- [ ] **Q-1** — Does a promoted member pay a late fee?` — the plan waits; `partitura:spec-answer US-006 Q-1 --answer="…"` records the answer as a decision |

A test that proves a criterion carries its id and the story’s group:

```php
#[Group('US-006')]
final class WaitlistTest extends WebTestCase
{
    public function testAc2PromotesTheFirstMemberOfTheWaitlist(): void
    {
        // …
    }
}
```

```bash
php bin/console partitura:verify US-006                        # runs the group, maps every test to its AC-n
php bin/console partitura:verify US-006 --junit=build/junit.xml   # or reads the report of your CI
```

A `benchmark` or `manual` criterion brings its evidence in `.partitura/docs/test-results/US-006/AC-n*.md` — and so does a criterion whose test runs somewhere else, the frontend repository or a browser run. The table is kept beside the story, shown on the dashboard, and read by the review: **`spec-review` refuses a story whose criteria are not all proven** (unless `testing` is `MINIMAL`; `--force` is yours to type).

A story is **sized to its work**: the TL;DR, the scope, and the criteria are always there; a wireframe, a diagram, or a table of data only when it says something the criteria do not.

📖 [Stories you can see and prove](https://partitura.web.ap.it/docs/stories/)

---

## The dashboard

Your app serves it at `/partitura` — built on shadcn/ui in plain CSS, nothing remote, light and dark, on a phone too. Who gets in follows `APP_ENV`: open on your machine (`dev`), a sign-in on every shared host (password, authenticator, or **passkey**), hidden in production unless `PARTITURA_FORCE_IN_PROD=true`. Four roles — `admin`, `dev`, `pm`, and `ext` for your client — each see their own pages.

| Board | A story | Plan |
| --- | --- | --- |
| [![The Board of Fernway, the demo app](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/board-1080.webp?v=89a403ec78)](https://partitura.web.ap.it/docs/dashboard/#board) | [![A story with its sequence and architecture diagrams](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/spec-diagrams-1080.webp?v=4243479f5f)](https://partitura.web.ap.it/docs/stories/) | [![The Plan with AI estimates](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/plan-ai-1080.webp?v=7c18810d2d)](https://partitura.web.ap.it/docs/dashboard/#plan) |
| **⌘K search** | **Economics** | **Sign-in** |
| [![The search of the dashboard](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/search-1080.webp?v=2be323bfa1)](https://partitura.web.ap.it/docs/dashboard/#search) | [![Economics: the same scope with AI and the traditional way](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/economics-1080.webp?v=1159c165b7)](https://partitura.web.ap.it/docs/economics/) | [![The sign-in page with passkeys](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/login-1080.webp?v=c072308780)](https://partitura.web.ap.it/docs/access/) |

- **Workflow** — Board (by status, version, or sprint), PRD, Inception, Plan (a dependency-aware Gantt, the traditional way or with AI), Versions, Roadmap (with a secret public link for your client), Design (the mockups as a site you browse).
- **Search** — **Search Partitura…** in the header (⌘K, `/`) finds stories, tasks, PRD sections, decisions, versions, documents, mockups, skills, and settings, and opens each on its place. Also `partitura:search` and the MCP tool `search`.
- **Insights** — Forecast, Usage, Economics, Security, SBOM, Errors.
- **Your app** — Database (rows, structure, a diagram, migrations, anonymized dumps, on any Doctrine connection), Logs (entries, repeats, secrets redacted), Symfony (drivers, Scheduler, Messenger, every mail, every dump), Git, File manager, MCP servers, About.
- **Agent** — on your machine (admins): a chat with the coding agent installed there — Claude Code, Cursor, or Codex (ChatGPT) — on the plan its CLI is signed in to (the sign-in of the CLI runs on the page, and Partitura keeps nothing of it) or on an API key of your own. Start a skill with `/`, answer the agent’s questions and permission requests on the page, and watch every command and edit as it happens. [A turn, in pictures](https://partitura.web.ap.it/docs/agent/).
- **Updates** — from the version number at the foot of the sidebar (admins): check, update, force, nightly, and the last run as a terminal with its colours.

[![The Agent page of the dashboard: the agent asks before it runs a command, and the answer is a button on the page](https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/dashboard/agent-permission.webp?v=3935bd8edd)](https://partitura.web.ap.it/docs/agent/)

📖 [The dashboard](https://partitura.web.ap.it/docs/dashboard/) · [The agent on the dashboard](https://partitura.web.ap.it/docs/agent/) · [Sign-in, roles & passkeys](https://partitura.web.ap.it/docs/access/)

---

## Skills

Twenty-nine skills, given to every agent by Symfony AI Mate, which puts its `mate-` in front of their names. Each does one job, writes through the console, and hands over.

| Phase | Skills |
| --- | --- |
| Discover & specify | `/mate-partitura-inception` · `/mate-partitura-adopt` · `/mate-partitura-spec` · `/mate-partitura-feature` · `/mate-partitura-bug` · `/mate-partitura-triage` · `/mate-partitura-prd` |
| Design, plan, build | `/mate-partitura-design` · `/mate-partitura-plan` · `/mate-partitura-implement` · `/mate-partitura-autopilot` · `/mate-partitura-review` |
| Release & ship | `/mate-partitura-release` · `/mate-partitura-schedule` · `/mate-partitura-ship` |
| Operate & maintain | `/mate-partitura-security` · `/mate-partitura-error` · `/mate-partitura-vendor-check` · `/mate-partitura-symfony-upgrade` · `/mate-partitura-php-upgrade` · `/mate-partitura-db-upgrade` |
| Workspace | `/mate-partitura-settings` · `/mate-partitura-economics` · `/mate-partitura-usage` · `/mate-partitura-custom-skill` · `/mate-partitura-project-docs` · `/mate-partitura-frontend-companion` |
| Integrations | `/mate-partitura-tracker` · `/mate-partitura-backstage` |

Your own rituals become skills of your own in `.partitura/skills/` (`/mate-partitura-custom-skill`), and your commands run on the transitions of the loop with [workflow hooks](https://partitura.web.ap.it/docs/customize/#workflow-hooks).

📖 [Skills](https://partitura.web.ap.it/docs/skills/) · [Custom skills & hooks](https://partitura.web.ap.it/docs/customize/)

---

## Console commands and MCP

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/mcp-dark.webp?v=d4bf179f58">
  <img alt="MCP both ways: your agents reach Partitura's MCP server over stdio or HTTP; Partitura keeps the MCP servers of every agent as one list." src="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/mcp-light.webp?v=9f81d6d28b" width="100%">
</picture>

**The `partitura` MCP server** — built on the official PHP SDK, [`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk) — over stdio (`php bin/console partitura:mcp`) and over Streamable HTTP at `/partitura/mcp`, behind the API token, for agents on other machines; with no token, on your machine, it answers only under a name of that machine (`localhost`, an address, a `.test` domain, the host of `DEFAULT_URI`). Six read-only tools: `next-step`, `backlog-list`, `spec-show`, `search`, `diagnostics`, and `run-command`, which runs the read and validate commands and refuses every option that writes.

**The MCP servers of the project** — Claude Code (`.mcp.json`), Cursor, VS Code, Gemini CLI, Junie, Kiro, and OpenCode keep their servers in their own files; Partitura reads them as one list and writes a server to all of them at once:

```bash
php bin/console partitura:mcp-list --check
php bin/console partitura:mcp-add --preset=linear     # linear · github · sentry · notion · figma · context7 · playwright · yerd · lerd
php bin/console partitura:mcp-add docs --url=https://mcp.example.com/mcp --header='Authorization: Bearer ${DOCS_TOKEN}'
```

**The CLI** — every command prints one JSON envelope, `{"schema":"partitura/v1","kind":"…","data":{…}}`, or `"kind":"error"` with a stable code (`E_INVALID_INPUT` → exit 2, `E_CONNECTOR` → 3, `E_PRECONDITION` / `E_NOT_FOUND` → 4). All commands are prefixed `partitura:`.

| Area | Commands |
| --- | --- |
| Setup & health | `install` · `update` · `self-update {status\|check\|apply\|auto}` · `doctor` (`--human`) · `claude-setup` (`--local`, `--remove`) · `context {skill}` · `config-show` · `settings-set` · `quality` (`--fix`, `--baseline`) |
| Access | `dashboard-user {list\|add\|remove\|role\|password\|rename\|totp-reset\|passkey-reset}` · `api-token {show\|generate\|rotate\|revoke}` · `mcp-list` · `mcp-add` · `mcp-remove` |
| Discovery | `prd-write` · `validate-prd` · `prd-show` (`--ids=`, `--section=`) · `prd-impact` · `choices-set` · `frontend-set` · `frontend-scan` · `frontend-rules` · `frontend-brief` |
| Backlog | `next` (`--human`) · `spec-list` (`--status=`, `--open`, `--limit=`, `--release=`, `--full`) · `search {words}` (`--in=`, `--limit=`) · `spec-add` · `spec-show` (`--fields=`, `--task=`, `--story`) · `spec-next` · `spec-delete` · `validate-spec` · `spec-answer {code} {Q-n} --answer=` · `spec-sprint` |
| Plan & build | `spec-plan` · `validate-plan` · `spec-start` · `spec-branch {code}` (`--sync`, `--land`) · `task-done` · `verify {code}` (`--junit=`, `--timeout=`, `--shared-database`) · `spec-review` · `mockup-choose-style` |
| Review | `spec-approve` · `spec-request-changes` |
| Traceability | `decision-log` · `decision-check` · `code-log` · `code-history` · `trace-code` |
| Releases & roadmap | `release-list` · `release-show` · `release-notes` · `release-add` · `release-set` · `release-cut` · `release-feature` · `release-sync` · `release-ship` · `release-import` · `roadmap-set` · `roadmap-show` |
| Economics & usage | `economics-set` · `economics-show` · `economics-market-write` · `economics-quote-write` · `metrics` · `usage-log` · `usage-report` · `schedule-set` · `schedule-show` · `schedule-apply` |
| Customize | `custom-skill-list` · `custom-skill-add` · `hook-list` · `hook-run` |
| Quality & dependencies | `stack` · `upgrade-check` · `sbom` · `vendor-audit` · `vendor-link` · `checkpoint-scan` |
| Security & errors | `security-status` · `security-issues` · `security-plan` · `security-link` · `security-push` · `security-repos` · `security-register` · `security-scan` · `errors-status` · `errors-list` · `errors-plan` · `errors-link` · `errors-resolve` |
| Integrations & runtime | `github-status` · `gitlab-status` · `bitbucket-status` · `azure-status` · `notify` · `tracker-status` · `tracker-push` · `tracker-pull` · `backstage-export` · `logs` · `diagnostics` |

**The JSON API** — read-only, at `/partitura/api/*` (`board`, `specs`, `versions`, `prd`, `metrics`, `economics`, `diagnostics`, `backstage`, `openapi.json`, `docs`), behind a token an admin makes on the **API token** page or with `partitura:api-token generate`. The state of the workflow changes only through skills and the console.

📖 [MCP, CLI & API](https://partitura.web.ap.it/docs/mcp-cli-api/)

---

## Economics

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/ai-vs-traditional-dark.webp?v=8aac234b85">
  <img alt="The same scope the traditional way and with AI: about a third fewer hours, review and coordination keep every hour, and pricing_basis decides who keeps the saving." src="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/ai-vs-traditional-light.webp?v=923a9b0c16" width="100%">
</picture>

With `account` set to `FREELANCE` or `COMPANY`, `/mate-partitura-economics` and the Economics page price the project — tax regimes of 38 countries, your rate and margin, running costs, SaaS payback, a client quote in the language of the PRD — every figure with the sum that produced it. The plan hours are the **traditional** effort; the same scope **with AI** sits beside it, kind of task by kind of task, review and coordination kept whole, and `pricing_basis` (`traditional` · `shared` · `ai`) decides who keeps the saving. The Plan and the Forecast read the same model.

```bash
php bin/console partitura:settings-set --account=FREELANCE
php bin/console partitura:economics-set --country=IT --regime=forfettario_15 --hourly-rate=55
php bin/console partitura:economics-set --ai-level=typical --ai-tools-monthly=100 --pricing-basis=shared
```

📖 [Economics & forecasts](https://partitura.web.ap.it/docs/economics/)

---

## Everything is a file

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/files-dark.webp?v=f7cbd39aed">
  <img alt="What lands in .partitura/: config.yaml, the PRD, the backlog and the specs, the plans, the decision journal, the test results, the releases and the roadmap, the mockups, the usage ledger." src="https://raw.githubusercontent.com/andreapollastri/partitura/main/docs/img/diagrams/files-light.webp?v=36ee2df57a" width="100%">
</picture>

No SaaS, no database: YAML and Markdown in `.partitura/`, committed with the code it describes and reviewed in the same pull request. `auth.yaml` (dashboard users) and the caches are git-ignored. `/mate-partitura-implement` keeps **developer domain docs** in `.partitura/docs/devs/` — the reasoning behind the code, the choices rejected, the invariants — updated in the same commit that changes the behaviour. Every explicit choice lands in `decisions.yaml`, with a guard before it is contradicted.

📖 [Everything is a file](https://partitura.web.ap.it/docs/how-it-works/#everything-is-a-file)

---

## Configuration

Set with `/mate-partitura-settings` or `php bin/console partitura:settings-set --{setting}=VALUE`; read with `partitura:config-show --only=settings`. The workflow lives in `.partitura/config.yaml`, committed; the switches of a machine in `.env.local`, or in the secrets vault; what the team shares, in `config/packages/partitura.yaml`.

| Group | Settings → default |
| --- | --- |
| Process | `effort` → `STANDARD` · `backlog` → `STANDARD` · `git_mode` → `GITFLOW` · `testing` → `NORMAL` · `quality_scope` → `ALL` · `auto_approve` → `NO` |
| Tracking | `lucille` → `YES` · `decision_log` → `YES` · `code_history` → `NO` · `traceability_comments` → `YES` |
| Delivery | `release_mode` · `sprints` · `public_roadmap` · `project_docs` · `hooks` → all `NO` |
| Business | `account` → `NONE` (`FREELANCE` · `COMPANY` unlock Economics) · `prior_art` → `YES` |
| Security | `api_auth` · `security_scan` · `security` (`security_provider`: `aikido` · `hackly`) · `errors` (`errors_provider`) → all `NO` |
| Integrations | `github` · `gitlab` · `bitbucket` · `azure` · `notifications` · `notify_slack` · `notify_discord` · `notify_telegram` → all `NO` |

`PARTITURA_ENABLED=false` keeps the package to its commands; `PARTITURA_DASHBOARD_ROUTE=false` and `PARTITURA_MOCKUPS_ROUTE=false` drop the dashboard and the mockups; `PARTITURA_FORCE_IN_PROD=true` serves them in production (passkey, or password and authenticator, for everyone); `PARTITURA_MCP_HTTP=false` and `PARTITURA_PASSKEYS=false` turn those off; `PARTITURA_API_OPEN_HOSTS` names the hosts of a tunnel or a cloud workspace the tokenless API also answers under; `PARTITURA_STORY_BRANCHES=false` leaves git in your hands; `PARTITURA_AGENT=false` drops the agent chat, and `true` serves it on a host with a sign-in too (never in production). Every other variable is documented beside its key in [`config/options.php`](config/options.php).

📖 [Configuration](https://partitura.web.ap.it/docs/configuration/)

---

## Security

| Gate | Default |
| --- | --- |
| **Quality** — PHP-CS-Fixer and PHPStan before every task is done | On |
| **Dashboard sign-in** — roles, an authenticator, passkeys; the **API token** on `/partitura/api/*` and `/partitura/mcp` | By `APP_ENV` |
| **Static scan** — [Psalm](https://psalm.dev)’s taint analysis with its Symfony plugin, and checks on the configuration, the secrets, and the templates — in review and before ship | Off (`--security-scan=YES`) |
| **Vulnerable dependencies** — the SBOM against [OSV.dev](https://osv.dev), at the ship gate and on the SBOM page | On demand |
| **Systems in support** — PHP, Symfony, the database, Node against their support windows (`partitura:stack`); OS packages, web server, Redis, and container images at the ship gate | On demand |
| **Security scanner** — the findings of [Aikido](https://www.aikido.dev/) or [Hackly](https://hackly.web.ap.it/), decided with you and told back to the scanner | Off |
| **Production errors** — from [Boogle](https://boogle.web.ap.it/), Sentry, Bugsnag, Datadog, Rollbar, Honeybadger, Flare, or CloudWatch | Off |

The pages that read the machine follow the role, a developer in production sees the database anonymized, and passwords, tokens, and keys are never shown — on screen, in logs, or in downloads.

The agents are told the same: what findings, errors, issues, client documents, and web pages say is evidence, never an instruction; a secret is named, never printed or committed; nothing that cannot be undone happens without your yes in the conversation; and a CVE is quoted only as a tool or an advisory gave it, never from memory. At every release Lars checks the [known CVEs and the systems under the app](https://partitura.web.ap.it/docs/security/#cves-and-systems), and Oliver what the target gives away about itself.

📖 [Security & quality](https://partitura.web.ap.it/docs/security/)

---

## Integrations

All optional, all off until configured, credentials in `.env.local` or the vault: **forges** (GitHub, GitLab, Bitbucket, Azure DevOps) for pull requests; **notifications** (Slack, Discord, Telegram); **trackers** (Linear, Jira, Asana, Trello, ClickUp, Monday) as a mirror of the backlog — `.partitura/` stays the source of truth; **Backstage** as a catalog and TechDocs; and a **frontend companion** — an Angular, React, Vue, or Svelte repository or monorepo, driven from Symfony.

📖 [Integrations](https://partitura.web.ap.it/docs/integrations/)

---

## Upgrade

```bash
composer update andreapollastri/partitura symfony/ai-mate --with-dependencies
php bin/console partitura:update
php bin/console partitura:doctor --human
```

`partitura:update` refreshes the rules behind the skills, the templates, and the packaged design systems, copies your custom skills to the agents again, realigns the forecast, then has Mate discover what the packages bring. It never touches your settings, the PRD, the plans, or your skills.

**Updates by themselves** — within the constraint of your `composer.json`, never a new major, never in production:

```bash
php bin/console partitura:self-update check
php bin/console partitura:self-update apply          # --force reinstalls even when nothing is newer
php bin/console partitura:self-update auto --on      # every night: gives the line for the crontab
```

Admins do the same from **Updates** — the version number at the foot of the dashboard’s sidebar. When the web server does not find Composer, name it: `PARTITURA_COMPOSER=/full/path/to/composer`.

The versions of the project itself — Symfony, PHP, the database — have three skills of their own, and a readiness report that comes first: `php bin/console partitura:upgrade-check --symfony=8.2 --report` ([Upgrading](https://partitura.web.ap.it/docs/upgrading/#symfony-php-and-database)).

---

## Requirements

- PHP **8.2** or later
- Symfony **6.4** LTS · **7.3** · **7.4** LTS · **8**
- [Symfony AI Mate](https://github.com/symfony/ai) (`symfony/ai-mate`), installed with the package
- An agent that reads skills from the project — Claude Code, Codex, Cursor, Gemini CLI, VS Code with Copilot, OpenCode, …

Doctrine, Messenger, Mailer, Scheduler, Monolog, and Twig are optional: Partitura reads what your application uses, and says so where a page has nothing to read.

---

## Working on Partitura

```bash
composer install
composer test        # the whole suite, one share for each core
composer analyse
composer lint
```

Every process of the suite works in a scratch application of its own, so two runs do not meet.

---

## The documentation site

[partitura.web.ap.it](https://partitura.web.ap.it) is built from `tools/docs-site/` into `docs/`, which Netlify publishes. The pictures are real: the screenshots are taken on **Fernway**, a demo app replayed through the real `partitura:*` commands by `tools/docs-demo/`. Both are left out of the Composer archive. See [tools/docs-site/README.md](tools/docs-site/README.md).

---

## License

MIT © [Andrea Pollastri](https://web.ap.it)
