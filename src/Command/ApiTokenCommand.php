<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * The token of the Partitura JSON API, from the shell. It is shown once,
 * when made: only its hash is kept, in `.partitura/auth.yaml`.
 */
#[AsCommand(name: 'partitura:api-token', description: 'Show, generate, rotate, or revoke the token of the /partitura/api JSON API (hashed in .partitura/auth.yaml)')]
class ApiTokenCommand extends PartituraCommand
{
    public function __construct(
        private readonly DashboardAuthService $auth,
        private readonly ConfigService $config,
        private readonly AuthAuditService $audit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'show · generate · rotate · revoke', 'show')
        ;
    }

    protected function handle(): int
    {
        $action = strtolower(trim((string) $this->argument('action')));

        return match ($action) {
            'show', 'status' => $this->success('api_token', ['action' => 'show'] + $this->state($this->auth, $this->config)),
            'generate', 'rotate', 'create', 'new' => $this->generate($this->auth, $this->config, $this->audit, $action),
            'revoke', 'delete', 'remove' => $this->revoke($this->auth, $this->config, $this->audit),
            default => $this->failure(
                'E_INVALID_INPUT',
                "Unknown action: {$action}.",
                $this->exitForCode('E_INVALID_INPUT'),
                'Use one of: show, generate, rotate, revoke.'
            ),
        };
    }

    protected function generate(DashboardAuthService $auth, ConfigService $config, AuthAuditService $audit, string $action): int
    {
        $had = $auth->apiToken() !== null;
        $token = $auth->issueApiToken('cli');
        $audit->record($had ? 'token.rotated' : 'token.generated', ['actor' => 'cli']);

        return $this->success('api_token', [
            'action' => $had ? 'rotate' : 'generate',
            'token' => $token,
            'hint' => 'Copy the token now: it is not shown again, only its hash is kept. Send it as "Authorization: Bearer <token>" or in the X-Partitura-Token header.'
                .($had ? ' The token there was no longer works.' : ''),
        ] + $this->state($auth, $config));
    }

    protected function revoke(DashboardAuthService $auth, ConfigService $config, AuthAuditService $audit): int
    {
        if (!$auth->revokeApiToken()) {
            return $this->failure('E_NOT_FOUND', 'There is no API token to revoke.', $this->exitForCode('E_NOT_FOUND'));
        }

        $audit->record('token.revoked', ['actor' => 'cli']);

        return $this->success('api_token', ['action' => 'revoke'] + $this->state($auth, $config));
    }

    /**
     * @return array<string, mixed>
     */
    protected function state(DashboardAuthService $auth, ConfigService $config): array
    {
        $token = $auth->apiToken();
        $env = (string) App::option('api.token', '') !== '';

        return [
            'configured' => $token !== null || $env,
            'file_token' => $token,
            'env_token' => $env,
            'path' => $config->relativePath($auth->path()),
            'api_auth' => $config->apiAuthEnabled() ? 'YES' : 'NO',
        ];
    }
}
