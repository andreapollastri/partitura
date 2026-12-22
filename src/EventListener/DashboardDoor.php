<?php

declare(strict_types=1);

namespace Partitura\EventListener;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\AccessPolicy;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The door of the `/partitura` dashboard, of the mockups, and of their
 * assets. What it asks follows `APP_ENV` (see `AccessPolicy`):
 *
 *   - open (local, testing): nothing — whoever reaches it acts as an admin;
 *   - sign-in (any other environment): a user of `.partitura/auth.yaml`,
 *     and their authenticator when they have one;
 *   - production, with `PARTITURA_FORCE_IN_PROD=true`: a user and an
 *     authenticator, enrolled on the first sign-in if need be.
 *
 * Once in, the role of the user decides which pages answer: a page of
 * another role answers 403. With a sign-in asked and no user created yet
 * the dashboard fails closed (503) on a page that says how to create one.
 * The JSON API has its own door (`ApiDoor`).
 */
final class DashboardDoor
{
    public function __construct(
        private readonly DashboardSession $session,
        private readonly DashboardAuthService $users,
    ) {
    }

    /**
     * What answers instead of the page; null when the visitor may go on to it.
     */
    public function answer(Request $request): ?Response
    {
        $policy = $this->session->policy();

        if ($policy->isOpen()) {
            return null;
        }

        if (!$policy->requiresSignIn()) {
            throw new NotFoundHttpException();
        }

        if (!$this->users->hasUsers()) {
            return $this->firstUserMissing($request);
        }

        $user = $this->session->user();

        if ($user === null) {
            $pending = $this->session->pendingUser();

            if ($pending !== null) {
                return $pending['totp'] === null
                    ? $this->sendToDoor($request, 'partitura.auth.two-factor.setup', 'Production asks every user for an authenticator: set yours up to go on.')
                    : $this->sendToDoor($request, 'partitura.auth.two-factor', 'Enter the code of your authenticator to go on.');
            }

            return $this->sendToDoor($request, 'partitura.auth.login', 'Sign in to open the Partitura dashboard.');
        }

        if ($this->session->needsTotpSetup()) {
            return $this->sendToDoor($request, 'partitura.auth.two-factor.setup', 'Production asks every user for an authenticator: set yours up to go on.');
        }

        $area = $policy->areaOfRoute($request->routeName()) ?? '';

        if (!$policy->allows($user['role'], $area)) {
            return $this->forbidden($request, $user['role'], $area);
        }

        return null;
    }

    /**
     * Nobody is signed in: a page goes to the sign-in — and comes back here
     * after it — and a client that asked for JSON is told so.
     */
    private function sendToDoor(Request $request, string $route, string $message): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message], 401);
        }

        if ($request->isMethod('GET')) {
            return Redirect::guest(App::url($route));
        }

        return Redirect::route($route);
    }

    /**
     * A page the role of the user does not open.
     */
    private function forbidden(Request $request, string $role, string $area): Response
    {
        $message = 'This page is not for the '.AccessPolicy::roleLabel($role).' role.';

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message], 403);
        }

        return View::make('dashboard/forbidden', [
            'role' => $role,
            'area' => $area,
        ], 403);
    }

    /**
     * A sign-in is asked and nobody can give one yet: the dashboard stays
     * closed and says what opens it, instead of failing with a bare error.
     */
    private function firstUserMissing(Request $request): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => 'The Partitura dashboard asks for a sign-in in this environment (APP_ENV='.App::environment().') and no user has been created yet. '
                    .'Create the first one with: php bin/console partitura:dashboard-user add <username> --role=admin',
            ], 503);
        }

        return View::make('dashboard/protected', ['area' => 'dashboard'], 503);
    }
}
