<?php

use Carbon\Carbon;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Messenger · Symfony') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/symfony-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $transport = $messenger['transport'];
        $totals = $transport['totals'];
        $failed = $messenger['failed'];
        $when = fn (?int $time): string => $time ? Carbon::createFromTimestamp($time)->diffForHumans() : '—';
        $total = fn (?int $count): string => $transport['error'] !== null || ! $transport['counted'] || $count === null ? '—' : number_format($count);
        $stateLabel = ['waiting' => 'Waiting', 'delayed' => 'Delayed', 'running' => 'Running'];
        $stateClass = ['waiting' => '', 'delayed' => 'is-warn', 'running' => 'is-busy'];
?>

    <header class="page-head">
        <div>
            <h2>Symfony</h2>
            <p class="sub">The messages that wait for a worker, the ones a worker holds, and the ones that failed. Nothing is retried or removed from here: <code>bin/console messenger:failed:retry</code> and <code>messenger:failed:remove</code> do that.</p>
        </div>
    </header>

    <?= $this->include('dashboard/partials/symfony-tabs', ['current' => 'messenger'], get_defined_vars()) ?>

    <?php if ($messenger['transports'] === []): ?>
        <section class="card">
            <div class="empty">
                <?php if ($messenger['installed']): ?>
                    <p>No transport is configured: every message is handled inside the request that dispatches it. <code>framework.messenger.transports</code> in <code>config/packages/messenger.yaml</code> adds one.</p>
                <?php else: ?>
                    <p>Messenger is not in use. <code>composer require symfony/messenger symfony/doctrine-messenger</code> adds it, with a transport on the database.</p>
                <?php endif ?>
            </div>
        </section>
    <?php else: ?>
        <div class="sf-bar" aria-label="Transports">
            <?php foreach ($messenger['transports'] as $option): ?>
                <a class="<?= $this->classes(['chip', 'current' => $option['current']]) ?>" href="<?= $this->e($this->url('partitura.dashboard.symfony.messenger', ['transport' => $option['name']])) ?>" <?php if ($option['current']): ?> aria-current="true" <?php endif ?>>
                    <?= $this->e($option['name']) ?><?php if ($option['driver'] !== '' && $option['driver'] !== $option['name']): ?> <code><?= $this->e($option['driver']) ?></code><?php endif ?>
                    <?php if ($option['failure']): ?>
                        <span class="hint">keeps what failed</span>
                    <?php endif ?>
                </a>
            <?php endforeach ?>
        </div>

        <div class="metrics">
            <div class="card metric">
                <div class="metric-label">Waiting</div>
                <div class="metric-value"><?= $this->e($total($totals['waiting'])) ?></div>
                <div class="metric-note">Ready for a worker.</div>
            </div>
            <div class="card metric">
                <div class="metric-label">Delayed</div>
                <div class="metric-value"><?= $this->e($total($totals['delayed'])) ?></div>
                <div class="metric-note">Not due yet.</div>
            </div>
            <div class="card metric">
                <div class="metric-label">Running</div>
                <div class="metric-value"><?= $this->e($total($totals['running'])) ?></div>
                <div class="metric-note">Held by a worker.</div>
            </div>
            <div class="card metric sf-metric">
                <div class="metric-label">Failed</div>
                <div class="<?= $this->classes(['metric-value', 'is-alert' => (int) $failed['count'] > 0]) ?>"><?= $this->e($failed['count'] !== null ? number_format($failed['count']) : '—') ?></div>
                <div class="metric-note"><?= $this->e($failed['stored'] ? 'Kept on '.implode(', ', $failed['transports']).'.' : 'Failed messages are not kept.') ?></div>
            </div>
        </div>

        <section class="card sf-panel" aria-labelledby="sf-messages">
            <div class="sf-panel-head">
                <h3 id="sf-messages">Messages on <code><?= $this->e($transport['name']) ?></code></h3>
                <?php if ($transport['listed'] && count($transport['messages']) >= $listed): ?>
                    <p class="hint">The first <?= $this->e($listed) ?>, in the order a worker takes them.</p>
                <?php endif ?>
            </div>

            <?php if ($transport['error'] !== null): ?>
                <p class="sf-error"><?= $this->e($transport['error']) ?></p>
                <p class="sf-note">The transport <code><?= $this->e($transport['name']) ?></code> (<?= $this->e($transport['driver']) ?>) did not answer.<?php if ($transport['driver'] === 'doctrine'): ?> <code>bin/console messenger:setup-transports</code> creates its table.<?php endif ?></p>
            <?php elseif ($transport['note'] !== null): ?>
                <p class="sf-note"><?= $this->e($transport['note']) ?></p>
            <?php elseif (! $transport['listed']): ?>
                <p class="sf-note">The <code><?= $this->e($transport['driver']) ?></code> transport <?= $this->e($transport['counted'] ? 'says how many messages wait, not which ones.' : 'does not say how many messages wait.') ?></p>
            <?php elseif ($transport['messages'] === []): ?>
                <div class="empty">
                    <p>No message waits on this transport.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="sf-table">
                        <thead>
                            <tr><th>Message</th><th>State</th><th>Since</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transport['messages'] as $message): ?>
                                <tr>
                                    <td>
                                        <span class="sf-job"><?= $this->e($message['message']) ?></span>
                                        <?php if ($message['id'] !== ''): ?>
                                            <small>#<?= $this->e($message['id']) ?></small>
                                        <?php endif ?>
                                    </td>
                                    <td>
                                        <span class="sf-state <?= $this->e($stateClass[$message['state']]) ?>"><?= $this->e($stateLabel[$message['state']]) ?></span>
                                        <?php if ($message['state'] === 'delayed' && $message['due']): ?>
                                            <small>due <?= $this->e($when($message['due'])) ?></small>
                                        <?php endif ?>
                                    </td>
                                    <td class="nowrap"><?= $this->e($when($message['created'])) ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            <?php endif ?>

            <?php if ($transport['error'] === null && $totals['waiting'] + (int) $totals['delayed'] > 0): ?>
                <p class="sf-note">A message leaves this list when a worker takes it: <code>bin/console messenger:consume <?= $this->e($transport['name']) ?></code>.</p>
            <?php endif ?>

            <?php if ($transport['messages_routed'] !== []): ?>
                <p class="sf-note">Routed here:
                    <?php foreach ($transport['messages_routed'] as $position => $routed): ?><?= $position > 0 ? ', ' : '' ?><code><?= $this->e($routed) ?></code><?php endforeach ?>.
                </p>
            <?php endif ?>
        </section>

        <section class="card sf-panel" id="failed" aria-labelledby="sf-failed">
            <div class="sf-panel-head">
                <h3 id="sf-failed">Failed messages</h3>
                <?php if ($failed['count'] !== null && $failed['count'] > count($failed['messages'])): ?>
                    <p class="hint">The last <?= $this->e(count($failed['messages'])) ?> of <?= $this->e(number_format($failed['count'])) ?>.</p>
                <?php endif ?>
            </div>

            <?php if (! $failed['stored']): ?>
                <p class="sf-note">A message that fails for the last time is lost: <code>framework.messenger.failure_transport</code> is not set.</p>
            <?php else: ?>
                <?php if ($failed['error'] !== null): ?>
                    <p class="sf-error"><?= $this->e($failed['error']) ?></p>
                    <p class="sf-note"><code>bin/console messenger:failed:show</code> reads them from the console.</p>
                <?php elseif ($failed['messages'] === []): ?>
                    <div class="empty">
                        <p>No message failed.</p>
                    </div>
                <?php endif ?>
                <?php if ($failed['messages'] !== []): ?>
                    <div class="table-wrap">
                        <table class="sf-table">
                            <thead>
                                <tr><th>Message</th><th>Came from</th><th>Failed</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($failed['messages'] as $message): ?>
                                    <tr>
                                        <td>
                                            <span class="sf-job"><?= $this->e($message['message']) ?></span>
                                            <?php if ($message['exception'] !== null): ?>
                                                <small><?= $this->e($message['exception']) ?></small>
                                            <?php endif ?>
                                            <?php if ($message['id'] !== ''): ?>
                                                <small><code>bin/console messenger:failed:retry <?= $this->e($message['id']) ?><?= $this->e(count($failed['transports']) > 1 ? ' --transport='.$message['transport'] : '') ?></code></small>
                                            <?php endif ?>
                                        </td>
                                        <td class="nowrap"><code><?= $this->e($message['from'] !== '' ? $message['from'] : '—') ?></code></td>
                                        <td class="nowrap"><?= $this->e($when($message['failed_at'])) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif ?>
            <?php endif ?>
        </section>
    <?php endif ?>
<?php $this->stop() ?>
