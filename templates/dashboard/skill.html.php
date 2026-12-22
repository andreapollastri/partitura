<?php

use Carbon\Carbon;
use Partitura\Service\ConfigService;
use Partitura\Service\FileManagerService;
use Partitura\Service\SkillLibraryService;
use Partitura\Support\App;
use Partitura\Support\Collection;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', ($skill['title'] ?? $skill['name']).' — Skills') ?>

<?php $this->push('styles') ?>
<style>
    .skill-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px 16px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: var(--muted-foreground);
        font-size: 0.86rem;
        font-weight: 500;
        text-decoration: none;
    }

    .back-link:hover { color: var(--primary); text-decoration: none; }
    .back-link .icon { width: 15px; height: 15px; }

    .skill-head { padding: 20px 18px; margin-bottom: 18px; }

    @media (min-width: 640px) {
        .skill-head { padding: 24px 28px; }
    }

    .skill-head h2 { margin: 0 0 6px; font-size: 1.5rem; letter-spacing: -0.022em; overflow-wrap: anywhere; }

    .skill-head .trigger {
        padding: 0;
        background: transparent;
        color: var(--primary);
        font-size: 0.95rem;
        font-weight: 600;
    }

    .skill-head .about {
        margin: 14px 0 0;
        color: var(--foreground);
        font-size: 0.98rem;
        line-height: 1.6;
        max-width: 84ch;
    }

    .skill-facts {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 22px;
        margin: 16px 0 0;
        padding: 14px 0 0;
        border-top: 1px solid var(--border);
        list-style: none;
        color: var(--muted-foreground);
        font-size: 0.8rem;
    }

    .skill-facts b { color: var(--foreground); font-weight: 600; }
    .skill-facts code { padding: 0; background: transparent; font-size: 0.78rem; overflow-wrap: anywhere; }

    .skill-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 650;
        white-space: nowrap;
        vertical-align: middle;
        --tone: var(--status-todo);
        background: color-mix(in srgb, var(--tone) 15%, transparent);
        color: color-mix(in srgb, var(--tone) 54%, var(--foreground));
    }

    .skill-chip::before { content: ''; width: 6px; height: 6px; border-radius: 999px; background: var(--tone); }
    .skill-chip.registered { --tone: var(--status-done); }
    .skill-chip.pending { --tone: var(--status-progress); }
    .skill-chip.package { --tone: var(--violet); }
    .skill-chip.symfony { --tone: var(--primary); }

    /* what has to be known before the text is trusted */
    .skill-notes { display: flex; flex-direction: column; gap: 8px; margin: 16px 0 0; padding: 0; list-style: none; }

    .skill-notes li {
        padding: 10px 14px;
        border-left: 3px solid var(--tone, var(--primary));
        border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
        background: color-mix(in srgb, var(--tone, var(--primary)) 8%, transparent);
        color: var(--foreground);
        font-size: 0.86rem;
        line-height: 1.55;
        max-width: 96ch;
    }

    .skill-notes li.warn { --tone: var(--warn-fill); }
    .skill-notes code { overflow-wrap: anywhere; }

    .skill-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px;
        align-items: start;
    }

    @media (min-width: 1000px) {
        .skill-layout { grid-template-columns: 250px minmax(0, 1fr); gap: 22px; }
    }

    .toc { padding: 0; }

    .toc > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 14px 16px;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
        cursor: pointer;
        list-style: none;
        user-select: none;
    }

    .toc > summary::-webkit-details-marker { display: none; }
    .toc > summary .icon { width: 15px; height: 15px; transition: transform 0.15s ease; }
    .toc[open] > summary .icon { transform: rotate(90deg); }
    .toc ul { list-style: none; margin: 0; padding: 0 8px 12px; }

    .toc a {
        display: block;
        padding: 6px 9px;
        border-radius: var(--radius-sm);
        color: var(--foreground);
        font-size: 0.86rem;
        line-height: 1.35;
        text-decoration: none;
    }

    .toc a:hover { background: var(--accent); color: var(--foreground); }
    .toc a.is-here { background: var(--secondary); color: var(--accent-foreground); font-weight: 600; }
    .toc .level-3 a { padding-left: 22px; color: var(--muted-foreground); font-size: 0.82rem; }
    .toc .level-3 a.is-here { color: var(--accent-foreground); }

    @media (min-width: 1000px) {
        .toc {
            position: sticky;
            top: 80px;
            max-height: calc(100vh - 104px);
            overflow-y: auto;
            scrollbar-width: thin;
        }

        .toc > summary { cursor: default; pointer-events: none; }
        .toc > summary .icon { display: none; }
    }

    /* a skill is long prose with tables and commands: a measure the eye can
       follow, tables that scroll inside their own frame, code that wraps */
    .skill-body { padding: 22px 18px; }

    @media (min-width: 640px) {
        .skill-body { padding: 32px 38px; }
    }

    .skill-body.markdown { font-size: 0.97rem; line-height: 1.7; }
    .skill-body.markdown > :is(p, ul, ol, blockquote) { max-width: 82ch; }
    .skill-body.markdown h1 { font-size: 1.5rem; }
    .skill-body.markdown h2 { margin-top: 2.6rem; }
    .skill-body.markdown h2:first-child { margin-top: 0.4rem; }
    .skill-body.markdown li { margin: 0.4rem 0; }
    .skill-body.markdown th { white-space: nowrap; }
    .skill-body.markdown td:first-child { font-weight: 600; }
    .skill-body.markdown pre { white-space: pre-wrap; overflow-wrap: anywhere; }
    .skill-body :is(h1, h2, h3, h4) { scroll-margin-top: 84px; }

    .skill-files { margin-top: 18px; }
    .skill-files h3 { margin: 0 0 4px; font-size: 1rem; }
    .skill-files .hint { margin: 0 0 12px; }
    .skill-files ul { margin: 0; padding: 0; list-style: none; }

    .skill-files li {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 9px 0;
        border-top: 1px solid var(--border);
        font-size: 0.86rem;
    }

    .skill-files li:first-child { border-top: 0; }
    .skill-files code { padding: 0; background: transparent; overflow-wrap: anywhere; }
    .skill-files small { flex: none; color: var(--muted-foreground); font-variant-numeric: tabular-nums; }
    .skill-files .where { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .skill-files .where b { font-weight: 600; }
    .skill-files .state { display: inline-flex; align-items: center; gap: 7px; flex: none; color: var(--foreground); font-size: 0.8rem; }
    .skill-files .dot { flex: none; width: 7px; height: 7px; border-radius: 999px; background: var(--input); }
    .skill-files .dot.on { background: var(--ok-fill); }
    .skill-files .dot.warn { background: var(--warn-fill); }

    @media print {
        .skill-topbar, .toc { display: none; }
    }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $library = SkillLibraryService::class;
        $origin = $skill['origin'];
        $isCustom = $origin === $library::CUSTOM;
        // The name leads to a skill of the project or of Partitura. Any
        // other is asked for by where it comes from.
        $address = ['name' => $skill['folder']];

        if (! in_array($origin, [$library::CUSTOM, $library::PACKAGED], true)) {
            $address['from'] = $skill['id'];
        }

        [$chip, $tone] = match (true) {
            $isCustom && $skill['registered'] => ['Registered', 'registered'],
            $isCustom => ['Not registered', 'pending'],
            $origin === $library::PACKAGED => ['Packaged', ''],
            $origin === $library::PACKAGE => ['Package', 'package'],
            $origin === $library::SYMFONY => ['Symfony', 'symfony'],
            $origin === $library::PROJECT => ['Project', 'registered'],
            default => ['Agent only', 'pending'],
        };

        $comesFrom = match ($origin) {
            $library::CUSTOM => 'Written for this project',
            $library::PACKAGED => 'Ships with Partitura',
            $library::PACKAGE => 'Brought by '.$skill['source'],
            $library::SYMFONY => 'Maintained by Symfony, in '.$skill['source'],
            $library::PROJECT => 'Declared by the project for Mate',
            default => 'Only in the folder of an agent',
        };

        $sources = [
            $library::CUSTOM => 'this project',
            $library::PACKAGED => 'Partitura',
            $library::PACKAGE => 'a package',
            $library::SYMFONY => 'Symfony',
            $library::PROJECT => 'the project',
            $library::AGENT => 'the folder of an agent',
        ];

        $states = [
            'same' => ['on', 'Same text as the source'],
            'differs' => ['warn', 'Not the same text as the source'],
        ];

        $hasAgents = ($skill['agents'] ?? []) !== [];
        $canBrowse = $isCustom
            && App::hasRoute('partitura.dashboard.files.browse')
            && App::get(ConfigService::class)->fileManagerBrowsable();
        $size = fn (int $bytes): string => $bytes < 1024
            ? $bytes.' B'
            : rtrim(rtrim(number_format($bytes / 1024, 1, '.', ','), '0'), '.').' KB';
        // The title of the document is already the title of the page.
        $html = preg_replace('/^\s*<h1[^>]*>.*?<\/h1>\s*/s', '', $skill['html'], 1) ?? $skill['html'];
?>

    <div class="skill-topbar">
        <a class="back-link" href="<?= $this->e($this->url('partitura.dashboard.skills')) ?>"><?= $this->icon('back') ?>All skills</a>
        <div class="page-actions">
            <?php if ($canBrowse): ?>
                <a class="btn ghost" href="<?= $this->e(App::get(FileManagerService::class)->url('skills', $skill['folder'])) ?>"><?= $this->icon('folder') ?>Open folder</a>
            <?php endif ?>
            <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.skill.download', $address)) ?>" title="The skill exactly as it is on disk, front matter included"><?= $this->icon('download') ?>Download SKILL.md</a>
        </div>
    </div>

    <header class="card skill-head">
        <h2><?= $this->e($skill['title'] ?? $skill['name']) ?>
            <span class="skill-chip <?= $this->e($tone) ?>"><?= $this->e($chip) ?></span>
        </h2>
        <code class="trigger"><?= $this->e($skill['trigger']) ?></code>
        <?php if ($skill['description']): ?>
            <p class="about"><?= $this->e($skill['description']) ?></p>
        <?php endif ?>
        <ul class="skill-facts">
            <li><b><?= $this->e($comesFrom) ?></b></li>
            <li><code><?= $this->e($skill['relative_path']) ?></code></li>
            <li><?= $this->e(number_format($skill['lines'])) ?> lines · <?= $this->e($size($skill['bytes'])) ?></li>
            <?php if ($skill['modified']): ?>
                <li>Changed <?= $this->e(Carbon::createFromTimestamp($skill['modified'])->format('M j, Y')) ?></li>
            <?php endif ?>
            <?php if ($skill['author']): ?>
                <li>By <?= $this->e($skill['author']) ?></li>
            <?php endif ?>
            <?php if ($skill['license']): ?>
                <li><?= $this->e($skill['license']) ?> license</li>
            <?php endif ?>
        </ul>

        <?php
            $notes = [];

            if ($skill['disabled']) {
                $notes[] = ['warn', 'This skill is turned off in <code>mate/extensions.php</code>: no agent has it. <code>vendor/bin/mate skills:enable '.$this->e($skill['folder']).'</code> brings it back.'];
            }

            if ($skill['override'] !== null) {
                $notes[] = ['warn', 'The project has its own version of this skill in <code>'.$this->e($skill['override']).'</code>. Mate installs that one in place of this.'];
            }

            if ($origin === $library::AGENT) {
                $notes[] = ['warn', 'No package and no folder of the project accounts for this skill. It was added by hand or by another tool, and nothing keeps it up to date.'];
            }
?>
        <?php if ($notes !== []): ?>
            <ul class="skill-notes">
                <?php foreach ($notes as [$kind, $note]): ?>
                    <li class="<?= $this->classes(['warn' => $kind === 'warn']) ?>"><?= $note ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </header>

    <div class="skill-layout">
        <?php if ($skill['headings'] !== []): ?>
            <details class="card toc" open data-toc>
                <summary>In this skill <?= $this->icon('chevron') ?></summary>
                <ul>
                    <?php foreach ($skill['headings'] as $heading): ?>
                        <li class="<?= $this->classes(['level-3' => $heading['level'] === 3]) ?>">
                            <a href="#<?= $this->e($heading['id']) ?>"><?= $this->e($heading['title']) ?></a>
                        </li>
                    <?php endforeach ?>
                </ul>
            </details>
        <?php endif ?>

        <div style="<?= $this->styles(['grid-column: 1 / -1' => $skill['headings'] === []]) ?>">
            <article class="card skill-body markdown" id="skill-body">
                <?= $html ?>
            </article>

            <?php if ($hasAgents || $skill['installed'] !== []): ?>
                <section class="card panel skill-files" id="skill-agents">
                    <h3>Where the agents find it</h3>
                    <p class="hint">A skill runs in an agent when its folder is in the folder of that agent.</p>
                    <ul>
                        <?php foreach ($skill['agents'] as $folder): ?>
                            <?php
                                $copy = (new Collection($skill['installed']))->firstWhere('folder', $folder['folder']);
                                [$dot, $says] = $copy === null ? ['', 'Not there'] : $states[$copy['state']];
?>
                            <li>
                                <span class="where">
                                    <b><?= $this->e($folder['agent']) ?></b>
                                    <code><?= $this->e($copy['relative_path'] ?? $folder['folder'].'/') ?></code>
                                </span>
                                <span class="state"><i class="dot <?= $this->e($dot) ?>"></i><?= $this->e($says) ?></span>
                            </li>
                        <?php endforeach ?>
                    </ul>
                    <?php if (in_array('differs', array_column($skill['installed'], 'state'), true)): ?>
                        <p class="hint" style="margin: 12px 0 0;"><?= $this->e($isCustom ? 'Open the Skills page again: Partitura copies the skill to the agents every time it is opened.' : 'Run php bin/console partitura:update: Mate installs the text of the source again.') ?></p>
                    <?php endif ?>
                </section>
            <?php endif ?>

            <?php if ($skill['others'] !== []): ?>
                <section class="card panel skill-files" id="skill-others">
                    <h3>Other skills of this name</h3>
                    <p class="hint">One name, several sources. The project comes first, then Partitura, then the other packages, then Symfony.</p>
                    <ul>
                        <?php foreach ($skill['others'] as $other): ?>
                            <li>
                                <span class="where">
                                    <a href="<?= $this->e($this->url('partitura.dashboard.skill', ['name' => $skill['folder'], 'from' => $other['id']])) ?>"><b>From <?= $this->e($sources[$other['origin']] ?? $other['origin']) ?><?= $this->e($other['origin'] === $library::PACKAGE ? ': '.$other['source'] : '') ?></b></a>
                                    <code><?= $this->e($other['relative_path']) ?></code>
                                </span>
                                <span class="state"><i class="dot <?= $this->e($other['published'] ? 'on' : '') ?>"></i><?= $this->e($other['published'] ? 'Published' : 'Not published') ?></span>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <?php if ($skill['files'] !== []): ?>
                <section class="card panel skill-files">
                    <h3>Files beside it</h3>
                    <p class="hint">What sits in the folder of the skill and the skill may refer to.</p>
                    <ul>
                        <?php foreach ($skill['files'] as $file): ?>
                            <li>
                                <?php if ($canBrowse): ?>
                                    <a href="<?= $this->e(App::get(FileManagerService::class)->url('skills', $skill['folder'].'/'.$file['path'])) ?>"><code><?= $this->e($file['path']) ?></code></a>
                                <?php else: ?>
                                    <code><?= $this->e($file['path']) ?></code>
                                <?php endif ?>
                                <small><?= $this->e($size($file['bytes'])) ?></small>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>
        </div>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        // On a phone the section list starts folded, so the skill comes first.
        document.querySelectorAll('[data-toc]').forEach((toc) => {
            const wide = window.matchMedia('(min-width: 1000px)');
            const sync = () => {
                toc.open = wide.matches;
            };

            sync();
            wide.addEventListener?.('change', sync);

            toc.querySelectorAll('a').forEach((link) => {
                link.addEventListener('click', () => {
                    if (!wide.matches) {
                        toc.open = false;
                    }
                });
            });
        });

        // The section being read is marked in the list.
        const links = [...document.querySelectorAll('[data-toc] a')];
        const body = document.getElementById('skill-body');

        if (!body || links.length === 0 || !('IntersectionObserver' in window)) {
            return;
        }

        const byId = new Map(links.map((link) => [decodeURIComponent(link.hash.slice(1)), link]));
        const headings = [...body.querySelectorAll('h2[id], h3[id]')].filter((heading) => byId.has(heading.id));

        const mark = () => {
            let current = headings[0];

            headings.forEach((heading) => {
                if (heading.getBoundingClientRect().top <= 120) {
                    current = heading;
                }
            });

            links.forEach((link) => link.classList.remove('is-here'));

            if (current) {
                byId.get(current.id)?.classList.add('is-here');
            }
        };

        let waiting = false;

        window.addEventListener('scroll', () => {
            if (waiting) {
                return;
            }

            waiting = true;
            window.requestAnimationFrame(() => {
                waiting = false;
                mark();
            });
        }, { passive: true });

        mark();
    })();
</script>
<?php $this->endPush() ?>
