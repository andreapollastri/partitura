<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Carbon\Carbon;
use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\BoardViewService;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardExportService;
use Partitura\Service\DashboardService;
use Partitura\Service\DecisionService;
use Partitura\Service\EconomicsService;
use Partitura\Service\FunctionalSummaryWriter;
use Partitura\Service\GitGraphService;
use Partitura\Service\MockupPackageService;
use Partitura\Service\MockupService;
use Partitura\Service\NextStepService;
use Partitura\Service\PrdService;
use Partitura\Service\SpecService;
use Partitura\Service\VersionService;
use Partitura\Support\SpecCode;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DashboardController
{
    use ScopesVersions;

    public function __construct(
        protected ConfigService $config,
        protected DashboardService $dashboard,
        protected SpecService $specs,
        protected EconomicsService $economics,
        protected FunctionalSummaryWriter $summary,
        protected PrdService $prd,
        protected MockupPackageService $mockupPackage,
        protected MockupService $mockups,
        protected DecisionService $decisions,
        protected DashboardExportService $exports,
        protected BoardViewService $views,
        protected VersionService $versions,
        protected NextStepService $next,
    ) {
    }

    public function index(Request $request): View
    {
        $this->guard();

        $board = $this->dashboard->board();
        $flat = [];

        foreach ($board['columns'] as $specs) {
            foreach ($specs as $spec) {
                $flat[] = $spec;
            }
        }

        $view = $this->views->resolve($this->scopedQuery($request, $this->versions), $flat);

        foreach ($board['columns'] as $status => $specs) {
            $board['columns'][$status] = array_values(array_filter(
                array_map(fn (array $spec): array => $this->views->annotate($spec, $view), $specs),
                fn (array $spec): bool => $this->views->matches((string) ($spec['code'] ?? ''), $view)
            ));
        }

        $board['backlog_total'] = (int) ($board['metrics']['total'] ?? 0);

        // Scoped to some versions, the figures above the board are theirs.
        if ($view['selected'] !== []) {
            $board['metrics'] = $this->scopedMetrics($board);
        }

        $columns = $view['group'] === 'status' ? null : $this->views->columns($board['columns'], $view);

        if ($view['filtered'] && is_array($columns)) {
            $columns = array_values(array_filter($columns, static fn (array $column): bool => $column['items'] !== []));
        }

        $board['view'] = $view;
        $board['viewColumns'] = $columns;
        $board['scope'] = ['versions' => $view['versions'], 'selected' => $view['selected']];

        // Beside the board, not instead of it: whatever keeps it from being
        // worked out leaves the page as it was.
        $board['next'] = $board['backlog_total'] > 0 ? $this->nextStep() : null;

        return View::make('dashboard/index', $board);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function nextStep(): ?array
    {
        try {
            return $this->next->where();
        } catch (\Throwable) {
            return null;
        }
    }

    public function boardDownload(Request $request): Response
    {
        $this->guard();

        return $this->markdown($this->exports->board($this->scopedQuery($request, $this->versions)), $this->exports->boardFilename());
    }

    /**
     * Total, done, completion, and work in progress of the specs left on
     * the board.
     *
     * @param array<string, mixed> $board
     *
     * @return array<string, mixed>
     */
    protected function scopedMetrics(array $board): array
    {
        $done = strtoupper((string) ($board['workflow']['done'] ?? $this->config->status('done')));
        $wip = array_map('strtoupper', is_array($board['workflow']['wip'] ?? null) ? $board['workflow']['wip'] : []);
        $metrics = $board['metrics'];
        $metrics['total'] = 0;
        $metrics['done'] = 0;
        $metrics['wip'] = 0;

        foreach ($board['columns'] as $status => $specs) {
            $metrics['total'] += count($specs);
            $metrics['done'] += strtoupper((string) $status) === $done ? count($specs) : 0;
            $metrics['wip'] += in_array(strtoupper((string) $status), $wip, true) ? count($specs) : 0;
        }

        $metrics['completion_rate'] = $metrics['total'] > 0 ? round($metrics['done'] / $metrics['total'] * 100, 1) : 0;

        return $metrics;
    }

    /**
     * Epics, their stories, and the tasks of each, with the story points.
     */
    public function epicsDownload(Request $request): Response
    {
        $this->guard();

        return $this->markdown($this->exports->epics($this->scopedQuery($request, $this->versions)), $this->exports->epicsFilename());
    }

    public function prd(): View
    {
        $this->guard();

        $prd = $this->dashboard->prd();

        return View::make('dashboard/prd', [
            'prd' => $prd,
            'decisions' => $this->dashboard->decisions(),
            'summaryLabel' => is_array($prd) ? $this->summary->label((string) $prd['content']) : null,
        ]);
    }

    public function prdDownload(): Response
    {
        $this->guard();

        $content = $this->exports->prd();

        if ($content === null) {
            throw new NotFoundHttpException();
        }

        return $this->markdown($content, $this->exports->prdFilename());
    }

    public function functionalSummary(): Response
    {
        $this->guard();

        $content = $this->prd->read();

        if ($content === null || trim($content) === '') {
            throw new NotFoundHttpException();
        }

        return new Response($this->summary->render($content), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->summary->filename($content).'"',
        ]);
    }

    public function settings(): View
    {
        $this->guard();

        return View::make('dashboard/settings', $this->dashboard->settings());
    }

    public function inception(): View
    {
        $this->guard();

        return View::make('dashboard/inception', $this->dashboard->inception());
    }

    public function docs(): View
    {
        $this->guard();

        return View::make('dashboard/docs', $this->dashboard->docs());
    }

    public function skills(): View
    {
        $this->guard();

        return View::make('dashboard/skills', $this->dashboard->skills());
    }

    public function skill(Request $request, string $name): View
    {
        $this->guard();

        $skill = $this->dashboard->skill($name, $this->from($request));

        if ($skill === null) {
            throw new NotFoundHttpException();
        }

        return View::make('dashboard/skill', ['skill' => $skill]);
    }

    public function skillDownload(Request $request, string $name): Response
    {
        $this->guard();

        $skill = $this->dashboard->skill($name, $this->from($request));

        if ($skill === null) {
            throw new NotFoundHttpException();
        }

        return $this->markdown($skill['content'], $skill['folder'].'-SKILL.md');
    }

    public function guideline(string $id): View
    {
        $this->guard();

        $guideline = $this->dashboard->guideline($id);

        if ($guideline === null) {
            throw new NotFoundHttpException();
        }

        return View::make('dashboard/guideline', ['guideline' => $guideline]);
    }

    /**
     * Which skill is meant, among the ones that carry one name.
     */
    protected function from(Request $request): ?string
    {
        $from = $request->query('from');

        return is_string($from) && $from !== '' ? $from : null;
    }

    public function usage(): View
    {
        $this->guard();

        return View::make('dashboard/usage', $this->dashboard->usage());
    }

    public function plan(Request $request): View
    {
        $this->guard();

        $plan = $this->dashboard->plan((string) $request->query('estimates', 'traditional'));
        $specs = $this->specs->allSpecs();
        $view = $this->views->resolve($this->scopedQuery($request, $this->versions), $specs, 'epic');
        $annotated = array_values(array_filter(
            array_map(fn (array $spec): array => $this->views->annotate($spec, $view), $specs),
            fn (array $spec): bool => $this->views->matches((string) ($spec['code'] ?? ''), $view)
        ));
        $bands = $view['group'] === 'epic' ? [] : $this->views->columns(['ALL' => $annotated], $view);

        if ($view['filtered']) {
            $bands = array_values(array_filter($bands, static fn (array $column): bool => $column['items'] !== []));
            $kept = [];

            foreach ($annotated as $spec) {
                $kept[strtoupper((string) ($spec['code'] ?? ''))] = true;
            }

            if (is_array($plan['gantt']['bars'] ?? null)) {
                $plan['gantt']['bars'] = array_values(array_filter(
                    $plan['gantt']['bars'],
                    static function (array $bar) use ($kept): bool {
                        if (($bar['type'] ?? '') === 'epic') {
                            foreach ((array) ($bar['spec_codes'] ?? []) as $code) {
                                if (isset($kept[strtoupper((string) $code)])) {
                                    return true;
                                }
                            }

                            return false;
                        }

                        $spec = strtoupper((string) strtok((string) ($bar['id'] ?? ''), '·'));

                        return $spec !== '' && isset($kept[$spec]);
                    }
                ));
            }
        }

        // A milestone tied to a version out of scope is not this plan's.
        $versionsInScope = array_values(array_diff($view['selected'], [VersionService::NONE]));

        if ($view['selected'] !== [] && is_array($plan['gantt']['milestones'] ?? null)) {
            $plan['gantt']['milestones'] = array_values(array_filter(
                $plan['gantt']['milestones'],
                static fn (array $milestone): bool => trim((string) ($milestone['release'] ?? '')) === ''
                    || in_array(ltrim((string) $milestone['release'], 'vV'), $versionsInScope, true)
            ));
        }

        $plan['view'] = $view;
        $plan['bands'] = $bands;
        $plan['scope'] = ['versions' => $view['versions'], 'selected' => $view['selected']];

        return View::make('dashboard/plan', $plan);
    }

    /**
     * Epics, stories, tasks, milestones, and the forecast, as Markdown.
     */
    public function planDownload(): Response
    {
        $this->guard();

        return $this->markdown($this->exports->plan(), $this->exports->planFilename());
    }

    public function economics(Request $request): View
    {
        $this->guard();

        return View::make('dashboard/economics', $this->dashboard->economics($this->pricingOverrides($request)));
    }

    /**
     * Everything the pricing tool recomputes, rendered on its own so a changed
     * dropdown swaps the panel instead of reloading the page.
     */
    public function economicsPanel(Request $request): View
    {
        $this->guard();

        return View::make('dashboard/partials/economics-panel', $this->dashboard->economics($this->pricingOverrides($request)));
    }

    public function economicsReport(Request $request): Response
    {
        $this->guard();

        return new Response($this->economics->reportMarkdown($this->pricingOverrides($request)), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mate-partitura-economics.md"',
        ]);
    }

    public function economicsQuote(Request $request): Response
    {
        $this->guard();

        return new Response($this->economics->quoteMarkdown($this->pricingOverrides($request)), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->economics->quoteFilename().'"',
        ]);
    }

    /**
     * Query-string what-ifs for the Economics pricing tool. The service keeps
     * only the keys it knows and refuses anything outside their range, so an
     * edited URL can move the simulation and nothing else.
     *
     * @return array<string, mixed>
     */
    protected function pricingOverrides(Request $request): array
    {
        return $this->economics->normalizeOverrides($request->query());
    }

    public function security(Request $request): View
    {
        $this->guard();

        return View::make('dashboard/security', $this->dashboard->security($request->boolean('refresh')));
    }

    public function securityReport(): Response
    {
        $this->guard();

        $report = $this->dashboard->securityReport();

        if ($report === null) {
            throw new NotFoundHttpException();
        }

        return $this->markdown($report, 'security-report-'.Carbon::now()->format('Y-m-d').'.md');
    }

    public function securityRegister(): Response
    {
        $this->guard();

        $register = $this->dashboard->securityRegister();

        if ($register === null) {
            throw new NotFoundHttpException();
        }

        return $this->markdown($register['content'], $register['filename']);
    }

    public function chooseSecurityRepository(Request $request): Redirect
    {
        $this->guard();

        $provider = $this->config->securityProvider();

        if ($provider === '') {
            throw new NotFoundHttpException();
        }

        $chosen = trim($request->string('repository'));

        if (preg_match($provider === 'aikido' ? '/^[1-9]\d*\z/' : '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $chosen) !== 1) {
            return Redirect::back()->withErrors(['repository' => 'Choose one of the repositories of the list.']);
        }

        try {
            $repository = $this->dashboard->chooseSecurityRepository($chosen);
        } catch (\Throwable $e) {
            return Redirect::route('partitura.dashboard.security')
                ->with('partitura_error', $e->getMessage());
        }

        return Redirect::route('partitura.dashboard.security', ['refresh' => 1])
            ->with('partitura_success', 'This project is “'.$repository['name'].'” in '.($provider === 'hackly' ? 'Hackly' : 'Aikido').'. The choice is in .partitura/'.$provider.'.yaml: commit it.');
    }

    public function errors(Request $request): View
    {
        $this->guard();

        return View::make('dashboard/errors', $this->dashboard->errors($request->boolean('refresh')));
    }

    public function errorsReport(): Response
    {
        $this->guard();

        $report = $this->dashboard->errorsReport();

        if ($report === null) {
            throw new NotFoundHttpException();
        }

        return $this->markdown($report, $this->dashboard->errorsReportFilename());
    }

    public function design(): View
    {
        $this->guard();

        return View::make('dashboard/design', $this->dashboard->design());
    }

    public function designPresentation(): Response
    {
        $this->guard();

        return new Response($this->mockupPackage->presentationHtml(false), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    public function chooseMockupStyle(Request $request, string $code): Redirect
    {
        $this->guard();

        if (!SpecCode::isValid($code)) {
            throw new NotFoundHttpException();
        }

        $style = $request->string('style');

        if (preg_match('/^[a-z0-9][a-z0-9-]{0,40}\z/', $style) !== 1) {
            return Redirect::back()->withErrors(['style' => 'Choose one of the styles of the mockup.']);
        }

        try {
            $manifest = $this->mockups->chooseStyle($code, $style);
        } catch (\InvalidArgumentException $e) {
            return Redirect::route('partitura.dashboard.design')
                ->with('partitura_error', $e->getMessage());
        }

        $label = $style;

        foreach ($manifest['styles'] as $row) {
            if (($row['id'] ?? '') === $style) {
                $label = (string) ($row['label'] ?? $label);
                break;
            }
        }

        if ($this->config->decisionLogEnabled()) {
            $this->decisions->log([
                'topic' => 'mockup style',
                'value' => $style,
                'label' => 'Mockup style for '.$code,
                'rationale' => $label,
                'source' => 'askquestion',
                'skill' => 'mate-partitura-design',
                'spec' => $code,
            ]);
        }

        return Redirect::route('partitura.dashboard.design')
            ->with('partitura_success', 'Style “'.$label.'” is now the direction for '.$code.'.');
    }

    public function designPackage(): Response
    {
        $this->guard();

        $path = $this->mockupPackage->writeZip();
        $contents = (string) file_get_contents($path);
        $filename = $this->mockupPackage->downloadFilename();

        if (is_file($path)) {
            unlink($path);
        }

        return new Response($contents, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function git(Request $request): View
    {
        $this->guard();

        $author = $request->query('author', '');
        $author = is_string($author) ? trim($author) : '';
        $commits = $request->query('commits');

        return View::make('dashboard/git', $this->dashboard->git(
            $author !== '' ? $author : null,
            is_numeric($commits) ? (int) $commits : GitGraphService::DEFAULT_LIMIT
        ));
    }

    public function usageReport(): Response
    {
        $this->guard();

        $data = $this->dashboard->usage();

        return new Response((string) ($data['report_markdown'] ?? ''), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="partitura-usage-report.md"',
        ]);
    }

    public function spec(string $code): View
    {
        $this->guard();

        if (!SpecCode::isValid($code)) {
            throw new NotFoundHttpException();
        }

        $data = $this->dashboard->spec($code);

        if ($data === null) {
            throw new NotFoundHttpException();
        }

        // The version the story targets, and how far that version is.
        $data['version'] = null;

        if ($this->versions->enabled()) {
            $target = $this->versions->assignments()[(string) ($data['spec']['code'] ?? $code)] ?? null;

            foreach ($target !== null ? $this->versions->rows(null, false) : [] as $row) {
                if ($row['version'] === $target) {
                    $data['version'] = $row;
                }
            }
        }

        return View::make('dashboard/spec', $data);
    }

    public function specDownload(string $code): Response
    {
        $this->guard();

        if (!SpecCode::isValid($code)) {
            throw new NotFoundHttpException();
        }

        $content = $this->exports->spec($code);

        if ($content === null) {
            throw new NotFoundHttpException();
        }

        return $this->markdown($content, $this->exports->specFilename($code));
    }

    protected function markdown(string $content, string $filename): Response
    {
        return new Response($content, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
