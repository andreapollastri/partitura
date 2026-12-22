<?php

use Carbon\Carbon;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Dumps · Symfony') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/symfony-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <header class="page-head">
        <div>
            <h2>Symfony</h2>
            <p class="sub">What <code>dump()</code> and <code>dd()</code> printed, the newest first: the value, the file and line that dumped it, and the request or the command it happened in. A dump still shows where it always did — in the page, the terminal, the response of an API call — and here it stays to be read.</p>
        </div>
        <?php if ($records !== []): ?>
            <form class="page-actions" method="post" action="<?= $this->e($this->url('partitura.dashboard.symfony.dumps.clear')) ?>">
                <?= $this->csrf() ?>
                <button type="submit" class="btn ghost"><?= $this->icon('trash') ?>Forget them all</button>
            </form>
        <?php endif ?>
    </header>

    <?= $this->include('dashboard/partials/symfony-tabs', ['current' => 'dumps'], get_defined_vars()) ?>

    <div class="sf-bar">
        <span class="<?= $this->classes(['chip', 'live' => $recording, 'stale' => ! $recording]) ?>"><?= $this->icon('bug') ?><?= $this->e($recording ? 'Every dump is kept' : 'Dumps are not kept here') ?></span>
        <span class="chip">The last <?= $this->e(number_format($keep)) ?> in <code><?= $this->e($directory) ?></code></span>
    </div>

    <?php if ($recording && $taken_by !== null): ?>
        <div class="flash flash--warn" role="status">
            <strong><?= $this->e($taken_by) ?> is taking the dumps before they get here.</strong>
            <span>While it watches, <code>dump()</code> and <code>dd()</code> show in its own window and nothing is kept on this page. Stop it watching to read them here.</span>
        </div>
    <?php endif ?>

    <?php if (! $recording): ?>
        <div class="flash flash--warn" role="status">
            <?php if (App::environment('dev')): ?>
                <strong>Keeping the dumps is switched off.</strong>
                <span>Remove <code>PARTITURA_SYMFONY_VIEWER_DUMPS=false</code> from <code>.env.local</code> to keep what <code>dump()</code> and <code>dd()</code> print.</span>
            <?php else: ?>
                <strong>By default the dumps are kept only on a developer's own machine.</strong>
                <span>A dump shows whatever the code was holding — a user, a token, a request. <code>PARTITURA_SYMFONY_VIEWER_DUMPS=true</code> in <code>.env.local</code> keeps them in <code><?= $this->e(App::environment()) ?></code> too.</span>
            <?php endif ?>
        </div>
    <?php endif ?>

    <?php $none = true; foreach ($records as $record): $none = false; ?>
        <?php $at = Carbon::parse($record['at'] ?? 'now'); ?>
        <article class="card sf-dump-entry">
            <div class="sf-item">
                <span class="sf-item-title">
                    <?php if (($record['file'] ?? null) !== null): ?>
                        <?php $place = $record['file'].(($record['line'] ?? null) !== null ? ':'.$record['line'] : ''); ?>
                        <?php if ($record['link'] !== null): ?>
                            <a href="<?= $this->e($record['link']) ?>"><code><?= $this->e($place) ?></code></a>
                        <?php else: ?>
                            <code><?= $this->e($place) ?></code>
                        <?php endif ?>
                    <?php else: ?>
                        Dump
                    <?php endif ?>
                </span>
                <span class="sf-item-when" title="<?= $this->e($at->format('Y-m-d H:i:s')) ?>"><?= $this->e($at->diffForHumans()) ?></span>
                <span class="sf-item-meta">
                    <?php if (($record['context'] ?? '') !== ''): ?>
                        <code><?= $this->e($record['context']) ?></code>
                    <?php endif ?>
                    <?php if (($record['label'] ?? null) !== null): ?>
                        <span><?= $this->e($record['label']) ?></span>
                    <?php endif ?>
                    <?php if ($record['cut'] ?? false): ?>
                        <span>Only the start is kept.</span>
                    <?php endif ?>
                </span>
            </div>
            <pre class="sf-dump"><?= $this->e($record['text'] ?? '') ?></pre>
        </article>
    <?php endforeach; if ($none): ?>
        <section class="card">
            <div class="empty">
                <?php if ($recording): ?>
                    <p>No dump yet. Write <code>dump($value)</code> or <code>dd($value)</code> anywhere in the application: what it prints shows up here.</p>
                <?php else: ?>
                    <p>No dump was kept.</p>
                <?php endif ?>
            </div>
        </section>
    <?php endif ?>
<?php $this->stop() ?>
