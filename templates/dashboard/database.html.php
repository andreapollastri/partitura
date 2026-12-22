<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Database') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/database-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <header class="page-head">
        <div>
            <h2>Database</h2>
            <p class="sub">The tables of the application's database and what is in them — the connection of Doctrine, read through DBAL, so the page is the same on MySQL, MariaDB, PostgreSQL, SQLite, and SQL Server. Nothing is changed from here.</p>
            <?php if ($anonymized ?? false): ?>
                <p class="sub">These rows are anonymized, and so is a download. Search is off. An admin sets the map on Anonymization.</p>
            <?php endif ?>
        </div>
        <?php if ($error === null): ?>
            <form class="page-actions db-dump" method="get" action="<?= $this->e($this->url('partitura.dashboard.database.dump')) ?>">
                <?php if ($credentials_allowed): ?>
                    <label class="db-check" title="Passwords, tokens, and secrets are left out unless this is ticked.">
                        <input type="checkbox" name="credentials" value="1">
                        Include passwords and tokens
                    </label>
                <?php else: ?>
                    <span class="hint">Passwords and tokens are left out on a shared host.</span>
                <?php endif ?>
                <?php if ($anonymized ?? false): ?>
                    <?php if (! ($anonymize_optional ?? true)): ?>
                        <input type="hidden" name="anonymize" value="1">
                    <?php endif ?>
                    <span class="hint">Personal columns are replaced in this download.</span>
                <?php else: ?>
                    <label class="db-check" title="Replace personal columns in this download. The rows on screen stay as they are.">
                        <input type="checkbox" name="anonymize" value="1">
                        Anonymize personal data
                    </label>
                <?php endif ?>
                <button type="submit" class="btn"><?= $this->icon('download') ?>Download SQL</button>
                <details class="db-more" data-db-more>
                    <summary class="btn ghost">Other formats <?= $this->icon('chevron') ?></summary>
                    <div class="db-more-list">
                        <button type="submit" name="only" value="structure">
                            <strong>SQL, structure only</strong>
                            <small>The tables, their keys and indexes, and the views — no rows.</small>
                        </button>
                        <button type="submit" formaction="<?= $this->e($this->url('partitura.dashboard.database.migrations')) ?>">
                            <strong>Doctrine migrations</strong>
                            <small>A .zip of migration classes, one for each table, for <code><?= $this->e($migrations_folder) ?></code>.</small>
                        </button>
                        <button type="submit" formaction="<?= $this->e($this->url('partitura.dashboard.database.seeders')) ?>">
                            <strong>Doctrine fixtures</strong>
                            <small>A .zip of fixture classes with every row, for <code>src/DataFixtures</code>.</small>
                        </button>
                    </div>
                </details>
            </form>
        <?php endif ?>
    </header>

    <?php if ($connection['name'] !== ''): ?>
        <?= $this->include('dashboard/partials/database-connection', ['connection' => $connection], get_defined_vars()) ?>
    <?php endif ?>

    <?php if ($error !== null): ?>
        <?= $this->include('dashboard/partials/database-error', ['error' => $error, 'connection' => $connection], get_defined_vars()) ?>
    <?php else: ?>
        <div class="metrics">
            <div class="card metric">
                <div class="metric-label">Tables</div>
                <div class="metric-value"><?= $this->e(number_format($tables)) ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Views</div>
                <div class="metric-value"><?= $this->e(number_format($views)) ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Size</div>
                <div class="metric-value"><?= $this->e($size_label ?? '—') ?></div>
                <?php if ($size_label === null): ?>
                    <div class="metric-note">The driver does not report it.</div>
                <?php endif ?>
            </div>
        </div>

        <?php
            // An empty database has nothing to draw, and every migration still to run.
            $view = ($view ?? 'tables') === 'diagram' && $objects === [] ? 'tables' : ($view ?? 'tables');
?>

        <nav class="db-tabs" aria-label="Database">
            <a href="<?= $this->e($this->url('partitura.dashboard.database')) ?>" <?php if ($view === 'tables'): ?> aria-current="page" <?php endif ?>><?= $this->icon('table') ?>Tables</a>
            <?php if ($objects !== []): ?>
                <a href="<?= $this->e($this->url('partitura.dashboard.database', ['view' => 'diagram'])) ?>" <?php if ($view === 'diagram'): ?> aria-current="page" <?php endif ?>><?= $this->icon('merge') ?>Diagram</a>
            <?php endif ?>
            <a href="<?= $this->e($this->url('partitura.dashboard.database', ['view' => 'migrations'])) ?>" <?php if ($view === 'migrations'): ?> aria-current="page" <?php endif ?>><?= $this->icon('layers') ?>Migrations</a>
        </nav>

        <?php if ($view === 'diagram'): ?>
            <?= $this->include('dashboard/partials/database-diagram', scope: get_defined_vars()) ?>
        <?php elseif ($view === 'migrations'): ?>
            <?= $this->include('dashboard/partials/database-migrations', $migrations, get_defined_vars()) ?>
        <?php else: ?>
        <section class="card db-list" aria-label="Tables and views">
            <?php if ($objects === []): ?>
                <div class="empty">
                    <p>The database has no tables yet. <code>php bin/console doctrine:migrations:migrate</code> creates them.</p>
                </div>
            <?php else: ?>
                <div class="db-list-tools" data-db-filter-wrap hidden>
                    <label class="field db-filter">
                        <input type="search" placeholder="Find a table…" autocomplete="off" data-db-filter aria-label="Find a table">
                    </label>
                </div>
                <?php $sized = array_filter($objects, fn (array $object): bool => $object['size_label'] !== null) !== []; ?>
                <div class="db-list-head" aria-hidden="true">
                    <span>Name</span>
                    <?php if ($sized): ?>
                        <span class="db-list-head-size">Size</span>
                    <?php endif ?>
                </div>
                <?php foreach ($objects as $object): ?>
                    <a class="db-list-row" href="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $object['key']])) ?>" data-db-item data-name="<?= $this->e(strtolower($object['key'])) ?>">
                        <span class="db-list-name">
                            <?= $this->icon($object['kind'] === 'view' ? 'view' : 'table') ?>
                            <span class="db-list-label">
                                <span><?php if ($schemas && $object['schema'] !== null): ?><span class="db-schema"><?= $this->e($object['schema']) ?>.</span><?php endif ?><?= $this->e($object['name']) ?></span>
                                <?php if ($object['comment'] !== null): ?>
                                    <small><?= $this->e($object['comment']) ?></small>
                                <?php endif ?>
                            </span>
                            <?php if ($object['kind'] === 'view'): ?>
                                <span class="db-tag">View</span>
                            <?php endif ?>
                        </span>
                        <?php if ($sized): ?>
                            <span class="db-list-size"><?= $this->e($object['size_label'] ?? '—') ?></span>
                        <?php endif ?>
                    </a>
                <?php endforeach ?>
                <p class="db-list-empty" data-db-filter-empty hidden>No table matches.</p>
                <div class="db-list-foot">
                    <?= $this->e(number_format($tables)) ?> <?= $this->e($tables === 1 ? 'table' : 'tables') ?><?php if ($views > 0): ?> · <?= $this->e(number_format($views)) ?> <?= $this->e($views === 1 ? 'view' : 'views') ?><?php endif ?>
                </div>
            <?php endif ?>
        </section>
        <?php endif ?>
    <?php endif ?>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<?= $this->include('dashboard/partials/database-filter-script', scope: get_defined_vars()) ?>
<script>
    (() => {
        // The list of the other downloads closes on a choice, a click outside, and Escape.
        document.querySelectorAll('[data-db-more]').forEach((menu) => {
            document.addEventListener('click', (event) => {
                if (!menu.contains(event.target) || event.target.closest('button')) {
                    setTimeout(() => {
                        menu.open = false;
                    }, 0);
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && menu.open) {
                    menu.open = false;
                    menu.querySelector('summary').focus();
                }
            });
        });
    })();
</script>
<?php $this->endPush() ?>
