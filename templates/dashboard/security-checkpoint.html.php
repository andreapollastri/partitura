<?php

use Carbon\Carbon;
use Partitura\Service\CheckpointService;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Security · Static scan') ?>

<?php $this->push('styles') ?>
<style>
    .checkpoint-page { display: flex; flex-direction: column; gap: 20px; }
    .checkpoint-page .page-head, .checkpoint-page .metrics { margin-bottom: 0; }
    .checkpoint-page .page-head > :first-child { flex-basis: 520px; }
    .checkpoint-page form { margin: 0; }

    .st { --tone: var(--status-todo); }
    .st-fail { --tone: var(--danger-fill); }
    .st-warn { --tone: var(--warn-fill); }
    .st-pass { --tone: var(--ok-fill); }

    .st-chip {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        flex: none;
        min-width: 64px;
        padding: 3px 10px 3px 9px;
        border-radius: 999px;
        background: color-mix(in srgb, var(--tone) 16%, transparent);
        color: color-mix(in srgb, var(--tone) 52%, var(--foreground));
        font-size: 0.75rem;
        font-weight: 650;
    }

    .st-chip::before { content: ''; width: 7px; height: 7px; border-radius: 999px; background: var(--tone); }

    .verdict {
        --tone: var(--warn-fill);
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 16px 18px;
        border: 1px solid color-mix(in srgb, var(--tone) 40%, var(--border));
        border-radius: var(--radius-xl);
        background: color-mix(in srgb, var(--tone) 9%, var(--card));
    }

    .verdict.is-pass { --tone: var(--ok-fill); }
    .verdict.is-fail { --tone: var(--danger-fill); }
    .verdict.is-none { --tone: var(--primary); }
    .verdict .icon { flex: none; width: 22px; height: 22px; margin-top: 1px; color: color-mix(in srgb, var(--tone) 70%, var(--foreground)); }
    .verdict strong { display: block; font-size: 1.02rem; font-weight: 650; }
    .verdict p { margin: 3px 0 0; color: var(--foreground); font-size: 0.9rem; line-height: 1.5; max-width: 90ch; }

    .metric .st-chip { margin-bottom: 8px; }
    .metric-value { font-variant-numeric: tabular-nums; }

    .areas { display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 760px) { .areas { grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); } }
    .area { padding: 14px 16px; display: flex; flex-direction: column; gap: 8px; }
    .area h3 { margin: 0; font-size: 0.95rem; }
    .area-bar { display: flex; height: 8px; border-radius: 999px; overflow: hidden; background: var(--accent); }
    .area-bar span { display: block; height: 100%; background: var(--tone); }
    .area p { margin: 0; color: var(--muted-foreground); font-size: 0.8rem; }

    .tools { display: flex; align-items: end; justify-content: space-between; gap: 10px 16px; flex-wrap: wrap; }
    .tools .field { flex: 1 1 240px; max-width: 380px; margin: 0; }
    .toggles { display: flex; flex-wrap: wrap; gap: 6px; }

    .toggle {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 34px;
        padding: 0 12px;
        border: 1px solid var(--input);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font: inherit;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
    }

    .toggle b { color: var(--muted-foreground); font-weight: 600; font-variant-numeric: tabular-nums; }
    .toggle:hover { border-color: var(--primary); color: var(--primary); }
    .toggle[aria-pressed="true"] { border-color: color-mix(in srgb, var(--primary) 55%, var(--border)); background: var(--secondary); color: var(--accent-foreground); }

    .checks { padding: 0; overflow: hidden; }
    .check { border-top: 1px solid var(--border); }
    .check:first-child { border-top: 0; }
    .check[hidden] { display: none; }

    .check > summary {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 8px 14px;
        padding: 13px 18px;
        cursor: pointer;
        list-style: none;
    }

    .check > summary::-webkit-details-marker { display: none; }
    .check > summary:hover, .check[open] > summary { background: var(--muted); }
    .check-title strong { display: block; font-size: 0.94rem; font-weight: 600; }
    .check-title small { display: block; margin-top: 2px; color: var(--muted-foreground); font-size: 0.8rem; line-height: 1.4; overflow-wrap: anywhere; }
    .check-area { color: var(--muted-foreground); font-size: 0.76rem; white-space: nowrap; }

    @media (max-width: 639px) {
        .check > summary { grid-template-columns: minmax(0, 1fr) auto; }
        .check > summary .st-chip { justify-self: start; }
        .check > summary .check-title { grid-column: 1 / -1; grid-row: 2; }
    }

    .check-body { padding: 4px 18px 16px; background: var(--muted); }
    .check-body ul { margin: 0; padding: 0; list-style: none; font-size: 0.84rem; }
    .check-body li { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; padding: 7px 0; border-top: 1px solid var(--border); }
    .check-body li:first-child { border-top: 0; }
    .check-body li span { overflow-wrap: anywhere; font-family: var(--font-mono); font-size: 0.8rem; }
    .check-body li code { flex: none; }
    .check-body p { margin: 10px 0 0; color: var(--muted-foreground); font-size: 0.8rem; }

    .history { display: flex; align-items: flex-end; gap: 6px; height: 60px; }
    .history-bar { display: flex; flex-direction: column-reverse; width: 18px; height: 100%; border-radius: 4px 4px 2px 2px; overflow: hidden; background: var(--accent); }
    .history-bar span { display: block; width: 100%; background: var(--tone); }
    .history-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 8px; color: var(--muted-foreground); font-size: 0.76rem; }
    .history-legend i { display: inline-block; width: 9px; height: 9px; margin-right: 5px; border-radius: 2px; background: var(--tone); vertical-align: -1px; }

    .what-list { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px 18px; grid-template-columns: minmax(0, 1fr); font-size: 0.86rem; }
    @media (min-width: 760px) { .what-list { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .what-list h4 { margin: 0 0 4px; font-size: 0.8rem; color: var(--muted-foreground); }
    .what-list li { color: var(--foreground); line-height: 1.5; }
    .none { padding: 26px 16px; text-align: center; color: var(--muted-foreground); }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $when = fn (?string $iso): string => $iso ? Carbon::parse($iso)->format('M j, Y · H:i') : '—';
        $statusWord = ['fail' => 'Failed', 'warn' => 'Warning', 'pass' => 'Passed'];
        $history = $scan ? array_slice($scan['history'], -16) : [];
        $install = implode(' && ', CheckpointService::INSTALL);
?>

    <div class="checkpoint-page">
        <header class="page-head">
            <div>
                <h2>Security</h2>
                <p class="sub">The static scan reads the code and the configuration of this project on this machine. Psalm follows what a visitor sends until it reaches a query, a page, a shell, a file, or an address; Partitura adds a few checks of the configuration, and keeps the result.</p>
                <?php if ($scan): ?>
                    <div class="chips" style="margin-top: 12px">
                        <?php if ($scan['version'] ?? $version): ?>
                            <span class="chip current">Psalm <?= $this->e($scan['version'] ?? $version) ?></span>
                        <?php endif ?>
                        <span class="chip">Scanned <?= $this->e($when($scan['scanned_at'])) ?></span>
                        <?php if ($scan['seconds'] !== null): ?>
                            <span class="chip"><?= $this->e($scan['seconds']) ?> s</span>
                        <?php endif ?>
                        <span class="<?= $this->classes(['chip', 'live' => $enforced]) ?>"><?= $this->e($enforced ? 'Enforced in review and ship' : 'Not enforced (security_scan = NO)') ?></span>
                    </div>
                <?php endif ?>
            </div>
            <?php if ($installed): ?>
                <div class="page-actions">
                    <form method="post" action="<?= $this->e($this->url('partitura.dashboard.security.checkpoint.scan')) ?>">
                        <?= $this->csrf() ?>
                        <button type="submit" class="btn" title="Run the scan now; on a large project it can take a few minutes"><?= $this->icon('refresh') ?><?= $this->e($scan ? 'Scan again' : 'Run the scan') ?></button>
                    </form>
                    <?php if ($scan): ?>
                        <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.security.checkpoint.report')) ?>" title="Every check and finding"><?= $this->icon('download') ?>Download report (.md)</a>
                    <?php endif ?>
                </div>
            <?php endif ?>
        </header>

        <?= $this->include('dashboard/partials/security-tabs', ['current' => 'checkpoint'], get_defined_vars()) ?>

        <?php if (! $installed && ! $scan): ?>
            <div class="verdict is-none" role="status">
                <?= $this->icon('info') ?>
                <div>
                    <strong>The scanner is not installed in this project</strong>
                    <p>The scan uses <a href="https://psalm.dev/docs/security_analysis/" target="_blank" rel="noopener noreferrer">Psalm</a> and its plugin for Symfony, both free; this project lacks <?= $this->e(implode(' and ', $missing)) ?>. Install them as dev dependencies: <code><?= $this->e($install) ?></code>, then come back and run the scan. To make <code>/mate-partitura-review</code> and <code>/mate-partitura-ship</code> stop on what it fails: <code>php bin/console partitura:settings-set --security-scan=YES</code>.</p>
                </div>
            </div>
            <section class="card panel">
                <h3 style="margin: 0 0 12px; font-size: 1rem">What it checks</h3>
                <div class="what-list">
                    <?php foreach ($catalogue as $area => $items): ?>
                        <div>
                            <h4><?= $this->e($area) ?></h4>
                            <ul style="margin: 0; padding: 0; list-style: none">
                                <?php foreach ($items as $item): ?>
                                    <li><?= $this->e($item) ?></li>
                                <?php endforeach ?>
                            </ul>
                        </div>
                    <?php endforeach ?>
                </div>
            </section>
        <?php elseif (! $scan): ?>
            <div class="verdict is-none" role="status">
                <?= $this->icon('info') ?>
                <div>
                    <strong>No scan kept yet</strong>
                    <p>Psalm <?= $this->e($version) ?> is installed. <em>Run the scan</em> here, or from the terminal: <code>php bin/console partitura:checkpoint-scan</code>. A scan run by <code>/mate-partitura-review</code> or <code>/mate-partitura-ship</code> lands here too.</p>
                </div>
            </div>
        <?php else: ?>
            <?php if (! $installed): ?>
                <div class="flash flash--warn" role="status"><strong>The scanner is no longer installed: this is the last scan that was kept.</strong></div>
            <?php endif ?>

            <div class="<?= $this->classes(['verdict', 'is-'.strtolower($scan['verdict'])]) ?>" role="status">
                <?= $this->icon($scan['verdict'] === 'PASS' ? 'check' : 'info') ?>
                <div>
                    <strong><?= $this->e(match ($scan['verdict']) { 'PASS' => 'Every check passed', 'WARN' => 'Nothing failed, and there is something to look at', default => 'A check failed' }) ?></strong>
                    <p>
                        <?= $this->e($scan['counts']['pass']) ?> passed, <?= $this->e($scan['counts']['warn']) ?> <?= $this->e($scan['counts']['warn'] === 1 ? 'warning' : 'warnings') ?>, <?= $this->e($scan['counts']['fail']) ?> failed out of <?= $this->e($scan['total']) ?> checks.
                        <?php if ($enforced): ?>
                            A failed check is a blocker of <code>/mate-partitura-review</code> and of the ship gate until it is fixed or waived with a decision.
                        <?php else: ?>
                            Review and ship do not stop on it: turn that on with <code>php bin/console partitura:settings-set --security-scan=YES</code>.
                        <?php endif ?>
                        <?php if ($scan['partial']): ?>
                            This was a partial scan<?= $this->e($scan['only'] !== [] ? ' (only '.implode(', ', $scan['only']).')' : '') ?><?= $this->e($scan['skip'] !== [] ? ' (skipped '.implode(', ', $scan['skip']).')' : '') ?>.
                        <?php endif ?>
                    </p>
                </div>
            </div>

            <section class="metrics" aria-label="Checks by result">
                <?php foreach (['fail', 'warn', 'pass'] as $status): ?>
                    <div class="card metric st st-<?= $this->e($status) ?>">
                        <span class="st-chip"><?= $this->e($statusWord[$status]) ?></span>
                        <div class="metric-value"><?= $this->e($scan['counts'][$status]) ?></div>
                        <div class="metric-note"><?= $this->e($scan['counts'][$status] === 1 ? 'check' : 'checks') ?></div>
                    </div>
                <?php endforeach ?>
                <div class="card metric">
                    <div class="metric-label">Findings</div>
                    <div class="metric-value"><?= $this->e($scan['findings']) ?></div>
                    <div class="metric-note"><?= $this->e($scan['suppressed'] > 0 ? $scan['suppressed'].' suppressed for Psalm' : 'lines and settings to look at') ?></div>
                </div>
            </section>

            <section class="areas" aria-label="Results by area">
                <?php foreach ($scan['areas'] as $area): ?>
                    <?php $areaTotal = max(1, $area['fail'] + $area['warn'] + $area['pass']); ?>
                    <article class="card area">
                        <h3><?= $this->e($area['area']) ?></h3>
                        <div class="area-bar" role="img" aria-label="<?= $this->e($area['area']) ?>: <?= $this->e($area['fail']) ?> failed, <?= $this->e($area['warn']) ?> <?= $this->e((int) $area['warn'] === 1 ? 'warning' : 'warnings') ?>, <?= $this->e($area['pass']) ?> passed">
                            <?php foreach (['fail', 'warn', 'pass'] as $status): ?>
                                <?php if ($area[$status] > 0): ?>
                                    <span class="st-<?= $this->e($status) ?>" style="width: <?= $this->e(round($area[$status] / $areaTotal * 100, 2)) ?>%"></span>
                                <?php endif ?>
                            <?php endforeach ?>
                        </div>
                        <p><?= $this->e($area['fail']) ?> failed · <?= $this->e($area['warn']) ?> <?= $this->e((int) $area['warn'] === 1 ? 'warning' : 'warnings') ?> · <?= $this->e($area['pass']) ?> passed</p>
                    </article>
                <?php endforeach ?>
            </section>

            <div class="tools">
                <label class="field">
                    Find a check
                    <input type="search" id="check-filter" placeholder="A check, a file, a word…" autocomplete="off">
                </label>
                <div class="toggles" role="group" aria-label="Show by result">
                    <button type="button" class="toggle" data-status="" aria-pressed="true">All <b><?= $this->e($scan['total']) ?></b></button>
                    <button type="button" class="toggle" data-status="fail" aria-pressed="false">Failed <b><?= $this->e($scan['counts']['fail']) ?></b></button>
                    <button type="button" class="toggle" data-status="warn" aria-pressed="false">Warnings <b><?= $this->e($scan['counts']['warn']) ?></b></button>
                    <button type="button" class="toggle" data-status="pass" aria-pressed="false">Passed <b><?= $this->e($scan['counts']['pass']) ?></b></button>
                </div>
            </div>

            <section class="card checks" aria-label="Checks, failed first">
                <?php foreach ($this->loop($scan['checks']) as $loop => $check): ?>
                    <details class="check st st-<?= $this->e($check['status']) ?>" data-status="<?= $this->e($check['status']) ?>" data-find="<?= $this->e(strtolower($check['check'].' '.$check['area'].' '.$check['message'].' '.implode(' ', array_column($check['details'], 'text')))) ?>" <?php if ($check['status'] === 'fail' && $loop->first): ?> open <?php endif ?>>
                        <summary>
                            <span class="st-chip"><?= $this->e($check['status']) ?></span>
                            <span class="check-title">
                                <strong><?= $this->e($check['check']) ?></strong>
                                <small><?= $this->e($check['message']) ?></small>
                            </span>
                            <span class="check-area"><?= $this->e($check['area']) ?><?= $this->e($check['details'] !== [] ? ' · '.count($check['details']) : '') ?></span>
                        </summary>
                        <?php if ($check['details'] !== []): ?>
                            <div class="check-body">
                                <ul>
                                    <?php foreach ($check['details'] as $detail): ?>
                                        <li><span><?= $this->e($detail['text']) ?></span><?php if ($detail['rule'] ?? null): ?><code title="The issue type of Psalm: the name @psalm-suppress takes"><?= $this->e($detail['rule']) ?></code><?php endif ?></li>
                                    <?php endforeach ?>
                                </ul>
                                <?php if ($check['status'] !== 'pass'): ?>
                                    <p><?php if (array_filter(array_column($check['details'], 'rule'))): ?>A false positive is silenced next to the code, with a reason: <code>@psalm-suppress <?= $this->e($check['details'][0]['rule']) ?></code>. <?php endif ?>A real one goes to the backlog through <code>/mate-partitura-triage</code>.</p>
                                <?php endif ?>
                            </div>
                        <?php endif ?>
                    </details>
                <?php endforeach ?>
                <p class="none" id="check-none" hidden>No check matches.</p>
            </section>

            <?php if (count($history) > 1): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 10px; font-size: 1rem">Scans over time</h3>
                    <div class="history" role="img" aria-label="Failed and warning checks per scan, oldest first">
                        <?php foreach ($history as $row): ?>
                            <?php $rowTotal = max(1, (int) ($row['fail'] ?? 0) + (int) ($row['warn'] ?? 0) + (int) ($row['pass'] ?? 0)); ?>
                            <div class="history-bar" title="<?= $this->e($when($row['scanned_at'] ?? null)) ?> — <?= $this->e((int) ($row['fail'] ?? 0)) ?> failed, <?= $this->e((int) ($row['warn'] ?? 0)) ?> warnings, <?= $this->e((int) ($row['pass'] ?? 0)) ?> passed<?= $this->e(! empty($row['partial']) ? ' (partial)' : '') ?>">
                                <?php foreach (['pass', 'warn', 'fail'] as $status): ?>
                                    <?php if ((int) ($row[$status] ?? 0) > 0): ?>
                                        <span class="st-<?= $this->e($status) ?>" style="height: <?= $this->e(round((int) $row[$status] / $rowTotal * 100, 2)) ?>%"></span>
                                    <?php endif ?>
                                <?php endforeach ?>
                            </div>
                        <?php endforeach ?>
                    </div>
                    <div class="history-legend">
                        <span class="st-fail"><i></i>Failed</span>
                        <span class="st-warn"><i></i>Warnings</span>
                        <span class="st-pass"><i></i>Passed</span>
                    </div>
                </section>
            <?php endif ?>

            <p class="footer-note" style="margin: 0; text-align: left">
                The scan is <code>vendor/bin/psalm --taint-analysis</code> and the checks of Partitura, run by <code>php bin/console partitura:checkpoint-scan</code>; the result stays in <code>.partitura/cache/checkpoint/</code> on this machine, out of git — the details can quote code. Tune Psalm in <code>psalm.xml</code>; in CI run it with <code>--output-format=github</code>. The dependencies have their own check: <a href="<?= $this->e($this->url('partitura.dashboard.sbom')) ?>">SBOM</a>.
            </p>
        <?php endif ?>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        const checks = [...document.querySelectorAll('.check')];
        const filter = document.getElementById('check-filter');
        const toggles = [...document.querySelectorAll('.toggle[data-status]')];
        const none = document.getElementById('check-none');

        if (checks.length === 0) {
            return;
        }

        let status = '';

        const apply = () => {
            const words = (filter ? filter.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;

            checks.forEach((check) => {
                const ok = (status === '' || check.dataset.status === status) && words.every((word) => (check.dataset.find || '').includes(word));
                check.hidden = !ok;
                shown += ok ? 1 : 0;
            });

            if (none) {
                none.hidden = shown > 0;
            }
        };

        toggles.forEach((toggle) => toggle.addEventListener('click', () => {
            status = toggle.dataset.status || '';
            toggles.forEach((other) => other.setAttribute('aria-pressed', other === toggle ? 'true' : 'false'));
            apply();
        }));

        filter?.addEventListener('input', apply);
    })();
</script>
<?php $this->endPush() ?>
