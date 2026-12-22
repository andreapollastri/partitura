<?php

use Carbon\Carbon;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\VersionService;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Versions') ?>

<?php $this->push('styles') ?>
<style>
    .versions-section { margin-bottom: 26px; }
    .versions-section > h3 { margin: 0 0 4px; font-size: 1.05rem; }
    .versions-section > .hint { margin: 0 0 12px; }
    .version-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); }
    .version-card { padding: 16px 18px; display: flex; flex-direction: column; gap: 10px; min-width: 0; }
    .version-card.in-scope { border-color: color-mix(in srgb, var(--primary) 55%, var(--border)); box-shadow: 0 0 0 1px color-mix(in srgb, var(--primary) 35%, transparent); }
    .version-card-head { display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; }
    .version-card-head h4 { margin: 0; font-size: 1.1rem; font-variant-numeric: tabular-nums; }
    .version-card-head h4 a { color: inherit; text-decoration: none; }
    .version-card-head h4 a:hover { text-decoration: underline; }
    .version-card-title { margin: 2px 0 0; color: var(--foreground); font-size: 0.86rem; }
    .version-card .chips { justify-content: flex-end; }
    .version-states { display: flex; height: 8px; border-radius: 999px; overflow: hidden; background: var(--accent); }
    .version-states span { display: block; height: 100%; }
    .version-states .is-done { background: var(--status-done); }
    .version-states .is-wip { background: var(--status-progress); }
    .version-figures { display: flex; flex-wrap: wrap; gap: 4px 14px; margin: 0; color: var(--foreground); font-size: 0.82rem; font-variant-numeric: tabular-nums; }
    .version-figures strong { color: var(--foreground); }
    .version-facts { display: grid; grid-template-columns: auto 1fr; gap: 3px 12px; margin: 0; font-size: 0.82rem; }
    .version-facts dt { color: var(--muted-foreground); }
    .version-facts dd { margin: 0; font-variant-numeric: tabular-nums; min-width: 0; overflow-wrap: anywhere; }
    .version-links { display: flex; flex-wrap: wrap; gap: 6px 12px; margin-top: auto; padding-top: 4px; font-size: 0.82rem; }
    .version-unassigned { padding: 16px 18px; }
    .version-unassigned.is-warn { border-color: color-mix(in srgb, var(--warn-fill) 50%, var(--border)); }
    .version-unassigned p { margin: 0 0 6px; }
    .version-codes { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .version-codes a { font-family: var(--font-mono); font-size: 0.78rem; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $statusLabel = ['shipped' => 'Shipped', 'in_progress' => 'In progress', 'planned' => 'Planned'];
        $riskLabel = ['late' => 'Late', 'overdue' => 'Overdue', 'on_track' => 'On track'];
        $open = array_values(array_filter($rows, fn (array $row): bool => ! $row['shipped']));
        $shipped = array_reverse(array_values(array_filter($rows, fn (array $row): bool => $row['shipped'])));
        $selected = $scope['selected'] ?? [];
        $access = App::get(DashboardSession::class);
        $seesGit = $access->allows('git');
        $seesForecast = $access->allows('forecast');
        $nextMilestone = null;

        foreach ($open as $row) {
            if (is_array($row['milestone']) && ($nextMilestone === null || $row['milestone']['date'] < $nextMilestone['milestone']['date'])) {
                $nextMilestone = $row;
            }
        }

        $share = fn (int $part, int $whole): int => $whole > 0 ? (int) round($part / $whole * 100) : 0;
?>

    <header class="page-head">
        <div>
            <h2>Versions</h2>
            <p class="sub">Every version of the product: what it holds, what it has delivered, and when its last story is forecast to land against its milestone. A version opens on its stories and its release notes; its Board, Plan, and Forecast links keep the dashboard on it.</p>
        </div>
        <?php if ($rows !== []): ?>
            <div class="page-actions">
                <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.roadmap')) ?>"><?= $this->icon('roadmap') ?>Roadmap</a>
            </div>
        <?php endif ?>
    </header>

    <?php if (! $enabled || $rows === []): ?>
        <section class="card empty">
            <?php if (! $releaseMode): ?>
                <p><strong>Release mode is off.</strong> Turn it on with <code>php bin/console partitura:settings-set --release-mode=YES</code>, then run <code>/mate-partitura-release</code>: every story gets a target version, and this page, the Board, the Plan, and the Forecast read the product version by version.</p>
            <?php else: ?>
                <p><strong>No version in the ledger yet.</strong> Run <code>/mate-partitura-release</code> to propose the release roadmap, or <code>php bin/console partitura:release-add --semver=0.1.0 --title="MVP"</code>; an existing project imports its tags with <code>php bin/console partitura:release-import</code>.</p>
            <?php endif ?>
        </section>
    <?php else: ?>
        <?= $this->include('dashboard/partials/version-scope', ['scope' => $scope, 'scopeRoute' => 'partitura.dashboard.versions'], get_defined_vars()) ?>

        <section class="metrics" aria-label="Versions summary">
            <div class="card metric">
                <div class="metric-label">Versions</div>
                <div class="metric-value"><?= $this->e(count($rows)) ?></div>
                <div class="metric-note"><?= $this->e(count($shipped)) ?> shipped · <?= $this->e(count(array_filter($open, fn (array $row): bool => $row['current']))) ?> in progress · <?= $this->e(count(array_filter($open, fn (array $row): bool => ! $row['current']))) ?> planned</div>
            </div>
            <div class="card metric">
                <div class="metric-label">Working on</div>
                <div class="metric-value"><?= $this->e($current !== null ? 'v'.$current['version'] : '—') ?></div>
                <div class="metric-note">
                    <?php switch ($current['why'] ?? null): case 'branch': ?> Its release branch is checked out <?php break; ?>
                        <?php case 'only_in_progress': ?> The one version in progress <?php break; ?>
                        <?php case 'oldest_in_progress': ?> The oldest version in progress <?php break; ?>
                        <?php case 'oldest_planned': ?> Nothing in progress: the next planned <?php break; ?>
                        <?php default: ?> Every version is shipped
                    <?php endswitch ?>
                </div>
            </div>
            <div class="card metric">
                <div class="metric-label">Next milestone</div>
                <div class="metric-value"><?= $this->e($nextMilestone !== null ? Carbon::parse($nextMilestone['milestone']['date'])->format('j M Y') : '—') ?></div>
                <div class="metric-note">
                    <?php if ($nextMilestone !== null): ?>
                        v<?= $this->e($nextMilestone['version']) ?><?= $this->e($nextMilestone['milestone']['label'] !== '' ? ' · '.$nextMilestone['milestone']['label'] : '') ?><?= $this->e($nextMilestone['risk'] !== null ? ' · '.($riskLabel[$nextMilestone['risk']] ?? $nextMilestone['risk']) : '') ?>
                    <?php else: ?>
                        No milestone names an open version
                    <?php endif ?>
                </div>
            </div>
            <div class="card metric">
                <div class="metric-label">No version yet</div>
                <div class="metric-value"><?= $this->e($unassigned['count']) ?></div>
                <div class="metric-note"><?= $this->e($unassigned['count'] === 1 ? 'open story' : 'open stories') ?> · <?= $this->e($unassigned['points']) ?> SP no version claims</div>
            </div>
        </section>

        <?php if ($unassigned['count'] > 0): ?>
            <section class="<?= $this->classes(['card', 'version-unassigned', 'versions-section', 'is-warn' => $releaseMode]) ?>">
                <p><strong><?= $this->e($unassigned['count']) ?> open <?= $this->e($unassigned['count'] === 1 ? 'story targets' : 'stories target') ?> no version.</strong>
                    <?php if ($releaseMode): ?>
                        With release mode on, every story targets one: <code>/mate-partitura-release</code> → <em>Assign</em>, or <code>php bin/console partitura:release-set --semver=x.y.z --add-spec=US-XXX</code>. Implement asks for it before it starts one.
                    <?php else: ?>
                        They follow the classic flow.
                    <?php endif ?>
                </p>
                <div class="version-codes">
                    <?php foreach (array_slice($unassigned['specs'], 0, 40) as $code): ?>
                        <a href="<?= $this->e($this->url('partitura.dashboard.spec', ['code' => $code])) ?>"><?= $this->e($code) ?></a>
                    <?php endforeach ?>
                    <?php if (count($unassigned['specs']) > 40): ?>
                        <span class="hint">and <?= $this->e(count($unassigned['specs']) - 40) ?> more</span>
                    <?php endif ?>
                </div>
                <p class="hint" style="margin-top: 8px"><a href="<?= $this->e($this->url('partitura.dashboard.index', ['version' => VersionService::NONE])) ?>">See them on the Board</a></p>
            </section>
        <?php endif ?>

        <?php foreach ([['Open', 'In progress first, then planned, oldest version first.', $open], ['Shipped', 'Newest first.', $shipped]] as [$heading, $hint, $list]): ?>
            <?php if ($list === []) { continue; } ?>
            <section class="versions-section">
                <h3><?= $this->e($heading) ?></h3>
                <p class="hint"><?= $this->e($hint) ?></p>
                <div class="version-grid">
                    <?php foreach ($list as $row): ?>
                        <?php $scopeLink = ['version' => $row['version']]; ?>
                        <article class="<?= $this->classes(['card', 'version-card', 'in-scope' => in_array($row['version'], $selected, true)]) ?>" id="v<?= $this->e($row['version']) ?>">
                            <div class="version-card-head">
                                <div>
                                    <h4><a href="<?= $this->e($this->url('partitura.dashboard.versions.show', ['version' => $row['version']])) ?>">v<?= $this->e($row['version']) ?></a></h4>
                                    <?php if ($row['title'] !== ''): ?>
                                        <p class="version-card-title"><?= $this->e($row['title']) ?></p>
                                    <?php endif ?>
                                </div>
                                <div class="chips">
                                    <span class="<?= $this->classes(['chip', 'current' => $row['current'], 'live' => $row['shipped']]) ?>"><?= $this->e($statusLabel[$row['status']] ?? $row['status']) ?></span>
                                    <?php if ($row['risk'] === 'late' || $row['risk'] === 'overdue'): ?>
                                        <span class="chip stale"><?= $this->e($riskLabel[$row['risk']]) ?></span>
                                    <?php endif ?>
                                </div>
                            </div>
                            <div class="version-states" role="img" aria-label="<?= $this->e($row['counts']['done']) ?> of <?= $this->e($row['counts']['total']) ?> stories done, <?= $this->e($row['counts']['wip']) ?> in progress or review">
                                <span class="is-done" style="width: <?= $this->e($share($row['counts']['done'], $row['counts']['total'])) ?>%"></span><span class="is-wip" style="width: <?= $this->e($share($row['counts']['wip'], $row['counts']['total'])) ?>%"></span>
                            </div>
                            <p class="version-figures">
                                <span><strong><?= $this->e($row['progress']) ?>%</strong> delivered</span>
                                <span><?= $this->e($row['counts']['done']) ?>/<?= $this->e($row['counts']['total']) ?> stories</span>
                                <span><?= $this->e($row['points']['done']) ?>/<?= $this->e($row['points']['total']) ?> SP</span>
                                <?php if ($row['counts']['wip'] > 0): ?>
                                    <span><?= $this->e($row['counts']['wip']) ?> in progress</span>
                                <?php endif ?>
                            </p>
                            <dl class="version-facts">
                                <?php if ($row['shipped']): ?>
                                    <dt>Shipped</dt><dd><?= $this->e($row['shipped_at'] !== null ? substr($row['shipped_at'], 0, 10) : '—') ?></dd>
                                <?php else: ?>
                                    <dt>Forecast</dt><dd><?= $this->e($row['forecast_end'] ?? ($row['counts']['total'] === 0 ? 'No story yet' : '—')) ?></dd>
                                <?php endif ?>
                                <?php if (is_array($row['milestone'])): ?>
                                    <dt>Milestone</dt><dd><?= $this->e($row['milestone']['date']) ?><?= $this->e($row['milestone']['label'] !== '' ? ' · '.$row['milestone']['label'] : '') ?></dd>
                                <?php endif ?>
                                <?php if ($seesGit): ?>
                                    <dt>Branch</dt><dd><code><?= $this->e($row['branch']) ?></code></dd>
                                <?php endif ?>
                                <?php if ($row['deferred'] !== []): ?>
                                    <dt>Moved out</dt><dd><?= $this->e(count($row['deferred'])) ?> <?= $this->e(count($row['deferred']) === 1 ? 'story' : 'stories') ?></dd>
                                <?php endif ?>
                            </dl>
                            <nav class="version-links" aria-label="v<?= $this->e($row['version']) ?> across the dashboard">
                                <a href="<?= $this->e($this->url('partitura.dashboard.index', $scopeLink)) ?>">Board</a>
                                <a href="<?= $this->e($this->url('partitura.dashboard.plan', $scopeLink)) ?>">Plan</a>
                                <?php if ($seesForecast): ?>
                                    <a href="<?= $this->e($this->url('partitura.dashboard.forecast', $scopeLink)) ?>">Forecast</a>
                                <?php endif ?>
                                <a href="<?= $this->e($this->url('partitura.dashboard.versions.notes', ['version' => $row['version']])) ?>">Release notes</a>
                            </nav>
                        </article>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endforeach ?>
    <?php endif ?>
<?php $this->stop() ?>
