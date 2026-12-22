<?php

use Carbon\Carbon;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Mail · Symfony') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/symfony-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $people = fn (array $addresses): string => implode(', ', array_map(fn (array $address): string => (string) ($address['address'] ?? ''), $addresses));
        $goesNowhere = $transport === 'null';
?>

    <header class="page-head">
        <div>
            <h2>Symfony</h2>
            <p class="sub">The mail the application sent, the newest first, as it left: who it went to, the subject, and the message itself. Kept whatever the transport — <code>null://null</code> included — and never sent again from here.</p>
        </div>
        <?php if ($records !== []): ?>
            <form class="page-actions" method="post" action="<?= $this->e($this->url('partitura.dashboard.symfony.mail.clear')) ?>">
                <?= $this->csrf() ?>
                <button type="submit" class="btn ghost"><?= $this->icon('trash') ?>Forget them all</button>
            </form>
        <?php endif ?>
    </header>

    <?= $this->include('dashboard/partials/symfony-tabs', ['current' => 'mail'], get_defined_vars()) ?>

    <div class="sf-bar">
        <span class="<?= $this->classes(['chip', 'live' => $recording, 'stale' => ! $recording]) ?>"><?= $this->icon('mail') ?><?= $this->e($recording ? 'Every mail sent is kept' : 'Mail is not kept here') ?></span>
        <span class="chip">Mailer <code><?= $this->e($mailer !== '' ? $mailer : '—') ?></code><?php if ($transport !== '' && $transport !== $mailer): ?> <code><?= $this->e($transport) ?></code><?php endif ?></span>
        <span class="chip">The last <?= $this->e(number_format($keep)) ?> in <code><?= $this->e($directory) ?></code></span>
    </div>

    <?php if (! $recording): ?>
        <div class="flash flash--warn" role="status">
            <?php if (App::environment('dev')): ?>
                <strong>Keeping the mail is switched off.</strong>
                <span>Remove <code>PARTITURA_SYMFONY_VIEWER_MAIL=false</code> from <code>.env.local</code> to keep what the application sends.</span>
            <?php else: ?>
                <strong>By default the mail is kept only on a developer's own machine.</strong>
                <span>A mail carries reset links and personal data, and everyone who signs in to this dashboard would read it. <code>PARTITURA_SYMFONY_VIEWER_MAIL=true</code> in <code>.env.local</code> keeps it in <code><?= $this->e(App::environment()) ?></code> too.</span>
            <?php endif ?>
        </div>
    <?php endif ?>

    <section class="card sf-list" aria-label="Mail">
        <?php $none = true; foreach ($records as $record): $none = false; ?>
            <?php $sent = Carbon::parse($record['at'] ?? 'now'); ?>
            <a class="sf-item" href="<?= $this->e($this->url('partitura.dashboard.symfony.mail.message', ['id' => $record['id']])) ?>">
                <span class="sf-item-title"><?= $this->e(($record['subject'] ?? '') !== '' ? $record['subject'] : '(no subject)') ?></span>
                <span class="sf-item-when" title="<?= $this->e($sent->format('Y-m-d H:i:s')) ?>"><?= $this->e($sent->diffForHumans()) ?></span>
                <span class="sf-item-meta">
                    <span>To <?= $this->e($people($record['to'] ?? []) ?: '—') ?></span>
                    <?php if (($record['source'] ?? null) !== null): ?>
                        <code><?= $this->e(basename(str_replace('\\', '/', $record['source']))) ?></code>
                    <?php endif ?>
                    <?php if (($record['attachments'] ?? []) !== []): ?>
                        <span><?= $this->e(count($record['attachments'])) ?> <?= $this->e(count($record['attachments']) === 1 ? 'attachment' : 'attachments') ?></span>
                    <?php endif ?>
                    <?php if (($record['context'] ?? '') !== ''): ?>
                        <span><?= $this->e($record['context']) ?></span>
                    <?php endif ?>
                </span>
            </a>
        <?php endforeach; if ($none): ?>
            <div class="empty">
                <?php if ($recording): ?>
                    <p>No mail yet. The next one the application sends shows up here<?= $this->e($goesNowhere ? ' — with the null transport it reaches nobody else' : '') ?>.</p>
                <?php else: ?>
                    <p>No mail was kept.</p>
                <?php endif ?>
            </div>
        <?php endif ?>
    </section>
<?php $this->stop() ?>
