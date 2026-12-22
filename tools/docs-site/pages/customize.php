<?php

return [
    'path' => '/docs/customize/',
    'title' => 'Custom skills & hooks',
    'nav' => 'Custom skills & hooks',
    'description' => 'Extend Partitura with your own slash commands in .partitura/skills/ and attach your team’s commands and skills to the transitions of the loop with workflow hooks.',
    'lead' => 'The packaged skills are the base layer. Your team’s rituals — a pre-deploy gate, a compliance check, client release notes — become skills of your own and hooks on the loop.',
    'og' => ['title' => 'Custom skills & workflow hooks', 'kicker' => 'Docs · Build'],
    'body' => function () { ?>

<h2 id="custom-skills">Custom skills</h2>
<p>Each project can keep its own skills in <code>.partitura/skills/</code> — committed with the code, copied to every agent automatically, built on the same <code>partitura:*</code> commands. Ask for one in plain words:</p>
<?= code('/mate-partitura-custom-skill "A pre-deploy gate we run before every production release:
nothing left in review, doctor healthy, quality green, then GO or NO-GO"', 'text', 'Your agent') ?>
<ol>
  <li><strong>Zoey</strong> interviews you in three rounds: one skill or a family; the slash name and the description the agent routes on; the personas, the rules, and the commands in order.</li>
  <li>She shows the draft <code>SKILL.md</code> — the same shape as a packaged skill.</li>
  <li><strong>Sarah</strong> saves it with one command that validates it, writes it, and mirrors it into <code>.agents/skills/</code> and <code>.claude/skills/</code>.</li>
</ol>
<?= code('---
name: acme-predeploy-gate
description: "Pre-deploy gate before a production release — GO or NO-GO. Use when someone says deploy, go live, or asks whether main is safe to ship."
---

# Acme — Pre-deploy gate

## Context
`php bin/console partitura:context acme-predeploy-gate` — read what `data.runtime.read` lists.

## Workflow
1. `partitura:spec-list --status=REVIEW` and `--status="IN PROGRESS"` — anything listed → NO-GO.
2. `partitura:doctor` — `data.healthy` false → NO-GO.
3. `partitura:quality` — an `E_QUALITY` error → NO-GO.
4. `partitura:metrics` — one scope line; then GO / NO-GO.

Stop at the first NO-GO. Never deploy, push, tag, or merge from this skill.', 'markdown', '.partitura/skills/acme-predeploy-gate/SKILL.md') ?>
<?= code('php bin/console partitura:custom-skill-add --name=acme-predeploy-gate --file=SKILL.md
php bin/console partitura:custom-skill-list   # after git pull: registers the team\'s skills on this machine', 'bash') ?>
<p>A custom skill never replaces one it did not write: a name that starts with <code>partitura-</code> or <code>mate-</code> is refused. Remove one from the dashboard <strong>File manager</strong>, which removes its mirrors too.</p>

<h2 id="workflow-hooks">Workflow hooks</h2>
<p>A story always moves through the same transitions — planned, started, task done, review, approved or sent back, released, shipped. <strong>Hooks</strong> attach your commands and skills to those moments, in <code>.partitura/hooks.yaml</code>, committed so the team shares them:</p>
<?= code('hooks:
  task.done:
    before:
      - name: Tests
        run: php bin/console test --compact
        timeout: 900
  spec.review:
    before:
      - name: Static analysis
        run: vendor/bin/phpstan analyse --no-progress
      - skill: acme-a11y-check
  spec.approved:
    after:
      - name: Deploy to staging
        run: curl -fsS -X POST "$FORGE_STAGING_DEPLOY_URL"
  ship:
    before:
      - skill: acme-predeploy-gate', 'yaml', '.partitura/hooks.yaml') ?>
<?= table(['Event', 'Fired by', 'Event', 'Fired by'], [
    ['<code>prd.written</code>', '<code>prd-write</code>', '<code>spec.review</code>', '<code>spec-review</code>'],
    ['<code>spec.added</code>', '<code>spec-add</code>', '<code>spec.approved</code>', '<code>spec-approve</code>'],
    ['<code>spec.planned</code>', '<code>spec-plan</code>', '<code>spec.changes_requested</code>', '<code>spec-request-changes</code>'],
    ['<code>spec.started</code>', '<code>spec-start</code>', '<code>release.shipped</code>', '<code>release-ship</code>'],
    ['<code>task.done</code>', '<code>task-done</code>', '<code>ship</code>', '<code>/mate-partitura-ship</code>'],
]) ?>
<ul>
  <li><strong><code>before</code></strong> runs after the command’s own checks and before anything is written; if it fails, the transition is refused and nothing changes (<code>blocking: false</code> only warns). <strong><code>after</code></strong> runs once the state is written, and only reports.</li>
  <li><strong><code>run:</code></strong> is run by Partitura from the project root, with the event in <code>PARTITURA_HOOK_*</code> variables and as JSON on stdin. <strong><code>skill:</code></strong> is run by the agent, which reports it before the transition goes through.</li>
  <li><strong>Gates an agent cannot skip.</strong> An instruction in a prompt can be forgotten; a hook runs inside the command.</li>
  <li><strong>Nothing runs until you say so.</strong> Install writes every example commented out, and <code>hooks</code> is off. A file with errors is a closed gate. Hooks run from the console only — never from the dashboard, the API, or MCP.</li>
</ul>
<?= code('php bin/console partitura:settings-set --hooks=YES
php bin/console partitura:hook-list
php bin/console partitura:hook-run task.done --phase=before --spec=US-001 --task=TASK-01 --dry-run', 'bash') ?>
<?php },
];
