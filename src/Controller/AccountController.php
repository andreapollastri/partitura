<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\AccessPolicy;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\Auth\PasskeyService;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\WebAuthn\CoseKey;
use Partitura\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One's own account: the password, and the authenticator — enrolled by
 * choice outside production, where it is mandatory and cannot be turned
 * off. Behind the dashboard gate, for every role.
 */
class AccountController
{
    public function __construct(
        protected ConfigService $config,
        protected DashboardSession $session,
        protected DashboardAuthService $users,
        protected AccessPolicy $policy,
        protected PasskeyService $passkeys,
    ) {
    }

    public function show(): View|Redirect
    {
        $this->guard();

        $user = $this->session->user();

        if ($user === null) {
            return $this->open();
        }

        return View::make('dashboard/account', [
            'account' => [
                'name' => $user['name'],
                'role' => $user['role'],
                'role_label' => AccessPolicy::roleLabel($user['role']),
                'role_description' => AccessPolicy::roleDescription($user['role']),
                'totp' => $user['totp'] !== null,
                'totp_since' => $user['totp']['confirmed_at'] ?? null,
                'created_at' => $user['created_at'],
                'last_login_at' => $user['last_login_at'],
                'via_passkey' => $this->session->viaPasskey() !== null,
            ],
            'passkeys_enabled' => $this->passkeys->enabled(),
            'passkeys' => array_map(fn (array $passkey): array => $passkey + [
                'current' => $this->session->viaPasskey() === $passkey['id'],
                'algorithm_label' => match ($passkey['algorithm']) {
                    CoseKey::ES256 => 'ES256',
                    CoseKey::EDDSA => 'Ed25519',
                    CoseKey::RS256 => 'RS256',
                    default => 'COSE '.$passkey['algorithm'],
                },
            ], $user['passkeys']),
            'totp_mandatory' => $this->policy->requiresTotp(),
            'password_min' => DashboardAuthService::PASSWORD_MIN,
        ]);
    }

    public function password(Request $request): Redirect
    {
        $this->guard();

        if ($this->session->user() === null) {
            return $this->open();
        }

        $new = (string) $request->input('password', '');

        if ($new !== (string) $request->input('password_confirmation', '')) {
            return Redirect::route('partitura.dashboard.account')->with('partitura_error', 'The new password and its confirmation do not match.');
        }

        try {
            $this->session->changePassword((string) $request->input('current_password', ''), $new);
        } catch (\InvalidArgumentException $exception) {
            return Redirect::route('partitura.dashboard.account')->with('partitura_error', $exception->getMessage());
        }

        return Redirect::route('partitura.dashboard.account')->with('partitura_success', 'Your password is changed. Every other session of yours is signed out.');
    }

    /**
     * The enrolment of an authenticator, by choice: the QR code and the
     * code that confirms it.
     */
    public function twoFactor(): View|Redirect
    {
        $this->guard();

        $user = $this->session->user();

        if ($user === null) {
            return $this->open();
        }

        if ($user['totp'] !== null) {
            return Redirect::route('partitura.dashboard.account')->with('partitura_success', 'Your authenticator is already set up.');
        }

        return View::make('dashboard/account-two-factor', AuthController::setupData($user['name'], $this->session->beginTotpSetup()));
    }

    public function enableTwoFactor(Request $request): Redirect
    {
        $this->guard();

        $user = $this->session->user();

        if ($user === null) {
            return $this->open();
        }

        $locked = $this->session->totpLockedFor($user['name']);

        if ($locked > 0) {
            return Redirect::route('partitura.dashboard.account.two-factor')->withErrors(['code' => "Too many codes. Try again in {$locked} seconds."]);
        }

        if ($this->session->confirmTotpSetup((string) $request->input('code', ''))) {
            return Redirect::route('partitura.dashboard.account')->with('partitura_success', 'Your authenticator is set up. From now on every sign-in asks for its code.');
        }

        return Redirect::route('partitura.dashboard.account.two-factor')->withErrors(['code' => 'That code does not match this secret. Scan the code again and enter the six digits the app shows now.']);
    }

    public function disableTwoFactor(Request $request): Redirect
    {
        $this->guard();

        $user = $this->session->user();

        if ($user === null) {
            return $this->open();
        }

        if ($this->policy->requiresTotp()) {
            return Redirect::route('partitura.dashboard.account')->with('partitura_error', 'Production asks every user for an authenticator: it cannot be turned off here. An admin can reset it from the Users page.');
        }

        if (!$this->session->disableTotp((string) $request->input('password', ''), (string) $request->input('code', ''))) {
            return Redirect::route('partitura.dashboard.account')->with('partitura_error', 'The authenticator stays on: the password or the code is not right.');
        }

        return Redirect::route('partitura.dashboard.account')->with('partitura_success', 'Your authenticator is off. You sign in with the password alone.');
    }

    /**
     * On a developer's machine the dashboard is open: there is nobody to
     * have an account.
     */
    protected function open(): Redirect
    {
        return Redirect::route('partitura.dashboard.index')
            ->with('partitura_error', 'The dashboard is open on this machine (APP_ENV='.App::environment().'): there is no account to manage here. Users count on every other environment — see Users.');
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
