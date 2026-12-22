<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Carbon\Carbon;
use Partitura\Http\Redirect;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\CheckpointService;
use Partitura\Service\ConfigService;
use Partitura\Service\ProjectStackService;
use Partitura\Service\SbomService;
use Partitura\Service\VendorAuditService;
use Partitura\Support\App;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pages about what the project is made of: About (the stack and its
 * support windows), SBOM (every dependency, its license, and its known
 * vulnerabilities), and the static security scan under Security.
 */
class StackController
{
    public function __construct(
        protected ConfigService $config,
        protected ProjectStackService $stack,
        protected SbomService $sbom,
        protected VendorAuditService $audit,
        protected CheckpointService $checkpoint,
    ) {
    }

    public function about(): View
    {
        $this->guard();

        $facts = $this->stack->facts();
        $secrets = App::get(DashboardSession::class)->canSeeSecrets();

        // Where the database lives is the environment of the server: an
        // admin's to see, not a developer's.
        if (!$secrets && is_array($facts['database'] ?? null)) {
            $facts['database']['host'] = null;
            $facts['database']['port'] = null;
            $facts['database']['database'] = null;
        }

        return View::make('dashboard/about', [
            'facts' => $facts,
            'secrets_visible' => $secrets,
        ]);
    }

    public function sbom(): View
    {
        $this->guard();

        $inventory = $this->sbom->inventory();
        $audit = $this->audit->latest();

        return View::make('dashboard/sbom', [
            'inventory' => $inventory,
            'audit' => $audit,
            'gate' => $audit !== null ? $this->audit->gate($audit) : null,
            'vulnerable' => $this->vulnerableIndex($audit),
        ]);
    }

    public function sbomMarkdown(): Response
    {
        $this->guard();

        return new Response($this->sbom->markdown($this->audit->latest()), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->sbom->markdownFilename().'"',
        ]);
    }

    public function sbomCyclonedx(): Response
    {
        $this->guard();

        return new Response((string) json_encode($this->sbom->cyclonedx($this->audit->latest()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/vnd.cyclonedx+json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->sbom->cyclonedxFilename().'"',
        ]);
    }

    public function vendorAuditReport(): Response
    {
        $this->guard();

        $audit = $this->audit->latest();

        if ($audit === null) {
            throw new NotFoundHttpException();
        }

        return new Response($this->audit->report($audit), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="vendor-audit-'.Carbon::now()->format('Y-m-d').'.md"',
        ]);
    }

    /**
     * Ask OSV.dev now. The names and versions of the packages leave the
     * machine; nothing else does.
     */
    public function runVendorAudit(): Redirect
    {
        $this->guard();
        @set_time_limit(180);

        try {
            $summary = $this->audit->check();
        } catch (\RuntimeException $e) {
            return Redirect::route('partitura.dashboard.sbom')
                ->with('partitura_error', $e->getMessage());
        }

        $open = $summary['open'];

        return Redirect::route('partitura.dashboard.sbom')
            ->with('partitura_success', $open === 0
                ? 'Checked '.$summary['components'].' packages against OSV.dev: no known vulnerability.'
                : 'Checked '.$summary['components'].' packages against OSV.dev: '.$open.' open '.($open === 1 ? 'advisory' : 'advisories').'. Fix them with /mate-partitura-vendor-check.');
    }

    public function checkpoint(): View
    {
        $this->guard();

        return View::make('dashboard/security-checkpoint', [
            'installed' => $this->checkpoint->installed(),
            'version' => $this->checkpoint->version(),
            'scan' => $this->checkpoint->latest(),
            'enforced' => $this->config->securityScanEnabled(),
            'missing' => $this->checkpoint->missing(),
            'catalogue' => $this->checkpoint::catalogue(),
        ]);
    }

    public function runCheckpoint(): Redirect
    {
        $this->guard();
        @set_time_limit(300);

        try {
            $summary = $this->checkpoint->scan();
        } catch (\RuntimeException $e) {
            return Redirect::route('partitura.dashboard.security.checkpoint')
                ->with('partitura_error', $e->getMessage());
        }

        return Redirect::route('partitura.dashboard.security.checkpoint')
            ->with('partitura_success', 'The scan ran '.$summary['total'].' checks: '.$summary['counts']['pass'].' passed, '.$summary['counts']['warn'].($summary['counts']['warn'] === 1 ? ' warning, ' : ' warnings, ').$summary['counts']['fail'].' failed.');
    }

    public function checkpointReport(): Response
    {
        $this->guard();

        $scan = $this->checkpoint->latest();

        if ($scan === null) {
            throw new NotFoundHttpException();
        }

        return new Response($this->checkpoint->report($scan), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="security-scan-'.Carbon::now()->format('Y-m-d').'.md"',
        ]);
    }

    /**
     * Advisory ids by component, for the inventory table.
     *
     * @param array<string, mixed>|null $audit
     *
     * @return array<string, array{ids: list<string>, severity: string, open: int}>
     */
    protected function vulnerableIndex(?array $audit): array
    {
        $index = [];
        $rank = array_flip(VendorAuditService::SEVERITIES);

        foreach ($audit['findings'] ?? [] as $finding) {
            $key = $finding['ecosystem'].'|'.strtolower($finding['package']).'|'.$finding['version'];
            $index[$key] ??= ['ids' => [], 'severity' => 'unknown', 'open' => 0];
            $index[$key]['ids'][] = $finding['id'];
            $index[$key]['open'] += $finding['state'] !== 'waived' ? 1 : 0;

            if (($rank[$finding['severity']] ?? 9) < ($rank[$index[$key]['severity']] ?? 9)) {
                $index[$key]['severity'] = $finding['severity'];
            }
        }

        return $index;
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
