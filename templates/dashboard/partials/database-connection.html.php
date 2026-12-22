<?php // Where the viewer reads from: driver, connection, database, host. Never a password. ?>
<div class="chips db-conn" aria-label="Connection">
    <span class="chip current"><?= $this->icon('database') ?><?= $this->e($connection['driver_label']) ?></span>
    <span class="chip">Connection <code><?= $this->e($connection['name']) ?></code></span>
    <?php if ($connection['database'] !== ''): ?>
        <span class="chip"><?= $this->e($connection['driver'] === 'sqlite' ? 'File' : 'Database') ?> <code><?= $this->e($connection['database']) ?></code></span>
    <?php endif ?>
    <?php if ($connection['host'] !== null): ?>
        <span class="chip">Host <code><?= $this->e($connection['host']) ?></code></span>
    <?php endif ?>
</div>
