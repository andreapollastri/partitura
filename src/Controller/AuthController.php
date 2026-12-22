<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\AccessPolicy;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\Auth\PasskeyService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\QrSvg;
use Partitura\Support\Totp;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The door of the dashboard: the sign-in, the code of the authenticator,
 * its enrolment where production asks one of everybody, and the way out.
 */
class AuthController
{
    public function __construct(
        protected DashboardSession $session,
        protected DashboardAuthService $users,
        protected AccessPolicy $policy,
        protected AuthAuditService $audit,
        protected PasskeyService $passkeys,
    ) {
    }

    public function showLogin(): View|Redirect|Response
    {
        if ($this->policy->isOpen()) {
            return Redirect::route('partitura.dashboard.index');
        }

        if (!$this->policy->requiresSignIn()) {
            throw new NotFoundHttpException();
        }

        if (!$this->users->hasUsers()) {
            return View::make('dashboard/protected', ['area' => 'dashboard'], 503);
        }

        if ($this->session->user() !== null) {
            return $this->session->needsTotpSetup()
                ? Redirect::route('partitura.auth.two-factor.setup')
                : $this->afterSignIn();
        }

        $pending = $this->session->pendingUser();

        if ($pending !== null) {
            return Redirect::route($pending['totp'] === null ? 'partitura.auth.two-factor.setup' : 'partitura.auth.two-factor');
        }

        return View::make('auth/login', [
            'mode' => $this->policy->mode(),
            'totp_mandatory' => $this->policy->requiresTotp(),
            'passkeys' => $this->passkeys->enabled(),
        ]);
    }

    public function login(Request $request): Redirect
    {
        if ($this->policy->isOpen()) {
            return Redirect::route('partitura.dashboard.index');
        }

        if (!$this->policy->requiresSignIn()) {
            throw new NotFoundHttpException();
        }

        $username = mb_substr(trim((string) $request->input('username', '')), 0, 255);
        $password = (string) $request->input('password', '');

        if ($username === '' || $password === '') {
            return $this->loginFailed($username, 'Enter your username and your password.');
        }

        $locked = $this->session->lockedFor($username, $request);

        if ($locked > 0) {
            $this->audit->record('login.locked', ['user' => mb_substr($username, 0, 64)]);

            return $this->loginFailed($username, "Too many attempts. Try again in {$locked} seconds.");
        }

        return match ($this->session->attempt($username, $password, $request)) {
            DashboardSession::SIGNED_IN => $this->afterSignIn(),
            DashboardSession::NEEDS_TOTP => Redirect::route('partitura.auth.two-factor'),
            DashboardSession::NEEDS_SETUP => Redirect::route('partitura.auth.two-factor.setup'),
            default => $this->loginFailed($username, 'These credentials do not match.'),
        };
    }

    public function showTwoFactor(): View|Redirect
    {
        if ($this->policy->isOpen()) {
            return Redirect::route('partitura.dashboard.index');
        }

        $pending = $this->session->pendingUser();

        if ($pending === null) {
            return Redirect::route('partitura.auth.login');
        }

        if ($pending['totp'] === null) {
            return Redirect::route('partitura.auth.two-factor.setup');
        }

        return View::make('auth/two-factor', ['username' => $pending['name']]);
    }

    public function twoFactor(Request $request): Redirect
    {
        $pending = $this->session->pendingUser();

        if ($pending === null) {
            return Redirect::route('partitura.auth.login');
        }

        $locked = $this->session->totpLockedFor($pending['name']);

        if ($locked > 0) {
            return Redirect::route('partitura.auth.two-factor')->withErrors(['code' => "Too many codes. Try again in {$locked} seconds."]);
        }

        if ($this->session->verifyTotp((string) $request->input('code', ''))) {
            return $this->afterSignIn();
        }

        return Redirect::route('partitura.auth.two-factor')->withErrors(['code' => 'That code is not right, or was used already. Wait for the next one and try again.']);
    }

    /**
     * Production lets nobody in without an authenticator: a user who has
     * none enrols one here, right after the password.
     */
    public function showSetup(): View|Redirect
    {
        if ($this->policy->isOpen()) {
            return Redirect::route('partitura.dashboard.index');
        }

        $who = $this->session->enrolling();

        if ($who === null) {
            return Redirect::route('partitura.auth.login');
        }

        if ($who['totp'] !== null) {
            return $this->session->user() !== null ? $this->afterSignIn() : Redirect::route('partitura.auth.two-factor');
        }

        if (!$this->policy->requiresTotp()) {
            // Optional here: the account page is where one enrols by choice.
            return $this->session->user() !== null ? Redirect::route('partitura.dashboard.account.two-factor') : Redirect::route('partitura.auth.login');
        }

        return View::make('auth/two-factor-setup', self::setupData($who['name'], $this->session->beginTotpSetup()));
    }

    public function setup(Request $request): Redirect
    {
        $who = $this->session->enrolling();

        if ($who === null) {
            return Redirect::route('partitura.auth.login');
        }

        $locked = $this->session->totpLockedFor($who['name']);

        if ($locked > 0) {
            return Redirect::route('partitura.auth.two-factor.setup')->withErrors(['code' => "Too many codes. Try again in {$locked} seconds."]);
        }

        if ($this->session->confirmTotpSetup((string) $request->input('code', ''))) {
            return $this->afterSignIn()->with('partitura_success', 'Your authenticator is set up. From now on every sign-in asks for its code.');
        }

        return Redirect::route('partitura.auth.two-factor.setup')->withErrors(['code' => 'That code does not match this secret. Scan the code again and enter the six digits the app shows now.']);
    }

    public function logout(): Redirect
    {
        $this->session->signOut();

        if ($this->policy->isOpen()) {
            return Redirect::route('partitura.dashboard.index');
        }

        return Redirect::route('partitura.auth.login')->with('partitura_success', 'You are signed out.');
    }

    /**
     * What an enrolment page shows: the QR code, the secret for whoever
     * types it, the name the app will show.
     *
     * @return array{username: string, secret: string, secret_pretty: string, qr: string, issuer: string}
     */
    public static function setupData(string $username, string $secret): array
    {
        $issuer = (string) (App::option('dashboard_route.auth.issuer') ?: App::name() ?: 'Partitura');

        return [
            'username' => $username,
            'secret' => $secret,
            'secret_pretty' => Totp::pretty($secret),
            'qr' => QrSvg::render(Totp::uri($issuer, $username, $secret)),
            'issuer' => $issuer,
        ];
    }

    protected function loginFailed(string $username, string $message): Redirect
    {
        return Redirect::route('partitura.auth.login')
            ->withErrors(['username' => $message])
            ->withInput(['username' => $username]);
    }

    protected function afterSignIn(): Redirect
    {
        return Redirect::intended(App::url('partitura.dashboard.index'));
    }
}
