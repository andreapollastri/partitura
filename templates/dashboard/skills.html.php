<?php

use Partitura\Service\AgentGuidelineService;
use Partitura\Service\ConfigService;
use Partitura\Service\SkillLibraryService;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Skills') ?>

<?php $this->push('styles') ?>
<style>
    .skills-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }

    @media (min-width: 640px) {
        .skills-grid { grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); }
    }

    .skills-page { display: flex; flex-direction: column; gap: 26px; }
    .skills-page .page-head { margin-bottom: 0; }

    .skills-group { display: flex; flex-direction: column; gap: 14px; }
    .skills-group > header h3 { margin: 0 0 4px; font-size: 1.08rem; }
    .skills-group > header p { margin: 0; color: var(--muted-foreground); font-size: 0.86rem; max-width: 80ch; }

    .skills-find { max-width: 420px; }

    /* the whole card leads to the skill */
    .skill-card {
        display: flex;
        flex-direction: column;
        gap: 12px;
        padding: 18px 20px;
        color: inherit;
        text-decoration: none;
        transition: border-color 0.14s ease, box-shadow 0.14s ease, transform 0.14s ease;
    }

    .skill-card:hover {
        border-color: color-mix(in srgb, var(--primary) 55%, var(--border));
        box-shadow: 0 8px 22px color-mix(in srgb, var(--foreground) 9%, transparent);
        text-decoration: none;
        transform: translateY(-1px);
    }

    .skill-card[hidden] { display: none; }

    .skill-card .read {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        color: var(--primary);
        font-family: var(--font-sans);
        font-weight: 600;
        white-space: nowrap;
    }

    .skill-card .read .icon { width: 15px; height: 15px; }

    .skill-card .about {
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 4;
        line-clamp: 4;
        overflow: hidden;
    }

    .skills-none { padding: 28px 20px; text-align: center; color: var(--muted-foreground); }
    .skills-none[hidden] { display: none; }

    .skill-card-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }

    .skill-card h3 {
        margin: 0 0 4px;
        font-size: 1rem;
    }

    .skill-card .trigger {
        padding: 0;
        background: transparent;
        color: var(--primary);
        font-size: 0.82rem;
        font-weight: 600;
    }

    .skill-card .about {
        margin: 0;
        color: var(--foreground);
        font-size: 0.875rem;
        line-height: 1.55;
    }

    .skill-card .meta {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-top: auto;
        padding-top: 12px;
        border-top: 1px solid var(--border);
        color: var(--muted-foreground);
        font-size: 0.75rem;
    }

    .skill-card .path {
        font-family: var(--font-mono);
        overflow-wrap: anywhere;
    }

    .skill-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 650;
        white-space: nowrap;
        --tone: var(--status-todo);
        background: color-mix(in srgb, var(--tone) 15%, transparent);
        color: color-mix(in srgb, var(--tone) 54%, var(--foreground));
    }

    .skill-chip::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 999px;
        background: var(--tone);
    }

    .skill-chip.registered { --tone: var(--status-done); }
    .skill-chip.pending { --tone: var(--status-progress); }
    .skill-chip.package { --tone: var(--violet); }
    .skill-chip.symfony { --tone: var(--primary); }
    .skill-chip.hand { --tone: var(--status-progress); }

    /* who has the skill, under what it does */
    .skill-card .agents-line {
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0;
        color: var(--muted-foreground);
        font-size: 0.78rem;
        line-height: 1.4;
    }

    .dot { flex: none; width: 7px; height: 7px; border-radius: 999px; background: var(--input); }
    .dot.on { background: var(--ok-fill); }
    .dot.warn { background: var(--warn-fill); }

    /* what the project is set up with, before the skills */
    .skills-setup { padding: 16px 20px; }
    .skills-setup h3 { margin: 0 0 10px; font-size: 0.75rem; font-weight: 650;color: var(--muted-foreground); }
    .skills-setup ul { display: flex; flex-wrap: wrap; gap: 8px 10px; margin: 0; padding: 0; list-style: none; }

    .skills-setup li {
        display: inline-flex;
        align-items: baseline;
        gap: 8px;
        padding: 6px 12px;
        border: 1px solid var(--border);
        border-radius: 999px;
        background: var(--muted);
        font-size: 0.82rem;
    }

    .skills-setup li b { font-weight: 600; }
    .skills-setup li code { padding: 0; background: transparent; color: var(--muted-foreground); font-size: 0.76rem; }
    .skills-setup li small { color: var(--muted-foreground); font-variant-numeric: tabular-nums; }
    .skills-setup .hint { margin: 10px 0 0; }

    /* a file the agents are told from */
    .guide-card .file { font-family: var(--font-mono); font-size: 0.95rem; overflow-wrap: anywhere; }
    .guide-card .parts { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $library = SkillLibraryService::class;
        $guides = AgentGuidelineService::class;

        $custom = is_array($skills ?? null) ? $skills : [];
        $shipped = is_array($packaged ?? null) ? $packaged : [];
        $written = is_array($project ?? null) ? $project : [];
        $brought = is_array($packages ?? null) ? $packages : [];
        $builtIn = is_array($symfony ?? null) ? $symfony : [];
        $loose = is_array($agent ?? null) ? $agent : [];
        $folders = is_array($agents ?? null) ? $agents : [];
        $told = is_array($guidelines ?? null) ? $guidelines : [];
        $state = is_array($mate ?? null) ? $mate : ['installed' => false, 'initialized' => false, 'version' => null, 'invocation' => 'vendor/bin/mate'];

        $showAgents = $folders !== [];
        $total = count($custom) + count($shipped) + count($written) + count($brought) + count($builtIn) + count($loose);
        $kilobytes = fn (int $bytes): string => rtrim(rtrim(number_format($bytes / 1024, 1, '.', ','), '0'), '.').' KB';
        $count = fn (int $number, string $one, string $many): string => number_format($number).' '.($number === 1 ? $one : $many);

        $authors = [
            $guides::MATE => ['Mate', 'symfony'],
            $guides::PARTITURA => ['Partitura', ''],
            $guides::PACKAGE => ['Package', 'package'],
            $guides::HAND => ['By hand', 'hand'],
        ];
?>

    <div class="skills-page">
        <header class="page-head">
            <div>
                <h2>Skills</h2>
                <p class="sub">The slash commands the agents of this project can run, whoever brought them: the project, Partitura, another package, Symfony. And what the agents are told before any request. Click a skill to read it.</p>
            </div>
            <?php if (App::hasRoute('partitura.dashboard.files.browse') && App::get(ConfigService::class)->fileManagerBrowsable()): ?>
                <div class="page-actions">
                    <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.files.browse', ['root' => 'skills'])) ?>"><?= $this->icon('folder') ?>Browse files</a>
                </div>
            <?php endif ?>
        </header>

        <section class="card skills-setup" aria-labelledby="skills-setup-title">
            <h3 id="skills-setup-title">Who reads them here</h3>
            <?php if ($folders === []): ?>
                <p class="hint" style="margin: 0;">No agent has a folder of skills in this project yet. <code>php bin/console partitura:install</code> has Symfony AI Mate install them.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($folders as $folder): ?>
                        <li><b><?= $this->e($folder['agent']) ?></b> <code><?= $this->e($folder['folder']) ?>/</code> <small><?= $this->e($count($folder['skills'], 'skill', 'skills')) ?></small></li>
                    <?php endforeach ?>
                </ul>
                <p class="hint"><?= $this->e($count($total, 'skill', 'skills')) ?> on this page. An agent runs a skill when its folder is in the folder of that agent. Symfony AI Mate<?= $this->e($state['version'] !== null ? ' '.$state['version'] : '') ?> puts there the skills of every package, at each <code><?= $this->e($state['invocation']) ?> discover</code>.<?= $this->e($state['initialized'] ? '' : ' It is not set up in this project yet: php bin/console partitura:install does it.') ?></p>
            <?php endif ?>
        </section>

        <label class="field skills-find">
            Find a skill
            <input type="search" id="skills-filter" placeholder="Name, package, or a word of what it does…" autocomplete="off">
        </label>

        <section class="skills-group" aria-labelledby="skills-custom-title">
            <header>
                <h3 id="skills-custom-title">Custom skills</h3>
                <p>The ones the team writes, in <code>.partitura/skills/</code>. Make one with <code>/mate-partitura-custom-skill</code>: Partitura keeps it there and copies it to the agents, under the name you gave it.</p>
            </header>

            <?php if ($custom === []): ?>
                <div class="card empty">
                    <p>No custom skills yet. Run <code>/mate-partitura-custom-skill</code> to write one: it is saved under <code>.partitura/skills/{name}/SKILL.md</code>.</p>
                </div>
            <?php else: ?>
                <div class="skills-grid">
                    <?php foreach ($custom as $skill): ?>
                        <?= $this->include('dashboard/partials/skill-card', ['skill' => $skill, 'showAgents' => $showAgents], get_defined_vars()) ?>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
        </section>

        <?php if ($shipped !== []): ?>
            <section class="skills-group" aria-labelledby="skills-packaged-title">
                <header>
                    <h3 id="skills-packaged-title">Packaged with Partitura</h3>
                    <p><?= $this->e(count($shipped)) ?> skills that come with the package and are updated with it. Mate puts <code>mate-</code> before their name when it installs them. To change one, <code><?= $this->e($state['invocation']) ?> skills:override partitura-plan</code> gives you a copy that is yours.</p>
                </header>
                <div class="skills-grid">
                    <?php foreach ($shipped as $skill): ?>
                        <?= $this->include('dashboard/partials/skill-card', ['skill' => $skill, 'showAgents' => $showAgents], get_defined_vars()) ?>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <?php if ($written !== []): ?>
            <section class="skills-group" aria-labelledby="skills-project-title">
                <header>
                    <h3 id="skills-project-title">Declared by the project</h3>
                    <p><?= $this->e($count(count($written), 'skill', 'skills')) ?> in the folders <code>composer.json</code> names under <code>extra.ai-mate.skills</code>, outside Partitura. Mate installs them as it does those of a package.</p>
                </header>
                <div class="skills-grid">
                    <?php foreach ($written as $skill): ?>
                        <?= $this->include('dashboard/partials/skill-card', ['skill' => $skill, 'showAgents' => $showAgents], get_defined_vars()) ?>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <?php if ($brought !== []): ?>
            <section class="skills-group" aria-labelledby="skills-packages-title">
                <header>
                    <h3 id="skills-packages-title">From other packages</h3>
                    <p><?= $this->e($count(count($brought), 'skill', 'skills')) ?> from <?= $this->e($count(count(array_unique(array_column($brought, 'source'))), 'package', 'packages')) ?> installed in the project that have something for an agent, and say so to Mate.</p>
                </header>
                <div class="skills-grid">
                    <?php foreach ($brought as $skill): ?>
                        <?= $this->include('dashboard/partials/skill-card', ['skill' => $skill, 'showAgents' => $showAgents], get_defined_vars()) ?>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <?php if ($builtIn !== []): ?>
            <section class="skills-group" aria-labelledby="skills-symfony-title">
                <header>
                    <h3 id="skills-symfony-title">From Symfony</h3>
                    <p><?= $this->e($count(count($builtIn), 'skill', 'skills')) ?> of Mate and of the extensions Symfony maintains for it: the profiler, the service container, the logs.</p>
                </header>
                <div class="skills-grid">
                    <?php foreach ($builtIn as $skill): ?>
                        <?= $this->include('dashboard/partials/skill-card', ['skill' => $skill, 'showAgents' => $showAgents], get_defined_vars()) ?>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <?php if ($loose !== []): ?>
            <section class="skills-group" aria-labelledby="skills-agent-title">
                <header>
                    <h3 id="skills-agent-title">Only in the folder of an agent</h3>
                    <p><?= $this->e($count(count($loose), 'skill', 'skills')) ?> no package and no folder of the project accounts for: added by hand, or by a tool Partitura does not know. Only the agent whose folder it is in can run it.</p>
                </header>
                <div class="skills-grid">
                    <?php foreach ($loose as $skill): ?>
                        <?= $this->include('dashboard/partials/skill-card', ['skill' => $skill, 'showAgents' => $showAgents], get_defined_vars()) ?>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <p class="card skills-none" id="skills-none" hidden>No skill matches. Try part of its name, or a word of what it does.</p>

        <section class="skills-group" aria-labelledby="skills-told-title" data-always>
            <header>
                <h3 id="skills-told-title">What the agents are told</h3>
                <p>A skill runs when it is called. These files are read before any request: the instructions Mate collects from every package, and what was written by hand around them. Click a file to read it, one part for each author.</p>
            </header>
            <?php if ($told === []): ?>
                <div class="card empty">
                    <p>No file of this kind in the project: no <code>AGENTS.md</code>, no <code>CLAUDE.md</code>. <code>php bin/console partitura:install</code> has Mate write them.</p>
                </div>
            <?php else: ?>
                <div class="skills-grid">
                    <?php foreach ($told as $file): ?>
                        <a class="card skill-card guide-card" href="<?= $this->e($this->url('partitura.dashboard.skills.guideline', $file['id'])) ?>">
                            <div class="skill-card-head">
                                <div>
                                    <h3 class="file"><?= $this->e($file['file']) ?></h3>
                                </div>
                                <?php if ($file['managed']): ?>
                                    <span class="skill-chip symfony">Written by Mate</span>
                                <?php else: ?>
                                    <span class="skill-chip hand">By hand</span>
                                <?php endif ?>
                            </div>
                            <p class="about">Read by <?= $this->e($file['reader']) ?>.</p>
                            <?php if ($file['origins'] !== []): ?>
                                <ul class="parts">
                                    <?php foreach ($authors as $origin => [$label, $tone]): ?>
                                        <?php if (($file['origins'][$origin] ?? 0) > 0): ?>
                                            <li><span class="skill-chip <?= $this->e($tone) ?>"><?= $this->e($file['origins'][$origin]) ?> <?= $this->e($label) ?></span></li>
                                        <?php endif ?>
                                    <?php endforeach ?>
                                </ul>
                            <?php endif ?>
                            <div class="meta">
                                <span><?= $this->e(number_format($file['lines'])) ?> lines · <?= $this->e($kilobytes($file['bytes'])) ?></span>
                                <span class="read">Read <?= $this->icon('chevron') ?></span>
                            </div>
                        </a>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
        </section>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        const filter = document.getElementById('skills-filter');
        const none = document.getElementById('skills-none');

        if (!filter) {
            return;
        }

        const cards = [...document.querySelectorAll('.skill-card[data-find]')];
        const groups = [...document.querySelectorAll('.skills-group:not([data-always])')];
        const folded = [...document.querySelectorAll('[data-more]')];

        filter.addEventListener('input', () => {
            const words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;

            cards.forEach((card) => {
                const text = card.dataset.find || '';
                const ok = words.every((word) => text.includes(word));

                card.hidden = !ok;

                if (ok) {
                    shown += 1;
                }
            });

            // A group with nothing left steps aside, unless it is the empty
            // state of the custom skills and nothing is being searched.
            groups.forEach((group) => {
                const has = group.querySelector('[data-find]:not([hidden])') !== null;

                group.hidden = words.length > 0 && !has;
            });

            // What is folded opens when the search finds something in it.
            folded.forEach((list) => {
                const has = list.querySelector('li:not([hidden])') !== null;

                list.hidden = words.length > 0 && !has;

                if (words.length > 0 && has) {
                    list.open = true;
                }
            });

            if (none) {
                none.hidden = shown > 0 || words.length === 0;
            }
        });
    })();
</script>
<?php $this->endPush() ?>
