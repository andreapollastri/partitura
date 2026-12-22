<?php

use Carbon\Carbon;
use Partitura\Service\GitGraphService;
use Partitura\Support\Collection;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Git') ?>

<?php $this->push('styles') ?>
<style>
    .git-filter { min-width: min(100%, 280px); }

    .git-panel { margin-bottom: 18px; }

    .git-panel h3 {
        margin: 0 0 4px;
        font-size: 1rem;
    }

    .git-panel .hint { margin: 0 0 18px; max-width: 80ch; }

    .heatmap {
        --week-count: <?= $this->e(count($weeks)) ?>;
        --gap: 3px;
        --dow-width: 26px;
        width: 100%;
    }

    .heatmap-scroll {
        overflow-x: auto;
        overflow-y: hidden;
        scrollbar-width: thin;
        padding-bottom: 4px;
    }

    .heatmap-grid {
        display: grid;
        grid-template-columns: var(--dow-width) minmax(0, 1fr);
        gap: 6px 8px;
        align-items: start;
        /* a day stays at least 11px wide; the year scrolls on a phone */
        min-width: calc(var(--dow-width) + var(--week-count) * 14px);
    }

    .heatmap-months {
        grid-column: 2;
        display: grid;
        grid-template-columns: repeat(var(--week-count), minmax(0, 1fr));
        gap: var(--gap);
        color: var(--muted-foreground);
        font-size: 0.7rem;
        line-height: 1.2;
        min-width: 0;
    }

    .heatmap-month {
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    /* The labels are laid over the rows instead of sizing them: on a phone
       a day is shorter than a line of text. The column stays in view while
       the year scrolls under it. */
    .heatmap-dow {
        grid-row: 2;
        position: sticky;
        left: 0;
        z-index: 1;
        align-self: stretch;
        background: var(--card);
        color: var(--muted-foreground);
        font-size: 0.64rem;
    }

    .heatmap-dow span {
        position: absolute;
        left: 0;
        right: 0;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        height: calc((100% - 6 * var(--gap)) / 7);
        padding-right: 3px;
        line-height: 1;
    }

    .heatmap-dow span:nth-child(2) { top: calc((100% + var(--gap)) / 7); }
    .heatmap-dow span:nth-child(4) { top: calc((100% + var(--gap)) / 7 * 3); }
    .heatmap-dow span:nth-child(6) { top: calc((100% + var(--gap)) / 7 * 5); }

    .heatmap-weeks {
        grid-row: 2;
        display: grid;
        grid-template-columns: repeat(var(--week-count), minmax(0, 1fr));
        gap: var(--gap);
        min-width: 0;
    }

    .heatmap-week {
        display: grid;
        grid-template-rows: repeat(7, minmax(0, 1fr));
        gap: var(--gap);
        min-width: 0;
    }

    .heatmap-cell {
        width: 100%;
        aspect-ratio: 1;
        min-height: 0;
        border-radius: 3px;
        background: var(--heat-0);
    }

    .heatmap-cell.out { opacity: 0.35; }
    .heatmap-cell.level-1 { background: var(--heat-1); }
    .heatmap-cell.level-2 { background: var(--heat-2); }
    .heatmap-cell.level-3 { background: var(--heat-3); }
    .heatmap-cell.level-4 { background: var(--heat-4); }

    .heatmap-legend {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 4px;
        margin-top: 12px;
        color: var(--muted-foreground);
        font-size: 0.72rem;
    }

    .heatmap-legend .heatmap-cell {
        width: 11px;
        height: 11px;
        flex: 0 0 11px;
    }

    /* ---- branches and history ----
       Four hues and a neutral, checked for colour-blind separation on both
       surfaces. The colour is never alone: every row names its branch. */
    .git-page {
        --git-main: #2a78d6;
        --git-develop: #e87ba4;
        --git-work: #008300;
        --git-ship: #eda100;
        --git-other: #8594a3;
        --lane: 20px;
        --row: 48px;
    }

    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) .git-page {
            --git-main: #3987e5;
            --git-develop: #d55181;
            --git-work: #008300;
            --git-ship: #c98500;
            --git-other: #8f9dab;
        }
    }

    :root[data-theme="dark"] .git-page {
        --git-main: #3987e5;
        --git-develop: #d55181;
        --git-work: #008300;
        --git-ship: #c98500;
        --git-other: #8f9dab;
    }

    .k-main { --kind: var(--git-main); }
    .k-develop { --kind: var(--git-develop); }
    .k-work { --kind: var(--git-work); }
    .k-ship { --kind: var(--git-ship); }
    .k-other { --kind: var(--git-other); }

    .git-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px 16px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }

    .git-head h3 { margin: 0 0 4px; }
    .git-head .hint { margin: 0; max-width: 78ch; }

    .git-filters { display: flex; align-items: end; gap: 10px; flex-wrap: wrap; }
    .git-filters .field { min-width: min(100%, 200px); }

    .swatch {
        flex: none;
        width: 10px;
        height: 10px;
        border-radius: 999px;
        background: var(--kind);
    }

    .swatch.is-line { width: 16px; height: 3px; border-radius: 2px; }

    .legend {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 18px;
        margin: 0 0 14px;
        padding: 0;
        list-style: none;
        color: var(--foreground);
        font-size: 0.8rem;
    }

    .legend li { display: inline-flex; align-items: center; gap: 7px; }
    .legend small { color: var(--muted-foreground); font-size: 0.74rem; font-variant-numeric: tabular-nums; }

    /* ---- branch table ---- */
    .branch-table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }

    .branch-table th {
        padding: 0 12px 8px;
        border-bottom: 1px solid var(--border);
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
        text-align: left;
        white-space: nowrap;
    }

    .branch-table td {
        padding: 11px 12px;
        border-bottom: 1px solid var(--border);
        vertical-align: top;
    }

    .branch-table tr:last-child td { border-bottom: 0; }
    .branch-table th:first-child, .branch-table td:first-child { padding-left: 0; }
    .branch-table th:last-child, .branch-table td:last-child { padding-right: 0; }
    .branch-table tr.is-current td { background: color-mix(in srgb, var(--secondary) 55%, transparent); }
    .branch-table tr.is-current td:first-child { box-shadow: inset 3px 0 0 var(--primary); padding-left: 10px; }

    .branch-name {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        min-width: 0;
    }

    .branch-name code {
        padding: 0;
        background: transparent;
        color: var(--foreground);
        font-size: 0.84rem;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .branch-type {
        padding: 1px 7px;
        border-radius: 999px;
        background: var(--accent);
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .branch-here {
        padding: 1px 8px;
        border-radius: 999px;
        background: var(--primary);
        color: var(--primary-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .branch-sub { display: block; margin-top: 3px; color: var(--muted-foreground); font-size: 0.78rem; line-height: 1.45; }
    .branch-subject { display: block; color: var(--foreground); overflow-wrap: anywhere; }

    .sha {
        font-family: var(--font-mono);
        font-size: 0.76rem;
        color: var(--muted-foreground);
        white-space: nowrap;
    }

    a.sha { color: var(--primary); }

    /* how far a branch is from the branch it is heading for */
    .gap { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 2px; width: 132px; margin-top: 6px; }
    .gap-side { display: flex; height: 6px; border-radius: 3px; background: var(--accent); overflow: hidden; }
    .gap-side.is-behind { justify-content: flex-end; }
    .gap-fill { display: block; height: 100%; min-width: 3px; }
    .gap-side.is-behind .gap-fill { background: var(--git-other); border-radius: 3px 0 0 3px; }
    .gap-side.is-ahead .gap-fill { background: var(--primary); border-radius: 0 3px 3px 0; }
    .gap-key { display: flex; justify-content: space-between; width: 132px; margin-top: 3px; color: var(--muted-foreground); font-size: 0.68rem; font-variant-numeric: tabular-nums; }

    .state { display: inline-flex; align-items: center; gap: 6px; color: var(--foreground); }
    .state .icon { width: 15px; height: 15px; flex: none; color: var(--muted-foreground); }
    .state.is-merged .icon { color: var(--ok); }
    .state.is-local .icon, .state.is-gone .icon { color: var(--warn); }

    .branch-more { margin-top: 14px; border-top: 1px solid var(--border); padding-top: 12px; }
    .branch-more > summary { cursor: pointer; color: var(--foreground); font-size: 0.86rem; font-weight: 600; }
    .branch-more > summary small { color: var(--muted-foreground); font-weight: 400; }
    .branch-more[open] > summary { margin-bottom: 12px; }

    @media (max-width: 759px) {
        .branch-table, .branch-table tbody, .branch-table tr, .branch-table td { display: block; }
        .branch-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
        .branch-table tr { padding: 12px 0; border-bottom: 1px solid var(--border); }
        .branch-table tr:last-child { border-bottom: 0; }
        .branch-table td { padding: 0; border: 0; }
        .branch-table td + td { margin-top: 8px; }
        .branch-table td[data-label]::before {
            content: attr(data-label);
            display: block;
            margin-bottom: 2px;
            color: var(--muted-foreground);
            font-size: 0.75rem;
            font-weight: 650;
        }
        .branch-table tr.is-current { padding-left: 10px; box-shadow: inset 3px 0 0 var(--primary); }
        .branch-table tr.is-current td { background: transparent; }
        .branch-table tr.is-current td:first-child { box-shadow: none; padding-left: 0; }
    }

    /* ---- commit graph ---- */
    .graph-scroll { overflow-x: auto; scrollbar-width: thin; -webkit-overflow-scrolling: touch; }

    /* Text gives way before the page scrolls: only a history with many
       branches side by side is wider than a phone. */
    .graph { margin: 0; padding: 0; list-style: none; min-width: calc(var(--lanes) * var(--lane) + 190px); }

    .commit {
        display: grid;
        grid-template-columns: calc(var(--lanes) * var(--lane)) minmax(0, 1fr);
        align-items: stretch;
        column-gap: 12px;
        height: var(--row);
    }

    .commit:hover { background: var(--muted); }
    .commit.is-dim .commit-text, .commit.is-dim .commit-side { opacity: 0.42; }

    .commit svg { display: block; width: calc(var(--lanes) * var(--lane)); height: var(--row); overflow: visible; }
    .commit path { fill: none; stroke: var(--kind); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
    .commit .ring { fill: var(--card); }
    .commit:hover .ring { fill: var(--muted); }
    .commit .dot { fill: var(--kind); }
    .commit .dot.is-merge { fill: var(--card); stroke: var(--kind); stroke-width: 2; }
    .commit .halo { fill: none; stroke: var(--kind); stroke-width: 1.5; opacity: 0.55; }
    .commit.is-dim .dot { opacity: 0.5; }

    .commit-body {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        align-items: center;
        column-gap: 16px;
        min-width: 0;
        padding-right: 4px;
        border-bottom: 1px solid color-mix(in srgb, var(--border) 60%, transparent);
    }

    .commit:last-child .commit-body { border-bottom: 0; }

    .commit-text { min-width: 0; }

    .commit-line {
        display: flex;
        align-items: center;
        gap: 6px;
        min-width: 0;
        line-height: 1.3;
    }

    .commit-subject {
        min-width: 0;
        overflow: hidden;
        color: var(--foreground);
        font-size: 0.86rem;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .commit.is-merge .commit-subject { color: var(--foreground); }

    .commit-meta {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 2px;
        min-width: 0;
        color: var(--muted-foreground);
        font-size: 0.74rem;
        white-space: nowrap;
    }

    .commit-meta .on {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .commit-meta .on span:last-child { overflow: hidden; text-overflow: ellipsis; }
    .commit-meta .swatch { width: 7px; height: 7px; }
    .commit-meta .sep { opacity: 0.6; }
    .commit-meta .narrow { overflow: hidden; text-overflow: ellipsis; }

    .commit-side { display: none; }

    .refs { display: inline-flex; align-items: center; gap: 6px; min-width: 0; }
    .refs.is-wide { display: none; flex: none; }
    .refs.is-narrow { flex: 0 1 auto; overflow: hidden; }
    .refs.is-narrow .ref { max-width: 150px; }
    /* the labels keep their width; the author and the date give way */
    .commit-meta.has-refs .narrow { flex: 1 1 0; min-width: 0; }

    /* under the message the labels already say which branch it is */
    .commit-meta.has-refs .on, .commit-meta.has-refs .on + .narrow-sep { display: none; }

    .ref {
        flex: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        max-width: 190px;
        padding: 1px 8px;
        border: 1px solid var(--input);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font-family: var(--font-mono);
        font-size: 0.68rem;
        font-weight: 600;
        line-height: 1.5;
        white-space: nowrap;
    }

    .ref > span:last-child { overflow: hidden; text-overflow: ellipsis; }
    .ref .icon { width: 11px; height: 11px; flex: none; color: var(--muted-foreground); }
    .ref .swatch { width: 7px; height: 7px; }
    .ref.is-current { border-color: var(--primary); background: var(--primary); color: var(--primary-foreground); }
    .ref.is-current .swatch { box-shadow: 0 0 0 1.5px var(--primary-foreground); }
    .ref.is-tag { border-style: dashed; }
    .ref.is-remote { color: var(--muted-foreground); font-weight: 500; }

    .spec-link {
        flex: none;
        padding: 0 6px;
        border-radius: 5px;
        background: var(--secondary);
        color: var(--accent-foreground);
        font-family: var(--font-mono);
        font-size: 0.68rem;
        font-weight: 600;
        line-height: 1.6;
    }

    @media (min-width: 900px) {
        .commit-body { grid-template-columns: minmax(0, 1fr) 150px 96px 64px; }
        .commit-side { display: block; min-width: 0; overflow: hidden; color: var(--foreground); font-size: 0.8rem; text-overflow: ellipsis; white-space: nowrap; }
        .commit-side.is-date { color: var(--muted-foreground); font-variant-numeric: tabular-nums; }
        .commit-side.is-sha { text-align: right; }
        .commit-meta .narrow, .commit-meta .narrow-sep { display: none; }
        .refs.is-wide { display: inline-flex; }
        .refs.is-narrow { display: none; }
        .commit-meta.has-refs .on { display: inline-flex; }
    }

    .graph-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px 16px;
        flex-wrap: wrap;
        margin-top: 14px;
        padding-top: 14px;
        border-top: 1px solid var(--border);
        color: var(--muted-foreground);
        font-size: 0.82rem;
    }

    .how-to-read { margin-top: 14px; }
    .how-to-read > summary { cursor: pointer; color: var(--foreground); font-size: 0.84rem; font-weight: 600; }
    .how-to-read ul { margin: 10px 0 0; padding-left: 1.1rem; color: var(--foreground); font-size: 0.84rem; line-height: 1.6; max-width: 84ch; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $measured = array_filter($graph['branches'], fn (array $branch): bool => $branch['state'] !== null);
        $isClosed = fn (array $branch): bool => in_array($branch['state']['key'] ?? '', ['merged', 'level'], true) && ! $branch['current'];
        $mergedBranches = array_values(array_filter($graph['branches'], $isClosed));
        $activeBranches = array_values(array_filter($graph['branches'], fn (array $branch): bool => ! $isClosed($branch)));
        $open = count(array_filter($measured, fn (array $branch): bool => ($branch['ahead'] ?? 0) > 0));
        $closed = count($mergedBranches);
        $gapScale = max(1, ...array_map(fn (array $branch): int => max((int) ($branch['ahead'] ?? 0), (int) ($branch['behind'] ?? 0)), $graph['branches'] ?: [['ahead' => 1]]));
?>
    <div class="git-page">
    <header class="page-head">
        <div>
            <h2>Git history</h2>
            <p class="sub">
                Commits on every local branch for the last 12 months
                (<?= $this->e(Carbon::parse($range_start)->format('M j, Y')) ?>
                – <?= $this->e(Carbon::parse($range_end)->format('M j, Y')) ?>).
                <?php if ($origin_slug): ?>
                    Remote: <?= $this->e($origin_slug) ?>
                <?php endif ?>
            </p>
        </div>
        <?php if ($is_repository && $authors !== []): ?>
            <form method="get" action="<?= $this->e($this->url('partitura.dashboard.git')) ?>" class="git-filters">
                <label class="field git-filter">
                    Developer
                    <select name="author" onchange="this.form.submit()" aria-label="Filter by developer">
                        <option value="" <?= $this->attribute('selected', $selected_author === null) ?>>All developers</option>
                        <?php foreach ($authors as $author): ?>
                            <option value="<?= $this->e($author['email']) ?>" <?= $this->attribute('selected', $selected_author === $author['email']) ?>>
                                <?= $this->e($author['name']) ?> — <?= $this->e(number_format($author['commits'])) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
                <?php if ($graph['available'] && $graph['total'] > GitGraphService::DEFAULT_LIMIT): ?>
                    <label class="field">
                        History shown
                        <select name="commits" onchange="this.form.submit()" aria-label="How many commits the history shows">
                            <?php foreach ([150, 300, 600] as $depth): ?>
                                <option value="<?= $this->e($depth) ?>" <?= $this->attribute('selected', $graph['limit'] === $depth) ?>>Last <?= $this->e($depth) ?> commits</option>
                            <?php endforeach ?>
                        </select>
                    </label>
                <?php endif ?>
                <noscript><button class="btn small" type="submit">Show</button></noscript>
            </form>
        <?php endif ?>
    </header>

    <?php if (! $is_repository): ?>
        <div class="card empty">This project is not a git repository yet.</div>
    <?php else: ?>
        <div class="metrics">
            <div class="card metric">
                <div class="metric-label">Contributions</div>
                <div class="metric-value"><?= $this->e(number_format($total)) ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Developers</div>
                <div class="metric-value"><?= $this->e(number_format(count($authors))) ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Branches</div>
                <div class="metric-value"><?= $this->e(number_format(count($branches))) ?></div>
                <?php if ($open + $closed > 0): ?>
                    <div class="metric-note"><?= $this->e($open) ?> with work to merge · <?= $this->e($closed) ?> merged</div>
                <?php endif ?>
            </div>
            <div class="card metric">
                <div class="metric-label">You are on</div>
                <div class="metric-value" style="font-size: 1.05rem; font-family: var(--font-mono); letter-spacing: 0"><?= $this->e($graph['current'] ?? ($graph['detached'] ? $graph['head'] : '—')) ?></div>
                <?php if ($graph['detached']): ?>
                    <div class="metric-note">A commit, not a branch (detached HEAD)</div>
                <?php endif ?>
            </div>
            <div class="card metric">
                <div class="metric-label">Tags</div>
                <div class="metric-value"><?= $this->e(number_format(count($graph['tags']))) ?></div>
                <?php if ($graph['tags'] !== []): ?>
                    <div class="metric-note">Latest <?= $this->e($graph['tags'][0]['name']) ?> · <?= $this->e($graph['tags'][0]['date_label']) ?></div>
                <?php endif ?>
            </div>
        </div>

        <section class="card panel git-panel" aria-label="Contribution graph">
            <h3><?= $this->e(number_format($total)) ?> <?= $this->e($total === 1 ? 'contribution' : 'contributions') ?> in the last year</h3>
            <p class="hint">Each square is a day — recent on the right, older to the left. Darker green means more commits by <?= $this->e($selected_author ? (new Collection($authors))->firstWhere('email', $selected_author)['name'] ?? $selected_author : 'all developers') ?>.</p>

            <div class="heatmap">
                <div class="heatmap-scroll" data-heatmap-scroll>
                <div class="heatmap-grid">
                    <div class="heatmap-months" aria-hidden="true">
                        <?php foreach ($months as $month): ?>
                            <span
                                class="heatmap-month"
                                style="grid-column: <?= $this->e($month['offset'] + 1) ?> / span <?= $this->e($month['span']) ?>"
                            >
                                <?php if ($month['span'] >= 2): ?>
                                    <?= $this->e($month['label']) ?>
                                <?php endif ?>
                            </span>
                        <?php endforeach ?>
                    </div>
                    <div class="heatmap-dow" aria-hidden="true">
                        <span></span>
                        <span>Mon</span>
                        <span></span>
                        <span>Wed</span>
                        <span></span>
                        <span>Fri</span>
                        <span></span>
                    </div>
                        <div class="heatmap-weeks" role="img" aria-label="<?= $this->e(number_format($total)) ?> contributions in the last year">
                            <?php foreach ($weeks as $week): ?>
                                <div class="heatmap-week">
                                    <?php foreach ($week as $day): ?>
                                        <span
                                            class="heatmap-cell level-<?= $this->e($day['level']) ?><?= $this->e($day['in_range'] ? '' : ' out') ?>"
                                            title="<?= $this->e($day['title']) ?>"
                                        ></span>
                                    <?php endforeach ?>
                                </div>
                            <?php endforeach ?>
                        </div>
                </div>
                </div>
                <div class="heatmap-legend">
                    Less
                    <span class="heatmap-cell level-0" title="No contributions."></span>
                    <span class="heatmap-cell level-1" title="Low contributions."></span>
                    <span class="heatmap-cell level-2" title="Medium-low contributions."></span>
                    <span class="heatmap-cell level-3" title="Medium-high contributions."></span>
                    <span class="heatmap-cell level-4" title="High contributions."></span>
                    More
                </div>
            </div>
        </section>

        <?php if ($graph['available']): ?>
            <section class="card panel git-panel" aria-labelledby="branches-title">
                <div class="git-head">
                    <div>
                        <h3 id="branches-title">Branches</h3>
                        <p class="hint">
                            Every local branch, newest work first, measured against the branch it is heading for:
                            <?php if ($graph['develop']): ?>
                                work goes into <code><?= $this->e($graph['develop']) ?></code>, what ships goes into <code><?= $this->e($graph['primary']) ?></code>.
                            <?php elseif ($graph['primary']): ?>
                                everything goes into <code><?= $this->e($graph['primary']) ?></code>.
                            <?php else: ?>
                                no main branch was found, so nothing is measured.
                            <?php endif ?>
                        </p>
                    </div>
                </div>

                <?php
                    $branchRow = function (array $branch, int $scale): array {
                        $ahead = (int) ($branch['ahead'] ?? 0);
                        $behind = (int) ($branch['behind'] ?? 0);

                        return [
                            'ahead' => $scale > 0 ? max($ahead > 0 ? 4 : 0, (int) round($ahead / $scale * 100)) : 0,
                            'behind' => $scale > 0 ? max($behind > 0 ? 4 : 0, (int) round($behind / $scale * 100)) : 0,
                        ];
                    };
                    $stateIcon = ['merged' => 'check', 'level' => 'check', 'ahead' => 'merge', 'diverged' => 'merge'];
                    $upstreamIcon = ['local' => 'info', 'gone' => 'info', 'synced' => 'check', 'push' => 'upload', 'pull' => 'download', 'diverged' => 'merge'];
?>

                <?php foreach (['active' => $activeBranches, 'merged' => $mergedBranches] as $group => $list): ?>
                    <?php if ($list === []) { continue; } ?>

                    <?php if ($group === 'merged'): ?>
                        <details class="branch-more">
                            <summary><?= $this->e(count($list)) ?> merged <?= $this->e(count($list) === 1 ? 'branch' : 'branches') ?> <small>— their work is already in the branch they were heading for, so they can be deleted</small></summary>
                    <?php endif ?>

                    <table class="branch-table">
                        <thead>
                            <tr>
                                <th scope="col">Branch</th>
                                <th scope="col">Last commit</th>
                                <th scope="col">Against its target</th>
                                <th scope="col">On the remote</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($list as $branch): ?>
                                <?php $bars = $branchRow($branch, $gapScale); ?>
                                <tr class="<?= $this->classes(['is-current' => $branch['current']]) ?>">
                                    <td>
                                        <span class="branch-name k-<?= $this->e($branch['kind']) ?>">
                                            <span class="swatch" aria-hidden="true"></span>
                                            <code><?= $this->e($branch['name']) ?></code>
                                            <span class="branch-type"><?= $this->e($branch['type']) ?></span>
                                            <?php if ($branch['current']): ?>
                                                <span class="branch-here" title="The branch checked out in the project right now">You are here</span>
                                            <?php endif ?>
                                            <?php if ($branch['spec_url']): ?>
                                                <a class="spec-link" href="<?= $this->e($branch['spec_url']) ?>" title="Open the spec this branch works on"><?= $this->e($branch['spec']) ?></a>
                                            <?php endif ?>
                                        </span>
                                    </td>
                                    <td data-label="Last commit">
                                        <span class="branch-subject"><?= $this->e($branch['subject']) ?></span>
                                        <span class="branch-sub">
                                            <?= $this->e($branch['author']) ?> · <span title="<?= $this->e($branch['date_label']) ?>"><?= $this->e($branch['ago']) ?></span> ·
                                            <?php if ($branch['url']): ?>
                                                <a class="sha" href="<?= $this->e($branch['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $this->e($branch['short_sha']) ?></a>
                                            <?php else: ?>
                                                <span class="sha"><?= $this->e($branch['short_sha']) ?></span>
                                            <?php endif ?>
                                        </span>
                                    </td>
                                    <td data-label="Against its target">
                                        <?php if ($branch['target'] === null): ?>
                                            <span class="state"><?= $this->icon('tag') ?>The line the others are measured against</span>
                                        <?php elseif ($branch['state'] === null): ?>
                                            <span class="hint">Not measured</span>
                                        <?php else: ?>
                                            <span class="state is-<?= $this->e($branch['state']['key']) ?>"><?= $this->icon($stateIcon[$branch['state']['key']] ?? 'info') ?><?= $this->e($branch['state']['label']) ?></span>
                                            <?php if ($branch['ahead'] > 0 || $branch['behind'] > 0): ?>
                                                <span class="gap" role="img" aria-label="<?= $this->e($branch['behind']) ?> behind, <?= $this->e($branch['ahead']) ?> ahead of <?= $this->e($branch['target']) ?>">
                                                    <span class="gap-side is-behind"><span class="gap-fill" style="width: <?= $this->e($bars['behind']) ?>%"></span></span>
                                                    <span class="gap-side is-ahead"><span class="gap-fill" style="width: <?= $this->e($bars['ahead']) ?>%"></span></span>
                                                </span>
                                                <span class="gap-key" aria-hidden="true"><span><?= $this->e($branch['behind']) ?> behind</span><span><?= $this->e($branch['ahead']) ?> ahead</span></span>
                                            <?php endif ?>
                                        <?php endif ?>
                                    </td>
                                    <td data-label="On the remote">
                                        <span class="state is-<?= $this->e($branch['upstream_state']['key']) ?>"><?= $this->icon($upstreamIcon[$branch['upstream_state']['key']] ?? 'info') ?><?= $this->e($branch['upstream_state']['label']) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>

                    <?php if ($group === 'merged'): ?>
                        </details>
                    <?php endif ?>
                <?php endforeach ?>

                <?php if ($graph['unmeasured'] > 0): ?>
                    <p class="hint" style="margin: 12px 0 0">Only the <?= $this->e(GitGraphService::MEASURED_BRANCHES) ?> newest branches are measured against their target; <?= $this->e($graph['unmeasured']) ?> older <?= $this->e($graph['unmeasured'] === 1 ? 'one is' : 'ones are') ?> listed without it.</p>
                <?php endif ?>

                <?php if ($graph['remote_branches'] !== []): ?>
                    <details class="branch-more">
                        <summary><?= $this->e(count($graph['remote_branches'])) ?> on the remote only <small>— pushed by someone, never checked out here</small></summary>
                        <table class="branch-table">
                            <thead>
                                <tr>
                                    <th scope="col">Branch</th>
                                    <th scope="col">Last commit</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($graph['remote_branches'] as $branch): ?>
                                    <tr>
                                        <td>
                                            <span class="branch-name k-<?= $this->e($branch['kind']) ?>">
                                                <span class="swatch" aria-hidden="true"></span>
                                                <code><?= $this->e($branch['name']) ?></code>
                                                <span class="branch-type"><?= $this->e($branch['type']) ?></span>
                                                <?php if ($branch['spec_url']): ?>
                                                    <a class="spec-link" href="<?= $this->e($branch['spec_url']) ?>"><?= $this->e($branch['spec']) ?></a>
                                                <?php endif ?>
                                            </span>
                                        </td>
                                        <td data-label="Last commit">
                                            <span class="branch-subject"><?= $this->e($branch['subject']) ?></span>
                                            <span class="branch-sub"><?= $this->e($branch['author']) ?> · <span title="<?= $this->e($branch['date_label']) ?>"><?= $this->e($branch['ago']) ?></span> · <span class="sha"><?= $this->e($branch['short_sha']) ?></span></span>
                                        </td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </details>
                <?php endif ?>
            </section>

            <section class="card panel git-panel" aria-labelledby="history-title">
                <div class="git-head">
                    <div>
                        <h3 id="history-title">History</h3>
                        <p class="hint">
                            The <?= $this->e($graph['truncated'] ? 'last '.number_format(count($graph['commits'])).' of '.number_format($graph['total']) : number_format(count($graph['commits']))) ?>
                            <?= $this->e(count($graph['commits']) === 1 ? 'commit' : 'commits') ?>, newest at the top. Each dot is a commit on the branch it was made on;
                            a line that leaves its lane is a branch being cut or merged.
                            <?php if ($selected_author): ?>
                                Commits by other developers are faded.
                            <?php endif ?>
                        </p>
                    </div>
                </div>

                <ul class="legend" aria-label="What the colours stand for">
                    <?php foreach ($graph['kinds'] as $kind => $count): ?>
                        <li class="k-<?= $this->e($kind) ?>">
                            <span class="swatch is-line" aria-hidden="true"></span>
                            <?php
                                $named = match ($kind) {
                                    'main' => $graph['primary'],
                                    'develop' => $graph['develop'],
                                    'work' => 'feature, bugfix',
                                    'ship' => 'release, hotfix',
                                    default => null,
                                };
?>
                            <span><?= $this->e($graph['kind_labels'][$kind]) ?><?= $this->e($named ? ' — '.$named : '') ?></span>
                            <small><?= $this->e(number_format($count)) ?> <?= $this->e($count === 1 ? 'commit' : 'commits') ?></small>
                        </li>
                    <?php endforeach ?>
                </ul>

                <?php
                    $lane = 20;
                    $row = 48;
                    $mid = $row / 2;
                    $x = fn (int $index): float => $index * $lane + $lane / 2;
                    $refIcon = ['tag' => 'tag', 'remote' => 'external'];
?>

                <div class="graph-scroll">
                    <ol class="graph" style="--lanes: <?= $this->e(max(1, $graph['lanes'])) ?>">
                        <?php foreach ($graph['commits'] as $commit): ?>
                            <?php
                                $cx = $x($commit['lane']);
                                $here = (new Collection($commit['refs']))->contains(fn (array $ref): bool => in_array($ref['type'], ['current', 'head'], true));
                                $on = $commit['branch'] ?? 'a branch that was merged and deleted';
?>
                            <li class="<?= $this->classes(['commit', 'is-merge' => $commit['is_merge'], 'is-dim' => $commit['dim']]) ?>">
                                <svg viewBox="0 0 <?= $this->e(max(1, $graph['lanes']) * $lane) ?> <?= $this->e($row) ?>" aria-hidden="true" focusable="false">
                                    <?php foreach ($commit['through'] as $line): ?>
                                        <path class="k-<?= $this->e($line['kind']) ?>" d="M<?= $this->e($x($line['lane'])) ?> 0V<?= $this->e($row) ?>"/>
                                    <?php endforeach ?>
                                    <?php foreach ($commit['in'] as $line): ?>
                                        <?php if ($line['lane'] === $commit['lane']): ?>
                                            <path class="k-<?= $this->e($line['kind']) ?>" d="M<?= $this->e($cx) ?> 0V<?= $this->e($mid) ?>"/>
                                        <?php else: ?>
                                            <path class="k-<?= $this->e($line['kind']) ?>" d="M<?= $this->e($x($line['lane'])) ?> 0C<?= $this->e($x($line['lane'])) ?> <?= $this->e($mid * 0.7) ?> <?= $this->e($cx) ?> <?= $this->e($mid * 0.3) ?> <?= $this->e($cx) ?> <?= $this->e($mid) ?>"/>
                                        <?php endif ?>
                                    <?php endforeach ?>
                                    <?php foreach ($commit['out'] as $line): ?>
                                        <?php if ($line['lane'] === $commit['lane']): ?>
                                            <path class="k-<?= $this->e($line['kind']) ?>" d="M<?= $this->e($cx) ?> <?= $this->e($mid) ?>V<?= $this->e($row) ?>"/>
                                        <?php else: ?>
                                            <path class="k-<?= $this->e($line['kind']) ?>" d="M<?= $this->e($cx) ?> <?= $this->e($mid) ?>C<?= $this->e($cx) ?> <?= $this->e($mid + $mid * 0.7) ?> <?= $this->e($x($line['lane'])) ?> <?= $this->e($mid + $mid * 0.3) ?> <?= $this->e($x($line['lane'])) ?> <?= $this->e($row) ?>"/>
                                        <?php endif ?>
                                    <?php endforeach ?>
                                    <g class="k-<?= $this->e($commit['kind']) ?>">
                                        <?php if ($here): ?>
                                            <circle class="halo" cx="<?= $this->e($cx) ?>" cy="<?= $this->e($mid) ?>" r="9"/>
                                        <?php endif ?>
                                        <circle class="ring" cx="<?= $this->e($cx) ?>" cy="<?= $this->e($mid) ?>" r="7"/>
                                        <circle class="<?= $this->classes(['dot', 'is-merge' => $commit['is_merge']]) ?>" cx="<?= $this->e($cx) ?>" cy="<?= $this->e($mid) ?>" r="<?= $this->e($commit['is_merge'] ? 4 : 5) ?>"/>
                                    </g>
                                </svg>
                                <div class="commit-body">
                                    <div class="commit-text">
                                        <?php
/*
 * The labels sit beside the message where there is room for
 * both, and under it on a narrow screen. Written once.
 */
?>
                                        <?php ob_start(); ?>
                                        <?php foreach ($commit['refs'] as $ref): ?>
                                            <?php $refKind = $ref['kind']; ?>
                                            <span class="<?= $this->classes(['ref', 'is-current' => in_array($ref['type'], ['current', 'head'], true), 'is-tag' => $ref['type'] === 'tag', 'is-remote' => $ref['type'] === 'remote', $refKind ? 'k-'.$refKind : '']) ?>" title="<?= $this->e(['current' => 'The branch checked out right now', 'head' => 'The commit checked out right now', 'branch' => 'Branch', 'remote' => 'Branch on the remote', 'tag' => 'Tag'][$ref['type']]) ?>: <?= $this->e($ref['name']) ?>">
                                                <?php if ($refKind): ?>
                                                    <span class="swatch" aria-hidden="true"></span>
                                                <?php elseif (isset($refIcon[$ref['type']])): ?>
                                                    <?= $this->icon($refIcon[$ref['type']]) ?>
                                                <?php endif ?>
                                                <span><?= $this->e($ref['name']) ?></span>
                                            </span>
                                        <?php endforeach ?>
                                        <?php $refs = trim((string) ob_get_clean()); ?>
                                        <div class="commit-line">
                                            <?php if ($refs !== ''): ?>
                                                <span class="refs is-wide"><?= $refs ?></span>
                                            <?php endif ?>
                                            <span class="commit-subject" title="<?= $this->e($commit['subject']) ?>"><?= $this->e($commit['subject']) ?></span>
                                            <?php if ($commit['spec_url']): ?>
                                                <a class="spec-link" href="<?= $this->e($commit['spec_url']) ?>" title="Open the spec"><?= $this->e($commit['spec']) ?></a>
                                            <?php endif ?>
                                        </div>
                                        <div class="<?= $this->classes(['commit-meta', 'has-refs' => $refs !== '']) ?>">
                                            <?php if ($refs !== ''): ?>
                                                <span class="refs is-narrow" aria-hidden="true"><?= $refs ?></span>
                                            <?php endif ?>
                                            <span class="on k-<?= $this->e($commit['kind']) ?>" title="Made on <?= $this->e($on) ?>">
                                                <span class="swatch" aria-hidden="true"></span>
                                                <span><?= $this->e($commit['is_merge'] ? 'merge on ' : '') ?><?= $this->e($commit['branch'] ?? 'merged branch') ?><?= $this->e($commit['gone'] && $commit['branch'] ? ' (deleted)' : '') ?></span>
                                            </span>
                                            <span class="sep narrow-sep" aria-hidden="true">·</span>
                                            <span class="narrow"><?= $this->e($commit['author']) ?> · <?= $this->e($commit['date_label']) ?></span>
                                        </div>
                                    </div>
                                    <span class="commit-side" title="<?= $this->e($commit['email']) ?>"><?= $this->e($commit['author']) ?></span>
                                    <span class="commit-side is-date" title="<?= $this->e($commit['date_label']) ?> <?= $this->e($commit['time_label']) ?> · <?= $this->e($commit['ago']) ?>"><?= $this->e($commit['date_label']) ?></span>
                                    <span class="commit-side is-sha">
                                        <?php if ($commit['url']): ?>
                                            <a class="sha" href="<?= $this->e($commit['url']) ?>" target="_blank" rel="noopener noreferrer" title="Open this commit on the remote"><?= $this->e($commit['short_sha']) ?></a>
                                        <?php else: ?>
                                            <span class="sha"><?= $this->e($commit['short_sha']) ?></span>
                                        <?php endif ?>
                                    </span>
                                </div>
                            </li>
                        <?php endforeach ?>
                    </ol>
                </div>

                <?php if ($graph['truncated']): ?>
                    <div class="graph-foot">
                        <span>Older history is not drawn: <?= $this->e(number_format($graph['total'] - count($graph['commits']))) ?> more <?= $this->e($graph['total'] - count($graph['commits']) === 1 ? 'commit' : 'commits') ?>. Lines that run off the bottom continue there.</span>
                        <?php if ($graph['limit'] < GitGraphService::MAX_LIMIT): ?>
                            <a class="btn ghost small" href="<?= $this->e($this->url('partitura.dashboard.git', array_filter(['author' => $selected_author, 'commits' => min(GitGraphService::MAX_LIMIT, $graph['limit'] * 2)]))) ?>#history-title">Show <?= $this->e(min(GitGraphService::MAX_LIMIT, $graph['limit'] * 2)) ?> commits</a>
                        <?php endif ?>
                    </div>
                <?php endif ?>

                <details class="how-to-read">
                    <summary>How to read this</summary>
                    <ul>
                        <li><strong>A column is a line of work.</strong> The main line is always the first column<?= $this->e($graph['develop'] ? ', the integration branch the second' : '') ?>; every other branch takes the next free one.</li>
                        <li><strong>A filled dot is a commit</strong> — one saved change. <strong>A hollow dot is a merge</strong>: the point where a branch was brought into another.</li>
                        <li><strong>A curve leaving a dot downwards</strong> shows where that branch came from. <strong>A curve arriving from above</strong> shows a branch that started from that commit.</li>
                        <li><strong>A label</strong> marks the last commit of a branch. The filled one is the branch checked out right now. A dashed label is a tag — a released version.</li>
                        <li><strong>A branch that was merged and deleted</strong> still shows its commits, named from the message of the merge that closed it.</li>
                    </ul>
                </details>
            </section>
        <?php endif ?>
    <?php endif ?>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    document.querySelectorAll('[data-heatmap-scroll]').forEach((el) => {
        el.scrollLeft = el.scrollWidth;
    });
</script>
<?php $this->endPush() ?>
