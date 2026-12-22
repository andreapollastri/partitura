<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Request;
use Partitura\Service\ConfigService;
use Partitura\Service\ForecastService;
use Partitura\Service\VersionService;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Forecast page: the story points of the backlog, the sprints one
 * person needs for them, and what the same work takes with Partitura —
 * for the whole backlog, or the versions in scope.
 */
class ForecastController
{
    use ScopesVersions;

    public function __construct(
        protected ConfigService $config,
        protected ForecastService $forecast,
        protected VersionService $versions,
    ) {
    }

    public function index(Request $request): View
    {
        $this->guard();

        return View::make('dashboard/forecast', $this->forecast->dashboard($this->selected($request)));
    }

    public function report(Request $request): Response
    {
        $this->guard();

        return new Response($this->forecast->reportMarkdown($this->forecast->snapshot($this->selected($request))), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="partitura-forecast-report.md"',
        ]);
    }

    /**
     * @return list<string>
     */
    protected function selected(Request $request): array
    {
        $query = $this->scopedQuery($request, $this->versions);

        return isset($query['version']) ? $this->versions->selection($query['version']) : [];
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
