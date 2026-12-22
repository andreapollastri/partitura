<?php

use Partitura\Service\ForecastService;
use Partitura\Service\VersionService;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Forecast') ?>

<?php $this->push('styles') ?>
<style>
    .forecast-panel { margin-bottom: 18px; }

    .forecast-panel h3 {
        margin: 0 0 4px;
        font-size: 1rem;
    }

    .forecast-panel .hint { margin: 0 0 14px; }
    .forecast-panel .hint:last-child { margin-bottom: 0; }

    .metric .sp-bar {
        display: flex;
        height: 6px;
        margin-top: 10px;
        border-radius: 999px;
        background: var(--accent);
        overflow: hidden;
    }

    .metric .sp-bar > span { display: block; height: 100%; }
    .metric .sp-bar .is-done { background: var(--ok-fill); }
    .metric .sp-bar .is-wip { background: var(--primary); }

    .metric .metric-aside {
        margin-top: 8px;
        padding-top: 8px;
        border-top: 1px solid var(--border);
        color: var(--foreground);
        font-size: 0.78rem;
        line-height: 1.4;
    }

    .metric .metric-aside strong { font-variant-numeric: tabular-nums; }

    .compare {
        width: 100%;
        min-width: 420px;
        border-collapse: collapse;
        font-size: 0.9rem;
    }

    .compare th,
    .compare td {
        padding: 10px 12px;
        border-bottom: 1px solid var(--border);
        text-align: right;
        vertical-align: middle;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .compare th:first-child,
    .compare td:first-child { text-align: left; color: var(--foreground); white-space: normal; }

    .compare thead th {
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .compare thead th small {
        display: block;
        margin-top: 3px;
        font-size: 0.68rem;
        font-weight: 500;
        letter-spacing: 0.02em;
        text-transform: none;
    }

    .compare tbody tr:last-child td { border-bottom: 0; }
    .compare td.is-lead { color: var(--accent-foreground); font-weight: 650; }
    .compare tbody tr:hover { background: var(--muted); }

    .assumptions {
        margin: 14px 0 0;
        padding: 14px 0 0 18px;
        border-top: 1px solid var(--border);
        color: var(--foreground);
        font-size: 0.85rem;
        line-height: 1.55;
    }

    .assumptions li { margin: 4px 0; }
    .assumptions code { font-size: 0.8em; }

    .epics {
        width: 100%;
        min-width: 620px;
        border-collapse: collapse;
        font-size: 0.84rem;
    }

    .epics th,
    .epics td {
        padding: 10px 12px;
        border-bottom: 1px solid var(--border);
        text-align: right;
        vertical-align: top;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .epics th {
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .epics th:first-child,
    .epics td:first-child { min-width: 180px; text-align: left; white-space: normal; }

    .epics tbody tr:hover { background: var(--muted); }
    .epics .epic-title { display: block; margin-top: 2px; color: var(--foreground); }
    .epics .is-blank { color: var(--muted-foreground); }
    .epics tfoot td { color: var(--foreground); font-weight: 650; border-bottom: 0; }
    .forecast-panel .epics-note { margin: 14px 0 0; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $specs = is_array($specs ?? null) ? $specs : ['total' => 0, 'done' => 0, 'wip' => 0, 'todo' => 0, 'unsized' => 0];
        $points = is_array($points ?? null) ? $points : ['total' => 0, 'done' => 0, 'wip' => 0, 'todo' => 0, 'remaining' => 0];
        $human = is_array($human ?? null) ? $human : ['hours_total' => 0.0, 'hours_remaining' => 0.0, 'sprints_total' => 0, 'sprints_remaining' => 0];
        $ai = is_array($ai ?? null) ? $ai : ['basis' => 'model', 'optimistic' => [], 'realistic' => []];
        $model = is_array($model ?? null) ? $model : [];
        $hoursPerPoint = is_array($hours_per_point ?? null) ? $hours_per_point : ['value' => 0.0, 'source' => 'settings', 'effort' => 'STANDARD', 'planned_specs' => 0];
        $sprint = is_array($sprint ?? null) ? $sprint : ['hours_per_day' => 6.0, 'days_per_week' => 5, 'weeks' => 2, 'hours' => 60.0, 'source' => 'default'];
        $measured = is_array($measured ?? null) ? $measured : null;
        $epics = is_array($epics ?? null) ? $epics : [];
        $versionRows = is_array($versions ?? null) ? $versions : [];
        $scope = is_array($scope ?? null) ? $scope : ['enabled' => false, 'selected' => [], 'versions' => []];
        $scoped = ($scope['selected'] ?? []) !== [];
        $riskLabel = ['late' => 'Late', 'overdue' => 'Overdue', 'on_track' => 'On track'];
        $assumptions = is_array($assumptions ?? null) ? $assumptions : [];
        $isMeasured = ($ai['basis'] ?? 'model') === 'measured';
        $realistic = is_array($ai['realistic'] ?? null) ? $ai['realistic'] : [];
        $optimistic = is_array($ai['optimistic'] ?? null) ? $ai['optimistic'] : [];
        $n = fn (float|int|null $value): string => ForecastService::number((float) ($value ?? 0));
        $times = fn (float|int|null $value): string => ForecastService::times($value === null ? null : (float) $value);
        $share = fn (int $part): int => ($points['total'] ?? 0) > 0 ? (int) round($part / $points['total'] * 100) : 0;
?>

    <header class="page-head">
        <div>
            <h2>Forecast</h2>
            <p class="sub">How long the backlog takes: one person on two-week sprints, and the same work with Partitura. The points and statuses are the Board's; the hours a point stands for are the ones <a href="<?= $this->e($this->url('partitura.dashboard.economics')) ?>">Economics</a> prices with.</p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.forecast.report', $scoped ? ['version' => implode(',', $scope['selected'])] : [])) ?>"><?= $this->icon('download') ?>Download <?= $this->e($scoped ? 'scoped ' : '') ?>report.md</a>
        </div>
    </header>

    <?php if (($scope['enabled'] ?? false) && ($scope['versions'] ?? []) !== []): ?>
        <?= $this->include('dashboard/partials/version-scope', ['scope' => $scope, 'scopeRoute' => 'partitura.dashboard.forecast'], get_defined_vars()) ?>
    <?php endif ?>

    <?php if (($specs['total'] ?? 0) === 0 && $scoped): ?>
        <section class="card">
            <div class="empty">
                <p><strong>No story targets the versions in scope.</strong> <a href="<?= $this->e($this->url('partitura.dashboard.forecast', ['version' => 'all'])) ?>">Forecast every version</a>.</p>
            </div>
        </section>
    <?php elseif (($specs['total'] ?? 0) === 0): ?>
        <section class="card">
            <div class="empty">
                <p><strong>No specs in the backlog yet.</strong> Once the backlog holds user stories with story points, this page says how many hours and sprints they take for one person, and what the same work takes with Partitura.</p>
            </div>
        </section>
    <?php else: ?>
        <div class="metrics">
            <div class="card metric">
                <div class="metric-label">Story points</div>
                <div class="metric-value"><?= $this->e($points['total']) ?> SP</div>
                <div class="metric-note"><?= $this->e($points['done']) ?> done · <?= $this->e($points['wip']) ?> in progress or review · <?= $this->e($points['todo']) ?> to do</div>
                <div class="sp-bar" role="img" aria-label="<?= $this->e($share($points['done'])) ?>% of the story points done, <?= $this->e($share($points['wip'])) ?>% in progress or review">
                    <span class="is-done" style="width: <?= $this->e($share($points['done'])) ?>%"></span><span class="is-wip" style="width: <?= $this->e($share($points['wip'])) ?>%"></span>
                </div>
            </div>
            <div class="card metric">
                <div class="metric-label">Sprints · 1 person</div>
                <div class="metric-value"><?= $this->e($human['sprints_total']) ?></div>
                <div class="metric-note"><?= $this->e($human['sprints_remaining']) ?> remaining · two weeks of <?= $this->e($n($sprint['hours'])) ?> h each</div>
            </div>
            <div class="card metric">
                <div class="metric-label">Hours per story point</div>
                <div class="metric-value"><?= $this->e($n($hoursPerPoint['value'])) ?> h</div>
                <div class="metric-note">
                    <?php if (($hoursPerPoint['source'] ?? 'settings') === 'plans'): ?>
                        From <?= $this->e($hoursPerPoint['planned_specs']) ?> planned <?= $this->e($hoursPerPoint['planned_specs'] === 1 ? 'spec' : 'specs') ?>, for one person
                    <?php else: ?>
                        Assumed · effort <?= $this->e($hoursPerPoint['effort']) ?>, for one person
                    <?php endif ?>
                </div>
                <?php if ($measured !== null): ?>
                    <div class="metric-aside">With Partitura: <strong><?= $this->e($n($measured['hours_per_point'])) ?> h</strong> per point, measured on <?= $this->e($measured['specs']) ?> delivered <?= $this->e($measured['specs'] === 1 ? 'spec' : 'specs') ?></div>
                <?php endif ?>
            </div>
            <div class="card metric">
                <div class="metric-label">Hours · 1 person</div>
                <div class="metric-value"><?= $this->e($n($human['hours_total'])) ?> h</div>
                <div class="metric-note"><?= $this->e($n($human['hours_remaining'])) ?> h remaining · <?= $this->e($points['remaining']) ?> SP still open</div>
            </div>
        </div>

        <section class="card panel forecast-panel" id="compare-panel">
            <h3>Human vs AI</h3>
            <p class="hint">
                <?php if ($isMeasured): ?>
                    One person without an agent, beside what Partitura took per point on the delivered specs of this project.
                    <?php if (! empty($measured['thin'])): ?>
                        The measure rests on <?= $this->e($measured['specs']) ?> <?= $this->e($measured['specs'] === 1 ? 'spec' : 'specs') ?>: a first reading, not a rate.
                    <?php endif ?>
                <?php else: ?>
                    One person writing every line, beside the same work with Partitura: an agent writes most of the code, a person steers, reviews, and approves. It is the model <a href="<?= $this->e($this->url('partitura.dashboard.economics')) ?>#eco-ai">Economics</a> prices with — the building hours shrink, review and coordination do not. No delivered spec has hours in the ledger yet, so the AI side is a range, not a measure.
                <?php endif ?>
            </p>
            <div class="table-wrap">
            <table class="compare" id="compare-table">
                <thead>
                    <tr>
                        <th></th>
                        <th>Human<small>one person</small></th>
                        <?php if ($isMeasured): ?>
                            <th>AI<small>measured</small></th>
                        <?php else: ?>
                            <th>AI optimistic<small><?= $this->e($model['optimistic']['level'] ?? 'agentic') ?> · −<?= $this->e($model['optimistic']['saved_pct'] ?? 0) ?>% hours</small></th>
                            <th>AI realistic<small><?= $this->e($model['realistic']['level'] ?? 'typical') ?> · −<?= $this->e($model['realistic']['saved_pct'] ?? 0) ?>% hours</small></th>
                        <?php endif ?>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Hours</td>
                        <td><?= $this->e($n($human['hours_total'])) ?> h</td>
                        <?php if (! $isMeasured): ?>
                            <td><?= $this->e($n($optimistic['hours_total'] ?? 0)) ?> h</td>
                        <?php endif ?>
                        <td class="is-lead"><?= $this->e($n($realistic['hours_total'] ?? 0)) ?> h</td>
                    </tr>
                    <tr>
                        <td>Hours remaining</td>
                        <td><?= $this->e($n($human['hours_remaining'])) ?> h</td>
                        <?php if (! $isMeasured): ?>
                            <td><?= $this->e($n($optimistic['hours_remaining'] ?? 0)) ?> h</td>
                        <?php endif ?>
                        <td class="is-lead"><?= $this->e($n($realistic['hours_remaining'] ?? 0)) ?> h</td>
                    </tr>
                    <tr>
                        <td>Sprints</td>
                        <td><?= $this->e($human['sprints_total']) ?></td>
                        <?php if (! $isMeasured): ?>
                            <td><?= $this->e($optimistic['sprints_total'] ?? 0) ?></td>
                        <?php endif ?>
                        <td class="is-lead"><?= $this->e($realistic['sprints_total'] ?? 0) ?></td>
                    </tr>
                    <tr>
                        <td>Sprints remaining</td>
                        <td><?= $this->e($human['sprints_remaining']) ?></td>
                        <?php if (! $isMeasured): ?>
                            <td><?= $this->e($optimistic['sprints_remaining'] ?? 0) ?></td>
                        <?php endif ?>
                        <td class="is-lead"><?= $this->e($realistic['sprints_remaining'] ?? 0) ?></td>
                    </tr>
                    <tr>
                        <td>Speed-up</td>
                        <td>1×</td>
                        <?php if (! $isMeasured): ?>
                            <td><?= $this->e($times($optimistic['speedup'] ?? null)) ?></td>
                        <?php endif ?>
                        <td class="is-lead"><?= $this->e($times($realistic['speedup'] ?? null)) ?></td>
                    </tr>
                </tbody>
            </table>
            </div>
            <ul class="assumptions" id="forecast-assumptions">
                <?php foreach ($assumptions as $assumption): ?>
                    <li><?= $this->e($assumption) ?></li>
                <?php endforeach ?>
            </ul>
        </section>

        <?php if ($versionRows !== []): ?>
            <section class="card panel forecast-panel" id="versions-panel">
                <h3>By version</h3>
                <p class="hint">What each version still needs, oldest first: story points, the hours left for one person and with Partitura (<?= $this->e($isMeasured ? 'measured' : 'the realistic case') ?>), the sprints left, and the day its last open story is forecast to land on the <a href="<?= $this->e($this->url('partitura.dashboard.plan')) ?>">Plan</a> against its milestone.</p>
                <div class="table-wrap">
                <table class="epics" id="versions-table">
                    <thead>
                        <tr>
                            <th>Version</th>
                            <th>Specs</th>
                            <th>SP</th>
                            <th>Done</th>
                            <th>Human left</th>
                            <th>AI left</th>
                            <th>Sprints left</th>
                            <th>Forecast</th>
                            <th>Milestone</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($versionRows as $row): ?>
                            <tr>
                                <td>
                                    <?php if ($row['version'] === VersionService::NONE): ?>
                                        <span class="is-blank">No version</span>
                                    <?php else: ?>
                                        <strong><a href="<?= $this->e($this->url('partitura.dashboard.versions.show', ['version' => $row['version']])) ?>">v<?= $this->e($row['version']) ?></a></strong>
                                        <span class="epic-title"><?= $this->e($row['title']) ?><?= $this->e($row['title'] !== '' ? ' · ' : '') ?><?= $this->e(str_replace('_', ' ', $row['status'])) ?></span>
                                    <?php endif ?>
                                </td>
                                <td><?= $this->e($row['specs']) ?></td>
                                <td class="<?= $this->classes(['is-blank' => $row['points'] === 0]) ?>"><?= $this->e($row['points']) ?></td>
                                <td class="<?= $this->classes(['is-blank' => $row['points_done'] === 0]) ?>"><?= $this->e($row['points_done']) ?></td>
                                <td class="<?= $this->classes(['is-blank' => $row['points_remaining'] === 0]) ?>"><?= $this->e($n($row['human_hours_remaining'])) ?> h</td>
                                <td class="<?= $this->classes(['is-blank' => $row['points_remaining'] === 0]) ?>"><?= $this->e($n($row['ai_hours_remaining'])) ?> h</td>
                                <td class="<?= $this->classes(['is-blank' => $row['points_remaining'] === 0]) ?>"><?= $this->e($row['sprints_remaining']) ?></td>
                                <td class="<?= $this->classes(['is-blank' => $row['forecast_end'] === null]) ?>"><?= $this->e($row['forecast_end'] ?? '—') ?></td>
                                <td class="<?= $this->classes(['is-blank' => $row['milestone'] === null]) ?>">
                                    <?php if (is_array($row['milestone'])): ?>
                                        <?= $this->e($row['milestone']['date']) ?>
                                        <?php if ($row['risk'] !== null): ?>
                                            <span class="<?= $this->classes(['chip', 'stale' => in_array($row['risk'], ['late', 'overdue'], true), 'live' => $row['risk'] === 'on_track']) ?>"><?= $this->e($riskLabel[$row['risk']] ?? $row['risk']) ?></span>
                                        <?php endif ?>
                                    <?php else: ?>
                                        —
                                    <?php endif ?>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
                </div>
                <p class="hint epics-note">Sprints are counted version by version and rounded up. The forecast day comes from the delivery chart, which orders open work by priority and blockers, not by version.</p>
            </section>
        <?php endif ?>

        <section class="card panel forecast-panel" id="epics-panel">
            <h3>By epic</h3>
            <p class="hint">Story points, hours for one person, hours with Partitura (<?= $this->e($isMeasured ? 'measured' : 'the realistic case') ?>), and the sprints one person needs. The specs without an epic close the list.</p>
            <div class="table-wrap">
            <table class="epics" id="epics-table">
                <thead>
                    <tr>
                        <th>Epic</th>
                        <th>Specs</th>
                        <th>SP</th>
                        <th>Done</th>
                        <th>Human</th>
                        <th>AI <?= $this->e($isMeasured ? 'measured' : 'realistic') ?></th>
                        <th>Sprints</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($epics as $epic): ?>
                        <tr>
                            <td>
                                <?php if ($epic['code'] !== null): ?>
                                    <strong><?= $this->e($epic['code']) ?></strong>
                                    <span class="epic-title"><?= $this->e($epic['title']) ?></span>
                                <?php else: ?>
                                    <span class="is-blank"><?= $this->e($epic['title']) ?></span>
                                <?php endif ?>
                            </td>
                            <td><?= $this->e($epic['specs']) ?></td>
                            <td class="<?= $this->classes(['is-blank' => $epic['points'] === 0]) ?>"><?= $this->e($epic['points']) ?></td>
                            <td class="<?= $this->classes(['is-blank' => $epic['points_done'] === 0]) ?>"><?= $this->e($epic['points_done']) ?></td>
                            <td class="<?= $this->classes(['is-blank' => $epic['points'] === 0]) ?>"><?= $this->e($n($epic['human_hours'])) ?> h</td>
                            <td class="<?= $this->classes(['is-blank' => $epic['points'] === 0]) ?>"><?= $this->e($n($epic['ai_hours'])) ?> h</td>
                            <td class="<?= $this->classes(['is-blank' => $epic['points'] === 0]) ?>"><?= $this->e($epic['sprints']) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td><?= $this->e($scoped ? 'Versions in scope' : 'Whole backlog') ?></td>
                        <td><?= $this->e($specs['total']) ?></td>
                        <td><?= $this->e($points['total']) ?></td>
                        <td><?= $this->e($points['done']) ?></td>
                        <td><?= $this->e($n($human['hours_total'])) ?> h</td>
                        <td><?= $this->e($n($realistic['hours_total'] ?? 0)) ?> h</td>
                        <td><?= $this->e($human['sprints_total']) ?></td>
                    </tr>
                </tfoot>
            </table>
            </div>
            <p class="hint epics-note">Sprints are counted epic by epic and rounded up, so their sum can exceed the sprints of the whole backlog.</p>
        </section>
    <?php endif ?>
<?php $this->stop() ?>
