<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Inception') ?>

<?php $this->push('styles') ?>
<style>
    .inception-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1px;
        border: 1px solid var(--border);
        border-radius: var(--radius-xl);
        background: var(--border);
        overflow: hidden;
        box-shadow: var(--shadow-xs);
    }

    @media (min-width: 640px) {
        .inception-grid { grid-template-columns: repeat(auto-fill, minmax(270px, 1fr)); }
    }

    .inception-item {
        display: flex;
        flex-direction: column;
        gap: 6px;
        padding: 16px 18px;
        background: var(--card);
    }

    .inception-item .label {
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .inception-item .value {
        font-size: 0.95rem;
        font-weight: 550;
        line-height: 1.4;
        overflow-wrap: anywhere;
    }

    .path-note {
        margin: 16px 0 0;
        color: var(--muted-foreground);
        font-size: 0.8rem;
    }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <div class="inception-page">
        <header class="page-head">
            <div>
                <h2>Inception choices</h2>
                <p class="sub">Discovery decisions synced from the PRD into <code>.partitura/choices.yaml</code>. Run <code>/mate-partitura-inception</code>, then refresh with <code>partitura:choices-set --from-prd</code>.</p>
            </div>
        </header>

        <?php if (($inception ?? []) === []): ?>
            <div class="card empty">
                <p>No choices yet. Run inception, then <code>partitura:choices-set --from-prd</code>.</p>
            </div>
        <?php else: ?>
            <div class="inception-grid">
                <?php foreach ($inception as $label => $value): ?>
                    <div class="inception-item">
                        <span class="label"><?= $this->e($label) ?></span>
                        <span class="value"><?= $this->e(is_array($value) ? json_encode($value) : $value) ?></span>
                    </div>
                <?php endforeach ?>
            </div>
        <?php endif ?>

        <p class="path-note">
            Snapshot: <code><?= $this->e($path ?? '.partitura/choices.yaml') ?></code>
            <?php if (! empty($updated_at)): ?>
                · updated <?= $this->e($updated_at) ?>
            <?php endif ?>
        </p>
    </div>
<?php $this->stop() ?>
