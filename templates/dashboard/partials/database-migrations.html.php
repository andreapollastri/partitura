<?php // Which migrations ran and which are still to run, as `doctrine:migrations:list` tells it. Read by DatabaseMigrationService. ?>
<?php $this->push('styles') ?>
<style>
    .db-mig-top {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px 14px;
        padding: 12px 14px;
        border-bottom: 1px solid var(--border);
    }

    .db-mig-counts { display: flex; flex-wrap: wrap; gap: 6px; }
    .db-mig-top .hint { margin: 0; }
    .db-mig-top .db-filter { flex: 1 1 220px; min-width: 0; margin-left: auto; max-width: 320px; }

    .db-mig-head,
    .db-mig-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 4px 12px;
        align-items: center;
        padding: 10px 14px;
    }

    .db-mig-head {
        border-bottom: 1px solid var(--border);
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .db-mig-head span:nth-child(2), .db-mig-head span:nth-child(3) { display: none; }
    .db-mig-row { border-top: 1px solid var(--border); }
    .db-mig-head + .db-mig-row { border-top: 0; }
    .db-mig-row.is-pending { background: color-mix(in srgb, var(--status-progress) 6%, transparent); }

    .db-mig-name { min-width: 0; }
    .db-mig-name strong { display: block; color: var(--foreground); font-weight: 550; overflow-wrap: anywhere; }

    .db-mig-name code {
        display: block;
        padding: 0;
        background: transparent;
        color: var(--muted-foreground);
        font-size: 0.74rem;
        overflow-wrap: anywhere;
    }

    .db-mig-name .db-tag { display: inline-block; margin-top: 4px; text-transform: none; letter-spacing: 0; }
    .db-mig-date, .db-mig-ran { color: var(--muted-foreground); font-size: 0.82rem; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .db-mig-date { grid-column: 1; }
    .db-mig-ran { grid-column: 2; grid-row: 2; text-align: right; }
    .db-mig-state { grid-column: 2; grid-row: 1; justify-self: end; }

    @media (min-width: 760px) {
        .db-mig-head,
        .db-mig-row { grid-template-columns: minmax(0, 1fr) 110px 130px 150px; padding: 9px 16px; }

        .db-mig-head span:nth-child(2), .db-mig-head span:nth-child(3) { display: block; }
        .db-mig-date, .db-mig-ran, .db-mig-state { grid-column: auto; grid-row: auto; }
        .db-mig-ran { text-align: left; }
        .db-mig-state { justify-self: start; }
    }
</style>
<?php $this->endPush() ?>

<?php
    $states = [
        'pending' => ['Pending', 'badge-in-progress'],
        'ran' => ['Ran', 'badge-done'],
        'missing' => ['Ran · file gone', 'badge-todo'],
    ];
?>

<section class="card db-list" aria-label="Migrations" data-db-filter-scope>
    <?php if ($error !== null): ?>
        <div class="db-error">
            <h3>The migrations cannot be read</h3>
            <pre><?= $this->e($error) ?></pre>
        </div>
    <?php elseif ($migrations === []): ?>
        <div class="empty">
            <p>The application has no migration yet. <code>php bin/console doctrine:migrations:diff</code> writes one from the entities.</p>
        </div>
    <?php else: ?>
        <div class="db-mig-top">
            <div class="db-mig-counts">
                <span class="badge badge-in-progress"><?= $this->e(number_format($pending)) ?> pending</span>
                <span class="badge badge-done"><?= $this->e(number_format($ran)) ?> ran</span>
                <?php if ($missing > 0): ?>
                    <span class="badge badge-todo" title="In the <?= $this->e($table) ?> table, with no file left to run it again."><?= $this->e(number_format($missing)) ?> with the file gone</span>
                <?php endif ?>
            </div>
            <?php if (! $installed): ?>
                <p class="hint">The <code><?= $this->e($table) ?></code> table is not there yet: nothing ran on this connection. <code>php bin/console doctrine:migrations:migrate</code> creates it.</p>
            <?php elseif ($pending > 0): ?>
                <p class="hint"><code>php bin/console doctrine:migrations:migrate</code> runs <?= $this->e($pending === 1 ? 'the one' : 'the '.number_format($pending)) ?> still to run.</p>
            <?php else: ?>
                <p class="hint">Nothing to run.<?php if ($last !== null): ?> The last one ran on <?= $this->e(substr($last, 0, 16)) ?>.<?php endif ?></p>
            <?php endif ?>
            <?php if (count($migrations) > 8): ?>
                <label class="field db-filter" data-db-filter-wrap hidden>
                    <input type="search" placeholder="Find a migration…" autocomplete="off" data-db-filter aria-label="Find a migration">
                </label>
            <?php endif ?>
        </div>
        <div class="db-mig-head" aria-hidden="true">
            <span>Migration</span>
            <span>Written</span>
            <span>Ran on</span>
            <span>State</span>
        </div>
        <?php foreach ($migrations as $migration): ?>
            <div class="db-mig-row <?php if ($migration['state'] === 'pending'): ?> is-pending <?php endif ?>" data-db-item data-name="<?= $this->e(strtolower($migration['name'].' '.$states[$migration['state']][0].' '.$migration['package'])) ?>">
                <div class="db-mig-name">
                    <strong><?= $this->e($migration['title']) ?></strong>
                    <code title="<?= $this->e($migration['path'] ?? 'No file by this name is left.') ?>"><?= $this->e($migration['name']) ?></code>
                    <?php if ($migration['package'] !== null): ?>
                        <span class="db-tag"><?= $this->e($migration['package']) ?></span>
                    <?php endif ?>
                </div>
                <span class="db-mig-date"><?= $this->e($migration['date'] ?? '—') ?></span>
                <span class="db-mig-ran"<?php if ($migration['execution_time'] !== null): ?> title="<?= $this->e(number_format($migration['execution_time'])) ?> ms"<?php endif ?>><?= $this->e($migration['executed_at'] === null ? '—' : substr($migration['executed_at'], 0, 16)) ?></span>
                <span class="db-mig-state"><span class="badge <?= $this->e($states[$migration['state']][1]) ?>"><?= $this->e($states[$migration['state']][0]) ?></span></span>
            </div>
        <?php endforeach ?>
        <p class="db-list-empty" data-db-filter-empty hidden>No migration matches.</p>
        <div class="db-list-foot">
            <?= $this->e(number_format(count($migrations))) ?> <?= $this->e(count($migrations) === 1 ? 'migration' : 'migrations') ?> · read from <code><?= $this->e($table) ?></code> and the migration folders, as <code>php bin/console doctrine:migrations:list</code> does. Nothing is run from here.
        </div>
    <?php endif ?>
</section>
