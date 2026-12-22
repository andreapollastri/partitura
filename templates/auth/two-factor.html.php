<?php $this->extend('auth/layout') ?>

<?php $this->block('title', 'Your code') ?>

<?php $this->start('content') ?>
    <div class="heading">
        <span class="eyebrow">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="3" width="12" height="18" rx="2"/><path d="M11 18h2"/></svg>
            Second step
        </span>
        <h1>Enter the code of your authenticator</h1>
        <p class="lead">Open the authenticator app on your phone and type the six digits it shows for <strong><?= $this->e($username) ?></strong>. A code is good for thirty seconds, and once.</p>
    </div>

    <?php if ($this->errors()->any()): ?>
        <div class="alert error" role="alert"><?= $this->icon('circle-alert') ?><span><?= $this->e($this->errors()->first()) ?></span></div>
    <?php endif ?>

    <form method="post" action="<?= $this->e($this->url('partitura.auth.two-factor.verify')) ?>">
        <?= $this->csrf() ?>
        <label class="field">
            <span>Six-digit code</span>
            <input class="control otp" type="text" name="code" inputmode="numeric" pattern="[0-9 ]*" autocomplete="one-time-code" maxlength="7" required autofocus <?php if ($this->errors()->any()): ?> aria-invalid="true" <?php endif ?>>
        </label>
        <button type="submit" class="btn">Continue</button>
    </form>

    <div class="aside">
        <p>Lost the phone? An admin resets your authenticator from the Users page, or with <code>php bin/console partitura:dashboard-user totp-reset <?= $this->e($username) ?></code>. A passkey of yours signs you in without the code.</p>
    </div>
<?php $this->stop() ?>

<?php $this->start('foot') ?>
    <span>Signed in as <?= $this->e($username) ?>.</span>
    <form method="post" action="<?= $this->e($this->url('partitura.auth.logout')) ?>">
        <?= $this->csrf() ?>
        <button type="submit" class="link-btn">Not you? Sign out</button>
    </form>
<?php $this->stop() ?>
