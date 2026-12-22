<?php

use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', $object['name'].' · Database') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/database-styles', scope: get_defined_vars()) ?>
<style>
    .db-crumbs {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 2px 4px;
        margin: 0 0 14px;
        padding: 0;
        list-style: none;
        color: var(--muted-foreground);
        font-size: 0.84rem;
    }

    .db-crumbs li { display: inline-flex; align-items: center; gap: 4px; min-width: 0; }
    .db-crumbs li + li::before { content: '/'; color: var(--input); }
    .db-crumbs a { color: var(--muted-foreground); }
    .db-crumbs a:hover { color: var(--primary); }
    .db-crumbs [aria-current] { color: var(--foreground); font-weight: 600; overflow-wrap: anywhere; }

    .db-head h2 { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; overflow-wrap: anywhere; }

    .db-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 18px;
        margin: 8px 0 0;
        padding: 0;
        list-style: none;
        color: var(--muted-foreground);
        font-size: 0.82rem;
        font-variant-numeric: tabular-nums;
    }

    .db-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px;
        align-items: start;
    }

    @media (min-width: 1000px) {
        .db-layout { grid-template-columns: 248px minmax(0, 1fr); gap: 20px; }
    }

    /* ---- tables beside the grid ---- */
    .db-side { padding: 0; }

    .db-side > summary {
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

    .db-side > summary::-webkit-details-marker { display: none; }
    .db-side > summary > .icon { width: 15px; height: 15px; transition: transform 0.15s ease; }
    .db-side[open] > summary > .icon { transform: rotate(90deg); }

    .db-side-body { padding: 0 8px 12px; }
    .db-side-body .field { margin: 0 4px 8px; }

    @media (min-width: 1000px) {
        .db-side {
            position: sticky;
            top: 24px;
            max-height: calc(100vh - 48px);
            overflow-y: auto;
            scrollbar-width: thin;
        }

        .db-side > summary { cursor: default; pointer-events: none; }
        .db-side > summary > .icon { display: none; }
    }

    .db-side-list { margin: 0; padding: 0; list-style: none; }

    .db-side-list a {
        display: flex;
        align-items: center;
        gap: 8px;
        min-height: 34px;
        padding: 0 8px;
        border-radius: var(--radius-sm);
        color: var(--foreground);
        font-size: 0.86rem;
        text-decoration: none;
    }

    .db-side-list a:hover { background: var(--accent); text-decoration: none; }
    .db-side-list a .icon { width: 15px; height: 15px; color: var(--muted-foreground); }
    .db-side-list a span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .db-side-list a[aria-current] { background: var(--secondary); color: var(--accent-foreground); font-weight: 600; }
    .db-side-list a[aria-current] .icon { color: var(--primary); }
    .db-side-note { margin: 8px; color: var(--muted-foreground); font-size: 0.8rem; }

    /* ---- rows / structure ---- */
    .db-tools {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 14px;
    }

    .db-search { display: flex; flex: 1 1 280px; gap: 8px; min-width: 0; }
    .db-search input { flex: 1; min-width: 0; }

    .db-filtered {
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

    .db-filtered code { padding: 0; background: transparent; color: inherit; overflow-wrap: anywhere; }

    .db-filtered a {
        display: grid;
        place-items: center;
        width: 24px;
        height: 24px;
        border-radius: 999px;
        color: inherit;
    }

    .db-filtered a:hover { background: color-mix(in srgb, var(--primary) 18%, transparent); }
    .db-filtered a .icon { width: 14px; height: 14px; }

    .db-grid-card { overflow: hidden; }

    .db-grid-wrap {
        max-height: 70vh;
        overflow: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: thin;
    }

    .db-grid {
        width: max-content;
        min-width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.82rem;
    }

    .db-grid th,
    .db-grid td {
        max-width: 320px;
        padding: 7px 12px;
        border-bottom: 1px solid var(--border);
        text-align: left;
        vertical-align: top;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .db-grid thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: var(--muted);
        color: var(--foreground);
        font-weight: 600;
    }

    .db-grid thead th a { display: flex; align-items: center; gap: 5px; color: inherit; text-decoration: none; }
    .db-grid thead th a:hover { color: var(--primary); }
    .db-grid thead th .icon { width: 13px; height: 13px; color: var(--muted-foreground); }
    .db-grid thead th .is-up { transform: rotate(-90deg); color: var(--primary); }
    .db-grid thead th .is-down { transform: rotate(90deg); color: var(--primary); }
    .db-grid thead th small { display: block; color: var(--muted-foreground); font-family: var(--font-mono); font-size: 0.7rem; font-weight: 400; }

    .db-grid tbody tr { cursor: pointer; }
    .db-grid tbody tr:hover td { background: var(--muted); }
    .db-grid tbody tr:last-child td { border-bottom: 0; }

    .db-grid td { font-family: var(--font-mono); font-size: 0.78rem; color: var(--foreground); }
    .db-grid td.is-number { text-align: right; font-variant-numeric: tabular-nums; }
    .db-grid td.is-null { color: var(--muted-foreground); font-style: italic; }
    .db-grid thead th.is-number a { justify-content: flex-end; }
    .db-grid thead th.is-number { text-align: right; }
    .db-grid td.is-masked,
    .db-grid td.is-binary { color: var(--muted-foreground); }
    .db-grid td.is-bool { color: var(--violet); }

    .db-grid .db-open { width: 1%; padding: 2px 4px 2px 8px; }

    .db-grid .db-open button {
        display: grid;
        place-items: center;
        width: 30px;
        height: 30px;
        padding: 0;
        border: 0;
        border-radius: var(--radius-sm);
        background: transparent;
        color: var(--muted-foreground);
        cursor: pointer;
    }

    .db-grid .db-open button:hover { background: var(--accent); color: var(--primary); }
    .db-grid .db-open .icon { width: 15px; height: 15px; }

    .db-pager {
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

    .db-pager nav { display: flex; align-items: center; gap: 6px; }
    .db-pager .btn .icon { width: 15px; height: 15px; }

    /* ---- structure ---- */
    .db-structure { display: grid; gap: 16px; }
    .db-structure h3 { margin: 0; padding: 14px 16px; border-bottom: 1px solid var(--border); font-size: 0.95rem; }
    .db-structure .card { overflow: hidden; }

    .db-def {
        width: 100%;
        min-width: 560px;
        border-collapse: collapse;
        font-size: 0.84rem;
    }

    .db-def th,
    .db-def td {
        padding: 9px 16px;
        border-bottom: 1px solid var(--border);
        text-align: left;
        vertical-align: top;
    }

    .db-def tr:last-child td { border-bottom: 0; }

    .db-def th {
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
        white-space: nowrap;
    }

    .db-def td code { white-space: nowrap; }
    .db-def .db-col { display: flex; align-items: center; gap: 6px; font-weight: 600; white-space: nowrap; }
    .db-def .db-col .icon { width: 14px; height: 14px; color: var(--warn); }
    .db-def .db-notes { display: flex; flex-wrap: wrap; gap: 4px 6px; color: var(--muted-foreground); }
    .db-def .db-notes small { display: block; flex-basis: 100%; }
    .db-def-empty { margin: 0; padding: 18px 16px; color: var(--muted-foreground); font-size: 0.86rem; }

    .db-create-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding-right: 12px;
        border-bottom: 1px solid var(--border);
    }

    .db-structure .db-create-head h3 { border-bottom: 0; }

    .db-sql {
        margin: 0;
        padding: 14px 16px;
        max-height: 60vh;
        overflow: auto;
        background: var(--muted);
        font-family: var(--font-mono);
        font-size: 0.78rem;
        line-height: 1.6;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        scrollbar-width: thin;
    }

    .db-sql code { padding: 0; background: transparent; color: var(--foreground); font: inherit; white-space: inherit; }

    /* ---- one row ---- */
    .db-modal {
        width: min(calc(100vw - 32px), 760px);
        max-height: min(86vh, 900px);
        padding: 0;
        border: 1px solid var(--border);
        border-radius: var(--radius-xl);
        background: var(--card);
        color: var(--foreground);
        box-shadow: var(--shadow-lg);
    }

    .db-modal[open] { display: flex; flex-direction: column; }
    .db-modal::backdrop { background: rgba(10, 16, 22, 0.5); }

    .db-modal header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px 12px;
        padding: 16px 18px;
        border-bottom: 1px solid var(--border);
    }

    .db-modal h3 { margin: 0; font-size: 1.05rem; }
    .db-modal-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .db-modal-body { margin: 0; padding: 6px 18px 18px; overflow-y: auto; }

    .db-modal dt {
        display: flex;
        align-items: baseline;
        gap: 8px;
        margin-top: 12px;
        color: var(--foreground);
        font-size: 0.8rem;
        font-weight: 600;
    }

    .db-modal dt small { color: var(--muted-foreground); font-family: var(--font-mono); font-size: 0.72rem; font-weight: 400; }

    .db-modal dd {
        margin: 4px 0 0;
        padding: 8px 10px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--muted);
        font-family: var(--font-mono);
        font-size: 0.8rem;
        line-height: 1.55;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }

    .db-modal dd.is-null,
    .db-modal dd.is-masked { color: var(--muted-foreground); font-style: italic; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $key = $object['key'];
        $isView = $object['kind'] === 'view';
        $state = array_filter([
            'q' => $search !== '' ? $search : null,
            'sort' => $sort,
            'dir' => $sort !== null && $direction === 'desc' ? 'desc' : null,
            'where' => $where,
            'is' => $where !== null ? $is : null,
            // Left out, the next page would show the rows as they are.
            'anonymize' => ($anonymized ?? false) && ($anonymize_optional ?? false) ? 1 : null,
        ], fn ($value): bool => $value !== null);
        $here = ['tab' => $tab === 'structure' ? 'structure' : null, 'page' => $tab === 'rows' && $page > 1 ? $page : null];
        $link = fn (array $changes = []): string => $this->url('partitura.dashboard.database.table', array_filter(
            array_merge(['table' => $key], $state, $changes),
            fn ($value): bool => $value !== null
        ));
        $types = [];

        foreach ($columns as $column) {
            $types[$column['name']] = $column['type'];
        }
?>

    <nav aria-label="Breadcrumb">
        <ol class="db-crumbs">
            <li><a href="<?= $this->e($this->url('partitura.dashboard.database')) ?>">Database</a></li>
            <li><span aria-current="page"><?= $this->e($key) ?></span></li>
        </ol>
    </nav>

    <header class="page-head db-head">
        <div>
            <h2><?= $this->e($object['name']) ?><?php if ($isView): ?> <span class="db-tag">View</span><?php endif ?></h2>
            <?php if ($object['comment'] !== null): ?>
                <p class="sub"><?= $this->e($object['comment']) ?></p>
            <?php endif ?>
            <?php if ($anonymized ?? false): ?>
                <p class="sub">These rows are anonymized, and so is the SQL beside them. Search and filters are off.<?php if ($anonymize_optional ?? false): ?> <a href="<?= $this->e($link([...$here, 'anonymize' => null])) ?>">Show the real rows</a><?php endif ?></p>
            <?php elseif ($anonymize_optional ?? false): ?>
                <p class="sub"><a href="<?= $this->e($link([...$here, 'anonymize' => 1])) ?>">Preview the anonymized rows</a></p>
            <?php endif ?>
            <ul class="db-meta">
                <?php if ($error === null): ?>
                    <li><?= $this->e(number_format($total)) ?> <?= $this->e($total === 1 ? 'row' : 'rows') ?><?= $this->e($search !== '' || $where !== null ? ' found' : '') ?></li>
                <?php endif ?>
                <li><?= $this->e(count($columns)) ?> <?= $this->e(count($columns) === 1 ? 'column' : 'columns') ?></li>
                <?php if ($object['size_label'] !== null): ?>
                    <li><?= $this->e($object['size_label']) ?></li>
                <?php endif ?>
                <?php if ($object['schema'] !== null && $schemas): ?>
                    <li>Schema <?= $this->e($object['schema']) ?></li>
                <?php endif ?>
            </ul>
        </div>
    </header>

    <div class="db-layout">
        <details class="card db-side" open data-db-side data-db-filter-scope>
            <summary>Tables <?= $this->icon('chevron') ?></summary>
            <div class="db-side-body">
                <?php if (count($objects) > 8): ?>
                    <label class="field" data-db-filter-wrap hidden>
                        <input type="search" placeholder="Find a table…" autocomplete="off" data-db-filter aria-label="Find a table">
                    </label>
                <?php endif ?>
                <ul class="db-side-list">
                    <?php foreach ($objects as $item): ?>
                        <li data-db-item data-name="<?= $this->e(strtolower($item['key'])) ?>">
                            <a href="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $item['key']])) ?>" <?php if ($item['key'] === $key): ?> aria-current="page" <?php endif ?> title="<?= $this->e($item['key']) ?>">
                                <?= $this->icon($item['kind'] === 'view' ? 'view' : 'table') ?>
                                <span><?php if ($schemas && $item['schema'] !== null): ?><span class="db-schema"><?= $this->e($item['schema']) ?>.</span><?php endif ?><?= $this->e($item['name']) ?></span>
                            </a>
                        </li>
                    <?php endforeach ?>
                </ul>
                <p class="db-side-note" data-db-filter-empty hidden>No table matches.</p>
            </div>
        </details>

        <div>
            <nav class="db-tabs" aria-label="Table">
                <a href="<?= $this->e($link()) ?>" <?php if ($tab === 'rows'): ?> aria-current="page" <?php endif ?>><?= $this->icon('table') ?>Rows</a>
                <a href="<?= $this->e($link(['tab' => 'structure'])) ?>" <?php if ($tab === 'structure'): ?> aria-current="page" <?php endif ?>><?= $this->icon('key') ?>Structure</a>
            </nav>

            <?php if ($tab === 'structure'): ?>
                <div class="db-structure">
                    <section class="card" aria-labelledby="db-columns-title">
                        <h3 id="db-columns-title">Columns</h3>
                        <?php if ($columns === []): ?>
                            <p class="db-def-empty">The driver did not describe the columns.</p>
                        <?php else: ?>
                            <div class="table-wrap">
                                <table class="db-def">
                                    <thead>
                                        <tr><th>Column</th><th>Type</th><th>Null</th><th>Default</th><th>Notes</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($columns as $column): ?>
                                            <tr>
                                                <td><span class="db-col"><?php if ($column['primary']): ?><?= $this->icon('key') ?><?php endif ?><?= $this->e($column['name']) ?></span></td>
                                                <td><code><?= $this->e($column['type']) ?></code></td>
                                                <td><?= $this->e($column['nullable'] ? 'Yes' : 'No') ?></td>
                                                <td><?php if ($column['default'] !== null): ?><code><?= $this->e($column['default']) ?></code><?php else: ?><span class="hint">—</span><?php endif ?></td>
                                                <td>
                                                    <span class="db-notes">
                                                        <?php if ($column['primary']): ?><span class="db-tag">Primary</span><?php endif ?>
                                                        <?php if ($column['auto_increment']): ?><span class="db-tag">Auto increment</span><?php endif ?>
                                                        <?php if ($column['masked']): ?><span class="db-tag" title="Shown as asterisks, never searched or sorted.">Values hidden</span><?php endif ?>
                                                        <?php if ($column['reference'] !== null): ?>
                                                            <a href="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $column['reference']['key']])) ?>">→ <?= $this->e($column['reference']['key']) ?>.<?= $this->e($column['reference']['column']) ?></a>
                                                        <?php endif ?>
                                                        <?php if ($column['comment'] !== null): ?><small><?= $this->e($column['comment']) ?></small><?php endif ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif ?>
                    </section>

                    <?php if (! $isView): ?>
                        <section class="card" aria-labelledby="db-indexes-title">
                            <h3 id="db-indexes-title">Indexes</h3>
                            <?php if ($indexes === []): ?>
                                <p class="db-def-empty">No index.</p>
                            <?php else: ?>
                                <div class="table-wrap">
                                    <table class="db-def">
                                        <thead>
                                            <tr><th>Name</th><th>Columns</th><th>Kind</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($indexes as $index): ?>
                                                <tr>
                                                    <td><code><?= $this->e($index['name']) ?></code></td>
                                                    <td><?= $this->e(implode(', ', $index['columns'])) ?></td>
                                                    <td><?= $this->e($index['primary'] ? 'Primary key' : ($index['unique'] ? 'Unique' : 'Index')) ?><?php if ($index['type'] !== null && ! in_array(strtolower($index['type']), ['btree', 'primary', 'unique', 'index'], true)): ?> · <?= $this->e($index['type']) ?><?php endif ?></td>
                                                </tr>
                                            <?php endforeach ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif ?>
                        </section>

                        <section class="card" aria-labelledby="db-foreign-title">
                            <h3 id="db-foreign-title">Foreign keys</h3>
                            <?php if ($foreign_keys === []): ?>
                                <p class="db-def-empty">No foreign key.</p>
                            <?php else: ?>
                                <div class="table-wrap">
                                    <table class="db-def">
                                        <thead>
                                            <tr><th>Columns</th><th>References</th><th>On update</th><th>On delete</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($foreign_keys as $foreign): ?>
                                                <tr>
                                                    <td><?= $this->e(implode(', ', $foreign['columns'])) ?></td>
                                                    <td>
                                                        <?php if ($foreign['key'] !== null): ?>
                                                            <a href="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $foreign['key']])) ?>"><?= $this->e($foreign['key']) ?></a>
                                                        <?php else: ?>
                                                            <?= $this->e($foreign['table']) ?>
                                                        <?php endif ?>
                                                        (<?= $this->e(implode(', ', $foreign['foreign_columns'])) ?>)
                                                    </td>
                                                    <td><?= $this->e($foreign['on_update'] ?? '—') ?></td>
                                                    <td><?= $this->e($foreign['on_delete'] ?? '—') ?></td>
                                                </tr>
                                            <?php endforeach ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif ?>
                        </section>
                    <?php endif ?>

                    <section class="card" aria-labelledby="db-create-title">
                        <div class="db-create-head">
                            <h3 id="db-create-title">Create statement</h3>
                            <?php if ($definition !== []): ?>
                                <button type="button" class="btn ghost small" data-db-copy-text="db-create-sql" data-label="Copy SQL">Copy SQL</button>
                            <?php endif ?>
                        </div>
                        <?php if ($definition === []): ?>
                            <p class="db-def-empty">The driver did not give the statement that creates this <?= $this->e($isView ? 'view' : 'table') ?>.</p>
                        <?php else: ?>
                            <pre class="db-sql" id="db-create-sql" tabindex="0"><code><?= $this->e(implode(";\n\n", $definition)) ?>;</code></pre>
                        <?php endif ?>
                    </section>
                </div>
            <?php else: ?>
                <?php if ($searchable || $where !== null): ?>
                <div class="db-tools">
                    <?php if ($searchable): ?>
                        <form class="db-search" method="get" action="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $key])) ?>" role="search">
                            <?php foreach (['sort' => $sort, 'dir' => $state['dir'] ?? null, 'where' => $where, 'is' => $where !== null ? $is : null] as $name => $value): ?>
                                <?php if ($value !== null): ?>
                                    <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
                                <?php endif ?>
                            <?php endforeach ?>
                            <input class="control" type="search" name="q" value="<?= $this->e($search) ?>" placeholder="Search the text columns…" aria-label="Search the rows">
                            <button type="submit" class="btn ghost"><?= $this->icon('search') ?>Search</button>
                        </form>
                    <?php endif ?>
                    <?php if ($search !== '' && $searchable): ?>
                        <span class="db-filtered">Text has <code><?= $this->e($search) ?></code><a href="<?= $this->e($link(['q' => null, 'page' => null])) ?>" aria-label="Clear the search"><?= $this->icon('close') ?></a></span>
                    <?php endif ?>
                    <?php if ($where !== null): ?>
                        <span class="db-filtered"><code><?= $this->e($where) ?> = <?= $this->e($is) ?></code><a href="<?= $this->e($link(['where' => null, 'is' => null, 'page' => null])) ?>" aria-label="Remove the filter"><?= $this->icon('close') ?></a></span>
                    <?php endif ?>
                </div>
                <?php endif ?>

                <?php if ($error !== null): ?>
                    <?= $this->include('dashboard/partials/database-error', ['error' => $error, 'connection' => $connection], get_defined_vars()) ?>
                <?php else: ?>
                    <section class="card db-grid-card" aria-label="Rows of <?= $this->e($object['name']) ?>">
                        <?php if ($rows === []): ?>
                            <div class="empty">
                                <p><?= $this->e($search !== '' || $where !== null ? 'No row matches.' : 'This '.($isView ? 'view' : 'table').' is empty.') ?></p>
                            </div>
                        <?php else: ?>
                            <div class="db-grid-wrap">
                                <table class="db-grid">
                                    <thead>
                                        <tr>
                                            <th class="db-open"><span hidden>Open</span></th>
                                            <?php foreach ($rows[0] as $cell): ?>
                                                <?php
                                                    $meta = null;

                                                    foreach ($columns as $column) {
                                                        if ($column['name'] === $cell['column']) {
                                                            $meta = $column;
                                                            break;
                                                        }
                                                    }

                                                    $active = $sort === $cell['column'];
                                                    $next = $active && $direction === 'asc' ? 'desc' : null;
?>
                                                <th scope="col" class="<?= $this->classes(['is-number' => $meta !== null && $meta['numeric']]) ?>" <?php if ($active): ?> aria-sort="<?= $this->e($direction === 'desc' ? 'descending' : 'ascending') ?>" <?php endif ?>>
                                                    <?php if ($meta !== null && ! $meta['masked']): ?>
                                                        <a href="<?= $this->e($link(['sort' => $cell['column'], 'dir' => $next, 'page' => null])) ?>" title="Sort by <?= $this->e($cell['column']) ?>">
                                                            <?php if ($meta['primary']): ?><?= $this->icon('key') ?><?php endif ?>
                                                            <?= $this->e($cell['column']) ?>
                                                            <?php if ($active): ?><?= $this->icon('chevron', $direction === 'desc' ? 'is-down' : 'is-up') ?><?php endif ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <span title="<?= $this->e($meta !== null ? 'Values hidden' : '') ?>"><?= $this->e($cell['column']) ?></span>
                                                    <?php endif ?>
                                                    <?php if ($meta !== null): ?>
                                                        <small><?= $this->e($meta['type']) ?></small>
                                                    <?php endif ?>
                                                </th>
                                            <?php endforeach ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $index => $row): ?>
                                            <tr data-db-row="<?= $this->e($index) ?>">
                                                <td class="db-open"><button type="button" data-db-row-open="<?= $this->e($index) ?>" aria-label="Open row <?= $this->e($from + $index) ?>" title="Open the row"><?= $this->icon('expand') ?></button></td>
                                                <?php foreach ($row as $cell): ?>
                                                    <td class="is-<?= $this->e($cell['kind']) ?>">
                                                        <?php if ($cell['link'] !== null): ?>
                                                            <a href="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $cell['link']['key'], 'where' => $cell['link']['column'], 'is' => $cell['link']['value']])) ?>" title="Open <?= $this->e($cell['link']['key']) ?> where <?= $this->e($cell['link']['column']) ?> = <?= $this->e($cell['link']['value']) ?>"><?= $this->e($cell['text']) ?></a>
                                                        <?php else: ?>
                                                            <?= $this->e($cell['text']) ?>
                                                        <?php endif ?>
                                                    </td>
                                                <?php endforeach ?>
                                            </tr>
                                        <?php endforeach ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif ?>
                        <div class="db-pager">
                            <span>
                                <?php if ($total > 0): ?>
                                    Rows <?= $this->e(number_format($from)) ?>–<?= $this->e(number_format($to)) ?> of <?= $this->e(number_format($total)) ?>
                                <?php else: ?>
                                    0 rows
                                <?php endif ?>
                            </span>
                            <?php if ($last_page > 1): ?>
                                <nav aria-label="Pages">
                                    <a class="<?= $this->classes(['btn', 'ghost', 'small', 'is-disabled' => $page <= 1]) ?>" href="<?= $this->e($link(['page' => 1])) ?>" aria-label="First page">«</a>
                                    <a class="<?= $this->classes(['btn', 'ghost', 'small', 'is-disabled' => $page <= 1]) ?>" href="<?= $this->e($link(['page' => max(1, $page - 1)])) ?>" aria-label="Previous page"><?= $this->icon('chevron-left') ?></a>
                                    <span>Page <?= $this->e(number_format($page)) ?> of <?= $this->e(number_format($last_page)) ?></span>
                                    <a class="<?= $this->classes(['btn', 'ghost', 'small', 'is-disabled' => $page >= $last_page]) ?>" href="<?= $this->e($link(['page' => min($last_page, $page + 1)])) ?>" aria-label="Next page"><?= $this->icon('chevron') ?></a>
                                    <a class="<?= $this->classes(['btn', 'ghost', 'small', 'is-disabled' => $page >= $last_page]) ?>" href="<?= $this->e($link(['page' => $last_page])) ?>" aria-label="Last page">»</a>
                                </nav>
                            <?php endif ?>
                        </div>
                    </section>

                    <dialog class="db-modal" id="db-row-dialog" aria-labelledby="db-row-title">
                        <header>
                            <h3 id="db-row-title">Row</h3>
                            <div class="db-modal-actions">
                                <button type="button" class="btn ghost small" data-db-copy>Copy as JSON</button>
                                <?php if ($inserts !== []): ?>
                                    <button type="button" class="btn ghost small" data-db-insert>Copy as SQL INSERT</button>
                                <?php endif ?>
                                <button type="button" class="btn small" data-db-close>Close</button>
                            </div>
                        </header>
                        <dl class="db-modal-body" data-db-fields></dl>
                    </dialog>

                    <script type="application/json" id="db-rows"><?= json_encode([
                        'from' => $from,
                        'types' => $types,
                        // One statement for each row, what the page hides left out; null for a row too large to copy.
                        'sql' => $inserts,
                        'rows' => array_map(fn (array $row): array => array_map(
                            fn (array $cell): array => [$cell['column'], $cell['kind'], $cell['full']],
                            $row
                        ), $rows),
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
                <?php endif ?>
            <?php endif ?>
        </div>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<?= $this->include('dashboard/partials/database-filter-script', scope: get_defined_vars()) ?>
<script>
    (() => {
        // On a phone the list of tables starts folded, so the rows come first.
        document.querySelectorAll('[data-db-side]').forEach((side) => {
            const wide = window.matchMedia('(min-width: 1000px)');
            const sync = () => {
                side.open = wide.matches;
            };

            sync();
            wide.addEventListener?.('change', sync);
        });

        const copyText = async (button, text, label) => {
            try {
                await navigator.clipboard.writeText(text);
                button.textContent = 'Copied';
            } catch (error) {
                button.textContent = 'Copy failed';
            }

            setTimeout(() => {
                button.textContent = label;
            }, 1600);
        };

        document.querySelectorAll('[data-db-copy-text]').forEach((button) => {
            button.addEventListener('click', () => {
                const target = document.getElementById(button.dataset.dbCopyText);

                if (target) {
                    copyText(button, target.textContent, button.dataset.label || 'Copy');
                }
            });
        });

        const source = document.getElementById('db-rows');
        const dialog = document.getElementById('db-row-dialog');

        if (!source || !dialog || typeof dialog.showModal !== 'function') {
            return;
        }

        const data = JSON.parse(source.textContent || '{}');
        const fields = dialog.querySelector('[data-db-fields]');
        const title = dialog.querySelector('#db-row-title');
        const insert = dialog.querySelector('[data-db-insert]');
        let current = null;
        let statement = null;

        const open = (index) => {
            const row = (data.rows || [])[index];

            if (!row) {
                return;
            }

            current = row;
            statement = (data.sql || [])[index] || null;

            if (insert) {
                insert.disabled = !statement;
                insert.title = statement ? '' : 'This row is too large to copy as one statement: the SQL download holds it.';
            }

            title.textContent = 'Row ' + ((data.from || 1) + index).toLocaleString();
            fields.textContent = '';

            row.forEach(([column, kind, value]) => {
                const term = document.createElement('dt');
                const detail = document.createElement('dd');
                const type = (data.types || {})[column];

                term.append(column);

                if (type) {
                    const small = document.createElement('small');
                    small.textContent = type;
                    term.append(small);
                }

                detail.className = 'is-' + kind;
                detail.textContent = value;
                fields.append(term, detail);
            });

            dialog.showModal();
            fields.scrollTop = 0;
        };

        document.querySelectorAll('[data-db-row]').forEach((tr) => {
            tr.addEventListener('click', (event) => {
                // A link in a cell keeps its own job.
                if (event.target.closest('a')) {
                    return;
                }

                open(Number(tr.dataset.dbRow));
            });
        });

        dialog.querySelector('[data-db-close]').addEventListener('click', () => dialog.close());

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });

        const copy = dialog.querySelector('[data-db-copy]');

        copy.addEventListener('click', () => {
            if (!current) {
                return;
            }

            const record = {};

            current.forEach(([column, kind, value]) => {
                if (kind === 'null') {
                    record[column] = null;
                } else if (kind === 'bool') {
                    record[column] = value === 'true';
                } else if (kind === 'number' && String(Number(value)) === value && Number.isSafeInteger(Math.trunc(Number(value)))) {
                    record[column] = Number(value);
                } else {
                    record[column] = value;
                }
            });

            copyText(copy, JSON.stringify(record, null, 2), 'Copy as JSON');
        });

        insert?.addEventListener('click', () => {
            if (statement) {
                copyText(insert, statement, 'Copy as SQL INSERT');
            }
        });
    })();
</script>
<?php $this->endPush() ?>
