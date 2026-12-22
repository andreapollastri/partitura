<?php

use Carbon\Carbon;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Users') ?>

<?php $this->push('styles') ?>
<style>
    .users-layout { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); align-items: start; }
    @media (min-width: 1100px) { .users-layout { grid-template-columns: minmax(0, 1fr) 340px; } }
    .users-mode { display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; margin-bottom: 16px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--card); color: var(--foreground); font-size: 0.88rem; }
    .users-mode .icon { flex: none; width: 18px; height: 18px; margin-top: 2px; color: var(--primary); }
    .users-mode code { white-space: nowrap; }
    .user-list { padding: 0; overflow: hidden; }
    .user-head, .user-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "name role" "actions actions"; gap: 10px 14px; align-items: center; padding: 14px 16px; }
    .user-head { grid-template-areas: "name role"; }
    .user-head span:nth-child(3) { display: none; }
    .user-name { grid-area: name; }
    .user-role { grid-area: role; justify-content: flex-end; }
    .user-actions { grid-area: actions; justify-content: flex-start !important; }
    .user-head { border-bottom: 1px solid var(--border); color: var(--muted-foreground); font-size: 0.75rem; font-weight: 650;}
    .user-row { border-top: 1px solid var(--border); }
    .user-head + .user-row { border-top: 0; }
    .user-row.is-self { background: color-mix(in srgb, var(--primary) 5%, transparent); }
    .user-name { min-width: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; }
    .user-name strong { overflow-wrap: anywhere; }
    .user-meta { display: block; color: var(--muted-foreground); font-size: 0.78rem; }
    .user-role { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .user-role .inline-form { flex-wrap: nowrap; align-items: center; }
    .user-role select { min-height: 34px; min-width: 150px; padding: 4px 28px 4px 10px; font-size: 0.85rem; }
    .user-role .hint { max-width: 220px; }
    .user-actions { display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; }
    .user-more { grid-column: 1 / -1; grid-row: auto; display: grid; gap: 10px; padding: 12px 14px; border-radius: var(--radius-md); background: var(--accent); }
    .user-more summary { cursor: pointer; }
    .inline-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
    .inline-form .field { display: grid; gap: 4px; min-width: 0; flex: 1 1 180px; }
    .inline-form .field > span { font-size: 0.78rem; font-weight: 600; color: var(--foreground); }
    .inline-form .control { width: 100%; min-height: 36px; }
    @media (max-width: 720px) { .user-head { display: none; } .user-row { grid-template-columns: minmax(0, 1fr); grid-template-areas: "name" "role" "actions"; } .user-role { justify-content: flex-start; } }
    .new-user { display: grid; gap: 12px; }
    .new-user .field { display: grid; gap: 5px; }
    .new-user .field > span { font-size: 0.82rem; font-weight: 600; color: var(--foreground); }
    .new-user .control { width: 100%; }
    .roles { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
    .roles li { padding: 10px 12px; border: 1px solid var(--border); border-radius: var(--radius-md); }
    .roles li strong { display: block; margin-bottom: 2px; }
    .roles li p { margin: 0 0 6px; color: var(--foreground); font-size: 0.84rem; }
    .roles .areas { display: flex; flex-wrap: wrap; gap: 4px; }
    .roles .areas span { padding: 1px 7px; border-radius: 999px; background: var(--accent); color: var(--muted-foreground); font-size: 0.72rem; }
    .state { display: inline-flex; align-items: center; gap: 5px; padding: 2px 8px; border-radius: 999px; font-size: 0.74rem; font-weight: 600; }
    .state.on { background: color-mix(in srgb, var(--status-done) 16%, transparent); color: var(--status-done); }
    .state.off { background: var(--accent); color: var(--muted-foreground); }
    .side-card { padding: 18px 20px; }
    .side-card h3 { margin: 0 0 6px; font-size: 1rem; }
    .side-card .hint { margin: 0 0 12px; }
    .side-card pre { margin: 0; padding: 10px 12px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--accent); white-space: pre-wrap; overflow-wrap: anywhere; font-size: 0.78rem; line-height: 1.6; }
    .side-card pre code { padding: 0; background: none; font-size: inherit; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <header class="page-head">
        <div>
            <h2>Users</h2>
            <p class="sub">Who signs in to this dashboard and with which role. Passwords are kept hashed in <code><?= $this->e($path) ?></code>, out of Git; there is no sign-up and no password reset — you set them here. You cannot remove or rename yourself, nor change your own role: another admin can.</p>
        </div>
    </header>

    <div class="users-mode" role="note">
        <?= $this->icon($mode === 'open' ? 'info' : 'lock') ?>
        <div>
            <strong><?= $this->e($mode === 'open' ? 'Open here' : ($mode === 'production' ? 'Production' : 'Sign-in on')) ?></strong> · <?= $this->e($mode_label) ?>
            <?php if ($mode === 'open'): ?>
                These users count on every other environment (staging, production with <code>PARTITURA_FORCE_IN_PROD=true</code>).
            <?php endif ?>
        </div>
    </div>

    <div class="users-layout">
        <div>
            <section class="card user-list" aria-label="Users">
                <div class="user-head"><span>User</span><span>Role</span><span>Actions</span></div>
                <?php $none = true; foreach ($this->loop($users) as $loop => $user): $none = false; ?>
                    <div class="user-row <?php if ($user['self']): ?> is-self <?php endif ?>">
                        <div class="user-name">
                            <strong><?= $this->e($user['name']) ?></strong>
                            <?php if ($user['self']): ?><span class="chip current">You</span><?php endif ?>
                            <span class="state <?= $this->e($user['totp'] ? 'on' : 'off') ?>" title="<?= $this->e($user['totp'] ? 'Signs in with an authenticator' : 'Password alone') ?>"><?= $this->icon('shield') ?><?= $this->e($user['totp'] ? '2FA on' : '2FA off') ?></span>
                            <?php if ($user['passkeys'] > 0): ?><span class="state on" title="Signs in with a passkey"><?= $this->icon('passkey') ?><?= $this->e($user['passkeys']) ?> <?= $this->e($user['passkeys'] === 1 ? 'passkey' : 'passkeys') ?></span><?php endif ?>
                            <span class="user-meta">Last sign-in <?= $this->e($user['last_login_at'] ? Carbon::parse($user['last_login_at'])->diffForHumans() : 'never') ?><?= $this->e($user['created_at'] ? ' · since '.Carbon::parse($user['created_at'])->format('Y-m-d') : '') ?></span>
                        </div>
                        <div class="user-role">
                            <?php if ($user['self']): ?>
                                <span class="chip"><?= $this->e($user['role_label']) ?></span>
                                <span class="hint">Another admin changes your role.</span>
                            <?php else: ?>
                                <form class="inline-form" method="post" action="<?= $this->e($this->url('partitura.dashboard.users.role', ['user' => $user['name']])) ?>">
                                    <?= $this->csrf() ?>
                                    <select class="control" name="role" aria-label="Role of <?= $this->e($user['name']) ?>">
                                        <?php foreach ($roles as $key => $role): ?>
                                            <option value="<?= $this->e($key) ?>" <?= $this->attribute('selected', $key === $user['role']) ?>><?= $this->e($role['label']) ?></option>
                                        <?php endforeach ?>
                                    </select>
                                    <button type="submit" class="btn ghost small">Save</button>
                                </form>
                            <?php endif ?>
                        </div>
                        <div class="user-actions">
                            <button type="button" class="btn ghost small" data-user-toggle="more-<?= $this->e($loop->index) ?>" aria-expanded="false" aria-controls="more-<?= $this->e($loop->index) ?>"><?= $this->icon('key') ?>Password</button>
                            <?php if (! $user['self']): ?>
                                <button type="button" class="btn ghost small" data-user-toggle="rename-<?= $this->e($loop->index) ?>" aria-expanded="false" aria-controls="rename-<?= $this->e($loop->index) ?>"><?= $this->icon('pencil') ?>Rename</button>
                                <?php if ($user['totp']): ?>
                                    <form method="post" action="<?= $this->e($this->url('partitura.dashboard.users.two-factor.reset', ['user' => $user['name']])) ?>" onsubmit="return confirm('Reset the authenticator of <?= $this->e(addslashes($user['name'])) ?>? <?= $this->e($totp_mandatory ? 'They enrol a new one at their next sign-in.' : 'They sign in with the password alone until they enrol a new one.') ?>')">
                                        <?= $this->csrf() ?>
                                        <button type="submit" class="btn ghost small"><?= $this->icon('refresh') ?>Reset 2FA</button>
                                    </form>
                                <?php endif ?>
                                <?php if ($user['passkeys'] > 0 && App::hasRoute('partitura.dashboard.users.passkeys.reset')): ?>
                                    <form method="post" action="<?= $this->e($this->url('partitura.dashboard.users.passkeys.reset', ['user' => $user['name']])) ?>" onsubmit="return confirm('Remove every passkey of <?= $this->e(addslashes($user['name'])) ?>? They sign in with the password until they add a new one.')">
                                        <?= $this->csrf() ?>
                                        <button type="submit" class="btn ghost small"><?= $this->icon('passkey') ?>Reset passkeys</button>
                                    </form>
                                <?php endif ?>
                                <form method="post" action="<?= $this->e($this->url('partitura.dashboard.users.delete', ['user' => $user['name']])) ?>" onsubmit="return confirm('Remove <?= $this->e(addslashes($user['name'])) ?>? Their open sessions are signed out.')">
                                    <?= $this->csrf() ?>
                                    <button type="submit" class="btn danger small"><?= $this->icon('trash') ?>Remove</button>
                                </form>
                            <?php endif ?>
                        </div>
                        <div class="user-more" id="more-<?= $this->e($loop->index) ?>" hidden>
                            <form class="inline-form" method="post" action="<?= $this->e($this->url('partitura.dashboard.users.password', ['user' => $user['name']])) ?>">
                                <?= $this->csrf() ?>
                                <label class="field"><span>New password for <?= $this->e($user['name']) ?></span><input class="control" type="password" name="password" required minlength="<?= $this->e($password_min) ?>" autocomplete="new-password"></label>
                                <label class="field"><span>Again</span><input class="control" type="password" name="password_confirmation" required minlength="<?= $this->e($password_min) ?>" autocomplete="new-password"></label>
                                <button type="submit" class="btn small">Set password</button>
                            </form>
                            <span class="hint">At least <?= $this->e($password_min) ?> characters. Their open sessions are signed out.</span>
                        </div>
                        <?php if (! $user['self']): ?>
                            <div class="user-more" id="rename-<?= $this->e($loop->index) ?>" hidden>
                                <form class="inline-form" method="post" action="<?= $this->e($this->url('partitura.dashboard.users.rename', ['user' => $user['name']])) ?>">
                                    <?= $this->csrf() ?>
                                    <label class="field"><span>New name for <?= $this->e($user['name']) ?></span><input class="control" type="text" name="name" required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._@+\-]*" autocomplete="off" autocapitalize="none" spellcheck="false"></label>
                                    <button type="submit" class="btn small">Rename</button>
                                </form>
                                <span class="hint">Letters, digits, and <code>. _ @ + -</code>. They sign in with the new name from now on.</span>
                            </div>
                        <?php endif ?>
                    </div>
                <?php endforeach; if ($none): ?>
                    <div class="empty" style="padding: 28px 16px; text-align: center; color: var(--muted-foreground)">
                        No user yet. <?php if ($mode !== 'open'): ?> The dashboard stays closed on every other environment until the first admin exists. <?php endif ?>
                    </div>
                <?php endif ?>
            </section>
        </div>

        <aside>
            <section class="card side-card">
                <h3>Add a user</h3>
                <p class="hint">They sign in with this name and password. <?= $this->e($totp_mandatory ? 'Production asks them for an authenticator at their first sign-in.' : 'They can add an authenticator from their account.') ?></p>
                <form class="new-user" method="post" action="<?= $this->e($this->url('partitura.dashboard.users.store')) ?>">
                    <?= $this->csrf() ?>
                    <label class="field"><span>Username</span><input class="control" type="text" name="username" value="<?= $this->e($this->old('username')) ?>" required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._@+\-]*" autocomplete="off" autocapitalize="none" spellcheck="false"></label>
                    <label class="field"><span>Password</span><input class="control" type="password" name="password" required minlength="<?= $this->e($password_min) ?>" autocomplete="new-password"></label>
                    <label class="field"><span>Password, again</span><input class="control" type="password" name="password_confirmation" required minlength="<?= $this->e($password_min) ?>" autocomplete="new-password"></label>
                    <label class="field"><span>Role</span>
                        <select class="control" name="role">
                            <?php foreach ($roles as $key => $role): ?>
                                <option value="<?= $this->e($key) ?>" <?= $this->attribute('selected', $this->old('role', 'ext') === $key) ?>><?= $this->e($role['label']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <button type="submit" class="btn"><?= $this->icon('plus') ?>Create user</button>
                </form>
            </section>

            <section class="card side-card" style="margin-top: 16px">
                <h3>Roles</h3>
                <ul class="roles">
                    <?php foreach ($roles as $key => $role): ?>
                        <li>
                            <strong><?= $this->e($role['label']) ?> <code><?= $this->e($key) ?></code></strong>
                            <p><?= $this->e($role['description']) ?></p>
                            <div class="areas"><?php foreach ($role['areas'] as $area): ?><span><?= $this->e($area) ?></span><?php endforeach ?></div>
                        </li>
                    <?php endforeach ?>
                </ul>
            </section>

            <section class="card side-card" style="margin-top: 16px">
                <h3>From the shell</h3>
                <p class="hint">The same, on a server with no admin yet:</p>
                <pre><code>php bin/console partitura:dashboard-user add &lt;name&gt; --role=admin
php bin/console partitura:dashboard-user role &lt;name&gt; dev
php bin/console partitura:dashboard-user password &lt;name&gt;
php bin/console partitura:dashboard-user totp-reset &lt;name&gt;
php bin/console partitura:dashboard-user passkey-reset &lt;name&gt;
php bin/console partitura:dashboard-user remove &lt;name&gt;</code></pre>
            </section>
        </aside>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    document.querySelectorAll('[data-user-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var panel = document.getElementById(button.getAttribute('data-user-toggle'));

            if (! panel) {
                return;
            }

            var open = panel.hasAttribute('hidden');
            panel.toggleAttribute('hidden', ! open);
            button.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (open) {
                var field = panel.querySelector('input');
                field && field.focus();
            }
        });
    });
</script>
<?php $this->endPush() ?>
