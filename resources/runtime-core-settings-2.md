## Project Settings — opt-in toggles

<!-- when: view=full -->
Continuation of **Project Settings** (`.partitura/runtime-core-settings.md`). These toggles default to OFF: each is stored as a boolean `true`/`false`, the envelope exposes `YES`/`NO`, and a missing key is `NO`. A skill is given only the sections of the toggles that are `YES`.
<!-- end -->

<!-- when: release_mode=YES -->
### Release mode (`settings.release_mode`) — opt-in, default OFF

Semver **release ledger** (`.partitura/releases.yaml`) plus optional Gitflow **`release/x.y.z`** branches when `git_mode` is `GITFLOW` or `GITFLOW_PUSH`. Full contract: `.partitura/runtime-release.md`.

<!-- when: view=full -->
- **`NO`** — **Default.** Ignore release ledger, release branches, and release AskQuestion rounds — classic `develop` / `feature/US-XXX-*` flow only.
<!-- end -->
- **`YES`** — Sarah owns Git mechanics; Jack owns policy. `/mate-partitura-release` manages the ledger; inception/adopt propose roadmaps; `/mate-partitura-feature`, `/mate-partitura-spec`, and `/mate-partitura-bug` give every story a version; implement stops on a story with none; review and autopilot report the version; `/mate-partitura-ship` ships a version only with its open stories settled and its release notes kept (`.partitura/runtime-versions.md`). The dashboard gains the **Versions** page and a version scope on the Board, the Plan, and the Forecast.

<!-- when: view=full -->
Enable with `php bin/console partitura:settings-set --release-mode=YES`.
<!-- end -->
<!-- end -->

<!-- when: project_docs=YES -->
### Project docs (`settings.project_docs`) — opt-in, default OFF

Living technical + functional handbook under **`.partitura/docs/handbook/`** (path key `paths.project_docs`). Albert owns structure; every material change updates the relevant chapter. Full contract: `.partitura/runtime-project-docs.md`.

<!-- when: view=full -->
- **`NO`** — **Default.** No handbook maintenance obligation; the folder holds only its README stub.
<!-- end -->
- **`YES`** — After each implement/review/ship (and on enable mid-project), update the handbook; bootstrap retroactively from PRD, specs, plans, and git history when not enabled from day 1.

<!-- when: view=full -->
Enable with `php bin/console partitura:settings-set --project-docs=YES`.
<!-- end -->
<!-- end -->

<!-- when: view=full -->
### Dashboard sign-in — follows `APP_ENV`, not a setting

There is no `dashboard_auth` setting. Access follows `APP_ENV`: **`dev`** and **`test`** are open; any other environment but `prod` asks for a user of `.partitura/auth.yaml` (authenticator optional); **`prod`** serves nothing unless `PARTITURA_FORCE_IN_PROD=true`, then password **and** authenticator for everyone. Roles: `admin` everything · `dev` all but Users, API token, file manager, secrets (database anonymized in production) · `pm` Workflow, Insights, Reference (logs outside production) · `ext` Workflow only. Users: `partitura:dashboard-user {list|add|role|password|rename|totp-reset|remove}` or the Users page; no sign-up, no password reset. No user yet → HTTP 503 with the command for the first admin. `auth.yaml` is git-ignored. Setup notes: `.partitura/integrations.md`.

### API auth (`settings.api_auth`) — opt-in, default OFF

The token of `/partitura/api/*` is made by an admin on the **API token** page or with `partitura:api-token {show|generate|rotate|revoke}` (shown once, kept hashed in `auth.yaml`), or set as `PARTITURA_API_TOKEN`. Once one exists every request needs it (bearer or `X-Partitura-Token`), reads included; a dashboard user whose role sees the API reads from the browser without it. With none: `dev` is open, any other environment answers **HTTP 503** with how to make one.

- **`NO`** — **Default.** As above.
- **`YES`** — `dev` too needs the token, and answers 503 until one exists.

`php bin/console partitura:settings-set --api-auth=YES`. Setup notes: `.partitura/integrations.md`.
<!-- end -->

<!-- when: security_scan=YES -->
### Security scan (`settings.security_scan`) — opt-in, default OFF

Folds the static security scan — Psalm taint analysis, `vimeo/psalm` with [`psalm/plugin-symfony`](https://github.com/psalm/psalm-plugin-symfony) — into **`/mate-partitura-review`** and the **pre-ship gate**, through `php bin/console partitura:checkpoint-scan`, which keeps the result for the dashboard (**Security**). Partitura never installs Psalm; the setting makes review and ship run it, and otherwise it runs only when someone asks (the command, or *Run the scan* on the dashboard).

<!-- when: view=full -->
- **`NO`** — **Default.** No security scan step; review and ship gates behave exactly as before.
<!-- end -->
- **`YES`** — `/mate-partitura-review` runs `php bin/console partitura:checkpoint-scan` when Psalm is present: `FAIL` findings become **review blockers** (resolve or log an explicit decision with `partitura:decision-log` before `/mate-partitura-ship`), `WARN` findings become review notes. When it is **absent**, the skill stops and tells the user to run `composer require --dev vimeo/psalm psalm/plugin-symfony`.

Owned by **Lars** (Security Expert), alongside the dashboard sign-in and `api_auth`.

<!-- when: view=full -->
Enable with `php bin/console partitura:settings-set --security-scan=YES`. Setup notes: `.partitura/integrations.md`.
<!-- end -->
<!-- end -->

<!-- when: security=YES -->
### Security findings (`settings.security` + `settings.security_provider`) — opt-in, default OFF

Reads the open findings of this repository from **one scanner the user associates**: **Aikido** (SaaS, `PARTITURA_AIKIDO_CLIENT_ID` / `_CLIENT_SECRET`) or **Hackly** (self-hosted, https://hackly.web.ap.it — `PARTITURA_HACKLY_URL` of **their own instance** and `PARTITURA_HACKLY_TOKEN`; Hackly also reads the domains linked to the repository). The scanner scans on its side; Partitura runs none, reads the result, and tells it what the user decided. `--security-provider=aikido|hackly|none` (the old `--aikido=YES` is `aikido`).

- **`YES`** — **`/mate-partitura-security`** downloads, confirms, groups with `security-plan`, hands each group to `/mate-partitura-triage`. **`/mate-partitura-ship`** runs `security-issues --gate`: `FAIL` when a finding at the fail-on level (`PARTITURA_{AIKIDO|HACKLY}_FAIL_ON`, default `high`) is open and not waived, `WARN` below. `/partitura/security` shows them.

<!-- when: view=full -->
| Command (`partitura:`) | What it does |
| --- | --- |
| `security-status` | Scanner, credentials, repository, `hints` |
| `security-issues [--new] [--severity=] [--report] [--gate] [--detail={id}]` | Open findings, `state` `new`/`in_backlog`/`waived`/`false_positive`, `gate.verdict`; `--detail` = brief + fix prompt |
| `security-plan --ids=…` | Groups confirmed ids by kind and fix (a leaked secret never merges) |
| `security-link {ids} --spec=US-XXX` · `--waive --reason=` · `--false-positive --reason=` · `--forget` | Kept in `.partitura/aikido.yaml` / `hackly.yaml` (committed) and told to the scanner; `--local` tells nothing |
| `security-push` · `security-repos [--use=]` · `security-scan [--depth=]` · `security-register` | Unsent decisions · which repository (**ask the user; never choose**) · a new scan · the register for the client |
<!-- end -->

Ids are numbers in Aikido, UUIDs in Hackly. A finding `in_backlog` stops the gate until the scanner no longer reports it. Only the user waives. `aikido-*` commands keep working. Owned by **Lars**. Setup notes: `.partitura/integrations.md` → **Security scanners**.
<!-- end -->

<!-- when: errors=YES -->
### Production errors (`settings.errors` + `settings.errors_provider`) — opt-in, default OFF

Reads the open errors of the running application from **one** tracker and brings each bug into triage. `errors_provider` names it: **boogle** (self-hosted, the default), **sentry**, **bugsnag**, **flare**, **datadog**, **rollbar**, **honeybadger**, **cloudwatch**. Credentials live in `.env.local`: a token that **reads** the tracker, never the key the application reports with.

<!-- when: view=full -->
- **`errors` = `NO`** — **Default.** No tracker is called. `errors_provider` is kept for when it is turned on again. **`/mate-partitura-error`** asks which tracker, Boogle included, and turns the errors on.
<!-- end -->
- **`errors` = `YES`** — **`/mate-partitura-error`** downloads the open errors, has the user confirm them, runs **`errors-plan`** on the codes to fix, and hands **each group** to **`/mate-partitura-triage`**. Writes `{paths.support}/errors.md`. **`/mate-partitura-ship`** names the errors with no decision as a note. `/partitura/errors` shows them.

<!-- when: view=full -->
`settings.boogle` is the name `errors` had when Boogle was the only tracker: `--boogle=YES` is `--errors=YES --errors-provider=boogle`, and the key is kept in step with the two.

| Command | What it does |
| --- | --- |
| `partitura:settings-set --errors=YES --errors-provider=sentry` | Turns the errors on and names the tracker |
| `partitura:errors-status` | Setting, tracker, credentials, project, `remote_resolve`, `hints` |
| `partitura:errors-list [--new] [--kind=error\|outage] [--limit=] [--report]` | The open errors with `state` `new` · `in_backlog` · `ignored`, and `returned` when one came back after its fix |
| `partitura:errors-plan --codes=BUG12,BUG21` | Groups the confirmed codes by domain and place for triage (read-only; outages and packages never merge with app code) |
| `partitura:errors-link {codes} --spec=US-XXX` · `--ignore --reason="…"` · `--forget` | What was decided, kept in `.partitura/boogle.yaml` (committed: class, place in the code, decision) |
| `partitura:errors-resolve {codes}` | **Writes to the tracker:** closes the error there. Only when the fix is released and the user says so; refused where nothing can be closed (CloudWatch, the logs of Datadog) |

The commands are the same for every tracker; `boogle-status`, `boogle-errors`, `boogle-plan`, `boogle-link`, and `boogle-resolve` are their old names and still answer.
<!-- end -->

**Personal data stays in the tracker.** The user, the query string, and the payload of a request are never read into a file, a report, or the chat; an address in a message is masked. Never ask for them. Owned by **Sophia**. The commands are in `/mate-partitura-error`. Setup notes: `.partitura/integrations.md` → **Production errors**.
<!-- end -->

<!-- when: forge=YES -->
### Remote forges (`settings.github` / `gitlab` / `bitbucket` / `azure`) — opt-in, default OFF

Optional remote forge integrations. **Orthogonal to `git_mode`**: when all are OFF, Gitflow push/PR rules behave exactly as before. Enable the forge that matches `origin`. With one ON: probe its status command when unsure, open or update the PR/MR after a push, **always print its URL**, and notify `pr_opened` / `pr_updated` when notifications are ON.

<!-- when: github=YES -->
- **`github`** — `gh` CLI · `partitura:github-status` · `gh pr create/view`.
<!-- end -->
<!-- when: gitlab=YES -->
- **`gitlab`** — `glab` CLI · `partitura:gitlab-status` · `glab mr create/view`.
<!-- end -->
<!-- when: bitbucket=YES -->
- **`bitbucket`** — Bitbucket Cloud REST API (token / app password) · `partitura:bitbucket-status` · create or update the PR via the API.
<!-- end -->
<!-- when: azure=YES -->
- **`azure`** — Azure CLI (`az repos` + `azure-devops` ext) or REST API (PAT) · `partitura:azure-status` · `az repos pr create/show` (or REST).
<!-- end -->

Setup steps: `.partitura/integrations.md`.
<!-- end -->

<!-- when: notifications=YES -->
### Notifications (`settings.notifications` + channels) — opt-in, default OFF

Master switch plus per-channel toggles (`notify_slack`, `notify_discord`, `notify_telegram`). Secrets live only in `.env.local` (`PARTITURA_SLACK_WEBHOOK_URL`, `PARTITURA_DISCORD_WEBHOOK_URL`, `PARTITURA_TELEGRAM_BOT_TOKEN`, `PARTITURA_TELEGRAM_CHAT_ID`).

<!-- when: view=full -->
| Setting | Default | Meaning |
| --- | --- | --- |
| `notifications` | `false` / `NO` | Master switch; OFF → `partitura:notify` no-ops |
| `notify_slack` | `false` / `NO` | Fan-out to Slack webhook when master is ON |
| `notify_discord` | `false` / `NO` | Fan-out to Discord webhook when master is ON |
| `notify_telegram` | `false` / `NO` | Fan-out to Telegram bot when master is ON |
<!-- end -->

**Hard hooks (console):** `task-done` → `task_done`; `spec-approve` → `spec_done`.

**Skill contract:** call `php bin/console partitura:notify --event=… --title=… [--body=…] [--url=…]` for `pr_opened`, `pr_updated`, `spec_review`, `spec_blocked`, `review_changes`, `schedule_drift`, `ship_go`, `ship_nogo`, `security_fail`, and (optionally) `doctor_fail` / `custom`. Never ask for webhook/token values in chat — point at `.partitura/integrations.md`.

Missing channel credentials → skip that channel with a warning; do not fail the workflow.
<!-- end -->
