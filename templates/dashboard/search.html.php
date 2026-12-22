<?php

use Partitura\Service\SearchService;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', $query !== '' ? 'Search: '.$query : 'Search') ?>

<?php $this->push('styles') ?>
<style>
    .search-page { display: grid; gap: 20px; max-width: 64rem; }
    .search-form { display: flex; gap: 8px; }
    .search-form .search-field { position: relative; flex: 1; }
    .search-form .search-field .icon { position: absolute; top: 50%; left: 12px; transform: translateY(-50%); color: var(--muted-foreground); pointer-events: none; }
    .search-form input[type="search"] {
        width: 100%;
        height: 2.5rem;
        padding: 0 12px 0 36px;
        border: 1px solid var(--input);
        border-radius: var(--radius-md);
        background: transparent;
        color: var(--foreground);
        font: inherit;
        font-size: 0.9375rem;
        box-shadow: var(--shadow-xs);
        outline: none;
        appearance: none;
    }
    .search-form input[type="search"]:focus-visible { border-color: var(--ring); box-shadow: 0 0 0 3px color-mix(in oklab, var(--ring) 50%, transparent); }
    .search-form .btn { height: 2.5rem; }
    .search-scope { display: flex; flex-wrap: wrap; gap: 6px; }
    .search-scope .chip .count { margin-left: 4px; color: var(--muted-foreground); font-variant-numeric: tabular-nums; }
    .search-group { display: grid; gap: 8px; }
    .search-group-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
    .search-group-head h3 { display: flex; align-items: center; gap: 8px; margin: 0; font-size: 0.9375rem; font-weight: 600; }
    .search-group-head h3 .icon { color: var(--muted-foreground); }
    .search-results { display: grid; margin: 0; padding: 0; list-style: none; }
    .search-result { display: grid; gap: 2px; padding: 12px 16px; color: inherit; text-decoration: none; }
    .search-results li + li .search-result { border-top: 1px solid var(--border); }
    .search-result:hover { background: var(--accent); text-decoration: none; }
    .search-result-title { font-weight: 500; }
    .search-result-meta { color: var(--muted-foreground); font-size: 0.75rem; }
    .search-result-snippet { color: var(--muted-foreground); font-size: 0.8125rem; line-height: 1.5; }
    .search-result mark, .cmdk-result mark { padding: 0 1px; border-radius: 3px; background: color-mix(in srgb, var(--warn-fill) 35%, transparent); color: inherit; }
    .search-empty { padding: 32px 16px; text-align: center; color: var(--muted-foreground); }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <div class="search-page">
        <header class="page-head">
            <div>
                <h2>Search</h2>
                <p class="sub">Every story and task, the PRD section by section, the decisions, the versions and their notes, the documents under <code>.partitura/docs/</code> and <code>.partitura/research/</code>, the mockups, the inception, the skills, and the settings — what your role may open.</p>
            </div>
        </header>

        <form class="search-form" method="get" action="<?= $this->e($this->url('partitura.dashboard.search')) ?>" role="search">
            <label class="search-field">
                <span class="sr-only">Search Partitura</span>
                <?= $this->icon('search') ?>
                <input type="search" name="q" value="<?= $this->e($query) ?>" placeholder="A word, a phrase, or a code — US-012, TASK-03, FR-004" autocomplete="off" spellcheck="false" <?php if ($query === ''): ?> autofocus <?php endif ?>>
            </label>
            <?php if ($in): ?>
                <input type="hidden" name="in" value="<?= $this->e($in) ?>">
            <?php endif ?>
            <button type="submit" class="btn">Search</button>
        </form>

        <?php if ($query !== '' && $total > 0): ?>
            <nav class="search-scope chips" aria-label="Search in">
                <a href="<?= $this->e($this->url('partitura.dashboard.search', ['q' => $query])) ?>" class="<?= $this->classes(['chip', 'current' => $in === null]) ?>">All<span class="count"><?= $this->e($total) ?></span></a>
                <?php foreach (SearchService::GROUPS as $key => $group): ?>
                    <?php if (($counts[$key] ?? 0) > 0): ?>
                        <a href="<?= $this->e($this->url('partitura.dashboard.search', ['q' => $query, 'in' => $key])) ?>" class="<?= $this->classes(['chip', 'current' => $in === $key]) ?>"><?= $this->e($group['label']) ?><span class="count"><?= $this->e($counts[$key]) ?></span></a>
                    <?php endif ?>
                <?php endforeach ?>
            </nav>
        <?php endif ?>

        <?php if ($query === ''): ?>
            <p class="search-empty">Type a word, a phrase, or a code. <kbd data-cmdk-kbd>Ctrl K</kbd> searches from any page.</p>
        <?php elseif (mb_strlen($query) < 2): ?>
            <p class="search-empty">Type at least two characters.</p>
        <?php elseif ($results['total'] === 0): ?>
            <p class="search-empty">Nothing in Partitura matches “<?= $this->e($query) ?>”. Every word must be found; try fewer.</p>
        <?php else: ?>
            <?php foreach ($results['groups'] as $group): ?>
                <section class="search-group" aria-label="<?= $this->e($group['label']) ?>">
                    <div class="search-group-head">
                        <h3><?= $this->icon($group['icon']) ?><?= $this->e($group['label']) ?> <span class="badge"><?= $this->e($group['total']) ?></span></h3>
                        <?php if ($group['total'] > count($group['results'])): ?>
                            <a href="<?= $this->e($this->url('partitura.dashboard.search', ['q' => $query, 'in' => $group['key']])) ?>">All <?= $this->e($group['total']) ?> →</a>
                        <?php endif ?>
                    </div>
                    <ul class="card search-results">
                        <?php foreach ($group['results'] as $result): ?>
                            <li>
                                <a class="search-result" href="<?= $this->e($result['url']) ?>">
                                    <span class="search-result-title"><?= $result['title_html'] ?></span>
                                    <?php if ($result['meta'] !== ''): ?>
                                        <span class="search-result-meta"><?= $this->e($result['meta']) ?></span>
                                    <?php endif ?>
                                    <?php if ($result['snippet_html'] !== ''): ?>
                                        <span class="search-result-snippet"><?= $result['snippet_html'] ?></span>
                                    <?php endif ?>
                                </a>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endforeach ?>
        <?php endif ?>
    </div>
<?php $this->stop() ?>
