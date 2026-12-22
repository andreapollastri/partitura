<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The token of the JSON API, for admins: made here, shown once, kept
 * hashed; rotated or revoked here too.
 */
class ApiTokenController
{
    public function __construct(
        protected ConfigService $config,
        protected DashboardSession $session,
        protected DashboardAuthService $users,
        protected AuthAuditService $audit,
    ) {
    }

    public function index(): View
    {
        $this->guard();

        return View::make('dashboard/api-token', [
            'token' => $this->users->apiToken(),
            'env_token' => (string) App::option('api.token', '') !== '',
            'fresh' => App::session()->get('partitura_api_token'),
            'api_auth' => $this->config->apiAuthEnabled(),
            'mode' => $this->session->policy()->mode(),
            'path' => $this->config->relativePath($this->users->path()),
            'docs_url' => App::url('partitura.api.docs'),
            'example_url' => App::url('partitura.api.board'),
        ]);
    }

    public function issue(): Redirect
    {
        $this->guard();

        $had = $this->users->apiToken() !== null;
        $token = $this->users->issueApiToken($this->session->name() ?? 'dashboard');
        $this->audit->record($had ? 'token.rotated' : 'token.generated', ['actor' => $this->session->name() ?? 'dashboard']);

        return Redirect::route('partitura.dashboard.api-token')
            ->with('partitura_api_token', $token)
            ->with('partitura_success', $had ? 'The token is rotated: the one there was no longer works. Copy the new one now.' : 'The token is made. Copy it now: it is not shown again.');
    }

    public function revoke(): Redirect
    {
        $this->guard();

        if (!$this->users->revokeApiToken()) {
            return Redirect::route('partitura.dashboard.api-token')->with('partitura_error', 'There is no token to revoke.');
        }

        $this->audit->record('token.revoked', ['actor' => $this->session->name() ?? 'dashboard']);

        return Redirect::route('partitura.dashboard.api-token')->with('partitura_success', 'The token is revoked. Nothing answers to it any more.');
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
