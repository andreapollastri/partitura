<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Request;
use Partitura\Service\ApiService;
use Partitura\Service\BackstageService;
use Partitura\Service\ConfigService;
use Partitura\Service\DiagnosticsService;
use Partitura\Service\EconomicsService;
use Partitura\Service\MetricsService;
use Partitura\Service\OpenApiService;
use Partitura\Service\SpecService;
use Partitura\Support\App;
use Partitura\Support\SpecCode;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ApiController
{
    public function __construct(
        protected ConfigService $config,
        protected ApiService $api,
        protected BackstageService $backstage,
        protected OpenApiService $openApi,
        protected SpecService $specs,
        protected DiagnosticsService $diagnostics,
        protected MetricsService $metrics,
        protected EconomicsService $economics,
    ) {
    }

    public function board(Request $request): JsonResponse
    {
        $this->guard();

        return $this->cacheable($request, $this->api->board());
    }

    public function specs(Request $request): JsonResponse
    {
        $this->guard();

        $status = $request->query('status');
        [$page, $perPage] = $this->pagination($request);

        return $this->cacheable($request, $this->api->specs(
            is_string($status) && $status !== '' ? $status : null,
            $page,
            $perPage,
            $request->query('version'),
        ));
    }

    public function versions(Request $request): JsonResponse
    {
        $this->guard();

        return $this->cacheable($request, $this->api->versions());
    }

    public function version(Request $request, string $version): JsonResponse
    {
        $this->guard();

        $data = $this->api->version($version);

        if ($data === null) {
            throw new NotFoundHttpException();
        }

        return $this->cacheable($request, $data);
    }

    public function spec(Request $request, string $code): JsonResponse
    {
        $this->guard();

        if (!SpecCode::isValid($code)) {
            throw new NotFoundHttpException();
        }

        $data = $this->api->spec($code);

        if ($data === null) {
            throw new NotFoundHttpException();
        }

        return $this->cacheable($request, $data);
    }

    public function metricsSnapshot(Request $request): JsonResponse
    {
        $this->guard();

        return $this->cacheable($request, $this->metrics->snapshot());
    }

    /**
     * Query-string what-ifs are accepted here too (`?hourly_rate=70&tier=premium`),
     * so an agent can price a scenario without writing the profile. A simulated
     * snapshot is computed and returned, never stored.
     */
    public function economics(Request $request): JsonResponse
    {
        $this->guard();

        return $this->cacheable($request, $this->economics->snapshot(
            $this->economics->normalizeOverrides($request->query())
        ));
    }

    public function prd(Request $request): JsonResponse
    {
        $this->guard();

        $data = $this->api->prd();

        if ($data === null) {
            throw new NotFoundHttpException();
        }

        return $this->cacheable($request, $data);
    }

    public function backstage(Request $request): JsonResponse
    {
        $this->guard();
        $this->guardBackstage();

        return new JsonResponse($this->backstage->bundle($this->apiBaseUrl($request)));
    }

    public function backstageCatalog(Request $request): Response
    {
        $this->guard();
        $this->guardBackstage();

        return new Response($this->backstage->catalogYaml($this->apiBaseUrl($request)), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
        ]);
    }

    public function diagnostics(Request $request): JsonResponse
    {
        $this->guard();

        if (!(bool) App::option('diagnostics.enabled', true)) {
            throw new NotFoundHttpException();
        }

        $lines = $request->query('lines');
        $includeLogs = !$request->boolean('no_logs');

        return new JsonResponse($this->diagnostics->snapshot(
            is_numeric($lines) ? (int) $lines : null,
            $includeLogs,
        ));
    }

    public function openapi(Request $request): JsonResponse
    {
        $this->guard();

        return new JsonResponse($this->openApi->document($this->apiBaseUrl($request)));
    }

    public function docs(): View
    {
        $this->guard();

        return View::make('dashboard/api-docs', [
            'openapiUrl' => App::url('partitura.api.openapi'),
        ]);
    }

    protected function apiBaseUrl(Request $request): string
    {
        return rtrim(App::url('partitura.dashboard.index'), '/').'/api';
    }

    /**
     * JSON response with a content-derived ETag so pollers (Backstage, CI
     * dashboards) can revalidate cheaply with `If-None-Match` → `304`.
     *
     * @param array<string, mixed> $data
     */
    protected function cacheable(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse($data);

        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->headers->set('Cache-Control', 'private, must-revalidate');
        $response->isNotModified($request->http);

        return $response;
    }

    /**
     * `?page` (>= 1) and `?per_page` (1-200, default 50). Out-of-range values
     * are clamped rather than rejected.
     *
     * @return array{int, int}
     */
    protected function pagination(Request $request): array
    {
        $page = max(1, (int) $request->query('page', '1'));
        $perPage = (int) $request->query('per_page', '50');
        $perPage = max(1, min(200, $perPage === 0 ? 50 : $perPage));

        return [$page, $perPage];
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }

    protected function guardBackstage(): void
    {
        if (!$this->backstage->enabled()) {
            throw new NotFoundHttpException();
        }
    }
}
