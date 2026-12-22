<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\ConfigService;
use Partitura\Service\SymfonyViewerService;
use Partitura\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Symfony page of the dashboard: how the framework is set up and what
 * it is doing, one tab each for the overview, the Scheduler, Messenger, the
 * outgoing mail, and the dumps.
 */
class SymfonyViewerController
{
    public function __construct(
        protected ConfigService $config,
        protected SymfonyViewerService $symfony,
    ) {
    }

    public function index(): View
    {
        $this->guard();

        return View::make('dashboard/symfony', [
            'drivers' => $this->symfony->drivers(),
            'caches' => $this->symfony->caches(),
            'schedule' => $this->symfony->schedule(),
            'messenger' => $this->symfony->messenger(),
            'recorded' => $this->symfony->recorded(),
        ]);
    }

    public function schedule(): View
    {
        $this->guard();

        return View::make('dashboard/symfony-schedule', [
            'schedule' => $this->symfony->schedule(),
        ]);
    }

    public function messenger(Request $request): View
    {
        $this->guard();

        $transport = $request->query('transport');

        return View::make('dashboard/symfony-messenger', [
            'messenger' => $this->symfony->messenger(is_string($transport) ? $transport : null),
            'listed' => SymfonyViewerService::LISTED,
        ]);
    }

    public function mail(): View
    {
        $this->guard();

        return View::make('dashboard/symfony-mail', $this->symfony->mail());
    }

    public function message(string $id): View
    {
        $this->guard();

        $message = $this->symfony->message($id);

        if ($message === null) {
            throw new NotFoundHttpException();
        }

        return View::make('dashboard/symfony-mail-message', [
            'message' => $message,
        ]);
    }

    public function clearMail(): Redirect
    {
        $this->guard();

        $cleared = $this->symfony->clearMail();

        return Redirect::route('partitura.dashboard.symfony.mail')
            ->with('partitura_success', $cleared === 0 ? 'No mail was kept.' : 'Forgot '.$cleared.' '.($cleared === 1 ? 'mail' : 'mails').'.');
    }

    public function dumps(): View
    {
        $this->guard();

        return View::make('dashboard/symfony-dumps', $this->symfony->dumps());
    }

    public function clearDumps(): Redirect
    {
        $this->guard();

        $cleared = $this->symfony->clearDumps();

        return Redirect::route('partitura.dashboard.symfony.dumps')
            ->with('partitura_success', $cleared === 0 ? 'No dump was kept.' : 'Forgot '.$cleared.' '.($cleared === 1 ? 'dump' : 'dumps').'.');
    }

    protected function guard(): void
    {
        if (!$this->config->symfonyViewerBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
