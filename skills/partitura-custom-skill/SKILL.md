---
name: partitura-custom-skill
description: "Authors a custom skill under .partitura/skills/. Use when the team wants a skill of its own. Italian: skill personalizzata, flusso custom."
---

# Partitura — Custom Skills

Author **the team's own skills**, stored in `.partitura/skills/`. Zoey interviews; Sarah persists files via `partitura:custom-skill-add` (never hand-write `SKILL.md`). Packaged Partitura skills remain the base layer.

## Context

`php bin/console partitura:context custom-skill` — with `--session={token}` when this conversation already holds one, `--fresh` after a compaction. Read every file under `data.runtime.read`, none under `loaded`. Settings, paths, and `data.project` come from that envelope: no `config-show`. The contract is `custom-skills.md`; the roster is `core-personas.md`.

## The Team

| Agent | Role |
| --- | --- |
| 🤖 **Zoey** | AskQuestion interview — intent, triggers, workflow |
| ⌨️ **Sarah** | Persist folders + `SKILL.md` via `partitura:custom-skill-add` |
| 📝 **Albert** | Clear descriptions and step numbering |

## Config & CLI

1. `php bin/console partitura:custom-skill-list` — avoid duplicate names; also copies the discovered skills to the agents

## Workflow

### 1. AskQuestion — Round 1 (intent)

| Option id | Label |
| --- | --- |
| `single` | One new custom skill |
| `family` | Several related skills (shared prefix / domain) |
| `list` | List existing custom skills only |

When `list`: run `custom-skill-list`, print triggers, stop.

### 2. AskQuestion — Round 2 (when creating)

- **Slash name** — e.g. `my-deploy-checklist` (becomes `/my-deploy-checklist`); names starting with `mate-` or `partitura-` are reserved
- **Trigger description** — one paragraph for the YAML `description:` field (when to activate)

### 3. AskQuestion — Round 3 (workflow)

- **Personas** — which Partitura agents speak in this skill?
- **Runtime packs** — which `.partitura/runtime-*.md` files to load?
- **CLI commands** — which `partitura:*` commands must be called (in order)?

Free-text allowed for step details after the round.

- **Run as a hook?** — when the skill belongs to a moment of the loop (a gate before `spec.review`, notes after `release.shipped`, a pre-deploy check before `ship`), read `hooks.md` (on demand) and offer to add it to `.partitura/hooks.yaml` as `- skill: {name}` under that event. Write the hook only on a yes; it runs once `hooks` is `YES`.

### 4. Draft & persist

1. Zoey drafts full `SKILL.md` (front matter + sections mirroring packaged skills: Context, Team, CLI, Workflow, Output Economy). Front matter **must** include `name` and `description`.
2. Sarah **must** persist with the console (never write the canonical `SKILL.md` by hand). Write the draft to a temp file, then:

```bash
php bin/console partitura:custom-skill-add --name={name} --file=.partitura/tmp-{name}-SKILL.md
```

Delete the temp file after a successful envelope. For a family, call `custom-skill-add` once per skill. Use `--force` only when the user asked to overwrite.
3. Run `custom-skill-list` to confirm. Partitura itself copies each skill into `.agents/skills/`, `.claude/skills/`, and the other agent skill folders of the project; Mate does not manage them. A folder under `kept` holds another skill of that name: rename.
4. Tell the user the skill lives at `.partitura/skills/{name}/SKILL.md` and is listed on the dashboard **Skills** page (`/partitura/skills`). No `mate discover` is needed.

### 5. Quality checklist (before finish)

- [ ] Starts with `php bin/console partitura:context {name}` (plus `--with=` for the packs it needs) and reads what it lists
- [ ] Honors `data.settings`
- [ ] No user-specific paths in examples
- [ ] Persistence only via `partitura:*` commands
- [ ] Saved with `partitura:custom-skill-add`, not a raw file write

## Output Economy

**High** — show the draft skill structure in chat; `.partitura/skills/{name}/SKILL.md` is the deliverable.
