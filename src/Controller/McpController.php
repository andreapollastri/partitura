<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Service\Mcp\McpCatalog;
use Partitura\Service\Mcp\McpProbe;
use Partitura\Service\Mcp\McpServerService;
use Partitura\Support\App;
use Partitura\View\View;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * MCP servers: Partitura's own — over stdio here, over HTTP for agents
 * elsewhere — and the servers every agent of the project reads from its
 * own file. Builders see the page; admins add, remove, and check servers,
 * because a server is a command that runs on every developer's machine.
 */
class McpController
{
    public function __construct(
        protected ConfigService $config,
        protected McpServerService $mcp,
        protected McpProbe $probe,
        protected DashboardSession $session,
        protected DashboardAuthService $users,
        protected AuthAuditService $audit,
    ) {
    }

    public function index(): View
    {
        $this->guard();

        $servers = $this->mcp->servers();
        $agents = $this->mcp->agents();
        $installed = [];

        foreach ($servers as $server) {
            if ($server['kind'] !== null) {
                $installed[$server['kind']] = $server['name'];
            }
        }

        $http = filter_var(App::option('mcp.http', true), FILTER_VALIDATE_BOOL) && App::hasRoute('partitura.api.mcp');
        $tokenConfigured = (string) App::option('api.token', '') !== '' || $this->users->apiToken() !== null;

        return View::make('dashboard/mcp', [
            'servers' => $servers,
            'agents' => $agents,
            'all_agents' => McpServerService::AGENTS,
            'catalog' => McpCatalog::entries(),
            'installed' => $installed,
            'partitura' => $this->mcp->partituraDefinition(),
            'http' => $http ? App::url('partitura.api.mcp') : null,
            'token' => $this->users->apiToken(),
            'token_configured' => $tokenConfigured,
            'open' => $this->session->policy()->isOpen(),
            'can_write' => $this->session->isAdmin(),
            'check' => App::session()->get('partitura_mcp_check'),
        ]);
    }

    public function store(Request $request): Redirect
    {
        $this->guardWrite();

        $preset = (string) $request->input('preset', '');
        $agents = array_values(array_filter((array) $request->input('agents', []), 'is_string'));

        if ($preset === 'partitura') {
            $definition = $this->mcp->partituraDefinition();
            $name = 'partitura';
        } elseif ($preset !== '') {
            $definition = McpCatalog::definition($preset);
            $name = $preset;

            if ($definition === null) {
                throw new NotFoundHttpException();
            }
        } else {
            $name = (string) $request->input('name', '');
            $definition = [
                'transport' => (string) $request->input('transport', 'stdio'),
                'command' => (string) $request->input('command', ''),
                'args' => preg_split('/\R/', trim((string) $request->input('args', ''))) ?: [],
                'url' => (string) $request->input('url', ''),
                'env' => (string) $request->input('env', ''),
                'headers' => (string) $request->input('headers', ''),
            ];
        }

        try {
            $written = $this->mcp->add($name, $definition, $agents);
        } catch (\InvalidArgumentException $exception) {
            return Redirect::route('partitura.dashboard.mcp')
                ->with('partitura_error', 'The server was not added.')
                ->with('partitura_details', [$exception->getMessage()])
                ->withInput();
        }

        $this->audit->record('mcp.added', ['server' => $name, 'agents' => $written, 'actor' => $this->session->name() ?? 'dashboard']);

        $labels = array_map(static fn (string $agent): string => McpServerService::AGENTS[$agent]['label'], $written);

        return Redirect::route('partitura.dashboard.mcp')
            ->with('partitura_success', "“{$name}” is in ".implode(', ', $labels).'. Reload the MCP servers of the agent to pick it up.');
    }

    public function destroy(string $server): Redirect
    {
        $this->guardWrite();

        try {
            $removed = $this->mcp->remove($server);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException();
        }

        if ($removed === []) {
            throw new NotFoundHttpException();
        }

        $this->audit->record('mcp.removed', ['server' => $server, 'agents' => $removed, 'actor' => $this->session->name() ?? 'dashboard']);

        return Redirect::route('partitura.dashboard.mcp')->with('partitura_success', "“{$server}” is removed from every agent of the project.");
    }

    /**
     * Ask a remote server whether it answers. Admins only: the request
     * leaves this server for an address someone typed.
     */
    public function check(string $server): Redirect
    {
        $this->guardWrite();

        $found = null;

        foreach ($this->mcp->servers(false) as $candidate) {
            if ($candidate['name'] === $server) {
                $found = $candidate;
                break;
            }
        }

        if ($found === null || $found['url'] === null) {
            throw new NotFoundHttpException();
        }

        $result = $this->probe->probe($found['url'], $found['headers']);

        return Redirect::to(App::url('partitura.dashboard.mcp').'#server-'.$server)
            ->with('partitura_mcp_check', ['name' => $server] + $result);
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }

    protected function guardWrite(): void
    {
        $this->guard();

        if (!$this->session->isAdmin()) {
            throw new AccessDeniedHttpException('Only an admin changes the MCP servers of the project.');
        }
    }
}
