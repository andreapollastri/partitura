<?php

use Partitura\Support\App;

?>
<?php $this->extend('auth/layout') ?>

<?php $this->block('title', 'Sign in') ?>

<?php $this->start('content') ?>
    <div class="heading">
        <h1>Sign in to the dashboard</h1>
        <p class="lead">
            This environment (<code>APP_ENV=<?= $this->e(App::environment()) ?></code>) asks for a user.
            <?php if ($totp_mandatory): ?>
                Production asks every user for an authenticator app as well, or a passkey: you set the app up right after your first sign-in.
            <?php endif ?>
        </p>
    </div>

    <?php if ($this->flash('partitura_success')): ?>
        <div class="alert ok" role="status"><?= $this->icon('circle-check') ?><span><?= $this->e($this->flash('partitura_success')) ?></span></div>
    <?php endif ?>

    <?php if ($this->errors()->any()): ?>
        <div class="alert error" role="alert"><?= $this->icon('circle-alert') ?><span><?= $this->e($this->errors()->first()) ?></span></div>
    <?php endif ?>

    <?php if ($passkeys): ?>
        <div class="alert error" role="alert" data-passkey-error hidden><?= $this->icon('circle-alert') ?><span data-passkey-message></span></div>

        <div data-passkey-block hidden>
            <button type="button" class="btn outline passkey" data-passkey-signin>
                <span data-passkey-idle style="display: contents"><?= $this->icon('passkey') ?>Sign in with a passkey</span>
                <span data-passkey-busy hidden style="display: contents"><span class="spinner" aria-hidden="true"></span>Waiting for your passkey…</span>
            </button>

            <div class="divider"><span>or with your password</span></div>
        </div>
    <?php endif ?>

    <form method="post" action="<?= $this->e($this->url('partitura.auth.login.attempt')) ?>">
        <?= $this->csrf() ?>
        <label class="field">
            <span>Username</span>
            <input class="control" type="text" name="username" value="<?= $this->e($this->old('username')) ?>" required autofocus autocomplete="username webauthn" autocapitalize="none" spellcheck="false" maxlength="255" <?php if ($this->errors()->any()): ?> aria-invalid="true" <?php endif ?>>
        </label>
        <label class="field">
            <span>Password</span>
            <input class="control" type="password" name="password" required autocomplete="current-password" <?php if ($this->errors()->any()): ?> aria-invalid="true" <?php endif ?>>
        </label>
        <button type="submit" class="btn">Sign in</button>
    </form>

    <div class="aside">
        <p>There is no sign-up and no password reset: an admin creates users and sets passwords on the <strong>Users</strong> page of the dashboard, or with <code>php bin/console partitura:dashboard-user</code>.</p>
        <?php if ($passkeys): ?>
            <p>Once in, add a passkey from <strong>Account</strong> and sign in next time with Touch ID, Windows Hello, your phone, or a security key.</p>
        <?php endif ?>
    </div>
<?php $this->stop() ?>

<?php if ($passkeys): ?>
    <?php $this->push('scripts') ?>
        <?= $this->include('shared/webauthn', scope: get_defined_vars()) ?>
        <script>
            (function () {
                var passkeys = window.PartituraPasskeys;
                var block = document.querySelector('[data-passkey-block]');
                var button = document.querySelector('[data-passkey-signin]');
                var error = document.querySelector('[data-passkey-error]');
                var message = document.querySelector('[data-passkey-message]');

                if (!passkeys || !passkeys.supported() || !block) {
                    return;
                }

                block.hidden = false;

                function busy(on) {
                    button.disabled = on;
                    button.querySelector('[data-passkey-idle]').hidden = on;
                    button.querySelector('[data-passkey-busy]').hidden = !on;
                }

                button.addEventListener('click', function () {
                    error.hidden = true;
                    busy(true);

                    passkeys.signIn(<?= $this->json($this->url('partitura.auth.passkey.options')) ?>, <?= $this->json($this->url('partitura.auth.passkey.login')) ?>)
                        .then(function (result) {
                            window.location.assign(result.redirect);
                        })
                        .catch(function (failure) {
                            busy(false);
                            message.textContent = passkeys.explain(failure);
                            error.hidden = false;
                        });
                });
            })();
        </script>
    <?php $this->endPush() ?>
<?php endif ?>
