<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Scheduler · Symfony') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/symfony-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $tasks = $schedule['tasks'];
?>

    <header class="page-head">
        <div>
            <h2>Symfony</h2>
            <p class="sub">The tasks of the Scheduler, the next one due first — what <code>bin/console debug:scheduler</code> prints. A schedule is a transport of Messenger: its tasks run while <code>bin/console messenger:consume scheduler_default</code> is working, and the page cannot tell whether it is.</p>
        </div>
    </header>

    <?= $this->include('dashboard/partials/symfony-tabs', ['current' => 'schedule'], get_defined_vars()) ?>

    <div class="sf-bar">
        <span class="chip current"><?= $this->icon('clock') ?><?= $this->e(number_format(count($tasks))) ?> <?= $this->e(count($tasks) === 1 ? 'task' : 'tasks') ?></span>
        <span class="chip">Timezone <code><?= $this->e($schedule['timezone']) ?></code></span>
        <?php foreach ($schedule['schedules'] as $of): ?>
            <span class="chip"><code>scheduler_<?= $this->e($of['name']) ?></code><?= $this->e($of['stateful'] ? ' · catches up' : '') ?><?= $this->e($of['locked'] ? ' · one worker' : '') ?></span>
        <?php endforeach ?>
    </div>

    <?php foreach ($schedule['schedules'] as $of): ?>
        <?php if (! $of['stateful'] && $of['tasks'] > 0): ?>
            <p class="hint" style="margin: -8px 0 14px"><code><?= $this->e($of['name']) ?></code> does not remember its last run: a task that was due while no worker ran is skipped. <code>->stateful($cache)</code> on the schedule makes it catch up.</p>
        <?php endif ?>
    <?php endforeach ?>

    <section class="card sf-panel" aria-label="Scheduled tasks">
        <?php if ($schedule['error'] !== null): ?>
            <div class="sf-panel-head"><h3>A schedule could not be read</h3></div>
            <p class="sf-error"><?= $this->e($schedule['error']) ?></p>
            <p class="sf-note"><code>bin/console debug:scheduler</code> reads it from the console.</p>
        <?php endif ?>
        <?php if (! $schedule['installed']): ?>
            <div class="empty">
                <p>The Scheduler is not installed. <code>composer require symfony/scheduler</code> adds it.</p>
            </div>
        <?php elseif ($tasks === [] && $schedule['error'] === null): ?>
            <div class="empty">
                <p>No task is scheduled. <code>#[AsCronTask('0 6 * * *')]</code> on a command or a service adds one.</p>
            </div>
        <?php elseif ($tasks !== []): ?>
            <div class="table-wrap">
                <table class="sf-table">
                    <thead>
                        <tr><th>Task</th><th>When</th><th>Next run</th><th>How</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tasks as $task): ?>
                            <tr class="<?= $this->classes(['is-off' => $task['next_at'] === null]) ?>">
                                <td>
                                    <span class="sf-job"><?= $this->e($task['command']) ?></span>
                                    <?php if ($task['where'] !== null): ?>
                                        <small>in <?php if ($task['where_link'] !== null): ?><a href="<?= $this->e($task['where_link']) ?>"><code><?= $this->e($task['where']) ?></code></a><?php else: ?><code><?= $this->e($task['where']) ?></code><?php endif ?></small>
                                    <?php endif ?>
                                </td>
                                <td>
                                    <code><?= $this->e($task['expression']) ?></code>
                                    <?php if ($task['timezone'] !== null && $task['timezone'] !== $schedule['timezone']): ?>
                                        <small><?= $this->e($task['timezone']) ?></small>
                                    <?php endif ?>
                                </td>
                                <td class="nowrap">
                                    <?php if ($task['next_at'] !== null): ?>
                                        <?= $this->e($task['next_human']) ?>
                                        <small><?= $this->e($task['next_label']) ?><?= $this->e($task['jitter'] ? ', give or take' : '') ?></small>
                                    <?php else: ?>
                                        <span class="sf-state">Never again</span>
                                    <?php endif ?>
                                </td>
                                <td>
                                    <div class="sf-tags">
                                        <span class="sf-tag"><?= $this->e(['console' => 'Command', 'process' => 'Shell command', 'service' => 'Service', 'callback' => 'Callback'][$task['kind']] ?? 'Message') ?></span>
                                        <?php if (count($schedule['schedules']) > 1): ?>
                                            <span class="sf-tag" title="The schedule it belongs to."><?= $this->e($task['schedule']) ?></span>
                                        <?php endif ?>
                                        <?php foreach ($task['via'] as $via): ?>
                                            <span class="sf-tag" title="The scheduler hands it to this transport.">via <?= $this->e($via) ?></span>
                                        <?php endforeach ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
<?php $this->stop() ?>
