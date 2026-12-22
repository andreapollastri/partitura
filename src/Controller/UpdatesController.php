<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\SelfUpdateService;
use Partitura\Support\Ansi;
use Partitura\Support\App;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Updates of Partitura, as on Studio's System page: what is installed and
 * what Packagist has, check now, update now, force an update, and the
 * nightly run on or off. An admin's page: an update rewrites the lock file
 * of the project.
 */
class UpdatesController
{
    public function __construct(
        protected ConfigService $config,
        protected SelfUpdateService $updates,
        protected DashboardSession $session,
    ) {
    }

    public function index(): View
    {
        $this->guard();

        $state = $this->updates->state();

        return View::make('dashboard/updates', [
            'state' => $state,
            'constraint' => $state['constraint'] ?? $this->updates->constraint(),
            'nightly_at' => $this->updates->nightlyTime(),
            'cron' => $this->updates->cronLine(),
            'log' => $this->terminal(),
            'log_path' => '.partitura/self-update.log',
            'production' => $this->updates->production(),
            'flash' => App::session()->get('partitura_updates'),
        ]);
    }

    /**
     * The terminal of the last run, for the page that follows an update
     * while it runs: its lines, and whether it still does.
     */
    public function log(): JsonResponse
    {
        $this->guard();

        $state = $this->updates->state();

        return new JsonResponse([
            'status' => (string) ($state['status'] ?? 'idle'),
            'running' => ($state['status'] ?? null) === 'running',
            'html' => $this->terminal(),
        ]);
    }

    /**
     * The log of the last run as a terminal shows it: the colours Composer
     * and the console wrote kept as colours, and nothing of it read as markup.
     */
    protected function terminal(): string
    {
        $log = $this->updates->lastRunLog();

        return $log === '' ? '' : Ansi::toHtml($log, prompts: true);
    }

    public function check(): Redirect
    {
        $this->guard();

        $state = $this->updates->check();

        return $this->back($state['check_error'] ?? ($state['update_available']
            ? 'Partitura '.$state['target'].' is ready to install.'
            : 'Partitura '.$state['current'].' is up to date.'));
    }

    public function start(Request $request): Redirect
    {
        $this->guard();

        if ($this->updates->production()) {
            return $this->back('Partitura does not update itself in production.');
        }

        if ($this->updates->state()['status'] === 'running') {
            return $this->back('An update is already running.');
        }

        $this->updates->startInBackground($request->boolean('force'));

        return $this->back($request->boolean('force') ? 'Forced update started.' : 'Update started.');
    }

    public function automatic(Request $request): Redirect
    {
        $this->guard();

        $on = $request->boolean('auto');
        $this->updates->setAutomatic($on);

        return $this->back($on
            ? 'Nightly updates on: every night at '.$this->updates->nightlyTime().', where the cron line of this page is set.'
            : 'Nightly updates off.');
    }

    protected function back(string $message): Redirect
    {
        return Redirect::route('partitura.dashboard.updates')->with('partitura_updates', $message);
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }

        if (!$this->session->isAdmin()) {
            throw new AccessDeniedHttpException('Only an admin updates Partitura.');
        }
    }
}
