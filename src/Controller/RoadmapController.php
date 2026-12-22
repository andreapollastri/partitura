<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Service\ConfigService;
use Partitura\Service\RoadmapService;
use Partitura\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The product roadmap: the page the team reads inside the dashboard, and
 * the one the outside reads at an address only the token opens.
 */
class RoadmapController
{
    public function __construct(
        protected ConfigService $config,
        protected RoadmapService $roadmap,
    ) {
    }

    /**
     * The team's page: what the public sees, and the state of the public link.
     */
    public function index(): View
    {
        $this->guard();

        $enabled = $this->roadmap->enabled();

        if ($enabled) {
            $this->roadmap->ensureToken();
        }

        return View::make('dashboard/roadmap', $this->roadmap->build() + [
            'public' => [
                'enabled' => $enabled,
                'url' => $this->roadmap->publicUrl(),
                'path' => $this->config->relativePath($this->roadmap->path()),
                'left_out' => RoadmapService::LEFT_OUT,
            ],
        ]);
    }

    /**
     * A new token: the link that was shared stops answering.
     */
    public function regenerate(): Redirect
    {
        $this->guard();

        if (!$this->roadmap->enabled()) {
            return Redirect::route('partitura.dashboard.roadmap')
                ->with('partitura_error', 'The public link is off: turn it on first with php bin/console partitura:settings-set --public-roadmap=YES.');
        }

        $this->roadmap->regenerateToken();

        return Redirect::route('partitura.dashboard.roadmap')
            ->with('partitura_success', 'New public link made. The old one answers 404 from now on.');
    }

    /**
     * The public page: served wherever the application runs, to whoever
     * holds the token, as long as the setting is on.
     */
    public function public(string $token): View
    {
        if (!$this->roadmap->enabled() || !$this->roadmap->matchesToken($token)) {
            throw new NotFoundHttpException();
        }

        return View::make('roadmap/public', $this->roadmap->build());
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
