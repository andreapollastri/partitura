<?php

use Partitura\Service\ConfigService;
use Partitura\Service\FileManagerService;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Docs') ?>

<?php $this->push('styles') ?>
<style>
    .docs-page {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    .docs-panel { padding: 20px 18px; }

    @media (min-width: 640px) {
        .docs-panel { padding: 26px 28px; }
    }

    .docs-panel h2 {
        margin: 0 0 6px;
        font-size: 1.15rem;
    }

    .docs-panel h3 {
        margin: 26px 0 10px;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .docs-panel .sub { margin: 0 0 18px; max-width: 80ch; }

    .flow-steps {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 210px), 1fr));
        gap: 10px;
        margin: 0;
        counter-reset: step;
    }

    .flow-step {
        padding: 14px 16px;
        border: 1px solid var(--border);
        border-radius: var(--radius-md);
        background: var(--muted);
    }

    .flow-step strong {
        display: block;
        margin-bottom: 4px;
        font-size: 0.88rem;
        font-weight: 600;
    }

    .flow-steps.is-ordered .flow-step strong::before {
        counter-increment: step;
        content: counter(step, decimal-leading-zero);
        margin-right: 8px;
        color: var(--primary);
        font-family: var(--font-mono);
        font-size: 0.72rem;
    }

    .flow-step span {
        color: var(--muted-foreground);
        font-size: 0.8rem;
        line-height: 1.5;
    }

    .flow-step code { font-size: 0.74rem; }

    .branch-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 8px;
    }

    .branch-list li {
        padding: 12px 14px;
        border: 1px solid var(--border);
        border-radius: var(--radius-md);
        color: var(--foreground);
        font-size: 0.875rem;
        line-height: 1.5;
    }

    .branch-list li strong { color: var(--foreground); font-weight: 600; }

    .branch-list li.is-on {
        border-color: color-mix(in srgb, var(--primary) 40%, var(--border));
        background: var(--secondary);
    }

    .branch-list li.is-on::after {
        content: 'Active';
        float: right;
        margin-left: 10px;
        color: var(--primary);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .branch-list code { font-size: 0.78rem; }

    .skills-table,
    .personas-table {
        width: 100%;
        min-width: 620px;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .personas-table { min-width: 460px; }

    .skills-table th,
    .skills-table td,
    .personas-table th,
    .personas-table td {
        padding: 11px 12px;
        border-top: 1px solid var(--border);
        text-align: left;
        vertical-align: top;
    }

    .skills-table th,
    .personas-table th {
        border-top: 0;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .skills-table td:first-child,
    .personas-table td:first-child { white-space: nowrap; }

    .skills-table code,
    .personas-table code { font-size: 0.78rem; }

    .skill-optional {
        display: inline-block;
        margin-left: 4px;
        color: var(--muted-foreground);
        font-size: 0.74rem;
    }

    .folder-list {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr));
        gap: 10px;
    }

    .folder-list a {
        display: block;
        padding: 14px 16px;
        border: 1px solid var(--border);
        border-radius: var(--radius-md);
        background: var(--muted);
        color: inherit;
        text-decoration: none;
    }

    .folder-list a:hover { border-color: var(--primary); }
    .folder-list code { font-size: 0.78rem; }

    .folder-list span {
        display: block;
        margin-top: 6px;
        color: var(--muted-foreground);
        font-size: 0.8rem;
        line-height: 1.45;
    }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $s = $settings ?? [];
        $isYes = fn (mixed $value): bool => $value === 'YES' || $value === true;
?>

    <div class="docs-page">
        <header class="page-head" style="margin-bottom: 4px;">
            <div>
                <h2>How Partitura works</h2>
                <p class="sub">Partitura turns your AI agent into a spec-driven product squad. Its skills orchestrate the conversation; <code>php bin/console partitura:*</code> persists artifacts; <code>.partitura/</code> in the repo is the source of truth between sessions.</p>
            </div>
        </header>

        <section class="card docs-panel">
            <h3 style="margin-top: 0;">Core delivery loop</h3>
            <div class="flow-steps is-ordered">
                <div class="flow-step"><strong>Discovery</strong><span><code>/mate-partitura-inception</code> or <code>/mate-partitura-adopt</code> → PRD</span></div>
                <div class="flow-step"><strong>Backlog</strong><span><code>/mate-partitura-spec</code> → user stories</span></div>
                <div class="flow-step"><strong>Plan</strong><span><code>/mate-partitura-plan</code> → tasks + tests</span></div>
                <div class="flow-step"><strong>Design</strong><span><code>/mate-partitura-design</code> → mockups — gallery at <a href="<?= $this->e($this->url('partitura.dashboard.design')) ?>">/partitura/design</a></span></div>
                <div class="flow-step"><strong>Implement</strong><span><code>/mate-partitura-implement</code> → code + commits</span></div>
                <div class="flow-step"><strong>Review</strong><span><code>/mate-partitura-review</code> → DONE or rework</span></div>
                <div class="flow-step"><strong>Ship</strong><span><code>/mate-partitura-ship</code> → deploy (optional)</span></div>
            </div>

            <h3>Side paths</h3>
            <div class="flow-steps">
                <div class="flow-step"><strong>Feature</strong><span><code>/mate-partitura-feature</code> — new enhancement on brownfield</span></div>
                <div class="flow-step"><strong>Bug</strong><span><code>/mate-partitura-bug</code> — triage + fix spec; reads the logs of the application every time, with the secrets redacted. <?php if (App::hasRoute('partitura.dashboard.logs') && App::get(ConfigService::class)->logViewerBrowsable()): ?> The same entries are on <a href="<?= $this->e($this->url('partitura.dashboard.logs')) ?>">Logs</a> <?php endif ?></span></div>
                <div class="flow-step"><strong>Triage</strong><span><code>/mate-partitura-triage</code> — bug or feature? classifies the request and hands off</span></div>
                <div class="flow-step"><strong>Security</strong><span><code>/mate-partitura-security</code> — you choose Aikido or Hackly, then confirm the findings, group them by fix, and hand each group to triage</span></div>
                <div class="flow-step"><strong>Production errors</strong><span><code>/mate-partitura-error</code> — asks which tracker to read (Boogle, Sentry, …) when none is set, downloads the open errors, has you confirm them, groups them by place, hands each group to triage</span></div>
                <div class="flow-step"><strong>Vulnerable dependencies</strong><span><code>/mate-partitura-vendor-check</code> — checks every package (Composer, frontend, companion) against OSV.dev, has you confirm each one, then updates it, hands it to triage, or waives it; <a href="<?= $this->e($this->url('partitura.dashboard.sbom')) ?>">SBOM</a></span></div>
                <div class="flow-step"><strong>Upgrades</strong><span><code>/mate-partitura-symfony-upgrade</code>, <code>/mate-partitura-php-upgrade</code>, <code>/mate-partitura-db-upgrade</code> — readiness report and criticalities first, then one step at a time on its own branch; versions and support windows on <a href="<?= $this->e($this->url('partitura.dashboard.about')) ?>">About</a></span></div>
                <div class="flow-step"><strong>PRD revision</strong><span><code>/mate-partitura-prd</code> — change the PRD when it is neither: sharpen, re-scope, re-decide, upgrade</span></div>
                <div class="flow-step"><strong>Autopilot</strong><span><code>/mate-partitura-autopilot</code> — one spec at a time; plan and implement in a fresh worker when effort is not ECO</span></div>
                <div class="flow-step"><strong>Settings</strong><span><code>/mate-partitura-settings</code> → <code>config.yaml</code></span></div>
            </div>
        </section>

        <section class="card docs-panel">
            <h2>Flow branches by project settings</h2>
            <p class="sub">Every skill reads <code>data.settings</code> from <code>partitura:context</code> before acting. Highlights below reflect your current <code>.partitura/config.yaml</code> (ON settings marked).</p>

            <ul class="branch-list">
                <li class="<?= $this->classes(['is-on' => ($s['effort'] ?? 'STANDARD') === 'ECO']) ?>">
                    <strong>Effort = ECO</strong> — save tokens: no sub-agents, Lucille disabled automatically, lighter docs, skip deep/E2E. Re-enable Lucille with <code>--lucille=YES</code> without leaving ECO.
                </li>
                <li class="<?= $this->classes(['is-on' => ($s['effort'] ?? 'STANDARD') === 'MAX']) ?>">
                    <strong>Effort = MAX</strong> — deep mode on every flow: richer persona rounds, optional sub-agents, expanded plans and reviews.
                </li>
                <li class="<?= $this->classes(['is-on' => ($s['backlog'] ?? 'STANDARD') === 'LEAN']) ?>">
                    <strong>Backlog = LEAN</strong> — fewest specs: one per end-to-end journey; technical seams stay plan tasks.
                </li>
                <li class="<?= $this->classes(['is-on' => ($s['backlog'] ?? 'STANDARD') === 'GRANULAR']) ?>">
                    <strong>Backlog = GRANULAR</strong> — fine-grained specs for parallel teams or one-PR-per-spec workflows.
                </li>
                <li class="<?= $this->classes(['is-on' => ($s['git_mode'] ?? 'GITFLOW') === 'GITFLOW_PUSH']) ?>">
                    <strong>Git mode = GITFLOW_PUSH</strong> — push and open/update PRs toward develop after each task (only this mode auto-pushes).
                </li>
                <li class="<?= $this->classes(['is-on' => ($s['git_mode'] ?? 'GITFLOW') === 'NO_GITFLOW']) ?>">
                    <strong>Git mode = NO_GITFLOW</strong> — stay on current branch; commits only, no feature-branch ceremony.
                </li>
                <li class="<?= $this->classes(['is-on' => ($s['testing'] ?? 'NORMAL') === 'BEST']) ?>">
                    <strong>Testing = BEST</strong> — E2E (Playwright/Dusk), viewport matrix, axe, Lighthouse when applicable.
                </li>
                <li class="<?= $this->classes(['is-on' => in_array($s['account'] ?? 'NONE', ['FREELANCE', 'COMPANY'], true)]) ?>">
                    <strong>Account = <?= $this->e($s['account'] ?? 'NONE') ?></strong> — Economics quotes on <a href="<?= $this->e($this->url('partitura.dashboard.economics')) ?>">/partitura/economics</a> (freelance or company tax). Calibrate with <code>/mate-partitura-economics</code>.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['auto_approve'] ?? 'NO')]) ?>">
                    <strong>Auto approve = YES</strong> — autopilot may mark specs DONE from REVIEW without human Approve.
                </li>
                <li class="<?= $this->classes(['is-on' => ! $isYes($s['lucille'] ?? 'YES')]) ?>">
                    <strong>Lucille = NO</strong> — no usage-log, no deadline interviews; historical ledger stays readable.
                </li>
                <li class="<?= $this->classes(['is-on' => ! $isYes($s['decision_log'] ?? 'YES')]) ?>">
                    <strong>Decision log = NO</strong> — skip <code>partitura:decision-log</code> and regression checks.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['code_history'] ?? 'NO')]) ?>">
                    <strong>Code history = YES</strong> — after each <code>task-done</code>, append file+line touchpoints to <code>.partitura/code-history.yaml</code>.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['release_mode'] ?? 'NO')]) ?>">
                    <strong>Release mode = YES</strong> — semver ledger in <code>releases.yaml</code>, and every story targets a version: the <a href="<?= $this->e($this->url('partitura.dashboard.versions')) ?>">Versions</a> page, the version scope of the Board, the Plan, and the Forecast, and skills that name the version they work in. Gitflow cuts <code>release/x.y.z</code>, opens feature branches from it, and ships with <code>release-ship</code> once the open stories of the version are settled.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['project_docs'] ?? 'NO')]) ?>">
                    <strong>Project docs = YES</strong> — Albert maintains a living handbook in <code>.partitura/docs/handbook/</code>, after material changes.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['hooks'] ?? 'NO')]) ?>">
                    <strong>Hooks = YES</strong> — the commands and skills of <code>.partitura/hooks.yaml</code> run on the transitions: a <code>before</code> hook that fails blocks <code>spec-start</code>, <code>task-done</code>, <code>spec-review</code>, <code>spec-approve</code>, …; an <code>after</code> hook is reported.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['security_scan'] ?? 'NO')]) ?>">
                    <strong>Security scan = YES</strong> — <code>/mate-partitura-review</code> and <code>/mate-partitura-ship</code> run <code>partitura:checkpoint-scan</code>; FAIL findings block until fixed or waived. The last scan is on <a href="<?= $this->e($this->url('partitura.dashboard.security.checkpoint')) ?>">Security → Static scan</a>.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['security'] ?? $s['aikido'] ?? 'NO')]) ?>">
                    <strong>Security = YES</strong> — <code>/mate-partitura-security</code> hands the findings of the scanner named in <code>security_provider</code> (Aikido, or Hackly with the domains linked to the repository) to triage; <code>/mate-partitura-ship</code> stops on the ones that are open and not waived; <a href="<?= $this->e($this->url('partitura.dashboard.security')) ?>">Security</a> shows them.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['errors'] ?? $s['boogle'] ?? 'NO')]) ?>">
                    <strong>Errors = YES</strong> — <code>/mate-partitura-error</code> reads the tracker named in <code>errors_provider</code> (Boogle, Sentry, Bugsnag, Flare, Datadog, Rollbar, Honeybadger, CloudWatch), has you confirm the bugs, runs <code>errors-plan</code>, and hands each group to triage; <code>/partitura/errors</code> shows them.
                </li>
                <li class="<?= $this->classes(['is-on' => $isYes($s['notifications'] ?? 'NO')]) ?>">
                    <strong>Notifications = YES</strong> — Slack/Discord/Telegram fan-out when channels are configured in <code>.env.local</code>.
                </li>
            </ul>
        </section>

        <section class="card docs-panel">
            <h2>Skills &amp; outputs</h2>
            <p class="sub">Invoke skills as slash commands in the agent: Symfony AI Mate installs them. Each skill opens with <code>partitura:context</code>: the runtime files it needs, compiled for these settings, once per conversation.</p>

            <div class="table-wrap">
            <table class="skills-table">
                <thead>
                    <tr>
                        <th>Skill</th>
                        <th>Primary output</th>
                        <th>Lead personas</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td><code>/mate-partitura-inception</code></td><td><code>.partitura/docs/PRD.md</code>, choices snapshot</td><td>💎 Mark · 🧭 Jennifer · 🤖 Zoey</td></tr>
                    <tr><td><code>/mate-partitura-adopt</code></td><td>Reverse-engineered PRD + codebase analysis</td><td>💎 Mark · 🔎 Tom · 🔄 Sabrine</td></tr>
                    <tr><td><code>/mate-partitura-spec</code></td><td><code>backlog.yaml</code>, <code>specs/US-XXX.yaml</code></td><td>💎 Mark · 🔎 Tom</td></tr>
                    <tr><td><code>/mate-partitura-feature</code></td><td>New user story + optional PRD FR</td><td>💎 Mark · 🔎 Tom</td></tr>
                    <tr><td><code>/mate-partitura-bug</code></td><td>Fix spec, support intake</td><td>🎧 Sophia · 🔎 Tom · 🧪 Anne</td></tr>
                    <tr><td><code>/mate-partitura-prd</code></td><td>Revised PRD + revision history row, backlog impact by spec status</td><td>💎 Mark · 🔎 Tom · 🗄️ Mike</td></tr>
                    <tr><td><code>/mate-partitura-triage</code></td><td>Verdict (bug or feature) + handoff to <code>/mate-partitura-bug</code> or <code>/mate-partitura-feature</code></td><td>🎧 Sophia · 💎 Mark · 🔎 Tom</td></tr>
                    <tr><td><code>/mate-partitura-plan</code></td><td><code>plans/US-XXX-plan.yaml</code></td><td>📐 John · 🧪 Anne · 🗄️ Mike</td></tr>
                    <tr><td><code>/mate-partitura-design</code> <span class="skill-optional">optional</span></td><td><code>mockups/{spec}/</code>, gallery <a href="<?= $this->e($this->url('partitura.dashboard.design')) ?>">/partitura/design</a></td><td>🎨 Elise · ✨ Joe</td></tr>
                    <tr><td><code>/mate-partitura-implement</code></td><td>Code, tests, atomic commits per git_mode, developer domain docs in <code>.partitura/docs/devs/</code></td><td>🔧 Alex · 👾 Andrew · ⌨️ Sarah · 📝 Albert</td></tr>
                    <tr><td><code>/mate-partitura-review</code></td><td>DONE or rework feedback</td><td>🛡️ Robert · 🧪 Anne · 🔐 Lars</td></tr>
                    <tr><td><code>/mate-partitura-ship</code> <span class="skill-optional">optional</span></td><td>Security gate + deploy + launch checks</td><td>🚀 Jack · 🔐 Lars · ⚖️ Violet</td></tr>
                    <tr><td><code>/mate-partitura-release</code> <span class="skill-optional">when release_mode</span></td><td><code>releases.yaml</code>, the version of each story, progress and release notes per version, release branches</td><td>⌨️ Sarah · 🚀 Jack · 💎 Mark</td></tr>
                    <tr><td><code>/mate-partitura-project-docs</code> <span class="skill-optional">when project_docs</span></td><td>Handbook in <code>.partitura/docs/handbook/</code></td><td>📝 Albert</td></tr>
                    <tr><td><code>/mate-partitura-settings</code></td><td><code>config.yaml</code> settings</td><td>🤖 Zoey · 💎 Mark · 🚀 Jack · 🔐 Lars · 💰 Aurora</td></tr>
                    <tr><td><code>/mate-partitura-economics</code> <span class="skill-optional">when account ≠ NONE</span></td><td>Client quote, tax, payback, SaaS ARR — <a href="<?= $this->e($this->url('partitura.dashboard.economics')) ?>">Economics</a></td><td>💰 Aurora · 📒 Lucille</td></tr>
                    <tr><td><code>/mate-partitura-usage</code></td><td>Ledger query and Markdown report — token charts on <a href="<?= $this->e($this->url('partitura.dashboard.usage')) ?>">Usage</a>, schedule and Gantt on <a href="<?= $this->e($this->url('partitura.dashboard.plan')) ?>">Plan</a></td><td>📒 Lucille · 🤖 Zoey</td></tr>
                    <tr><td><code>/mate-partitura-schedule</code></td><td>Re-plan: order, estimates, epic deadlines, and milestones against the forecast on <a href="<?= $this->e($this->url('partitura.dashboard.plan')) ?>">Plan</a>, with a dry run first</td><td>📒 Lucille · 💎 Mark · 📐 John</td></tr>
                    <tr><td><code>/mate-partitura-autopilot</code></td><td>Batch implement → review loop</td><td>🔧 Alex · 🛡️ Robert · 🤖 Zoey</td></tr>
                    <tr><td><code>/mate-partitura-frontend-companion</code></td><td>Link the external FE repo or monorepo (path in <code>.env.local</code>, target projects), follow its agent rules, hand off to its team</td><td>✨ Joe · 🔗 Matt</td></tr>
                    <tr><td><code>/mate-partitura-security</code></td><td>You associate Aikido or Hackly, confirm the findings, and hand each group to <code>/mate-partitura-triage</code>. The same <code>security-*</code> commands for both: <code>security-plan</code> groups, the report is <code>docs/security/security-report.md</code>, decisions stay in <code>aikido.yaml</code> or <code>hackly.yaml</code> and are told to the scanner, <code>security-register</code> writes the register for the client</td><td>🔐 Lars · 🎧 Sophia · 🔗 Matt</td></tr>
                    <tr><td><code>/mate-partitura-error</code></td><td>Choose the tracker, confirm bugs, <code>errors-plan</code> groups by place, handoff to <code>/mate-partitura-triage</code>; report in <code>docs/support/errors.md</code>, decisions in <code>boogle.yaml</code></td><td>🎧 Sophia · 🧪 Anne · 🔗 Matt</td></tr>
                    <tr><td><code>/mate-partitura-vendor-check</code></td><td><code>vendor-audit</code> against OSV.dev, confirm package by package, update now or handoff to <code>/mate-partitura-triage</code> or waive; report in <code>docs/security/vendor-audit.md</code>, decisions in <code>vendor-audit.yaml</code>, SBOM in Markdown and CycloneDX — <a href="<?= $this->e($this->url('partitura.dashboard.sbom')) ?>">SBOM</a></td><td>🔐 Lars · 🎧 Sophia · 🔧 Alex</td></tr>
                    <tr><td><code>/mate-partitura-symfony-upgrade</code></td><td>Readiness report (<code>upgrade-check --symfony=</code>), then one major at a time: dependencies, the upgrade guide, recipes, EasyAdmin, Sonata, API Platform, UX; upgrade report in <code>docs/upgrades/</code></td><td>👾 Andrew · 🔧 Alex · ✨ Joe · 🧪 Anne</td></tr>
                    <tr><td><code>/mate-partitura-php-upgrade</code></td><td>Readiness report (<code>upgrade-check --php=</code>), the suite on the target PHP, dependencies, deprecated code, every pin (Docker, CI, Upsun), the server runbook</td><td>👾 Andrew · ⌨️ Sarah · 🚀 Jack</td></tr>
                    <tr><td><code>/mate-partitura-db-upgrade</code></td><td>Readiness report (<code>upgrade-check --db=</code>), portable SQL and configuration, a local rehearsal on the target engine, the data and cutover runbook</td><td>🗄️ Mike · 🔄 Sabrine · 🚀 Jack</td></tr>
                    <tr><td><code>/mate-partitura-tracker</code></td><td>Linear/Jira/… mirror in <code>tracker.yaml</code></td><td>🔗 Matt · 💎 Mark</td></tr>
                    <tr><td><code>/mate-partitura-backstage</code></td><td>Backstage catalog + TechDocs</td><td>📝 Albert · 🚀 Jack</td></tr>
                    <tr><td><code>/mate-partitura-custom-skill</code></td><td>User skill under <code>.partitura/skills/</code> — listed on the <a href="<?= $this->e($this->url('partitura.dashboard.skills')) ?>">Skills</a> page</td><td>🤖 Zoey · ⌨️ Sarah</td></tr>
                </tbody>
            </table>
            </div>
        </section>

        <?php if (App::hasRoute('partitura.dashboard.files.browse') && App::get(ConfigService::class)->fileManagerBrowsable()): ?>
            <section class="card docs-panel">
                <h2>Material folders</h2>
                <p class="sub">What you hand the skills before they start. Drop files in from the <a href="<?= $this->e($this->url('partitura.dashboard.files')) ?>">File manager</a> or straight into the repository.</p>

                <div class="folder-list">
                    <?php foreach (App::get(FileManagerService::class)->roots() as $folder): ?>
                        <a href="<?= $this->e($this->url('partitura.dashboard.files.browse', ['root' => $folder['key']])) ?>">
                            <code><?= $this->e($folder['path']) ?></code>
                            <span><?= $this->e($folder['description']) ?></span>
                        </a>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <section class="card docs-panel">
            <h2>Personas</h2>
            <p class="sub">When an agent speaks in chat, it uses <code>icon + name</code> (e.g. 💎 Mark). Zoey and Lucille are cross-cutting on every skill when enabled.</p>

            <div class="table-wrap">
            <table class="personas-table">
                <thead>
                    <tr><th>Persona</th><th>Role</th></tr>
                </thead>
                <tbody>
                    <tr><td>💎 Mark</td><td>Product Manager — scope, MoSCoW, backlog granularity, PRD edits, comments toggle</td></tr>
                    <tr><td>🔎 Tom</td><td>Requirements Analyst — acceptance criteria, edge cases, FR traceability</td></tr>
                    <tr><td>📐 John</td><td>Architect — SOLID, APIs, queues, multi-tenancy</td></tr>
                    <tr><td>🔧 Alex</td><td>Full-Stack Developer — implementation, factories, per-task commits</td></tr>
                    <tr><td>🧪 Anne</td><td>Test Architect — Pest/PHPUnit depth per <code>settings.testing</code></td></tr>
                    <tr><td>🛡️ Robert</td><td>Code Reviewer — quality gate, plan adherence, Git hygiene</td></tr>
                    <tr><td>🚀 Jack</td><td>DevOps — git_mode, CI/CD, deploy platform, forge integrations</td></tr>
                    <tr><td>⌨️ Sarah</td><td>CLI &amp; Git expert — conflicts, release branches, forge CLIs, pipeline scripts</td></tr>
                    <tr><td>🔐 Lars</td><td>Security — OWASP, dashboard sign-in and roles, the API token, the static scan gate, the findings of Aikido or Hackly and their waivers</td></tr>
                    <tr><td>🎨 Elise · ✨ Joe</td><td>UX &amp; Frontend — design systems, mockups, responsive/WCAG UI</td></tr>
                    <tr><td>📝 Albert</td><td>Tech Writer — OpenAPI, diagrams, the handbook when enabled</td></tr>
                    <tr><td>📒 Lucille</td><td>Project tracking — token/hour ledger on Usage, deadlines and Gantt on Plan (default ON)</td></tr>
                    <tr><td>🤖 Zoey</td><td>AI Guru — prompt sharpening, output economy, sub-agent orchestration (every skill)</td></tr>
                    <tr><td>🔄 Sabrine</td><td>Legacy porting — brownfield inventory, parity checks</td></tr>
                    <tr><td>🗄️ Mike</td><td>Database — schema, migrations, search, data architecture</td></tr>
                    <tr><td>🔗 Matt</td><td>Integrations — OAuth, webhooks, tracker sync, notifications</td></tr>
                    <tr><td>🎧 Sophia</td><td>Support — post-ship bug intake and triage</td></tr>
                    <tr><td>💰 Aurora</td><td>FinOps — Account mode, Economics quotes, country tax, SaaS ARR</td></tr>
                    <tr><td>⚖️ Violet · 📈 Emma</td><td>Legal/privacy and SEO &amp; performance — mainly ship/discovery gates</td></tr>
                </tbody>
            </table>
            </div>
        </section>
    </div>
<?php $this->stop() ?>
