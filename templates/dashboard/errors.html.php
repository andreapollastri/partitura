<?php

use Carbon\Carbon;
use Partitura\Service\BoogleService;
use Partitura\Support\Str;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Errors') ?>

<?php $this->push('styles') ?>
<style>
    .errors-page { display: flex; flex-direction: column; gap: 20px; }
    .errors-page .page-head, .errors-page .metrics { margin-bottom: 0; }

    .verdict {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 16px 18px;
        border: 1px solid color-mix(in srgb, var(--tone) 40%, var(--border));
        border-radius: var(--radius-xl);
        background: color-mix(in srgb, var(--tone) 9%, var(--card));
        --tone: var(--warn-fill);
    }

    .verdict.is-pass { --tone: var(--ok-fill); }
    .verdict.is-fail { --tone: var(--danger-fill); }
    .verdict.is-calm { --tone: var(--primary); }
    .verdict .icon { flex: none; width: 22px; height: 22px; margin-top: 1px; color: color-mix(in srgb, var(--tone) 62%, var(--foreground)); }
    .verdict strong { display: block; font-size: 1.02rem; font-weight: 650; }
    .verdict p { margin: 3px 0 0; color: var(--foreground); font-size: 0.9rem; line-height: 1.5; max-width: 84ch; }

    .metric-value { font-variant-numeric: tabular-nums; }

    /* one series, so no legend: the title says what the bars are */
    .days { padding: 18px 20px 14px; }
    .days h3 { margin: 0 0 2px; font-size: 1rem; }
    .days .hint { margin: 0 0 14px; }

    .days-plot {
        display: grid;
        grid-template-columns: repeat(var(--days), minmax(0, 1fr));
        align-items: end;
        gap: 2px;
        height: 120px;
        padding: 0;
        margin: 0;
        list-style: none;
        border-bottom: 1px solid var(--input);
    }

    .days-plot li {
        position: relative;
        display: flex;
        align-items: flex-end;
        justify-content: center;
        height: 100%;
        outline: none;
    }

    .days-plot .bar {
        width: min(100%, 26px);
        height: var(--height);
        min-height: 0;
        border-radius: 4px 4px 0 0;
        background: var(--bar);
    }

    .days-plot li.is-empty .bar { height: 2px; border-radius: 0; background: var(--input); }
    .days-plot li:is(:hover, :focus-visible) .bar { background: var(--bar-strong); }
    .days-plot li:is(:hover, :focus-visible)::before { content: ''; position: absolute; inset: 0; background: color-mix(in srgb, var(--foreground) 5%, transparent); border-radius: 4px 4px 0 0; }

    .days-plot .tip {
        position: absolute;
        bottom: calc(100% + 6px);
        left: 50%;
        z-index: 2;
        display: none;
        padding: 6px 10px;
        border: 1px solid var(--input);
        border-radius: var(--radius-sm);
        background: var(--card);
        box-shadow: 0 6px 18px color-mix(in srgb, var(--foreground) 14%, transparent);
        color: var(--foreground);
        font-size: 0.78rem;
        line-height: 1.35;
        white-space: nowrap;
        transform: translateX(-50%);
        pointer-events: none;
    }

    .days-plot .tip b { display: block; font-variant-numeric: tabular-nums; }
    .days-plot li:is(:hover, :focus-visible) .tip { display: block; }
    .days-plot li:nth-child(-n+2) .tip { left: 0; transform: none; }
    .days-plot li:nth-last-child(-n+2) .tip { left: auto; right: 0; transform: none; }

    .days-axis {
        display: flex;
        justify-content: space-between;
        margin-top: 6px;
        color: var(--muted-foreground);
        font-size: 0.74rem;
        font-variant-numeric: tabular-nums;
    }

    .days { --bar: #2a78d6; --bar-strong: #1c5cab; }

    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) .days { --bar: #3987e5; --bar-strong: #6aa6ee; }
    }

    :root[data-theme="dark"] .days { --bar: #3987e5; --bar-strong: #6aa6ee; }

    .days details { margin-top: 12px; font-size: 0.84rem; }
    .days details summary { color: var(--muted-foreground); cursor: pointer; }
    .days details table { margin-top: 8px; width: auto; font-size: 0.84rem; font-variant-numeric: tabular-nums; }
    .days details :is(th, td) { padding: 4px 18px 4px 0; text-align: left; border: 0; }
    .days details td:last-child, .days details th:last-child { text-align: right; padding-right: 0; }

    .tools {
        display: flex;
        align-items: end;
        justify-content: space-between;
        gap: 10px 16px;
        flex-wrap: wrap;
    }

    .tools .field { flex: 1 1 260px; max-width: 420px; }
    .toggles { display: flex; flex-wrap: wrap; gap: 6px; }

    .toggle {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 36px;
        padding: 0 13px;
        border: 1px solid var(--input);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font: inherit;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
    }

    .toggle b { color: var(--muted-foreground); font-weight: 600; font-variant-numeric: tabular-nums; }
    .toggle:hover { border-color: var(--primary); color: var(--primary); }

    .toggle[aria-pressed="true"] {
        border-color: color-mix(in srgb, var(--primary) 55%, var(--border));
        background: var(--secondary);
        color: var(--accent-foreground);
    }

    .findings { padding: 0; overflow: hidden; }
    .finding { border-top: 1px solid var(--border); }
    .finding:first-child { border-top: 0; }
    .finding[hidden] { display: none; }

    .finding > summary {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 8px 14px;
        padding: 14px 18px;
        cursor: pointer;
        list-style: none;
    }

    .finding > summary::-webkit-details-marker { display: none; }
    .finding > summary:hover { background: var(--muted); }
    .finding[open] > summary { background: var(--muted); }

    /* how many times: the first thing to know about an error */
    .times {
        display: inline-flex;
        align-items: baseline;
        justify-content: center;
        gap: 3px;
        flex: none;
        min-width: 64px;
        padding: 4px 10px;
        border-radius: var(--radius-sm);
        background: var(--accent);
        color: var(--foreground);
        font-size: 0.95rem;
        font-weight: 650;
        font-variant-numeric: tabular-nums;
    }

    .times small { color: var(--muted-foreground); font-size: 0.68rem; font-weight: 600; }

    .finding-title { min-width: 0; }
    .finding-title strong { display: block; font-size: 0.95rem; font-weight: 600; overflow-wrap: anywhere; }
    .finding-title small { display: block; margin-top: 2px; color: var(--muted-foreground); font-size: 0.78rem; line-height: 1.4; overflow-wrap: anywhere; }
    .finding-title code { padding: 0; background: transparent; font-size: 0.76rem; }

    .state {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        border: 1px solid var(--border);
        background: var(--card);
        color: var(--foreground);
        font-size: 0.72rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .state.is-new { border-color: color-mix(in srgb, var(--warn-fill) 55%, var(--border)); color: var(--warn); }
    .state.is-in_backlog { border-color: color-mix(in srgb, var(--primary) 45%, var(--border)); color: var(--accent-foreground); }
    .state.is-ignored { color: var(--muted-foreground); }
    .state.is-returned { border-color: color-mix(in srgb, var(--danger-fill) 55%, var(--border)); color: var(--danger); }

    @media (max-width: 639px) {
        .finding > summary { grid-template-columns: minmax(0, 1fr) auto; }
        .finding > summary .times { justify-self: start; }
        .finding > summary .finding-title { grid-column: 1 / -1; grid-row: 2; }
    }

    .finding-body {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px 28px;
        padding: 4px 18px 20px;
        background: var(--muted);
    }

    @media (min-width: 900px) {
        .finding-body { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); }
    }

    .finding-body h4 {
        margin: 0 0 4px;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .finding-body p { margin: 0 0 14px; font-size: 0.9rem; line-height: 1.6; overflow-wrap: anywhere; }
    .finding-body p:last-child { margin-bottom: 0; }
    .finding-body .said { font-family: var(--font-mono); font-size: 0.82rem; }
    .finding-facts { margin: 0; font-size: 0.86rem; }
    .finding-facts div { display: grid; grid-template-columns: 108px minmax(0, 1fr); gap: 10px; padding: 7px 0; border-top: 1px solid var(--border); }
    .finding-facts div:first-child { border-top: 0; padding-top: 0; }
    .finding-facts dt { color: var(--muted-foreground); }
    .finding-facts dd { margin: 0; overflow-wrap: anywhere; }
    .finding-facts code { padding: 0; background: transparent; font-size: 0.8rem; }

    .none { padding: 30px 20px; text-align: center; color: var(--muted-foreground); }
    .none[hidden] { display: none; }

    .closed-list { margin: 0; padding: 0; list-style: none; font-size: 0.88rem; }
    .closed-list li { display: flex; flex-wrap: wrap; gap: 4px 10px; padding: 8px 0; border-top: 1px solid var(--border); overflow-wrap: anywhere; }
    .closed-list li:first-child { border-top: 0; }
    .closed-list small { color: var(--muted-foreground); }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $service = BoogleService::class;
        $read = is_array($boogle ?? null) ? $boogle : null;
        $providerLabel = $read['provider_label'] ?? $provider_label ?? (is_array($status ?? null) ? ($status['provider_label'] ?? null) : null) ?? 'the error tracker';
        $isBoogle = ($read['provider'] ?? $provider ?? null) === 'boogle';
        $all = $read['errors'] ?? [];
        $bugs = array_values(array_filter($all, fn (array $error): bool => $error['kind'] === $service::ERROR));
        $outages = array_values(array_filter($all, fn (array $error): bool => $error['kind'] === $service::OUTAGE));
        $project = $read['project'] ?? null;
        $counts = $read['counts'] ?? [];
        $days = $read['days'] ?? [];
        $peak = max(1, ...array_column($days, 'count') ?: [1]);
        $thrownLately = array_sum(array_column($days, 'count'));

        $when = fn (?string $iso): string => $iso ? Carbon::parse($iso)->format('M j, Y · H:i') : '—';
        $day = fn (?string $iso): string => $iso ? Carbon::parse($iso)->format('M j') : '—';
        $times = fn (int $number): string => number_format($number).' '.($number === 1 ? 'time' : 'times');
        $stateLabel = ['new' => 'No decision yet', 'in_backlog' => 'In the backlog', 'ignored' => 'Left as it is'];

        $tone = match (true) {
            $read === null => 'warn',
            ($counts['returned'] ?? 0) > 0 => 'fail',
            ($counts['new'] ?? 0) > 0 => 'warn',
            ($counts['errors'] ?? 0) === 0 && ($counts['outages'] ?? 0) === 0 => 'pass',
            default => 'calm',
        };

        $headline = match ($tone) {
            'fail' => 'An error came back after its fix',
            'warn' => 'There are errors nobody decided about',
            'pass' => 'Nothing is open',
            default => 'Every open error has a decision',
        };
?>

    <div class="errors-page">
        <header class="page-head">
            <div>
                <h2>Errors</h2>
                <?php if ($enabled): ?>
                    <p class="sub">What the running application threw, as <?= $this->e($providerLabel) ?> recorded it: one row for each bug, however many times it happened, with what was decided about it.</p>
                <?php else: ?>
                    <p class="sub">Boogle records the exceptions the running application throws, and whether it answers. Partitura reads those errors and brings each bug into the workflow.</p>
                    <p class="sub">Use <a href="https://boogle.web.ap.it/">Boogle</a> for this project: send the exceptions with <code>andreapollastri/boogle-client</code>, put the address and token in <code>.env.local</code>, then turn the link on with <code>php bin/console partitura:settings-set --boogle=YES</code>.</p>
                    <details class="errors-providers" style="margin-top: 4px">
                        <summary class="sub" style="cursor: pointer; color: var(--muted-foreground); list-style: none">Other trackers you can use instead</summary>
                        <ul class="sub" style="margin: 8px 0 0; padding-left: 1.2rem; color: var(--foreground); line-height: 1.55; max-width: 84ch">
                            <li><strong>Sentry</strong> — <code>sentry/sentry-symfony</code> · <code>--errors-provider=sentry</code></li>
                            <li><strong>Bugsnag</strong> — <code>bugsnag/bugsnag-symfony</code> · <code>--errors-provider=bugsnag</code></li>
                            <li><strong><a href="https://flareapp.io/" target="_blank" rel="noopener">Flare</a></strong> — by Spatie · <code>--errors-provider=flare</code></li>
                            <li><strong><a href="https://www.datadoghq.com/" target="_blank" rel="noopener">Datadog</a></strong> — Error Tracking, or the error logs · <code>--errors-provider=datadog</code></li>
                            <li><strong>Rollbar</strong> — <code>--errors-provider=rollbar</code></li>
                            <li><strong>Honeybadger</strong> — <code>--errors-provider=honeybadger</code></li>
                            <li><strong>AWS CloudWatch Logs</strong> — read with the AWS CLI · <code>--errors-provider=cloudwatch</code></li>
                        </ul>
                        <p class="hint" style="margin: 8px 0 0">Turn it on with <code>/mate-partitura-error</code>, which asks which tracker to read — Boogle or one of these — or with <code>php bin/console partitura:settings-set --errors=YES --errors-provider=…</code>. What each tracker needs in <code>.env.local</code> is in <code>.partitura/integrations.md</code> → Production errors.</p>
                    </details>
                <?php endif ?>
                <?php if ($project): ?>
                    <div class="chips" style="margin-top: 12px">
                        <span class="chip current"><?= $this->e($project['title']) ?></span>
                        <?php if ($project['group'] !== ''): ?>
                            <span class="chip"><?= $this->e($project['group']) ?></span>
                        <?php endif ?>
                        <span class="chip"><?= $this->e($project['uptime'] ? 'Uptime watched' : 'Uptime not watched') ?></span>
                        <span class="chip">Read <?= $this->e($when($read['fetched_at'])) ?></span>
                    </div>
                <?php endif ?>
            </div>
            <?php if ($enabled): ?>
                <div class="page-actions">
                    <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.errors', ['refresh' => 1])) ?>" title="Ask the tracker again instead of showing what was read a few minutes ago"><?= $this->icon('refresh') ?>Read again</a>
                    <?php if ($read): ?>
                        <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.errors.report')) ?>"><?= $this->icon('download') ?>Download report (.md)</a>
                    <?php endif ?>
                </div>
            <?php endif ?>
        </header>

        <?php if ($enabled && $error): ?>
            <div class="flash flash--error" role="alert">
                <strong><?= $this->e($error) ?></strong>
                <?php if ($hint): ?>
                    <span><?= $this->e($hint) ?></span>
                <?php endif ?>
            </div>
            <?php if (! empty($status['hints'])): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 8px; font-size: 1rem">What to check</h3>
                    <ul class="notes" style="margin: 0; padding-left: 1.1rem; color: var(--foreground); font-size: 0.9rem; line-height: 1.6">
                        <?php foreach ($status['hints'] as $line): ?>
                            <li><?= $this->e($line) ?></li>
                        <?php endforeach ?>
                    </ul>
                    <p class="hint" style="margin: 12px 0 0">Check from the terminal: <code>php bin/console partitura:errors-status</code></p>
                </section>
            <?php endif ?>
        <?php elseif ($enabled): ?>
            <div class="<?= $this->classes(['verdict', 'is-'.$tone]) ?>" role="status">
                <?= $this->icon($tone === 'pass' ? 'check' : 'info') ?>
                <div>
                    <strong><?= $this->e($headline) ?></strong>
                    <p><?= $this->e($read['summary']) ?> An error in the backlog is not fixed yet: it stays here until <?= $this->e($providerLabel) ?> holds it as fixed.</p>
                </div>
            </div>

            <section class="metrics" aria-label="Open errors in numbers">
                <div class="card metric">
                    <div class="metric-label">Open errors</div>
                    <div class="metric-value"><?= $this->e(number_format($counts['errors'])) ?></div>
                    <div class="metric-note"><?= $this->e($counts['errors'] === 1 ? 'bug' : 'bugs') ?>, thrown <?= $this->e($times($counts['occurrences'])) ?></div>
                </div>
                <div class="card metric">
                    <div class="metric-label">No decision yet</div>
                    <div class="metric-value"><?= $this->e(number_format($counts['new'])) ?></div>
                    <div class="metric-note">to hand to triage</div>
                </div>
                <div class="card metric">
                    <div class="metric-label">In the backlog</div>
                    <div class="metric-value"><?= $this->e(number_format($counts['in_backlog'])) ?></div>
                    <div class="metric-note"><?= $this->e($counts['returned'] > 0 ? $counts['returned'].' back after the fix' : 'a spec fixes each one') ?></div>
                </div>
                <div class="card metric">
                    <div class="metric-label">Outages</div>
                    <div class="metric-value"><?= $this->e(number_format($counts['outages'])) ?></div>
                    <div class="metric-note"><?= $this->e($project['uptime'] ? 'times the application did not answer' : ($isBoogle ? 'the uptime monitor is off in Boogle' : $providerLabel.' has no uptime monitor')) ?></div>
                </div>
            </section>

            <?php if ($bugs !== [] && $days !== []): ?>
                <section class="card days" aria-labelledby="days-title">
                    <h3 id="days-title">Errors thrown, day by day</h3>
                    <p class="hint">The open errors over the last <?= $this->e(count($days)) ?> days: <?= $this->e($times($thrownLately)) ?> in all. What was fixed and closed in <?= $this->e($providerLabel) ?> is not counted.</p>
                    <ul class="days-plot" style="--days: <?= $this->e(count($days)) ?>" role="img" aria-label="Errors thrown on each of the last <?= $this->e(count($days)) ?> days. The most in one day: <?= $this->e($peak) ?>.">
                        <?php foreach ($days as $point): ?>
                            <li class="<?= $this->classes(['is-empty' => $point['count'] === 0]) ?>" tabindex="0" style="--height: <?= $this->e(round($point['count'] / $peak * 100, 2)) ?>%">
                                <span class="bar"></span>
                                <span class="tip"><b><?= $this->e($times($point['count'])) ?></b><?= $this->e(Carbon::parse($point['date'])->format('D, M j')) ?></span>
                            </li>
                        <?php endforeach ?>
                    </ul>
                    <div class="days-axis">
                        <span><?= $this->e($day($days[0]['date'] ?? null)) ?></span>
                        <span>Most in a day: <?= $this->e(number_format($peak)) ?></span>
                        <span>Today</span>
                    </div>
                    <details>
                        <summary>The same numbers as a table</summary>
                        <table>
                            <thead><tr><th>Day</th><th>Thrown</th></tr></thead>
                            <tbody>
                                <?php foreach ($days as $point): ?>
                                    <tr><td><?= $this->e(Carbon::parse($point['date'])->format('D, M j')) ?></td><td><?= $this->e(number_format($point['count'])) ?></td></tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </details>
                </section>
            <?php endif ?>

            <?php if ($bugs === []): ?>
                <div class="card empty">
                    <p><?= $this->e($providerLabel) ?> holds no open error for <strong><?= $this->e($project['title']) ?></strong>.</p>
                </div>
            <?php else: ?>
                <div class="tools">
                    <label class="field">
                        Find an error
                        <input type="search" id="finding-filter" placeholder="A class, a file, a route, a code…" autocomplete="off">
                    </label>
                    <div class="toggles" role="group" aria-label="Show by decision">
                        <button type="button" class="toggle" data-state="" aria-pressed="true">All <b><?= $this->e($counts['errors']) ?></b></button>
                        <button type="button" class="toggle" data-state="new" aria-pressed="false">No decision yet <b><?= $this->e($counts['new']) ?></b></button>
                        <button type="button" class="toggle" data-state="in_backlog" aria-pressed="false">In the backlog <b><?= $this->e($counts['in_backlog']) ?></b></button>
                        <button type="button" class="toggle" data-state="ignored" aria-pressed="false">Left as they are <b><?= $this->e($counts['ignored']) ?></b></button>
                        <?php if ($counts['returned'] > 0): ?>
                            <button type="button" class="toggle" data-state="returned" aria-pressed="false">Back after a fix <b><?= $this->e($counts['returned']) ?></b></button>
                        <?php endif ?>
                    </div>
                </div>

                <section class="card findings" aria-label="Open errors, the ones thrown the most first">
                    <?php foreach ($bugs as $item): ?>
                        <details class="finding" data-state="<?= $this->e($item['state']) ?>" data-returned="<?= $this->e($item['returned'] ? '1' : '0') ?>" data-find="<?= $this->e(strtolower($item['class'].' '.$item['message'].' '.($item['where'] ?? '').' '.($item['request'] ?? '').' '.implode(' ', $item['codes']).' '.($item['spec'] ?? '').' '.$item['key'])) ?>">
                            <summary>
                                <span class="times" title="Thrown <?= $this->e($times($item['count'])) ?>"><?= $this->e(number_format($item['count'])) ?><small>×</small></span>
                                <span class="finding-title">
                                    <strong><?= $this->e($item['short']) ?><?= $this->e($item['message'] !== '' ? ': '.Str::limit($item['message'], 110) : '') ?></strong>
                                    <small><?= $this->e(implode(', ', array_slice($item['codes'], 0, 3))) ?><?= $this->e(count($item['codes']) > 3 ? ' +'.(count($item['codes']) - 3) : '') ?><?= $this->e($item['codes'] !== [] && $item['where'] !== null ? ' · ' : '') ?><code><?= $this->e($item['where']) ?></code> · last <?= $this->e(Carbon::parse($item['last_seen'])->diffForHumans()) ?></small>
                                </span>
                                <?php if ($item['returned']): ?>
                                    <span class="state is-returned">Back after <?= $this->e($item['spec']) ?></span>
                                <?php else: ?>
                                    <span class="state is-<?= $this->e($item['state']) ?>"><?= $this->e($item['state'] === 'in_backlog' ? $item['spec'] : $stateLabel[$item['state']]) ?></span>
                                <?php endif ?>
                            </summary>
                            <div class="finding-body">
                                <div>
                                    <?php if ($item['message'] !== ''): ?>
                                        <h4>What it said</h4>
                                        <p class="said"><?= $this->e($item['message']) ?></p>
                                    <?php endif ?>
                                    <h4>Decision</h4>
                                    <p>
                                        <?php if ($item['returned']): ?>
                                            Fixed by <a href="<?= $this->e($item['spec_url']) ?>"><?= $this->e($item['spec']) ?></a> and closed in <?= $this->e($providerLabel) ?> on <?= $this->e($when($item['resolved_at'])) ?>, then thrown again. The fix did not hold: run <code>/mate-partitura-error</code> to hand it to triage again.
                                        <?php elseif ($item['state'] === 'in_backlog'): ?>
                                            In the backlog as <a href="<?= $this->e($item['spec_url']) ?>"><?= $this->e($item['spec']) ?></a><?= $this->e($item['spec_status'] ? ', now '.$item['spec_status'] : '') ?>. Once the fix is released, close it in <?= $this->e($providerLabel) ?>: <code>php bin/console partitura:errors-resolve <?= $this->e(ltrim($item['codes'][0] ?? $item['key'], '#')) ?></code>
                                        <?php elseif ($item['state'] === 'ignored'): ?>
                                            Left as it is: <?= $this->e($item['reason']) ?>
                                        <?php else: ?>
                                            None yet. Run <code>/mate-partitura-error</code> to hand it to triage.
                                        <?php endif ?>
                                    </p>
                                </div>
                                <dl class="finding-facts">
                                    <div><dt>Exception</dt><dd><code><?= $this->e($item['class']) ?></code></dd></div>
                                    <?php if ($item['where'] !== null): ?>
                                        <div><dt>Where</dt><dd><code><?= $this->e($item['where']) ?></code><?= $this->e($item['in_vendor'] ? ' — in a package, called by the application' : '') ?></dd></div>
                                    <?php endif ?>
                                    <?php if ($item['request'] !== null): ?>
                                        <div><dt>Request</dt><dd><code><?= $this->e($item['request']) ?></code><?= $this->e($item['requests'] > 1 ? ' and '.($item['requests'] - 1).' other '.($item['requests'] === 2 ? 'route' : 'routes') : '') ?></dd></div>
                                    <?php endif ?>
                                    <div><dt>Thrown</dt><dd><?= $this->e($times($item['count'])) ?><?= $this->e($item['unseen'] > 0 ? ', '.$item['unseen'].' not opened in '.$providerLabel.' yet' : '') ?></dd></div>
                                    <div><dt>First</dt><dd><?= $this->e($when($item['first_seen'])) ?></dd></div>
                                    <div><dt>Last</dt><dd><?= $this->e($when($item['last_seen'])) ?></dd></div>
                                    <?php if ($item['codes'] !== []): ?>
                                        <div><dt>In <?= $this->e($providerLabel) ?></dt><dd><?= $this->e(implode(', ', array_slice($item['codes'], 0, 12))) ?><?= $this->e(count($item['codes']) > 12 ? ' and '.(count($item['codes']) - 12).' more' : '') ?></dd></div>
                                    <?php endif ?>
                                    <div><dt>Key</dt><dd><code><?= $this->e($item['key']) ?></code></dd></div>
                                </dl>
                            </div>
                        </details>
                    <?php endforeach ?>
                    <p class="none" id="finding-none" hidden>No error matches.</p>
                </section>

                <?php if ($read['truncated']): ?>
                    <p class="hint" style="margin: 0"><?= $this->e($providerLabel) ?> holds more open errors than were read: the counts are of the most recent ones.</p>
                <?php endif ?>
            <?php endif ?>

            <?php if ($outages !== []): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 4px; font-size: 1rem">Outages</h3>
                    <p class="hint" style="margin: 0 0 10px">Times the uptime monitor of <?= $this->e($providerLabel) ?> asked the application and got no answer. An outage is not a bug by itself: it is handed to triage only when asked.</p>
                    <ul class="closed-list">
                        <?php foreach ($outages as $item): ?>
                            <li>
                                <strong><?= $this->e($times($item['count'])) ?></strong>
                                <span><?= $this->e($item['message'] !== '' ? $item['message'] : $item['short']) ?></span>
                                <small>first <?= $this->e($when($item['first_seen'])) ?> · last <?= $this->e($when($item['last_seen'])) ?><?= $this->e($item['codes'] !== [] ? ' · '.implode(', ', array_slice($item['codes'], 0, 4)) : '') ?></small>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <?php if ($read['closed'] !== []): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 4px; font-size: 1rem">No longer open in <?= $this->e($providerLabel) ?></h3>
                    <p class="hint" style="margin: 0 0 10px">Errors that were decided about here and that <?= $this->e($providerLabel) ?> holds no more as open.</p>
                    <ul class="closed-list">
                        <?php foreach ($read['closed'] as $closed): ?>
                            <li>
                                <strong><?= $this->e($closed['class'] ?? $closed['key']) ?></strong>
                                <?php if (($closed['where'] ?? '') !== ''): ?>
                                    <code><?= $this->e($closed['where']) ?></code>
                                <?php endif ?>
                                <small><?= $this->e(($closed['state'] ?? '') === 'ignored' ? 'was left as it was' : 'fixed by '.($closed['spec'] ?? '—')) ?></small>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <p class="footer-note" style="margin: 0; text-align: left">
                Decisions are kept in <code><?= $this->e($read['ledger']) ?></code>. The user, the query string, and the payload of a request stay in <?= $this->e($providerLabel) ?>: this page shows the exception, the place in the code, and the route. Turn errors into work with <code>/mate-partitura-error</code>.
            </p>
        <?php endif ?>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        const filter = document.getElementById('finding-filter');
        const toggles = [...document.querySelectorAll('.toggle[data-state]')];
        const findings = [...document.querySelectorAll('.finding')];
        const none = document.getElementById('finding-none');

        if (findings.length === 0) {
            return;
        }

        let state = '';

        const apply = () => {
            const words = (filter ? filter.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;

            findings.forEach((finding) => {
                const text = finding.dataset.find || '';
                const inState = state === ''
                    || (state === 'returned' ? finding.dataset.returned === '1' : finding.dataset.state === state);
                const ok = inState && words.every((word) => text.includes(word));

                finding.hidden = !ok;

                if (ok) {
                    shown += 1;
                }
            });

            if (none) {
                none.hidden = shown > 0;
            }
        };

        toggles.forEach((toggle) => {
            toggle.addEventListener('click', () => {
                state = toggle.dataset.state || '';
                toggles.forEach((other) => other.setAttribute('aria-pressed', other === toggle ? 'true' : 'false'));
                apply();
            });
        });

        filter?.addEventListener('input', apply);
    })();
</script>
<?php $this->endPush() ?>
