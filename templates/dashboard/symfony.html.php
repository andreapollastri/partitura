<?php

use Partitura\Support\Collection;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Symfony') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/symfony-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $tasks = $schedule['tasks'];
        $next = (new Collection($tasks))->first(fn (array $task): bool => $task['next_at'] !== null);
        $transport = $messenger['transport'];
        $totals = $transport['totals'];
        $failed = $messenger['failed'];
?>

    <header class="page-head">
        <div>
            <h2>Symfony</h2>
            <p class="sub">How the framework is set up in this application and what it is doing: the adapters and transports in use, what is compiled, the scheduled tasks, the messages that wait, and the mail and the dumps it produced. Read live; nothing is changed from here.</p>
        </div>
    </header>

    <?= $this->include('dashboard/partials/symfony-tabs', ['current' => 'overview'], get_defined_vars()) ?>

    <div class="metrics">
        <a class="card metric sf-metric" href="<?= $this->e($this->url('partitura.dashboard.symfony.schedule')) ?>">
            <div class="metric-label">Scheduled tasks</div>
            <div class="metric-value"><?= $this->e($schedule['error'] !== null ? '—' : number_format(count($tasks))) ?></div>
            <div class="metric-note">
                <?php if (! $schedule['installed']): ?>
                    <code>symfony/scheduler</code> is not installed.
                <?php elseif ($schedule['error'] !== null): ?>
                    The schedule could not be read.
                <?php elseif ($next !== null): ?>
                    Next: <?= $this->e($next['command']) ?>, <?= $this->e($next['next_human']) ?>
                <?php else: ?>
                    Nothing is scheduled.
                <?php endif ?>
            </div>
        </a>
        <a class="card metric sf-metric" href="<?= $this->e($this->url('partitura.dashboard.symfony.messenger')) ?>">
            <div class="metric-label">Messages waiting</div>
            <div class="metric-value"><?= $this->e($transport['error'] !== null || ! $transport['counted'] ? '—' : number_format($totals['waiting'] + (int) $totals['delayed'])) ?></div>
            <div class="metric-note">
                <?php if (! $messenger['installed']): ?>
                    Messenger is not in use.
                <?php elseif ($transport['name'] === ''): ?>
                    No transport: every message is handled at once.
                <?php elseif ($transport['error'] !== null): ?>
                    The transport did not answer.
                <?php elseif ($transport['note'] !== null && $transport['driver'] !== 'doctrine'): ?>
                    A <code><?= $this->e($transport['driver']) ?></code> transport keeps no message.
                <?php else: ?>
                    On <code><?= $this->e($transport['name']) ?></code><?= $this->e($totals['delayed'] ? ' · '.number_format($totals['delayed']).' delayed' : '') ?><?= $this->e($totals['running'] ? ' · '.number_format($totals['running']).' running' : '') ?>
                <?php endif ?>
            </div>
        </a>
        <a class="card metric sf-metric" href="<?= $this->e($this->url('partitura.dashboard.symfony.messenger')) ?>#failed">
            <div class="metric-label">Failed messages</div>
            <div class="<?= $this->classes(['metric-value', 'is-alert' => (int) $failed['count'] > 0]) ?>"><?= $this->e($failed['count'] !== null ? number_format($failed['count']) : '—') ?></div>
            <div class="metric-note">
                <?php if (! $failed['stored']): ?>
                    No failure transport: a message that fails is lost.
                <?php elseif ($failed['error'] !== null): ?>
                    The failed messages could not be read.
                <?php elseif ((int) $failed['count'] === 0): ?>
                    None failed.
                <?php else: ?>
                    <?php $lastFailed = (string) ($failed['messages'][0]['message'] ?? ''); ?>
                    <?php // The class name alone: a namespace broke mid-word in a card this narrow. ?>
                    Last: <span title="<?= $this->e($lastFailed) ?>"><?= $this->e($lastFailed !== '' ? basename(str_replace('\\', '/', $lastFailed)) : '—') ?></span>
                <?php endif ?>
            </div>
        </a>
        <a class="card metric sf-metric" href="<?= $this->e($this->url('partitura.dashboard.symfony.mail')) ?>">
            <div class="metric-label">Mail kept</div>
            <div class="metric-value"><?= $this->e(number_format($recorded['mail'])) ?></div>
            <div class="metric-note"><?= $this->e($recorded['mail_recording'] ? 'Every mail sent is kept.' : 'Not kept here.') ?></div>
        </a>
        <a class="card metric sf-metric" href="<?= $this->e($this->url('partitura.dashboard.symfony.dumps')) ?>">
            <div class="metric-label">Dumps kept</div>
            <div class="metric-value"><?= $this->e(number_format($recorded['dumps'])) ?></div>
            <div class="metric-note"><?= $this->e($recorded['dumps_recording'] ? 'Every dump() and dd() is kept.' : 'Not kept here.') ?></div>
        </a>
    </div>

    <div class="sf-grid">
        <section class="card sf-panel" aria-labelledby="sf-drivers">
            <div class="sf-panel-head">
                <h3 id="sf-drivers">Services</h3>
                <p class="hint">What the <code>.env</code> files and <code>config/</code> resolve to now.</p>
            </div>
            <ul class="sf-rows">
                <?php foreach ($drivers as $driver): ?>
                    <li class="sf-row">
                        <span class="sf-row-label"><?= $this->e($driver['service']) ?></span>
                        <div class="sf-row-body">
                            <div class="sf-row-main">
                                <strong><?= $this->e($driver['name'] !== '' ? $driver['name'] : '—') ?></strong>
                                <?php if ($driver['driver'] !== '' && $driver['driver'] !== $driver['name']): ?>
                                    <span class="sf-tag"><?= $this->e($driver['driver']) ?></span>
                                <?php endif ?>
                            </div>
                            <?php if ($driver['facts'] !== []): ?>
                                <span class="hint"><?= $this->e(implode(' · ', $driver['facts'])) ?></span>
                            <?php endif ?>
                            <?php if ($driver['note'] !== null): ?>
                                <span class="sf-warn"><?= $this->e($driver['note']) ?></span>
                            <?php endif ?>
                        </div>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>

        <section class="card sf-panel" aria-labelledby="sf-caches">
            <div class="sf-panel-head">
                <h3 id="sf-caches">Caches</h3>
                <p class="hint">What Symfony compiled, and what <code>cache.app</code> holds.</p>
            </div>
            <ul class="sf-rows">
                <?php foreach ($caches as $cache): ?>
                    <li class="sf-row">
                        <span class="sf-row-label"><?= $this->e($cache['label']) ?></span>
                        <div class="sf-row-body">
                            <div class="sf-row-main">
                                <span class="<?= $this->classes(['sf-state', 'is-on' => $cache['cached'], 'is-bad' => $cache['key'] === 'application' && ! $cache['cached']]) ?>"><?= $this->e($cache['state']) ?></span>
                            </div>
                            <span class="hint"><?= $this->e($cache['detail']) ?></span>
                            <?php if ($cache['warning'] !== null): ?>
                                <span class="sf-warn"><?= $this->e($cache['warning']) ?></span>
                            <?php endif ?>
                            <span class="hint">
                                <?php if ($cache['build'] !== null): ?>
                                    <code><?= $this->e($cache['build']) ?></code> builds it ·
                                <?php endif ?>
                                <code><?= $this->e($cache['clear']) ?></code> empties it
                            </span>
                        </div>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
    </div>
<?php $this->stop() ?>
