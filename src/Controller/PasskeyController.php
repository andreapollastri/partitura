<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\AccessPolicy;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\Auth\PasskeyService;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\WebAuthn\WebAuthnException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Passkeys: the sign-in with one at the door, and — behind the gate, from
 * one's own account — adding, renaming, and removing them. The two
 * ceremonies speak JSON to the script of the page; everything else is a
 * form, like the rest of the dashboard.
 */
class PasskeyController
{
    public function __construct(
        protected ConfigService $config,
        protected PasskeyService $passkeys,
        protected DashboardSession $session,
        protected DashboardAuthService $users,
        protected AccessPolicy $policy,
        protected AuthAuditService $audit,
    ) {
    }

    // ---- the door ----

    public function loginOptions(Request $request): JsonResponse
    {
        $this->guardDoor();

        $locked = $this->session->passkeyLockedFor($request);

        if ($locked > 0) {
            return new JsonResponse(['message' => "Too many attempts. Try again in {$locked} seconds."], 429);
        }

        return new JsonResponse($this->passkeys->authenticationOptions($request));
    }

    public function login(Request $request): JsonResponse
    {
        $this->guardDoor();

        $locked = $this->session->passkeyLockedFor($request);

        if ($locked > 0) {
            return new JsonResponse(['message' => "Too many attempts. Try again in {$locked} seconds."], 429);
        }

        try {
            $result = $this->passkeys->authenticate((array) $request->input('credential', []), $request);
        } catch (WebAuthnException $exception) {
            $this->session->passkeyFailed($request, $exception->getMessage());

            return new JsonResponse(['message' => 'This passkey was not accepted. Use another one, or sign in with your password.'], 422);
        }

        if (!$this->session->signInWithPasskey($result['user'], $result['id'], $request)) {
            return new JsonResponse(['message' => 'This passkey was not accepted. Use another one, or sign in with your password.'], 422);
        }

        return new JsonResponse(['redirect' => Redirect::intended(App::url('partitura.dashboard.index'))->getTargetUrl()]);
    }

    // ---- one's own passkeys ----

    public function registerOptions(Request $request): JsonResponse
    {
        $user = $this->signedIn();

        if ($user === null) {
            return new JsonResponse(['message' => 'Sign in first.'], 401);
        }

        if (count($this->users->passkeys($user)) >= DashboardAuthService::PASSKEYS_MAX) {
            return new JsonResponse(['message' => 'You keep '.DashboardAuthService::PASSKEYS_MAX.' passkeys already: remove one first.'], 422);
        }

        return new JsonResponse($this->passkeys->registrationOptions($user, $request));
    }

    public function register(Request $request): JsonResponse
    {
        $user = $this->signedIn();

        if ($user === null) {
            return new JsonResponse(['message' => 'Sign in first.'], 401);
        }

        try {
            $passkey = $this->passkeys->register(
                $user,
                (array) $request->input('credential', []),
                mb_substr(trim((string) $request->input('name', '')), 0, 200),
                $request,
            );
        } catch (WebAuthnException $exception) {
            $this->audit->record('passkey.failed', ['user' => $user, 'actor' => $user, 'reason' => mb_substr($exception->getMessage(), 0, 120)]);

            return new JsonResponse(['message' => 'The passkey was not added: '.$exception->getMessage()], 422);
        }

        $this->audit->record('passkey.added', ['user' => $user, 'actor' => $user, 'passkey' => $passkey['name']]);

        App::session()->flash('partitura_success', "Passkey “{$passkey['name']}” added. Next time, sign in with it — no password, no code.");

        return new JsonResponse(['redirect' => App::url('partitura.dashboard.account').'#passkeys']);
    }

    public function rename(Request $request, string $passkey): Redirect
    {
        $user = $this->signedIn();

        if ($user === null) {
            return Redirect::route('partitura.dashboard.index');
        }

        try {
            $this->users->renamePasskey($user, $passkey, (string) $request->input('name', ''));
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException();
        }

        return $this->back('The passkey is renamed.');
    }

    public function destroy(string $passkey): Redirect
    {
        $user = $this->signedIn();

        if ($user === null) {
            return Redirect::route('partitura.dashboard.index');
        }

        $current = $this->session->viaPasskey() === $passkey;

        if (!$this->users->removePasskey($user, $passkey)) {
            throw new NotFoundHttpException();
        }

        $this->audit->record('passkey.removed', ['user' => $user, 'actor' => $user]);

        if ($current) {
            // The session stood on that passkey: it goes with it.
            return Redirect::route('partitura.auth.login')->with('partitura_success', 'The passkey you signed in with is removed, and so is this session. Sign in again.');
        }

        return $this->back('The passkey is removed. It no longer opens the dashboard — delete it from your device or password manager too.');
    }

    protected function signedIn(): ?string
    {
        if (!$this->config->dashboardBrowsable() || !$this->passkeys->enabled()) {
            throw new NotFoundHttpException();
        }

        return $this->session->user()['name'] ?? null;
    }

    protected function back(string $message): Redirect
    {
        return Redirect::to(App::url('partitura.dashboard.account').'#passkeys')->with('partitura_success', $message);
    }

    protected function guardDoor(): void
    {
        if (!$this->config->dashboardBrowsable() || !$this->passkeys->enabled() || !$this->policy->requiresSignIn() || !$this->users->hasUsers()) {
            throw new NotFoundHttpException();
        }
    }
}
