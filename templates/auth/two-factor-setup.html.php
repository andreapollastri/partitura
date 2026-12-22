<?php $this->extend('auth/layout') ?>

<?php $this->block('title', 'Set up your authenticator') ?>

<?php $this->block('body-class', 'wide') ?>

<?php $this->start('content') ?>
    <div class="heading">
        <span class="eyebrow">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 7.8 8 9 4.6-1.2 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg>
            Second factor
        </span>
        <h1>Set up your authenticator</h1>
        <p class="lead">Production asks every user of the dashboard for a second factor: a code from an authenticator app, at every sign-in. It takes a minute, once.</p>
    </div>

    <?= $this->include('dashboard/partials/totp-setup', ['action' => $this->url('partitura.auth.two-factor.setup.confirm')], get_defined_vars()), "\n" ?>
<?php $this->stop() ?>

<?php $this->start('foot') ?>
    <span>Signed in as <?= $this->e($username) ?>.</span>
    <form method="post" action="<?= $this->e($this->url('partitura.auth.logout')) ?>">
        <?= $this->csrf() ?>
        <button type="submit" class="link-btn">Not now — sign out</button>
    </form>
<?php $this->stop() ?>
