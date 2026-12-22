<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Auth\AccessPolicy;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * The users of the `/partitura` dashboard, from the shell: on a server
 * with no admin yet — a fresh deploy, production — this is how the first
 * one is made. Everything it does, the Users page does too.
 */
#[AsCommand(name: 'partitura:dashboard-user', description: 'Manage the users and roles of the /partitura dashboard (hashed in .partitura/auth.yaml)')]
class DashboardUserCommand extends PartituraCommand
{
    public function __construct(
        private readonly DashboardAuthService $auth,
        private readonly ConfigService $config,
        private readonly AccessPolicy $policy,
        private readonly AuthAuditService $audit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'list · add · remove · role · password · rename · totp-reset · passkey-reset', 'list')
            ->addArgument('username', InputArgument::OPTIONAL, 'The user the action is about')
            ->addArgument('value', InputArgument::OPTIONAL, 'The role for `role` (admin, dev, pm, ext), the new name for `rename`')
            ->addOption('password', null, InputOption::VALUE_OPTIONAL, 'Password for add / password (prompted securely when omitted in an interactive shell)')
            ->addOption('role', null, InputOption::VALUE_OPTIONAL, 'Role for add — admin (default), dev, pm, or ext', 'admin')
        ;
    }

    protected function handle(): int
    {
        $action = strtolower(trim((string) $this->argument('action')));

        try {
            return match ($action) {
                'list', 'ls' => $this->list($this->auth, $this->config, $this->policy),
                'add', 'create' => $this->add($this->auth, $this->config, $this->policy, $this->audit),
                'remove', 'delete', 'rm' => $this->remove($this->auth, $this->config, $this->policy, $this->audit),
                'role' => $this->role($this->auth, $this->config, $this->policy, $this->audit),
                'password', 'passwd' => $this->password($this->auth, $this->config, $this->policy, $this->audit),
                'rename' => $this->rename($this->auth, $this->config, $this->policy, $this->audit),
                'totp-reset', '2fa-reset' => $this->totpReset($this->auth, $this->config, $this->policy, $this->audit),
                'passkey-reset', 'passkeys-reset' => $this->passkeyReset($this->auth, $this->config, $this->policy, $this->audit),
                default => $this->failure(
                    'E_INVALID_INPUT',
                    "Unknown action: {$action}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Use one of: list, add, remove, role, password, rename, totp-reset, passkey-reset.'
                ),
            };
        } catch (\InvalidArgumentException $exception) {
            return $this->failure('E_INVALID_INPUT', $exception->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }
    }

    protected function list(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy): int
    {
        return $this->success('dashboard_user', ['action' => 'list'] + $this->state($auth, $config, $policy));
    }

    protected function add(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('add');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        if ($auth->user($username) !== null) {
            return $this->failure(
                'E_PRECONDITION',
                "There is already a user named {$username}.",
                $this->exitForCode('E_PRECONDITION'),
                "Set a new password with: php bin/console partitura:dashboard-user password {$username}"
            );
        }

        $role = DashboardAuthService::assertRole((string) ($this->option('role') ?? AccessPolicy::ROLE_ADMIN));
        $password = $this->askPassword();

        if ($password === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        $auth->createUser($username, $password, $role);
        $audit->record('user.created', ['user' => $username, 'role' => $role, 'actor' => 'cli']);

        return $this->success('dashboard_user', ['action' => 'add', 'username' => $username, 'role' => $role] + $this->state($auth, $config, $policy));
    }

    protected function remove(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('remove');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        if (!$auth->removeUser($username)) {
            return $this->failure('E_NOT_FOUND', "No dashboard user named {$username}.", $this->exitForCode('E_NOT_FOUND'));
        }

        $audit->record('user.removed', ['user' => $username, 'actor' => 'cli']);

        $state = $this->state($auth, $config, $policy);

        if ($state['count'] === 0 && $policy->requiresSignIn()) {
            $state['hint'] = 'No user is left: the dashboard stays closed (HTTP 503) until you add one.';
        } elseif ($state['admins'] === []) {
            $state['hint'] = 'No admin is left: nobody can manage the users or the API token from the dashboard until one is made here.';
        }

        return $this->success('dashboard_user', ['action' => 'remove', 'username' => $username] + $state);
    }

    protected function role(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('role <username> <role>');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        $role = trim((string) $this->argument('value'));

        if ($role === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'A role is required: php bin/console partitura:dashboard-user role <username> <admin|dev|pm|ext>.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if ($auth->user($username) === null) {
            return $this->failure('E_NOT_FOUND', "No dashboard user named {$username}.", $this->exitForCode('E_NOT_FOUND'));
        }

        $role = DashboardAuthService::assertRole($role);
        $auth->setRole($username, $role);
        $audit->record('user.role', ['user' => $username, 'role' => $role, 'actor' => 'cli']);

        return $this->success('dashboard_user', ['action' => 'role', 'username' => $username, 'role' => $role] + $this->state($auth, $config, $policy));
    }

    protected function password(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('password');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        if ($auth->user($username) === null) {
            return $this->failure('E_NOT_FOUND', "No dashboard user named {$username}.", $this->exitForCode('E_NOT_FOUND'));
        }

        $password = $this->askPassword();

        if ($password === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        $auth->setPassword($username, $password);
        $audit->record('user.password', ['user' => $username, 'actor' => 'cli']);

        return $this->success('dashboard_user', ['action' => 'password', 'username' => $username, 'hint' => 'Every open session of this user is signed out.'] + $this->state($auth, $config, $policy));
    }

    protected function rename(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('rename <username> <new-name>');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        $newName = trim((string) $this->argument('value'));

        if ($newName === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'A new name is required: php bin/console partitura:dashboard-user rename <username> <new-name>.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if ($auth->user($username) === null) {
            return $this->failure('E_NOT_FOUND', "No dashboard user named {$username}.", $this->exitForCode('E_NOT_FOUND'));
        }

        $auth->rename($username, $newName);
        $audit->record('user.renamed', ['user' => $username, 'to' => $newName, 'actor' => 'cli']);

        return $this->success('dashboard_user', ['action' => 'rename', 'username' => $newName, 'from' => $username] + $this->state($auth, $config, $policy));
    }

    protected function totpReset(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('totp-reset');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        if ($auth->user($username) === null) {
            return $this->failure('E_NOT_FOUND', "No dashboard user named {$username}.", $this->exitForCode('E_NOT_FOUND'));
        }

        $had = $auth->disableTotp($username);
        $audit->record('totp.reset', ['user' => $username, 'actor' => 'cli']);

        return $this->success('dashboard_user', [
            'action' => 'totp-reset',
            'username' => $username,
            'had_totp' => $had,
            'hint' => $had
                ? ($policy->requiresTotp() ? 'The user enrols a new authenticator at the next sign-in.' : 'The user signs in with the password alone until they enrol a new authenticator from their account.')
                : 'This user had no authenticator.',
        ] + $this->state($auth, $config, $policy));
    }

    /**
     * Every passkey of a user goes: a lost laptop, a phone given back. Their
     * sessions opened with one end at their next request.
     */
    protected function passkeyReset(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy, AuthAuditService $audit): int
    {
        $username = $this->requireUsername('passkey-reset');

        if ($username === null) {
            return $this->exitForCode('E_INVALID_INPUT');
        }

        if ($auth->user($username) === null) {
            return $this->failure('E_NOT_FOUND', "No dashboard user named {$username}.", $this->exitForCode('E_NOT_FOUND'));
        }

        $removed = $auth->removePasskeys($username);
        $audit->record('passkey.reset', ['user' => $username, 'actor' => 'cli', 'removed' => $removed]);

        return $this->success('dashboard_user', [
            'action' => 'passkey-reset',
            'username' => $username,
            'removed' => $removed,
            'hint' => $removed > 0
                ? 'The user signs in with the password until they add a new passkey from their account.'
                : 'This user had no passkey.',
        ] + $this->state($auth, $config, $policy));
    }

    protected function requireUsername(string $usage): ?string
    {
        $username = trim((string) $this->argument('username'));

        if ($username === '') {
            $this->failure(
                'E_INVALID_INPUT',
                "A username is required: php bin/console partitura:dashboard-user {$usage}.",
                $this->exitForCode('E_INVALID_INPUT')
            );

            return null;
        }

        return $username;
    }

    /**
     * The password from `--password`, or asked twice in an interactive shell.
     */
    protected function askPassword(): ?string
    {
        $password = (string) ($this->option('password') ?? '');

        if ($password === '' && $this->input->isInteractive()) {
            $password = (string) $this->secret('Password (at least '.DashboardAuthService::PASSWORD_MIN.' characters)');
            $confirm = (string) $this->secret('Confirm password');

            if ($password !== $confirm) {
                $this->failure('E_INVALID_INPUT', 'The passwords did not match.', $this->exitForCode('E_INVALID_INPUT'));

                return null;
            }
        }

        if ($password === '') {
            $this->failure(
                'E_INVALID_INPUT',
                'A password is required. Pass --password=… or run the command in an interactive shell.',
                $this->exitForCode('E_INVALID_INPUT')
            );

            return null;
        }

        return $password;
    }

    /**
     * @return array{users: list<array{username: string, role: string, role_label: string, totp: bool, passkeys: int, last_login_at: string|null}>, count: int, admins: list<string>, mode: string, path: string, hint: string|null}
     */
    protected function state(DashboardAuthService $auth, ConfigService $config, AccessPolicy $policy): array
    {
        $users = [];

        foreach ($auth->users() as $name => $user) {
            $users[] = [
                'username' => $name,
                'role' => $user['role'],
                'role_label' => AccessPolicy::roleLabel($user['role']),
                'totp' => $user['totp'] !== null,
                'passkeys' => count($user['passkeys']),
                'last_login_at' => $user['last_login_at'],
            ];
        }

        $hint = null;

        if ($users === [] && $policy->requiresSignIn()) {
            $hint = 'The dashboard asks for a sign-in in this environment and has no user: it stays closed (HTTP 503) until you add one — php bin/console partitura:dashboard-user add <username> --role=admin';
        } elseif ($policy->isOpen()) {
            $hint = 'APP_ENV is '.App::environment().': the dashboard is open here, no sign-in is asked. The users count on every other environment.';
        }

        return [
            'users' => $users,
            'count' => count($users),
            'admins' => $auth->admins(),
            'mode' => $policy->mode(),
            'path' => $config->relativePath($auth->path()),
            'hint' => $hint,
        ];
    }
}
