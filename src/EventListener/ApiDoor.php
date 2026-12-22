<?php

declare(strict_types=1);

namespace Partitura\EventListener;

use Partitura\Http\Request;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\MachineHost;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The door of the Partitura JSON API (`/partitura/api/*`).
 *
 * The token — made on the API token page or with `partitura:api-token`
 * and kept hashed in `.partitura/auth.yaml`, or set as
 * `PARTITURA_API_TOKEN` in `.env` — travels as a bearer token or in the
 * `X-Partitura-Token` header. A request that carries one must carry the
 * right one.
 *
 *   - Once a token exists, every request needs it, reads and writes, in
 *     every environment — except a read from the browser of a user signed
 *     in on the dashboard whose role sees the API reference.
 *   - With no token, a developer's machine (`local`, `testing`) is open,
 *     as the dashboard is, unless the `api_auth` setting is ON — to a
 *     request that names the machine (localhost, an address, a `.test`
 *     domain, the host of `DEFAULT_URI`), so not to a page of another site
 *     whose name was made to resolve here. Anywhere else the API is closed
 *     (503) until a token is made, and says how.
 *   - In production the API is hidden, as the dashboard is, unless
 *     `PARTITURA_FORCE_IN_PROD` is true.
 */
final class ApiDoor
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly DashboardAuthService $users,
        private readonly DashboardSession $session,
    ) {
    }

    /**
     * What answers instead of the endpoint; null when the request may go on.
     */
    public function answer(Request $request): ?Response
    {
        $policy = $this->session->policy();

        if (!$policy->isOpen() && !$policy->requiresSignIn()) {
            throw new NotFoundHttpException();
        }

        $provided = $request->bearerToken() ?? $request->header('X-Partitura-Token');

        if (is_string($provided) && $provided !== '') {
            if (!$this->matches($provided)) {
                throw new HttpException(401, 'Invalid Partitura API token.');
            }

            return null;
        }

        $configured = $this->tokenConfigured();

        // The reference of the API — its page and its OpenAPI document —
        // describes the endpoints and holds no data of the project: once a
        // token exists, whoever sees the dashboard reads it, as the sidebar
        // links it, and sends the token from there. With none yet, the
        // page that says how to make one is more use.
        if ($configured && $request->isMethodSafe() && $request->routeIs('partitura.api.docs', 'partitura.api.openapi')
            && ($policy->isOpen() || ($this->session->user() !== null && $this->session->allows('api')))) {
            return null;
        }

        if (!$configured && $policy->isOpen() && !$this->config->apiAuthEnabled()) {
            // Open to this machine, not to a name that merely resolves to it:
            // a page of another site made to point at 127.0.0.1 (DNS
            // rebinding) is same-origin to the browser, and would read the
            // project or run a tool of the MCP server.
            if (!$this->knownHost($request) && !$request->routeIs('partitura.api.docs', 'partitura.api.openapi')) {
                throw new AccessDeniedHttpException('The open Partitura API answers under a name of this machine — localhost, an address, a .test or .localhost domain, the host of DEFAULT_URI — and "'.$request->getHost().'" is not one. Make a token (php bin/console partitura:api-token generate), or list the host in PARTITURA_API_OPEN_HOSTS.');
            }

            // Open, and with no CSRF in this group: a write must be one no
            // web page can send from a developer's browser — JSON, which a
            // cross-site form cannot post, and not from another site. A
            // call to the MCP server over HTTP runs a tool for the agent.
            if (!$request->isMethodSafe() && $this->crossSite($request)) {
                throw new AccessDeniedHttpException('On an open API a write is accepted only as JSON from this site or a client outside the browser. Send Content-Type: application/json, or make a token: php bin/console partitura:api-token generate.');
            }

            return null;
        }

        // A signed-in reader of the API reference, from the browser: the
        // session is the credential. Never for a write — this group has no CSRF.
        if ($request->isMethodSafe() && !$policy->isOpen() && $this->session->user() !== null && $this->session->allows('api')) {
            return null;
        }

        if (!$configured) {
            return $this->tokenMissing($request);
        }

        throw new HttpException(401, 'Missing Partitura API token.');
    }

    /**
     * Whether a write could have been sent by another web site: a body that
     * is not JSON (a form posts without a preflight), a browser that says
     * the request is cross-site, or an Origin that is not this host.
     */
    private function crossSite(Request $request): bool
    {
        if (!$request->isJson()) {
            return true;
        }

        $site = strtolower((string) $request->header('Sec-Fetch-Site', ''));

        if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) {
            return true;
        }

        $origin = $request->header('Origin');

        return is_string($origin) && $origin !== '' && $origin !== 'null'
            ? rtrim($origin, '/') !== $request->getSchemeAndHttpHost()
            : $origin === 'null';
    }

    /**
     * Whether the request names this machine the way a developer does: an
     * IP address, a name with no dot (`localhost`, a Docker service), a
     * domain no one can register (`.test`, `.localhost`, `.local`,
     * `.internal`, `.home.arpa`), the host of `DEFAULT_URI`, or one listed in
     * `partitura.api.open_hosts` (`*.example.dev` for every subdomain).
     */
    private function knownHost(Request $request): bool
    {
        return MachineHost::known($request);
    }

    private function matches(string $provided): bool
    {
        $env = (string) App::option('api.token', '');

        if ($env !== '' && hash_equals($env, $provided)) {
            return true;
        }

        return $this->users->apiTokenMatches($provided);
    }

    private function tokenConfigured(): bool
    {
        return (string) App::option('api.token', '') !== '' || $this->users->apiToken() !== null;
    }

    /**
     * The API is asked for a token and the server has none yet: it stays
     * closed and says what opens it. A browser that asks for a page — the
     * API docs — gets the explanation as a page; every other client as JSON.
     */
    private function tokenMissing(Request $request): Response
    {
        if (in_array('text/html', $request->getAcceptableContentTypes(), true)) {
            return View::make('dashboard/protected', ['area' => 'api'], 503);
        }

        return new JsonResponse([
            'message' => 'The Partitura API asks for a token here — APP_ENV is '.App::environment().($this->config->apiAuthEnabled() ? ' and the api_auth setting is ON' : ', not a developer\'s machine').' — and none exists yet. '
                .'Make one on the API token page of the dashboard (an admin), with php bin/console partitura:api-token generate, or set PARTITURA_API_TOKEN in .env; '
                .'then send it as "Authorization: Bearer <token>" or in the X-Partitura-Token header.',
        ], 503);
    }
}
