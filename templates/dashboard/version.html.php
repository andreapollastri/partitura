<?php

use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\BoardViewService;
use Partitura\Service\ConfigService;
use Partitura\Support\App;
use Partitura\Support\Markdown;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'v'.$version['version']) ?>

<?php $this->push('styles') ?>
<style>
    .version-crumb { margin: 0 0 4px; font-size: 0.8rem; }
    .version-head-chips { display: inline-flex; gap: 6px; vertical-align: middle; margin-left: 8px; }
    .version-bar { height: 8px; border-radius: 999px; background: var(--accent); overflow: hidden; display: flex; margin-top: 10px; }
    .version-bar span { display: block; height: 100%; }
    .version-bar .is-done { background: var(--status-done); }
    .version-bar .is-wip { background: var(--status-progress); }
    .version-panel { padding: 18px; margin-bottom: 18px; }
    .version-panel h3 { margin: 0 0 4px; }
    .version-panel > .hint { margin: 0 0 12px; }
    .version-table { width: 100%; min-width: 560px; border-collapse: collapse; font-size: 0.84rem; }
    .version-table th, .version-table td { padding: 9px 10px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; }
    .version-table th { color: var(--muted-foreground); font-size: 0.75rem; font-weight: 650;}
    .version-table td.num, .version-table th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .version-table tbody tr:hover { background: var(--muted); }
    .version-table code { font-size: 0.8rem; }
    .version-notes { border-top: 1px solid var(--border); padding-top: 6px; }
    .version-notes h1 { font-size: 1.1rem; }
    .version-notes h2 { font-size: 0.95rem; margin-top: 16px; }
    .version-columns { display: grid; gap: 18px; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); }
    @media (max-width: 900px) { .version-columns { grid-template-columns: minmax(0, 1fr); } }
    .version-list { margin: 0; padding-left: 1.1em; font-size: 0.86rem; }
    .version-list li { margin: 3px 0; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $statusLabel = ['shipped' => 'Shipped', 'in_progress' => 'In progress', 'planned' => 'Planned'];
        $riskLabel = ['late' => 'Late', 'overdue' => 'Overdue', 'on_track' => 'On track'];
        $typeLabel = ['feature' => 'Feature', 'enhancement' => 'Enhancement', 'change' => 'Change', 'fix' => 'Fix'];
        $views = App::get(BoardViewService::class);
        $access = App::get(DashboardSession::class);
        $counts = $version['counts'];
        $share = fn (int $part): int => $counts['total'] > 0 ? (int) round($part / $counts['total'] * 100) : 0;
        $scopeLink = ['version' => $version['version']];
?>

    <header class="page-head">
        <div>
            <p class="version-crumb"><a href="<?= $this->e($this->url('partitura.dashboard.versions')) ?>">Versions</a> /</p>
            <h2>v<?= $this->e($version['version']) ?><?= $this->e($version['title'] !== '' ? ' — '.$version['title'] : '') ?>
                <span class="version-head-chips">
                    <span class="<?= $this->classes(['chip', 'current' => $version['current'], 'live' => $version['shipped']]) ?>"><?= $this->e($statusLabel[$version['status']] ?? $version['status']) ?></span>
                    <?php if (in_array($version['risk'], ['late', 'overdue'], true)): ?>
                        <span class="chip stale"><?= $this->e($riskLabel[$version['risk']]) ?></span>
                    <?php endif ?>
                </span>
            </h2>
            <p class="sub">
                <?php if ($version['shipped']): ?>
                    Shipped <?= $this->e($version['shipped_at'] !== null ? substr($version['shipped_at'], 0, 10) : '') ?>.
                <?php else: ?>
                    <?= $this->e($counts['done']) ?> of <?= $this->e($counts['total']) ?> <?= $this->e($counts['total'] === 1 ? 'story' : 'stories') ?> delivered<?= $this->e($version['forecast_end'] !== null ? '; the last open one is forecast for '.$version['forecast_end'] : '') ?>.
                <?php endif ?>
                <?php if ($access->allows('git')): ?>
                    Release branch <code><?= $this->e($version['branch']) ?></code>.
                <?php endif ?>
            </p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.index', $scopeLink)) ?>"><?= $this->icon('board') ?>Board</a>
            <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.plan', $scopeLink)) ?>"><?= $this->icon('plan') ?>Plan</a>
            <?php if ($access->allows('forecast')): ?>
                <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.forecast', $scopeLink)) ?>"><?= $this->icon('forecast') ?>Forecast</a>
            <?php endif ?>
            <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.versions.notes', ['version' => $version['version']])) ?>" title="The release notes of this version, as one Markdown file"><?= $this->icon('download') ?>Release notes (.md)</a>
        </div>
    </header>

    <section class="metrics" aria-label="v<?= $this->e($version['version']) ?> summary">
        <div class="card metric">
            <div class="metric-label">Delivered</div>
            <div class="metric-value"><?= $this->e($version['progress']) ?>%</div>
            <div class="version-bar" role="img" aria-label="<?= $this->e($counts['done']) ?> of <?= $this->e($counts['total']) ?> stories done, <?= $this->e($counts['wip']) ?> in progress or review">
                <span class="is-done" style="width: <?= $this->e($share($counts['done'])) ?>%"></span><span class="is-wip" style="width: <?= $this->e($share($counts['wip'])) ?>%"></span>
            </div>
        </div>
        <div class="card metric">
            <div class="metric-label">Stories</div>
            <div class="metric-value"><?= $this->e($counts['total']) ?></div>
            <div class="metric-note"><?= $this->e($counts['done']) ?> done · <?= $this->e($counts['wip']) ?> in progress or review · <?= $this->e($counts['todo']) ?> to do</div>
        </div>
        <div class="card metric">
            <div class="metric-label">Story points</div>
            <div class="metric-value"><?= $this->e($version['points']['total']) ?> SP</div>
            <div class="metric-note"><?= $this->e($version['points']['done']) ?> done · <?= $this->e($version['points']['remaining']) ?> open</div>
        </div>
        <div class="card metric">
            <div class="metric-label"><?= $this->e($version['shipped'] ? 'Milestone' : 'Forecast vs milestone') ?></div>
            <div class="metric-value"><?= $this->e($version['shipped'] ? (is_array($version['milestone']) ? $version['milestone']['date'] : '—') : ($version['forecast_end'] ?? '—')) ?></div>
            <div class="metric-note">
                <?php if (is_array($version['milestone'])): ?>
                    <?= $this->e($version['milestone']['label'] !== '' ? $version['milestone']['label'].' · ' : '') ?><?= $this->e($version['shipped'] ? 'met' : 'due '.$version['milestone']['date']) ?><?= $this->e($version['risk'] !== null ? ' · '.($riskLabel[$version['risk']] ?? $version['risk']) : '') ?>
                <?php else: ?>
                    No milestone names this version
                <?php endif ?>
            </div>
        </div>
    </section>

    <?php if ($version['missing'] !== []): ?>
        <section class="card version-panel">
            <p class="hint" style="margin: 0"><strong>The ledger names <?= $this->e(count($version['missing'])) ?> <?= $this->e(count($version['missing']) === 1 ? 'story' : 'stories') ?> the backlog no longer has:</strong> <?= $this->e(implode(', ', $version['missing'])) ?>. <code>php bin/console partitura:release-set --semver=<?= $this->e($version['version']) ?> --remove-spec=…</code> drops one.</p>
        </section>
    <?php endif ?>

    <div class="version-columns">
        <section class="card version-panel">
            <h3>Stories</h3>
            <p class="hint">Open work first, in the order it is picked up; what is delivered closes the list.</p>
            <?php if ($version['stories'] === []): ?>
                <p class="hint">No story targets this version yet. <code>/mate-partitura-release</code> → <em>Assign</em>, or <code>php bin/console partitura:release-set --semver=<?= $this->e($version['version']) ?> --add-spec=US-XXX</code>.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="version-table" id="version-stories">
                        <thead>
                            <tr>
                                <th>Story</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Epic</th>
                                <th class="num">SP</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($version['stories'] as $story): ?>
                                <tr>
                                    <td><a href="<?= $this->e($this->url('partitura.dashboard.spec', ['code' => $story['code']])) ?>"><code><?= $this->e($story['code']) ?></code></a> <?= $this->e($story['title']) ?></td>
                                    <td><?= $this->e($typeLabel[$story['type'] ?? ''] ?? '—') ?></td>
                                    <td><span class="badge <?= $this->e($views->statusBadge($story['status'])) ?>"><?= $this->e($story['status']) ?></span></td>
                                    <td><?= $this->e($story['epic'] ?? '—') ?></td>
                                    <td class="num"><?= $this->e($story['points']) ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            <?php endif ?>
        </section>

        <div>
            <?php if ($version['epics'] !== []): ?>
                <section class="card version-panel">
                    <h3>Epics</h3>
                    <ul class="version-list">
                        <?php foreach ($version['epics'] as $epic): ?>
                            <li><strong><?= $this->e($epic['code'] ?? '') ?></strong> <?= $this->e($epic['title']) ?> — <?= $this->e($epic['done']) ?>/<?= $this->e($epic['specs']) ?> · <?= $this->e($epic['points']) ?> SP</li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <?php if ($version['deferred'] !== []): ?>
                <section class="card version-panel">
                    <h3>Moved out</h3>
                    <p class="hint">Stories this version let go before it shipped.</p>
                    <ul class="version-list">
                        <?php foreach ($version['deferred'] as $item): ?>
                            <li><a href="<?= $this->e($this->url('partitura.dashboard.spec', ['code' => $item['spec']])) ?>"><code><?= $this->e($item['spec']) ?></code></a> → <?= $this->e($item['to'] !== null ? 'v'.$item['to'] : 'backlog') ?></li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>
        </div>
    </div>

    <section class="card version-panel" id="version-notes">
        <h3>Release notes</h3>
        <p class="hint">
            <?php if ($version['notes_written']): ?>
                As the team wrote them, in <code><?= $this->e(App::get(ConfigService::class)->relativePath($version['notes_path'])) ?></code>.
            <?php else: ?>
                Drafted from the stories: <code>php bin/console partitura:release-notes --semver=<?= $this->e($version['version']) ?> --write</code> keeps them, and <code>/mate-partitura-release</code> rewrites them in the words of the product.
            <?php endif ?>
        </p>
        <div class="markdown version-notes"><?= Markdown::toHtml($version['notes_written'] ? (string) file_get_contents($version['notes_path']) : $version['notes']) ?></div>
    </section>
<?php $this->stop() ?>
