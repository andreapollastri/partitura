<?php

use Partitura\Service\Auth\AccessPolicy;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Not for your role') ?>

<?php $this->start('content') ?>
    <header class="page-head">
        <div>
            <h2>This page is for another role</h2>
            <p class="sub">You are signed in as <strong><?= $this->e(AccessPolicy::roleLabel($role)) ?></strong><?= $this->e($area !== '' && isset(AccessPolicy::areas()[$area]) ? ', and '.AccessPolicy::areas()[$area]['label'].' is not among the pages of that role' : ', and this page is not among the pages of that role') ?>. An admin can change roles on the Users page.</p>
        </div>
        <div class="page-actions">
            <a class="btn" href="<?= $this->e($this->url('partitura.dashboard.index')) ?>"><?= $this->icon('board') ?>Back to the board</a>
        </div>
    </header>
<?php $this->stop() ?>
