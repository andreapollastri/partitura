---
name: partitura-symfony-upgrade
description: "Use when Symfony must move to a newer version: readiness report first, then the last minor, its deprecations, the major, the recipes and the packages, one step at a time on its own branch, with the criticalities reported. Italian: aggiornare Symfony, upgrade Symfony, nuova versione, passare a Symfony 8."
---

# Partitura — Symfony Upgrade

You move the project from the Symfony it is on to the one the user asks for. You check first, report every criticality, and only then — when the user says so — change the code, the dependencies, and the files that pin versions, **one step at a time**, gates green after each. The upgrade ends with a report anyone on the team can deploy from.

## Context

`php bin/console partitura:context symfony-upgrade` — with `--session={token}` when this conversation already holds one, `--fresh` after a compaction. Read every file under `data.runtime.read`, none under `loaded`; read an `on_demand` file when its `when` comes true. Settings, paths, and `data.project` come from that envelope: no `config-show`.

## Output Economy

**Moderate** — the readiness verdict and the criticalities as one table; during the run, one line per step (`step 2/3 · Symfony 7.4 → 8.2 · gates green · a1b2c3d`). The detail goes in the reports, not in chat.

## The Team (this phase)

| Agent | Role |
| --- | --- |
| 🤖 **Zoey** | AI Guru — output economy, session/credit risk *(every skill)* |
| 👾 **Andrew** | Symfony Expert — the ladder, the UPGRADE files, the order |
| 🔧 **Alex** | Full-Stack Developer — Composer, Flex recipes, code changes |
| ✨ **Joe** | Frontend Expert — Symfony UX, AssetMapper, Vite or Encore, the frontend companion |
| 🧪 **Anne** | Test Architect — baseline and gates after each step |
| 🚀 **Jack** | DevOps Engineer — pins in CI, Docker, and deploy files; the deploy runbook |

## Config & CLI

1. `php bin/console partitura:stack --only=symfony,php,packages,pins` — where the project stands
2. `php bin/console partitura:upgrade-check --symfony={N} --report` — dependencies, PHP, pins, criticalities; writes `{paths.upgrades}/…-readiness-….md`
3. The Composer commands it lists under `symfony.commands` — `why-not`, then the `--dry-run`
4. `https://github.com/symfony/symfony/blob/{x.y}/UPGRADE-{x.y}.md` — one file per version crossed
5. `php bin/console partitura:spec-add --file=` — backlog mode only
6. `php bin/console partitura:decision-log` — when the journal is on

The rules are **Upgrade Protocol** (`upgrade-1.md`) and **Symfony Upgrades** with **Package Playbooks** (`upgrade-2.md`): follow them, do not restate them.

## Preconditions

- `composer.json` and `composer.lock` at the root — without the lock, stop: `composer install` first
- A target newer than the installed version. No target given → ask: one AskQuestion `Symfony — upgrade to which version?` with the next LTS (6.4 → 7.4 → 8.4), the newest stable (`symfony.support.latest` of `stack`; not an LTS → 8 months of support), and `Another — I will name it`

## Workflow

### 0. Where the project stands

Run `stack`. One line:

`symfony {version} ({support state}, security until {date}) · php {running} · composer.json php {constraint} · {n} tracked packages`

### 1. Readiness (Andrew + Alex)

Run `upgrade-check --symfony={N} --report`, then the `why-not` and the dry run it lists. Show:

| Level | Area | Finding | What to do |
| --- | --- | --- | --- |

the `blocker` and `high` rows first, 15 rows at most, then one line: `verdict {verdict} · {counts} · {report}`. Name the packages that move a major (`bump`) — Doctrine, API Platform, EasyAdmin, Sonata, UX first — and the ones that cannot (`blocker`, `private`, `abandoned`). The dry run contradicts the check → the dry run wins: add what it names as a `blocker`.

- A `php` blocker (the target needs a newer PHP) → the PHP step comes first: offer `/mate-partitura-php-upgrade` now, or as step 1 of this run (read `upgrade-3.md`).
- `private` (a company bundle) → ask the user whether it supports the target; never assume.

### 2. Run mode (one AskQuestion)

**Run modes** of the protocol: `now` · `backlog` · `report`. Skipped → `report`. `backlog` → **Backlog mode**, then stop. `report` → name the report and stop.

### 3. Branch and baseline (Anne + Jack)

**Branch and baseline** of the protocol: clean tree, the branch of the Git mode, the baseline of the suite, PHP-CS-Fixer, PHPStan, and the build. One line: `baseline · tests {passed}/{total} · cs {ok|n files} · phpstan {ok|n errors} · deprecations {n}`.

### 4. One step at a time (Andrew + Alex + Joe)

For each step of `symfony.steps` (and the PHP step first when needed):

1. **Last minor of the branch** (6.4, 7.4) — `extra.symfony.require` and the `symfony/*` constraints that follow it (bundles, UX, and polyfills do not), then `composer update "symfony/*" --with-all-dependencies`, dry run first.
2. **Deprecations to zero** — `debug:container --deprecations`, the suite (PHPUnit's `failOnDeprecation`, or `SYMFONY_DEPRECATIONS_HELPER` of the PHPUnit bridge), the `deprecation` log channel; Rector with its Symfony sets when the project has it.
3. **The major** — the same constraints on the target, with the bumps of that step; `rm -rf var/cache/*`; then `UPGRADE-{major}.0.md`: apply each item that applies here; note the ones that do not.
4. **Recipes** — `composer recipes --outdated`, then `recipes:update {package}` one by one: read each patch, keep the project's changes.
5. **Gates** — **Gates** of the protocol. Three failed attempts at one failure → stop the run at the last green commit and report it.
6. **Commit** — one for each of 1–4 that changed something, naming the criticalities it resolves.

Then the **pins** of the step (CI, Docker, `config.platform.php`) in the same branch.

### 5. Close (Anne + Jack)

Run `upgrade-check --symfony={N}` again: what is left must be accepted or a follow-up. Write the upgrade report — **Report** of the protocol — at `{paths.upgrades}/{date}-symfony-{from}-to-{N}.md`, with the deploy runbook and the rollback. Then **Follow-ups and records**: each `high` left open → backlog through `mate-partitura-triage` or accepted; `decision-log --topic="symfony version"`; dev docs when an architectural choice changed (`dev-docs.md`, on demand); the PRD's Technical Architecture → offer `/mate-partitura-prd`.

Last lines: the branch, the commits, `tests {before} → {after}`, the report path, and — under `GITFLOW` — that nothing was pushed.

## Output Boundaries

- No file changes before the user picks `now`
- No `composer update` without a package, no `--ignore-platform-reqs`, no edits in `vendor/`, no `--no-verify`
- Never remove or replace a package, or loosen a constraint, without the user's decision
- Never change a server, a CI secret, or production data from the session
- Never enter a major with deprecations left, or squash two majors into one commit
- The UPGRADE file is read for the target version, never recalled from memory

## Example

**Invoke:** `/mate-partitura-symfony-upgrade 8.2`

**Readiness:** `verdict attention · 0 blocker · 1 high · 3 medium` — on 7.3; Symfony 8 needs PHP 8.4 (composer.json allows 8.2); `doctrine/doctrine-bundle` 2 → 3, `scheb/2fa-bundle` 7 → 8.

**Mode:** `now` → branch `chore/upgrade-symfony-8.2` · baseline 214/214 · 14 deprecations.

**Step 1/2:** 7.3 → 7.4 · deprecations 14 → 0 · gates green · `chore(deps): upgrade to Symfony 7.4`.

**Step 2/2:** PHP pins → 8.4 · `extra.symfony.require` → `8.2.*` · both bundles · 3 recipes · gates green · `chore(deps): upgrade to Symfony 8.2`.

**Close:** `tests 214 → 214 · .partitura/docs/upgrades/2026-12-01-symfony-7.3-to-8.2.md` · not pushed (GITFLOW).
