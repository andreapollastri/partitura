# Fernway — the demo behind the dashboard screenshots

Every picture in `docs/img/dashboard/` is taken on **Fernway**, a fictional class-booking app for independent
gyms, built here from nothing and replayed through the **real** `php bin/console partitura:*` commands of this
repository. Nothing on a picture is drawn by hand: the backlog, the plans, the releases, the git history, the
logs, the mail, the messages, the dumps, and the static security scan are what the bundle and the app wrote.
Rebuild it whenever the dashboard changes, and the docs and the README keep pictures that agree with each other
and with their captions.

Three things are scripted, and are said here so that no caption claims more:

- **the agent of the Agent page** is a stand-in (`bin/fernway-agent`), so its pictures need no account and come
  out the same twice — see [The agent](#the-agent);
- **the findings of Hackly** come from a stub of its API (`php/hackly-stub.php`);
- **last night's self-update** (the Updates page) is written by `bin/finish.sh`: Fernway links this repository,
  and there is nothing to download. For the first release of a series the version it comes from does not exist
  (`1.0.0-RC2` before `1.0.0`).

This folder is left out of the Composer archive (`.gitattributes`: `/tools/`).

## The story

- **The product** — a PRD (`story/PRD.md`), 16 stories in 5 epics (`story/backlog.py`), 76 story points,
  55 planned tasks. Releases **0.1.0** *internal demo* (merged and tagged), **0.2.0** *beta for 10 studios* (in
  progress, due 16 October), **0.3.0** *public launch* (6 November).
- **The board** — 3 TODO (10 SP), 2 PLANNED (6 SP), 2 IN PROGRESS (8 SP), 1 REVIEW (US-006, 5 SP), 8 DONE
  (47 SP), each DONE with the merge commit of its pull request. US-005 was sent back once.
- **The stories** — numbered EARS criteria with `verify:` and `traces:`, wireframes for the screens of US-002,
  US-004, US-005, US-006, and US-008, Mermaid sequences for US-005, US-006, and US-010, an architecture for
  US-006 and US-010, open questions on US-014 and US-015 (and one answered on US-011 with `spec-answer`). Every
  story that reached review was verified first: JUnit reports from `backlog.junit()` through
  `partitura:verify --junit=`, and an evidence file for each benchmark or manual criterion.
- **The people** — Maya Chen, Luca Moretti, Sam Okafor (developers), Priya Raman (product owner), all
  `@fernway.example`. On the staging dashboard: `maya` admin, `luca` and `sam` dev, `priya` pm, `erin` ext
  (a beta studio owner). Passwords are `fernway-demo-<name>`: demo values, not secrets.
- **Five weeks of Gitflow** — `main`, `develop`, `release/0.1.0` (tag `v0.1.0`), `release/0.2.0`, a feature
  branch per story, pull requests merged by Priya (`Merge pull request #48 from fernway/…`).
  `feature/US-007-…` is pushed, `feature/US-008-…` (checked out) is on Sam's machine only. The remote reads
  `git@github.com:fernway/fernway.git`; pushes go to a bare repository beside the app.
- **The app** — `fernway/`: a Symfony 8.2 application staged task by task (entities, repositories, services,
  messages and handlers, mails, controllers, scheduled tasks, 9 migrations, tests). Its own checks pass on the
  full source: PHPUnit, PHPStan at level 6, PHP-CS-Fixer. `fernway/.versions/` holds the earlier version of a
  file that grows feature by feature, so every branch boots.
- **A weekend of traffic** — `bin/traffic.py` books, cancels, checks in, joins waitlists, and hits a full class
  through the app's own routes, then runs `messenger:consume`: the log, the 25 mails, the 5 dumps, the messages
  waiting and delayed, and the 2 failed Stripe messages are the app's. Members are Faker `en_GB` names at
  `@members.example`.
- **One real security finding** — the search of the front desk (US-008, still in progress,
  `src/Controller/CheckInController.php`) writes the name a visitor sends into SQL. It is there on purpose:
  `partitura:checkpoint-scan` finds it, and the static scan has something to show. Do not copy that file.
- **Settings** — Gitflow, release mode, sprints, public roadmap, code history, Lucille, decision journal,
  `COMPANY` account (UK limited company, £49 a month, AI at the typical level, the saving shared), Hackly as the
  security scanner; Linear, Sentry, Context7, and Partitura itself as MCP servers of Claude Code, Cursor, and
  VS Code; two passkeys for Maya, an authenticator for Luca and Priya; nightly self-updates on.
- **The agent** — on Sam's machine: Claude Code signed in as `sam@fernway.example` on a Max plan, Cursor
  installed and not signed in, Codex not installed. One turn: `/mate-partitura-plan US-015`.

### The agent

The Agent page (`/partitura/agent`) drives the command line installed on the machine. Fernway's is
`bin/fernway-agent`: it speaks the headless protocol of Claude Code — stream-json on stdin and stdout, a
permission and a question as control requests — and knows one turn by heart, the plan of US-015.

- **What is real** — the page, its runner (`partitura:agent-run`), the cards, the rule of *Always allow*; and
  the commands of the turn, which are Partitura's own, run on Fernway: `spec-show`, `spec-answer` with the
  option picked on the page, `validate-plan`, `spec-plan`. Their output is what they printed, and the story
  really ends PLANNED.
- **What is written in the script** — the words of the agent, the options of its question, the plan it writes,
  and the cost and the tokens the turn reports. No model is asked anything.
- **The state** — the turn changes the backlog (2 TODO, 3 PLANNED), so `bin/agent.sh` keeps a copy of
  `.partitura/` at the end of the build and `bin/agent-reset.sh` puts it back: `agent.mjs` calls it before
  and after (`--keep` leaves the turn there, to look at).
- **A real agent instead** — remove the `PARTITURA_AGENT_*_BIN` lines `bin/agent.sh` wrote in
  `fernway/.env.local`, and the page finds the `claude`, `cursor-agent`, or `codex` of your machine. The
  pictures then show your account — look before you publish.

### Dates

The story is written for the week of **Monday 12 October 2026**: inception on Monday 7 September, the last
commits on Friday 9 October, the traffic over the weekend. The Plan, the Roadmap, and the Forecast read "today"
from PHP's own clock. So `bin/history.py` **moves every date by whole weeks** to the week you build in — the
names of the migrations included — and the pictures look the same. Captions that name a date (*due 16 October*)
need the same shift, or build with `DEMO_KEEP_DATES=1` and accept that "today" on the Plan is the real one. The
mockups and the wireframes keep "12 October": they are drawings of the product, not of the day.

What reads Symfony's clock or Carbon uses the story's: `DEMO_NOW` for a command, `X-Demo-Now` on a request of the
traffic (`php/StoryRuntime.php`). What PHP stamps with its own clock is put back by the kit: the kept mail and
dumps and the messages (`bin/retime.py`, `bin/traffic.py`), the `updated_at` of `choices.yaml`, the mtime of the
log and of the workspace files (`bin/finish.sh`).

## Build and shoot

Needs: PHP 8.4+ with `pdo_sqlite`, Composer and the network for the packages, Python 3 (standard library only),
Node 22+ (global `WebSocket`), Chrome, git, rsync, lsof; ffmpeg and Playwright for the Agent page.
OSV.dev is asked once for the SBOM: without it the build goes on, and the SBOM page says *Not checked yet* — build
where `api.osv.dev` answers before you take `sbom`. About two minutes to build, three to shoot.

```bash
FONTS=tools/docs-site/assets/fonts
tools/docs-demo/bin/build.sh "$TMPDIR/fernway-demo"            # never inside the repository
tools/docs-demo/bin/serve-all.sh "$TMPDIR/fernway-demo"        # 8861 local · 8862 staging · 8863 Hackly stub
node tools/docs-demo/shots.mjs tools/docs-demo/shots.json /tmp/shots --login=maya:fernway-demo-maya --fonts=$FONTS --demo="$TMPDIR/fernway-demo"
node tools/docs-demo/agent.mjs /tmp/shots --fonts=$FONTS --demo="$TMPDIR/fernway-demo"       # the Agent page: agent*.webp
tools/docs-demo/bin/stop.sh "$TMPDIR/fernway-demo"
```

- `COMPOSER_BIN="php /path/to/composer.phar"` names another Composer.
- `--chrome=` is the browser. `agent.mjs` finds Playwright with `--playwright=/path/to/node_modules/playwright`, or in
  `NODE_PATH`. Run it after `shots.mjs`, not while it runs.
- With no network in the browser pass `--mermaid=` a local `mermaid.min.js` (`npm pack mermaid@11`) and
  `--handwriting=$FONTS/Caveat.woff2`: the diagrams load both from jsDelivr otherwise.
- `shots.mjs … --only=board,plan` takes some of them again.
- `--demo=` is also how the pictures do not show where you built: the folder of the app reads `/var/www/fernway`
  on them (the crontab line of Updates, the output of a command in the chat).

Then `tools/docs-site/media.mjs --shots=/tmp/shots` puts them in `docs/` (see `tools/docs-site/README.md`).

Look at every picture before running `media.mjs` (same names). `shots.mjs` prints, per job, the HTTP status of the
page, sideways scroll, console errors, and failed requests. Pick other ports with
`serve-all.sh <dir> <local> <staging> <hackly>` and `shots.mjs --local=… --staging=…` if those are taken; the
Hackly port must match the one `finish.sh` wrote in `.env.local`.

| Step | What it does |
| --- | --- |
| `bin/setup-app.sh <dir>` | The app in `<dir>/fernway`: `composer install` on `fernway/composer.json`, the files the recipes write, this repository as a path repository; and `<dir>/work` with the prepend file, the router of `php -S`, and Composer's home |
| `bin/fw <dir> <command>` | `php bin/console …` on that app, on the clock of the story |
| `bin/history.py <dir>` | Five weeks of work: settings, PRD, choices, decisions, specs, releases, milestones, sprints, economics, plans, task commits, verifications, reviews, merges, the ship of 0.1.0, an answered question, usage ledger, roadmap wording |
| `bin/seed.sh <dir>` | Migrations in batches, the rows (`php/SeedCommand.php`), the traffic, the retime, the anonymization map |
| `bin/finish.sh <dir>` | Dashboard users and the passkeys of Maya, the API token, the MCP servers, the static scan, the last self-update, the OSV.dev check, Hackly's address, file times |
| `bin/agent.sh <dir>` | The Agent page: the stand-in command lines in `work/agents/`, their paths in `.env.local`, and the copy of `.partitura/` a turn starts from |
| `bin/agent-reset.sh <dir>` | Fernway as the turn of the agent found it (`--save`: keep it as it is now) |
| `bin/fernway-agent` | The stand-in: Claude Code's headless protocol and the turn that plans US-015; Cursor, not signed in. `work/agents/pace` is how fast it types |
| `bin/lock.py` | The Partitura entry of `composer.lock` as a project that installed it from Packagist has it |
| `agent.mjs` | Playwright through one turn of the Agent page, a picture at each stop, in the format of `shots.mjs` |
| `shots.mjs` + `shots.json` | Headless Chrome over CDP: 1440×900 at 1.5 (2160×1350 WebP), 1440×1000 for Plan and Spec, 390×844 at 2 for phones, dark by emulated media. Chrome asks for `fernway.test` / `staging.fernway.test` and the kit answers from the local servers with that Host, so the links the dashboard draws read `fernway.test`. Staging jobs sign in once through the form |
| `php/hackly-stub.php` | A Hackly instance for the Security page: the API shapes of `HacklyClient` and `tests/Feature/HacklyTest.php`, Fernway's findings, no CVE ids |

`php/` holds the kit-only classes (`FernwayDemo\…`): the clock, and for the seed and the traffic a kernel with the
time of the log lines, the sign-in of the members (`X-Demo-Member`), and a Stripe that answers 401. None of it is
in the app's git history or on its pages.

## Traps met on the way

- `.partitura/` is committed on the release lines, never in feature commits, and is the one source of truth:
  every branch switch saves and restores it, or git swaps in the snapshot of the branch. Save it again after
  `release-ship`, which checks out `main` and `develop` itself.
- `release-add --status=in_progress` cuts the branch at once: add as planned, then `release-cut --no-checkout`.
  `release-feature --no-checkout`, then checkout yourself (a dirty tree blocks its checkout).
- After `spec-request-changes` the spec is TODO: re-plan (`spec-plan`) before `spec-start`.
- `schedule-set` adds a milestone; to mark one done use `schedule-apply` with its `id`.
- The traffic needs classes still on unmerged branches (the waitlist of US-006): `seed.sh` copies the full
  source over the working tree for the run and puts the branch back. The waitlist migration therefore shows
  **Ran · file gone** on the Migrations tab — what a developer switching branches really sees.
- The kernel the Symfony 8.2 recipe writes names the environments it accepts (`getAllowedEnvs()`): `staging` has
  to be added there as well as in `config/bundles.php`, or the staging server answers 500.
- The kit swaps `APP_RUNTIME` in a file loaded with `auto_prepend_file`. That file must not load
  `vendor/autoload.php`: `autoload_runtime.php` returns early when it is already loaded, and nothing runs.
- `php -S` leaves the environment out of `$_SERVER`, where Symfony looks for it, and writes output unbuffered (a
  `dump()` breaks the headers): `work/router.php` does both.
- `bin/fw` runs with `APP_DEBUG=0`, so the container is not compiled again at every switch of branch; `seed.sh`
  deletes `var/cache` when the branch is back, or the pages would boot on the container of the full source.
- `vimeo/psalm` is held at `~7.46.0`: with 7.48.0, `psalm/plugin-symfony` 5.18.1 stops the scan on every class that
  extends `AbstractController` (*Call to private AssignmentMapVisitor::__construct()*). Let it go when the plugin
  has a release that follows.
- Partitura leaves a `.lock` beside a file of the workspace it wrote; the app ignores them (`bin/setup-app.sh`), or
  the Git page is full of them.
- The browser asks for `/favicon.ico` on the public roadmap, the one page that names no icon. The 404 would be the
  last line of the log on the Logs page: `shots.mjs` answers it itself.
- A session cookie copied from curl into Chrome does not authenticate; signing in through the form does.
- An `<option>` is never visible to Playwright: wait for the picks of the Agent page with `state: 'attached'`.
- Chrome on Linux captures the surface, not the emulated page: `Page.captureScreenshot` through Playwright comes out
  at scale 1, so `agent.mjs` takes Playwright's own screenshot instead.
- A sandboxed frame (the message on the Mail page) runs in a process of its own, which does not follow the emulated
  scale: it is drawn over two thirds of its width. `shots.mjs` starts Chrome without `IsolateSandboxedIframes`.
- As root (a container) Chrome starts only with `--no-sandbox`: the scripts add it there, and only there.
