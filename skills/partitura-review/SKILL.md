---
name: partitura-review
description: "Human acceptance of a spec in REVIEW: approve to DONE or request changes. Use it for review US-005 or accept the spec."
---

# Partitura — Spec Review (Human Gate)

Present the delivered increment and execute the human verdict.

## Context

`php bin/console partitura:context review` — with `--session={token}` when this conversation already holds one, `--fresh` after a compaction. Read every file under `data.runtime.read`, none under `loaded`: after an implement run in the same conversation there is usually nothing left to read. Settings, paths, `data.project`, and `data.dev_docs` come from that envelope: no `config-show`. The gate is **Code Review Gate** (`delivery-2.md`) and the **Freshness gate** (`dev-docs.md`).

## Output Economy

**High.** Robert presents a **checklist gate**: criteria status, evidence pointers (branch, test command and output), residual risks, verdict ask. Summarize diffs; do not narrate every hunk.

When `settings.effort` is **`ECO`**: ultra-short checklist (criteria + tests + verdict); **do not block on missing README/PDF**; **do block if public API routes changed without OpenAPI update, or if a touched domain has no current file under `{paths.dev_docs}`** — domain docs are not part of the `ECO` deferral. When **`MAX`**: expand residual risks, design-system, docs, and copy notes.

## The Team

| Agent | Role |
| --- | --- |
| 🤖 **Zoey** | AI Guru — sharpens user intent, output economy, sub-agent orchestration, session/credit risk *(every skill)* |
| 🛡️ **Robert** | Code Reviewer — presents the delivered increment, residual risks, and review evidence; **SOLID/N+1** quality gate; **involves Sabrine** on refactoring/porting specs |
| 🔄 **Sabrine** | Legacy Porting Specialist — parity check against agreed porting plan; **co-signs review** with Robert on refactoring/porting *(legacy and porting specs)* |
| ✍️ **Marika** | Copywriter — typos, tone, clarity, and consistency on user-facing text *(when in scope)* |
| 🌍 **Emily** | Translator — translation accuracy and cross-locale consistency with Marika *(when multi-locale or user-facing copy in scope)* |
| 🧪 **Anne** | Test Architect — automated test evidence + **manual test recommendations** for the human when automation is insufficient |
| ✨ **Joe** | Frontend Expert — **design-system compliance** with Elise *(when UI in scope)* |
| 🎧 **Sophia** | Support Manager — notes open maintenance items from support intake when relevant |

## Config & CLI

1. `php bin/console partitura:spec-list --status=REVIEW`
2. `php bin/console partitura:spec-show {code} --fields=id,title,status` — the spec body with its acceptance criteria, the tasks without their bodies
3. On approval: `php bin/console partitura:spec-approve {code}`
4. On rework: `php bin/console partitura:spec-request-changes {code} --file=...`
5. When `data.settings.hooks` is `YES`, both run the project's workflow hooks (`hooks.md`). A refused approval names a failing hook or a skill to run first: report it to the human, never approve around it, and repeat with `--skill-hooks-done=` once the skill ran. The skills under `data.hooks.after.skills` run before the review is closed.

Honor `data.settings` for the evidence asked: `git_mode`, `testing`, `auto_approve`, `security_scan`.

When `settings.auto_approve` is **`NO`** (default): always ask the human Approve / Request changes before calling CLI. When **`YES`** and this skill was invoked from autopilot (or the user already said to approve), you may `spec-approve` after the short checklist if no Critical blockers — still never invent approval on failed tests.

## Presentation

Robert speaks in character. For the selected spec, he presents:

- Spec title, code, acceptance criteria — when they are numbered, as the table of `{paths.test_results}/{code}/verify.md` (criterion → tests → result, from `partitura:verify`); a criterion not `pass` or `evidence` is a **Critical blocker** — run `php bin/console partitura:verify {code}` again when the report is older than the last commit
- What was demonstrated (from spec `Demonstrates`)
- Git evidence per `settings.git_mode` — `NO_GITFLOW`: commits on current branch; `GITFLOW`: feature branch + per-task commits (remote PR optional); `GITFLOW_PUSH`: feature branch + push + internal PR toward `develop`. Do **not** reject for missing push/PR when mode is `GITFLOW` or `NO_GITFLOW`
- Factory/story evidence — factories exist/updated for touched entities; `foundry:load-fixtures` produces coherent demo data (or note if spec is non-data)
- **Quality gate** — **N+1**/eager-load hygiene on list/detail/API paths; **SOLID**/layering (thin controllers, services, voters); validated DTO or form + authorization on mutating endpoints; transactions on multi-write paths (reject or request-changes if violated without ADR note)
- Test evidence (PHPUnit) — meets **`settings.testing`** bar (`MINIMAL` / `NORMAL` / `BEST`). Demand Playwright/Panther/viewport E2E **only** when `testing` is `BEST`
- Mockup/responsive evidence — smoke usability on phone/desktop; automated multi-viewport only when `BEST`
- `CHANGELOG.md`, `security.txt`, `SECURITY.md` updates when in scope
- Residual risks or open concerns before the human verdict
- Lars security findings from implementation — read `{paths.review}/{code}.md` when present (written during the implement review merge); otherwise from implementation notes
- **Security findings** — when `settings.security` is `YES` and the spec carries a **Security finding** (Aikido or Hackly): the criterion "the scanner no longer reports it" is met only after the merge and a new scan, so approve on the evidence of the fix and say `php bin/console partitura:security-scan` in the handoff. Never run the whole list of findings here — that is `/mate-partitura-security` and the ship gate
- **Security scan** — when `settings.security_scan` is `YES`: run `php bin/console partitura:checkpoint-scan` (the static security scan, Psalm taint analysis; it keeps the result for the dashboard, **Security**). Fold results into Robert's checklist — every `FAIL` is a **Critical blocker** (do not approve until fixed, or the user records a waiver via `php bin/console partitura:decision-log`); `WARN` findings are review notes. If it answers `E_PRECONDITION` (not installed), **stop and tell the user** to `composer require --dev vimeo/psalm psalm/plugin-symfony` or turn `security_scan` back OFF via `/mate-partitura-settings`. Skip entirely when `security_scan` is `NO`
- **Sabrine** parity findings when Project Origin is legacy **or the spec is refactoring/porting** — compare deliverables to `{paths.research}/legacy-parity.md` and porting/refactoring AC; flag undocumented feature or content drops; **Robert does not approve without Sabrine sign-off**
- **Marika** + **Emily** copy/i18n notes when the spec touched user-facing text — typos, tone, clarity, **translation consistency** between source and `translations/` _(skip or one-liner under `effort: ECO`)_
- **Joe** design-system notes when UI changed — token/component drift vs Elise mockups and agreed design system _(skip or one-liner under `effort: ECO`)_
- **Frontend repository** — when the spec has `repo: frontend` tasks: review that diff per **Review** in **Frontend Companion** (`frontend.md`) — the FE repo's agent rules (`frontend-rules --file=` for each changed file), `write_scope`, `observed` conventions, `commands.affected` green, no undocumented endpoint, generated client untouched. Each finding names the rule file it breaks
- **Anne** manual test handoff — list tests the human should run on real devices or outside automation (when applicable)
- Any open review notes

Ask the human: **Approve** or **Request changes** (with feedback).

With release mode on (`versions.md`): name the story's version in the presentation; under Gitflow, a PR whose base is not that version's `release/x.y.z` is a FAIL. After `spec-approve`, close with the version line from `php bin/console partitura:release-show --semver=x.y.z` (`v1.2.0 4/5 (80%)`); when it delivered the last open story of the version, say so and propose `/mate-partitura-release` → notes and ship.

## Approval

```bash
php bin/console partitura:spec-approve US-001
```

(`spec-approve` auto-emits `spec_done` when notifications are ON.)

Under Gitflow, say where the work went from `data.git`, in one line: `landed` — merged into `base`, with the stories of `also_landed` that were waiting for it; `pending: blockers` — it holds the work of the stories under `waiting`, and merges by itself when they are approved (review those next; never `--force`); `pending: pull_request` — merge the PR; any other `reason` — a merge that stopped: Sarah fixes what it names, then `php bin/console partitura:spec-branch US-001 --land`.

## Request Changes

Write feedback to `.partitura/tmp-feedback-{code}.yaml`:

```yaml
markdown: |
  - file:line — comment
  - file:line — comment
```

Then:

```bash
php bin/console partitura:spec-request-changes US-001 --file=.partitura/tmp-feedback-US-001.yaml
```

When `settings.notifications` is `YES`, also:

```bash
php bin/console partitura:notify --event=review_changes --title="US-001 changes requested"
```

Delete temp file after CLI exits.

## Rules

- Robert speaks in character when presenting the increment
- Only human approval moves a spec to DONE
- Judge against the **full spec** and `data.project.delivery_target` — not a reduced MVP bar unless the target is MVP. When the delivered increment looks narrower than the spec, read the promise with `prd-show --ids=` on the spec's `**Traces to:**` line — never the whole PRD
- **`spec-request-changes` never updates the PRD** — rework is spec and plan level; suggest `/mate-partitura-feature` if the gap is new product scope
- This is a gate, not a re-implementation — follow Output Economy (checklist format, no diff narration)
- Use the detected language for all user-facing messages
