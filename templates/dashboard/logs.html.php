<?php

use Partitura\Service\LogViewerService;
use Partitura\View\Html;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', $file === null ? 'Logs' : $file['name'].' · Logs') ?>

<?php $this->push('styles') ?>
<style>
    .log-get { justify-content: flex-end; gap: 10px 14px; }
    .log-get .hint { margin: 0; }

    .log-check {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: var(--foreground);
        font-size: 0.84rem;
        cursor: pointer;
    }

    .log-check input { width: 16px; height: 16px; margin: 0; accent-color: var(--primary); }

    .log-file { margin: -8px 0 20px; }
    .log-file .chip { max-width: 100%; min-width: 0; }
    .log-file .chip .icon { width: 15px; height: 15px; }
    .log-file code { padding: 0; background: transparent; color: inherit; font-size: 0.78rem; overflow-wrap: anywhere; }

    .log-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px;
        align-items: start;
    }

    @media (min-width: 1000px) {
        .log-layout { grid-template-columns: 248px minmax(0, 1fr); gap: 20px; }
    }

    /* ---- files beside the entries ---- */
    .log-side { padding: 0; }

    .log-side > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 16px;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
        cursor: pointer;
        list-style: none;
        user-select: none;
    }

    .log-side > summary::-webkit-details-marker { display: none; }
    .log-side > summary > .icon { width: 15px; height: 15px; transition: transform 0.15s ease; }
    .log-side[open] > summary > .icon { transform: rotate(90deg); }

    @media (min-width: 1000px) {
        .log-side {
            position: sticky;
            top: 24px;
            max-height: calc(100vh - 48px);
            overflow-y: auto;
            scrollbar-width: thin;
        }

        .log-side > summary { cursor: default; pointer-events: none; }
        .log-side > summary > .icon { display: none; }
    }

    .log-side-list { margin: 0; padding: 0 8px 12px; list-style: none; }

    .log-side-list a {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 1px 8px;
        align-items: center;
        padding: 7px 8px;
        border-radius: var(--radius-sm);
        color: var(--foreground);
        font-size: 0.86rem;
        text-decoration: none;
    }

    .log-side-list a:hover { background: var(--accent); text-decoration: none; }
    .log-side-list a .icon { width: 15px; height: 15px; color: var(--muted-foreground); }
    .log-side-list a > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .log-side-list a small { grid-column: 2; color: var(--muted-foreground); font-size: 0.74rem; font-variant-numeric: tabular-nums; }
    .log-side-list a[aria-current] { background: var(--secondary); color: var(--accent-foreground); font-weight: 600; }
    .log-side-list a[aria-current] .icon { color: var(--primary); }
    .log-side-list a[aria-current] small { color: inherit; font-weight: 400; opacity: 0.8; }

    /* ---- what to read ---- */
    .log-tools {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
        margin-bottom: 14px;
    }

    .log-tools .control { min-width: 0; }
    .log-tools-row { display: flex; gap: 8px; min-width: 0; }
    .log-tools-row > * { flex: 1 1 0; min-width: 0; }
    .log-tools-row > .btn { flex: 0 0 auto; }

    @media (min-width: 760px) {
        .log-tools { grid-template-columns: minmax(0, 1fr) auto; }
        .log-tools-row > select { flex: 0 0 auto; width: auto; }
    }

    .log-tabs { display: flex; gap: 6px; margin-bottom: 14px; flex-wrap: wrap; }

    .log-tabs a {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        min-height: 36px;
        padding: 0 13px;
        border: 1px solid var(--border);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font-size: 0.84rem;
        font-weight: 550;
        text-decoration: none;
    }

    .log-tabs a .icon { width: 15px; height: 15px; color: var(--muted-foreground); }
    .log-tabs a:hover { border-color: var(--input); color: var(--foreground); }

    .log-tabs a[aria-current] {
        border-color: color-mix(in srgb, var(--primary) 45%, var(--border));
        background: var(--secondary);
        color: var(--accent-foreground);
        font-weight: 600;
    }

    .log-tabs a[aria-current] .icon { color: var(--primary); }

    /* ---- levels ---- */
    .log-tone { --tone: var(--status-todo); }
    .log-emergency, .log-alert, .log-critical, .log-error { --tone: var(--danger-fill); }
    .log-warning { --tone: var(--warn-fill); }
    .log-notice, .log-info { --tone: var(--sky-fill); }

    .log-tally { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }

    .log-tally a {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 4px 11px 4px 9px;
        border: 1px solid var(--border);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font-size: 0.8rem;
        text-decoration: none;
    }

    .log-tally a::before { content: ''; width: 7px; height: 7px; border-radius: 999px; background: var(--tone); }
    .log-tally a.is-all::before { display: none; }
    .log-tally a:hover { border-color: var(--input); color: var(--foreground); }
    .log-tally a b { font-weight: 650; font-variant-numeric: tabular-nums; }

    .log-tally a[aria-current] {
        border-color: color-mix(in srgb, var(--tone) 55%, var(--border));
        background: color-mix(in srgb, var(--tone) 13%, var(--card));
        color: var(--foreground);
        font-weight: 600;
    }

    .log-tally a.is-all[aria-current] {
        border-color: color-mix(in srgb, var(--primary) 45%, var(--border));
        background: var(--secondary);
        color: var(--accent-foreground);
    }

    .log-note { margin: 0 0 14px; color: var(--muted-foreground); font-size: 0.82rem; }

    .log-filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }

    .log-filtered {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        max-width: 100%;
        padding: 4px 6px 4px 12px;
        border: 1px solid color-mix(in srgb, var(--primary) 45%, var(--border));
        border-radius: 999px;
        background: var(--secondary);
        color: var(--accent-foreground);
        font-size: 0.8rem;
    }

    .log-filtered code { padding: 0; background: transparent; color: inherit; overflow-wrap: anywhere; }

    .log-filtered a {
        display: grid;
        place-items: center;
        width: 24px;
        height: 24px;
        flex: none;
        border-radius: 999px;
        color: inherit;
    }

    .log-filtered a:hover { background: color-mix(in srgb, var(--primary) 18%, transparent); }
    .log-filtered a .icon { width: 14px; height: 14px; }

    /* ---- the entries ---- */
    .log-list { overflow: hidden; }

    .log-entry { border-top: 1px solid var(--border); box-shadow: inset 3px 0 0 var(--tone); }
    .log-entry:first-child { border-top: 0; }

    .log-entry > summary {
        display: grid;
        grid-template-columns: auto auto minmax(0, 1fr);
        gap: 6px 10px;
        align-items: baseline;
        padding: 10px 14px 10px 16px;
        cursor: pointer;
        list-style: none;
    }

    .log-entry > summary::-webkit-details-marker { display: none; }
    .log-entry > summary:hover { background: var(--muted); }
    .log-entry[open] > summary { background: var(--muted); }

    .log-level {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        background: color-mix(in srgb, var(--tone) 15%, transparent);
        color: color-mix(in srgb, var(--tone) 54%, var(--foreground));
        font-size: 0.75rem;
        font-weight: 650;
        white-space: nowrap;
    }

    .log-when { color: var(--muted-foreground); font-family: var(--font-mono); font-size: 0.74rem; font-variant-numeric: tabular-nums; white-space: nowrap; }

    .log-count {
        justify-self: end;
        padding: 1px 8px;
        border-radius: 999px;
        background: var(--accent);
        color: var(--foreground);
        font-size: 0.74rem;
        font-weight: 650;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .log-line {
        grid-column: 1 / -1;
        min-width: 0;
        color: var(--foreground);
        font-size: 0.86rem;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .log-entry:not([open]) .log-msg {
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        overflow: hidden;
    }

    .log-class { font-weight: 650; }
    .log-where { display: inline-block; margin-top: 2px; font-size: 0.74rem; overflow-wrap: anywhere; }
    .log-line mark, .log-detail mark { padding: 0 1px; border-radius: 3px; background: color-mix(in srgb, var(--warn-fill) 38%, transparent); color: inherit; }

    @media (min-width: 760px) {
        .log-entry > summary { grid-template-columns: 82px auto minmax(0, 1fr) auto; }
        .log-line { grid-column: 3; }
        .log-count { grid-column: 4; grid-row: 1; }
    }

    .log-detail { display: grid; gap: 14px; padding: 4px 14px 16px 16px; background: var(--muted); min-width: 0; }

    .log-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 4px 16px;
        margin: 0;
        padding: 0;
        list-style: none;
        color: var(--muted-foreground);
        font-size: 0.78rem;
        font-variant-numeric: tabular-nums;
    }

    .log-detail h4 {
        margin: 0 0 6px;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .log-thrown { margin: 0; min-width: 0; }
    .log-thrown dt { color: var(--foreground); font-family: var(--font-mono); font-size: 0.8rem; font-weight: 600; overflow-wrap: anywhere; }
    .log-thrown dd { margin: 3px 0 0; color: var(--foreground); font-size: 0.86rem; white-space: pre-wrap; overflow-wrap: anywhere; }
    .log-thrown dd + dt { margin-top: 12px; }
    .log-thrown small { display: block; margin-top: 3px; color: var(--muted-foreground); font-family: var(--font-mono); font-size: 0.74rem; overflow-wrap: anywhere; }

    .log-frames { margin: 0; padding: 0; list-style: none; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--card); overflow: hidden; }

    /* each row sits a pixel over the one above: the first one shown never draws a line under the frame of the list */
    .log-frames li {
        display: grid;
        grid-template-columns: 30px minmax(0, 1fr);
        gap: 0 8px;
        margin-top: -1px;
        padding: 6px 10px;
        border-top: 1px solid var(--border);
        font-family: var(--font-mono);
        font-size: 0.74rem;
        line-height: 1.5;
    }

    .log-frames li > span:first-child { color: var(--muted-foreground); font-variant-numeric: tabular-nums; text-align: right; }
    .log-frames li > span:last-child { min-width: 0; overflow-wrap: anywhere; }
    .log-frames li small { display: block; color: var(--muted-foreground); font-size: inherit; }
    .log-frames .is-app { background: color-mix(in srgb, var(--primary) 7%, var(--card)); }
    .log-frames .is-app > span:last-child { color: var(--foreground); font-weight: 600; }
    .log-frames .is-vendor > span:last-child { color: var(--muted-foreground); }
    .log-frames.is-folded .is-vendor { display: none; }

    .log-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }

    .log-pre {
        margin: 0;
        padding: 10px 12px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--card);
        font-size: 0.76rem;
        line-height: 1.55;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        max-height: 420px;
        overflow-y: auto;
        scrollbar-width: thin;
    }

    .log-raw > summary { color: var(--primary); font-size: 0.82rem; cursor: pointer; }
    .log-raw[open] > summary { margin-bottom: 8px; }

    .log-pager {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px 16px;
        padding: 10px 16px;
        border-top: 1px solid var(--border);
        background: var(--muted);
        color: var(--muted-foreground);
        font-size: 0.8rem;
        font-variant-numeric: tabular-nums;
    }

    .log-pager nav { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .log-pager .btn .icon { width: 15px; height: 15px; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <header class="page-head">
        <div>
            <h2>Logs</h2>
            <p class="sub">What the application wrote to <code><?= $this->e($directory) ?></code>, read as entries: the newest first, by level, searched, the repeats counted — an exception with where it was thrown and the frames of your own code told apart. Passwords, tokens, and keys are shown as <code>[REDACTED]</code>. Nothing is changed from here.</p>
        </div>
        <?php if ($file !== null): ?>
            <form class="page-actions log-get" method="get" action="<?= $this->e($link()) ?>">
                <input type="hidden" name="download" value="1">
                <?php if ($secrets_allowed): ?>
                    <label class="log-check" title="Passwords, tokens, and keys are redacted unless this is ticked.">
                        <input type="checkbox" name="secrets" value="1">
                        Secrets as written
                    </label>
                <?php else: ?>
                    <span class="hint">Secrets are redacted on a shared host.</span>
                <?php endif ?>
                <button type="submit" class="btn"><?= $this->icon('download') ?>Download log</button>
            </form>
        <?php endif ?>
    </header>

    <?php if ($file === null): ?>
        <section class="card empty">
            <p>No log yet. <code><?= $this->e($directory) ?></code> holds no <code>.log</code> file — the application writes one the first time it logs. <code>PARTITURA_LOG_VIEWER_PATH</code> points the page at another folder.</p>
        </section>
    <?php else: ?>
        <?php
            $dated = $overview['format'] !== 'plain';
            $levels = LogViewerService::LEVELS;
            $sinces = LogViewerService::SINCE;
            $level = $dated ? $filters['level'] : null;
            $since = $dated ? $filters['since'] : null;
            $search = $filters['search'];
            $terms = $filters['marks'];
            $state = array_filter([
                'q' => $search !== '' ? $search : null,
                'level' => $level,
                'since' => $since,
                'view' => $grouped ? 'groups' : null,
            ], fn ($value): bool => $value !== null);
            $to = fn (array $changes = []): string => $link(array_merge($state, $changes));
            $filtered = $search !== '' || $level !== null || $since !== null;
            $rows = $grouped ? $groups : $entries;

            // The words of the search, marked where the entry shows them.
            $mark = function (string $text) use ($terms): Html {
                if ($terms === [] || $text === '') {
                    return new Html($this->e($text));
                }

                $pattern = '/('.implode('|', array_map(fn (string $term): string => preg_quote($term, '/'), $terms)).')/iu';
                $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

                if ($parts === false) {
                    return new Html($this->e($text));
                }

                $html = '';

                foreach ($parts as $index => $part) {
                    $html .= $index % 2 === 1 ? '<mark>'.$this->e($part).'</mark>' : $this->e($part);
                }

                return new Html($html);
            };
?>

        <div class="chips log-file" aria-label="File">
            <span class="chip current"><?= $this->icon('logs') ?><code><?= $this->e($file['key']) ?></code></span>
            <span class="chip"><?= $this->e($file['size_label']) ?></span>
            <span class="chip">Written <?= $this->e($file['modified_label']) ?></span>
            <?php if ($file['current']): ?>
                <span class="chip live">The application writes here</span>
            <?php endif ?>
        </div>

        <div class="log-layout">
            <details class="card log-side" open data-log-side>
                <summary>Log files <?= $this->icon('chevron') ?></summary>
                <ul class="log-side-list">
                    <?php foreach ($files as $item): ?>
                        <li>
                            <a href="<?= $this->e($open($item['key'])) ?>" <?php if ($item['key'] === $file['key']): ?> aria-current="page" <?php endif ?> title="<?= $this->e($item['key']) ?>">
                                <?= $this->icon('file') ?>
                                <span><?= $this->e($item['key']) ?></span>
                                <small><?= $this->e($item['size_label']) ?> · <?= $this->e($item['modified_label']) ?></small>
                            </a>
                        </li>
                    <?php endforeach ?>
                </ul>
            </details>

            <div>
                <form class="log-tools" method="get" action="<?= $this->e($link()) ?>" role="search">
                    <?php if ($grouped): ?>
                        <input type="hidden" name="view" value="groups">
                    <?php endif ?>
                    <input class="control" type="search" name="q" value="<?= $this->e($search) ?>" placeholder="Search: words, or a &quot;phrase&quot;" title="Every word must be in the entry; quotes keep several together" aria-label="Search the entries">
                    <div class="log-tools-row">
                        <?php if ($dated): ?>
                            <select class="control" name="level" aria-label="Level">
                                <option value="">Every level</option>
                                <?php foreach (array_reverse($levels) as $name): ?>
                                    <?php if ($name === 'debug') { continue; } ?>
                                    <option value="<?= $this->e($name) ?>" <?= $this->attribute('selected', $level === $name) ?>><?= $this->e(ucfirst($name)) ?><?= $this->e($name === 'emergency' ? '' : ' and worse') ?></option>
                                <?php endforeach ?>
                            </select>
                            <select class="control" name="since" aria-label="Period">
                                <option value="">Any time</option>
                                <?php foreach ($sinces as $value => $label): ?>
                                    <option value="<?= $this->e($value) ?>" <?= $this->attribute('selected', $since === $value) ?>><?= $this->e($label) ?></option>
                                <?php endforeach ?>
                                <?php if ($since !== null && ! isset($sinces[$since])): ?>
                                    <option value="<?= $this->e($since) ?>" selected>Since <?= $this->e($since) ?></option>
                                <?php endif ?>
                            </select>
                        <?php endif ?>
                        <button type="submit" class="btn ghost"><?= $this->icon('search') ?>Search</button>
                    </div>
                </form>

                <nav class="log-tabs" aria-label="View">
                    <a href="<?= $this->e($to(['view' => null])) ?>" <?php if (! $grouped): ?> aria-current="page" <?php endif ?>><?= $this->icon('logs') ?>Entries</a>
                    <a href="<?= $this->e($to(['view' => 'groups'])) ?>" <?php if ($grouped): ?> aria-current="page" <?php endif ?>><?= $this->icon('layers') ?>Repeats counted</a>
                </nav>

                <?php if ($dated && $overview['levels'] !== []): ?>
                    <nav class="log-tally" aria-label="Levels">
                        <a class="is-all" href="<?= $this->e($to(['level' => null])) ?>" <?php if ($level === null): ?> aria-current="true" <?php endif ?>>All <b><?= $this->e(number_format($overview['entries'])) ?></b></a>
                        <?php foreach ($levels as $name): ?>
                            <?php if (isset($overview['levels'][$name])): ?>
                                <a class="log-tone log-<?= $this->e($name) ?>" href="<?= $this->e($to(['level' => $name])) ?>" title="<?= $this->e(ucfirst($name)) ?><?= $this->e($name === 'emergency' ? '' : ' and worse') ?>" <?php if ($level === $name): ?> aria-current="true" <?php endif ?>><?= $this->e(ucfirst($name)) ?> <b><?= $this->e(number_format($overview['levels'][$name])) ?></b></a>
                            <?php endif ?>
                        <?php endforeach ?>
                    </nav>
                <?php endif ?>

                <p class="log-note">
                    <?php if (! $dated): ?>
                        This file is not in a format of Monolog: it is read a line at a time, without levels or dates.
                    <?php elseif ($overview['from'] !== null): ?>
                        <?= $this->e(number_format($overview['entries'])) ?> <?= $this->e($overview['entries'] === 1 ? 'entry' : 'entries') ?> from <?= $this->e(str_replace('T', ' ', $overview['from'])) ?> to <?= $this->e(str_replace('T', ' ', (string) $overview['to'])) ?><?php if (! $overview['complete']): ?>, in the last <?= $this->e($overview['scanned_label']) ?> of the file — the counts are of that part <?php endif ?>.
                    <?php endif ?>
                </p>

                <?php if ($filtered): ?>
                    <div class="log-filters">
                        <?php if ($search !== ''): ?>
                            <span class="log-filtered">Text has <code><?= $this->e($search) ?></code><a href="<?= $this->e($to(['q' => null])) ?>" aria-label="Clear the search"><?= $this->icon('close') ?></a></span>
                        <?php endif ?>
                        <?php if ($level !== null): ?>
                            <span class="log-filtered"><?= $this->e(ucfirst($level)) ?><?= $this->e($level === 'emergency' ? '' : ' and worse') ?><a href="<?= $this->e($to(['level' => null])) ?>" aria-label="Every level"><?= $this->icon('close') ?></a></span>
                        <?php endif ?>
                        <?php if ($since !== null): ?>
                            <span class="log-filtered"><?= $this->e($sinces[$since] ?? 'Since '.$since) ?><a href="<?= $this->e($to(['since' => null])) ?>" aria-label="Any time"><?= $this->icon('close') ?></a></span>
                        <?php endif ?>
                    </div>
                <?php endif ?>

                <section class="card log-list" aria-label="<?= $this->e($grouped ? 'What was logged, the repeats counted' : 'Entries of '.$file['name']) ?>">
                    <?php if ($rows === []): ?>
                        <div class="empty">
                            <p>
                                <?php if ($filtered): ?>
                                    No entry matches.
                                <?php elseif ($before > 0): ?>
                                    Nothing older.
                                <?php else: ?>
                                    This log is empty.
                                <?php endif ?>
                            </p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($rows as $entry): ?>
                            <?php
                                $tone = $entry['level'] === '' ? 'plain' : $entry['level'];
                                $thrown = $entry['exception'];
                                $clock = $entry['time'] === '' ? '' : substr($entry['time'], 11);
                                $day = $entry['time'] === '' ? '' : substr($entry['time'], 0, 10);
                                $folded = $entry['frames_app'] > 0 && $entry['frames_app'] < count($entry['frames']);

                                // What finds the other times it was logged: the class of the
                                // exception, or the start of the message up to what changes.
                                $phrase = $thrown !== null
                                    ? $thrown['short']
                                    : (preg_match('/^[^\d"\']{8,60}/u', $entry['message'], $start) === 1 ? trim($start[0]) : null);
?>
                            <details class="log-entry log-tone log-<?= $this->e($tone) ?>" id="entry-<?= $this->e($entry['offset']) ?>">
                                <summary>
                                    <?php if ($entry['level'] !== ''): ?>
                                        <span class="log-level"><?= $this->e($entry['level']) ?></span>
                                    <?php else: ?>
                                        <span class="log-level">Line</span>
                                    <?php endif ?>
                                    <span class="log-when" <?php if ($entry['ago'] !== null): ?> title="<?= $this->e($entry['ago']) ?>" <?php endif ?>><?= $this->e($day) ?> <?= $this->e($clock) ?></span>
                                    <?php if ($grouped): ?>
                                        <span class="log-count" title="Logged <?= $this->e(number_format($entry['count'])) ?> <?= $this->e($entry['count'] === 1 ? 'time' : 'times') ?>">×<?= $this->e(number_format($entry['count'])) ?></span>
                                    <?php endif ?>
                                    <span class="log-line">
                                        <span class="log-msg"><?php if ($thrown !== null): ?><span class="log-class"><?= $this->e($mark($thrown['short'])) ?></span> · <?php endif ?><?= $this->e($mark($entry['message'])) ?></span>
                                        <?php if ($entry['where'] !== null): ?>
                                            <code class="log-where"><?= $this->e($mark($entry['where'])) ?></code>
                                        <?php endif ?>
                                    </span>
                                </summary>
                                <div class="log-detail">
                                    <ul class="log-meta">
                                        <?php if ($entry['time'] !== ''): ?>
                                            <li><?= $this->e($entry['time']) ?><?= $this->e($entry['zone']) ?><?php if ($entry['ago'] !== null): ?> · <?= $this->e($entry['ago']) ?><?php endif ?></li>
                                        <?php endif ?>
                                        <?php if ($grouped && $entry['count'] > 1): ?>
                                            <li>First <?= $this->e($entry['first']) ?></li>
                                        <?php endif ?>
                                        <?php if ($entry['channel'] !== ''): ?>
                                            <li>Channel <?= $this->e($entry['channel']) ?></li>
                                        <?php endif ?>
                                        <li><?= $this->e($entry['bytes_label']) ?><?php if ($entry['truncated']): ?> — the start is shown <?php endif ?></li>
                                    </ul>

                                    <?php if ($thrown !== null): ?>
                                        <div>
                                            <h4>Exception</h4>
                                            <dl class="log-thrown">
                                                <?php foreach (array_merge([$thrown], $entry['previous']) as $index => $cause): ?>
                                                    <dt><?= $this->e($index > 0 ? 'Caused by ' : '') ?><?= $this->e($mark($cause['class'])) ?></dt>
                                                    <dd><?= $this->e($mark($cause['message'])) ?><small><?php if ($cause['url'] !== null): ?><a href="<?= $this->e($cause['url']) ?>"><?= $this->e($cause['where']) ?></a><?php else: ?><?= $this->e($cause['where']) ?><?php endif ?></small></dd>
                                                <?php endforeach ?>
                                            </dl>
                                        </div>
                                    <?php endif ?>

                                    <?php if ($entry['frames'] !== []): ?>
                                        <div>
                                            <h4>Stack — <?= $this->e(number_format($entry['frames_total'])) ?> <?= $this->e($entry['frames_total'] === 1 ? 'frame' : 'frames') ?><?php if ($entry['frames_app'] > 0): ?>, <?= $this->e($entry['frames_app']) ?> in the application <?php endif ?></h4>
                                            <ol class="log-frames" <?php if ($folded): ?> data-log-frames <?php endif ?>>
                                                <?php foreach ($entry['frames'] as $frame): ?>
                                                    <li class="<?= $this->e($frame['app'] ? 'is-app' : 'is-vendor') ?>">
                                                        <span>#<?= $this->e($frame['index']) ?></span>
                                                        <span>
                                                            <?php if ($frame['file'] !== ''): ?>
                                                                <?php if ($frame['url'] !== null): ?><a href="<?= $this->e($frame['url']) ?>"><?= $this->e($frame['file']) ?>:<?= $this->e($frame['line']) ?></a><?php else: ?><?= $this->e($frame['file']) ?>:<?= $this->e($frame['line']) ?><?php endif ?>
                                                                <small><?= $this->e($frame['call']) ?></small>
                                                            <?php else: ?>
                                                                <?= $this->e($frame['call']) ?>
                                                            <?php endif ?>
                                                        </span>
                                                    </li>
                                                <?php endforeach ?>
                                            </ol>
                                            <?php if ($folded): ?>
                                                <div class="log-actions">
                                                    <button type="button" class="btn ghost small" data-log-unfold hidden>Show the <?= $this->e(count($entry['frames']) - $entry['frames_app']) ?> frames of the framework and packages</button>
                                                </div>
                                            <?php endif ?>
                                        </div>
                                    <?php endif ?>

                                    <?php if ($entry['context'] !== null): ?>
                                        <div>
                                            <h4>Context</h4>
                                            <pre class="log-pre"><?= $this->e($mark($entry['context'])) ?></pre>
                                        </div>
                                    <?php endif ?>

                                    <?php if ($thrown !== null || $entry['context'] !== null): ?>
                                        <details class="log-raw">
                                            <summary>As it was written</summary>
                                            <pre class="log-pre" data-log-body><?= $this->e($entry['body']) ?></pre>
                                        </details>
                                    <?php else: ?>
                                        <pre class="log-pre" data-log-body><?= $this->e($mark($entry['body'])) ?></pre>
                                    <?php endif ?>

                                    <div class="log-actions">
                                        <button type="button" class="btn ghost small" data-log-copy hidden><?= $this->icon('copy') ?>Copy the entry</button>
                                        <?php if ($grouped && $entry['count'] > 1 && $phrase !== null && $phrase !== ''): ?>
                                            <a class="btn ghost small" href="<?= $this->e($link(['q' => '"'.$phrase.'"', 'level' => $entry['level'], 'since' => $since])) ?>"><?= $this->icon('logs') ?>Every time it was logged</a>
                                        <?php endif ?>
                                    </div>
                                </div>
                            </details>
                        <?php endforeach ?>
                    <?php endif ?>

                    <div class="log-pager">
                        <span>
                            <?php if ($grouped): ?>
                                <?= $this->e(number_format(count($rows))) ?> of <?= $this->e($capped ? 'more than ' : '') ?><?= $this->e(number_format($total)) ?> <?= $this->e($total === 1 ? 'thing' : 'things') ?> logged, in <?= $this->e(number_format($entries)) ?> <?= $this->e($entries === 1 ? 'entry' : 'entries') ?> — the most repeated first<?= $this->e($complete ? '' : ' · the last '.$scan_label.' of the file') ?><?= $this->e($capped ? ' · the repeats are counted of the first '.number_format($total).' met from the end of the file' : '') ?>
                            <?php else: ?>
                                <?= $this->e(number_format(count($rows))) ?> <?= $this->e(count($rows) === 1 ? 'entry' : 'entries') ?><?= $this->e($filtered ? ' found' : '') ?> — the newest first
                            <?php endif ?>
                        </span>
                        <?php if (! $grouped && ($before > 0 || $next !== null || $resume !== null)): ?>
                            <nav aria-label="Pages">
                                <?php if ($before > 0): ?>
                                    <a class="btn ghost small" href="<?= $this->e($to()) ?>"><?= $this->icon('chevron-left') ?>Newest</a>
                                <?php endif ?>
                                <?php if ($next !== null): ?>
                                    <a class="btn ghost small" href="<?= $this->e($to(['before' => $next])) ?>">Older <?= $this->icon('chevron') ?></a>
                                <?php elseif ($resume !== null): ?>
                                    <span><?= $this->e($scan_label) ?> read.</span>
                                    <a class="btn ghost small" href="<?= $this->e($to(['before' => $resume])) ?>">Keep reading older <?= $this->icon('chevron') ?></a>
                                <?php endif ?>
                            </nav>
                        <?php endif ?>
                    </div>
                </section>
            </div>
        </div>
    <?php endif ?>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        // On a phone the list of files starts folded, so the entries come first.
        document.querySelectorAll('[data-log-side]').forEach((side) => {
            const wide = window.matchMedia('(min-width: 1000px)');
            const sync = () => {
                side.open = wide.matches;
            };

            sync();
            wide.addEventListener?.('change', sync);
        });

        // A stack opens on the frames of the application; the rest is one click away.
        document.querySelectorAll('[data-log-frames]').forEach((frames) => {
            const button = frames.parentElement.querySelector('[data-log-unfold]');

            if (!button) {
                return;
            }

            const more = button.textContent;

            frames.classList.add('is-folded');
            button.hidden = false;

            button.addEventListener('click', () => {
                const folded = frames.classList.toggle('is-folded');

                button.textContent = folded ? more : 'Show the frames of the application only';
            });
        });

        if (!navigator.clipboard) {
            return;
        }

        document.querySelectorAll('[data-log-copy]').forEach((button) => {
            const label = button.innerHTML;

            button.hidden = false;

            button.addEventListener('click', async () => {
                const body = button.closest('.log-detail').querySelector('[data-log-body]');

                try {
                    await navigator.clipboard.writeText(body ? body.textContent : '');
                    button.textContent = 'Copied';
                } catch (error) {
                    button.textContent = 'Copy failed';
                }

                setTimeout(() => {
                    button.innerHTML = label;
                }, 1600);
            });
        });
    })();
</script>
<?php $this->endPush() ?>
