# Partitura Runtime — Custom Skills

Phase pack for **`mate-partitura-custom-skill`**.

## Storage _(Zoey + Sarah)_

Skills the team writes live under **`.partitura/skills/{skill-name}/SKILL.md`** (path key `paths.custom_skills`). The folder is created on `partitura:install` with a `.gitkeep`. Each folder is one skill; the file follows the same front-matter contract as packaged Partitura skills:

```yaml
---
name: my-custom-flow
description: When to trigger this skill — be explicit, agents route on it.
---
```

List (and auto-register) discovered skills: `php bin/console partitura:custom-skill-list`.

Persist a new skill: `php bin/console partitura:custom-skill-add --name=… --content=…` (or `--file=`). Sarah **never** writes `SKILL.md` by hand. The command saves under `.partitura/skills/` and copies the folder itself into **`.agents/skills/`** and **`.claude/skills/`**, plus any other agent skill directory the project has (`.cursor/skills/`, …). Mate is not involved: names that start with `mate-` or `partitura-` are taken.

Custom skills extend Partitura's base layer — they **never replace** core workflow commands; they call `php bin/console partitura:*` for persistence exactly like packaged skills.

The dashboard **Skills** page (`/partitura/skills`) lists every custom skill with its slash trigger and the YAML `description` (what it does).

## Authoring flow _(Zoey interviews; Sarah persists via CLI)_

`/mate-partitura-custom-skill` runs an AskQuestion-driven interview (max 3 per round):

1. **Intent** — one custom skill or a **family** of related skills?
2. **Trigger** — slash command name + natural-language description (the `description` field).
3. **Workflow** — numbered steps, personas involved, which runtime packs to load, which CLI commands to call.
4. **Persistence** — new artifacts (if any) must use existing `.partitura/` paths or propose a new path key via `/mate-partitura-settings` — never ad-hoc files outside the workspace contract.

Zoey drafts the `SKILL.md` body; Sarah saves it with `partitura:custom-skill-add`. Registration is automatic.

## ON / OFF

Custom skills are **always available** once written — there is no global toggle. Remove a skill by deleting `.partitura/skills/{name}/` **and** its copies in `.agents/skills/{name}/`, `.claude/skills/{name}/`, and any other agent skill folder it went to (`.cursor/skills/`, …). Registration (`custom-skill-add`, `custom-skill-list`, `partitura:update`, the Skills page) only adds and refreshes copies — it never deletes one. The dashboard **File manager** (`/partitura/files/skills`) is the one place that removes them: deleting a skill there also deletes the mirrors whose `SKILL.md` still matches it, and names any copy it left because it differed. Packaged Partitura skills remain the default workflow; custom skills are opt-in via their slash command.

## Quality bar

- Reuse persona names from **Agent Persona** (`runtime-core-personas.md`), or from `config-show --only=personas` → `data.personas`.
- Honor `data.settings` (effort, git_mode, release_mode, …) like any packaged skill.
- Start every custom skill with `php bin/console partitura:context {its name}` and have it read what `data.runtime.read` lists. A skill that needs more than the core names the packs: `--with=delivery-1,dev-docs`, or a whole group such as `--with=delivery`. Tell it to pass `--session` on later calls, like the packaged skills do.
- Never embed user-specific absolute paths — use env vars per **Environment paths** (Project Settings).
