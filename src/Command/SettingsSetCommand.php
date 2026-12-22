<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:settings-set', description: 'Persist Partitura project settings into .partitura/config.yaml')]
class SettingsSetCommand extends PartituraCommand
{
    protected bool $refreshesEconomics = true;

    public function __construct(
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('effort', null, InputOption::VALUE_OPTIONAL, 'Effort mode: ECO, STANDARD, or MAX')
            ->addOption('backlog', null, InputOption::VALUE_OPTIONAL, 'Backlog granularity: LEAN, STANDARD, or GRANULAR')
            ->addOption('git-mode', null, InputOption::VALUE_OPTIONAL, 'Git mode: NO_GITFLOW, GITFLOW, or GITFLOW_PUSH')
            ->addOption('testing', null, InputOption::VALUE_OPTIONAL, 'Testing mode: MINIMAL, NORMAL, or BEST')
            ->addOption('account', null, InputOption::VALUE_OPTIONAL, 'Account mode: NONE, FREELANCE, or COMPANY (unlocks /partitura/economics)')
            ->addOption('quality-scope', null, InputOption::VALUE_OPTIONAL, 'What partitura:quality checks: ALL (default) or CHANGED (the files the branch changed — for a codebase never formatted)')
            ->addOption('auto-approve', null, InputOption::VALUE_OPTIONAL, 'Auto-approve after implement: YES or NO')
            ->addOption('lucille', null, InputOption::VALUE_OPTIONAL, 'Lucille usage tracking: YES (default) or NO to exclude explicitly')
            ->addOption('decision-log', null, InputOption::VALUE_OPTIONAL, 'Decision journal + regression guard: YES (default) or NO')
            ->addOption('code-history', null, InputOption::VALUE_OPTIONAL, 'Per spec/task code change history: YES or NO (default NO)')
            ->addOption('traceability-comments', null, InputOption::VALUE_OPTIONAL, 'Spec/task and technical-documentation PHPDoc on methods: YES (default) or NO')
            ->addOption('release-mode', null, InputOption::VALUE_OPTIONAL, 'Semver release ledger + Gitflow release branches: YES or NO (default NO)')
            ->addOption('project-docs', null, InputOption::VALUE_OPTIONAL, 'Living project handbook in .partitura/docs/handbook/: YES or NO (default NO)')
            ->addOption('prior-art', null, InputOption::VALUE_OPTIONAL, 'Prior-art search for existing open-source / packaged solutions at inception: YES (default) or NO')
            ->addOption('hooks', null, InputOption::VALUE_OPTIONAL, 'Workflow hooks from .partitura/hooks.yaml on the transitions of the loop: YES or NO (default NO)')
            ->addOption('sprints', null, InputOption::VALUE_OPTIONAL, 'Split the Board, the Plan, and planning into two-week sprints: YES or NO (default NO)')
            ->addOption('public-roadmap', null, InputOption::VALUE_OPTIONAL, 'Publish a public product roadmap at a secret link: YES or NO (default NO)')
            ->addOption('api-auth', null, InputOption::VALUE_OPTIONAL, 'Require the API token on /partitura/api/* in dev too: YES or NO (default NO; outside dev and test the token is always required)')
            ->addOption('security-scan', null, InputOption::VALUE_OPTIONAL, 'Run the taint analysis of Psalm in /mate-partitura-review + pre-ship: YES or NO (default NO)')
            ->addOption('security', null, InputOption::VALUE_OPTIONAL, 'Read the security findings of this repository from a scanner: YES or NO (default NO)')
            ->addOption('security-provider', null, InputOption::VALUE_OPTIONAL, 'The scanner: aikido or hackly (naming one turns the findings on)')
            ->addOption('aikido', null, InputOption::VALUE_OPTIONAL, 'Read the findings of Aikido: YES or NO — the same as --security=YES --security-provider=aikido')
            ->addOption('errors', null, InputOption::VALUE_OPTIONAL, 'Read the errors of production from the tracker of --errors-provider: YES or NO (default NO)')
            ->addOption('errors-provider', null, InputOption::VALUE_OPTIONAL, 'The tracker the errors are read from: boogle, sentry, bugsnag, flare, datadog, rollbar, honeybadger, or cloudwatch')
            ->addOption('boogle', null, InputOption::VALUE_OPTIONAL, 'The name --errors had when Boogle was the only tracker: YES is --errors=YES --errors-provider=boogle')
            ->addOption('github', null, InputOption::VALUE_OPTIONAL, 'GitHub remote via gh CLI: YES or NO (default NO)')
            ->addOption('gitlab', null, InputOption::VALUE_OPTIONAL, 'GitLab remote via glab CLI: YES or NO (default NO)')
            ->addOption('bitbucket', null, InputOption::VALUE_OPTIONAL, 'Bitbucket Cloud remote via API tokens: YES or NO (default NO)')
            ->addOption('azure', null, InputOption::VALUE_OPTIONAL, 'Azure DevOps remote via az CLI / PAT: YES or NO (default NO)')
            ->addOption('notifications', null, InputOption::VALUE_OPTIONAL, 'Master chat notifications switch: YES or NO (default NO)')
            ->addOption('notify-slack', null, InputOption::VALUE_OPTIONAL, 'Slack notifications: YES or NO (default NO)')
            ->addOption('notify-discord', null, InputOption::VALUE_OPTIONAL, 'Discord notifications: YES or NO (default NO)')
            ->addOption('notify-telegram', null, InputOption::VALUE_OPTIONAL, 'Telegram notifications: YES or NO (default NO)')
        ;
    }

    protected function handle(): int
    {
        $partial = [];

        $effort = $this->normalizeOption('effort');
        if ($effort !== null) {
            if (!in_array($effort, $this->config->allowedEfforts(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --effort value: {$effort}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedEfforts()).'.'
                );
            }
            $partial['effort'] = $effort;
        }

        $backlog = $this->normalizeOption('backlog');
        if ($backlog !== null) {
            if (!in_array($backlog, $this->config->allowedBacklogModes(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --backlog value: {$backlog}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedBacklogModes()).'.'
                );
            }
            $partial['backlog'] = $backlog;
        }

        $gitMode = $this->normalizeOption('git-mode');
        if ($gitMode !== null) {
            if (!in_array($gitMode, $this->config->allowedGitModes(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --git-mode value: {$gitMode}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedGitModes()).'.'
                );
            }
            $partial['git_mode'] = $gitMode;
        }

        $testing = $this->normalizeOption('testing');
        if ($testing !== null) {
            if (!in_array($testing, $this->config->allowedTestingModes(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --testing value: {$testing}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedTestingModes()).'.'
                );
            }
            $partial['testing'] = $testing;
        }

        $qualityScope = $this->normalizeOption('quality-scope');
        if ($qualityScope !== null) {
            if (!in_array($qualityScope, $this->config->allowedQualityScopes(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --quality-scope value: {$qualityScope}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedQualityScopes()).'.'
                );
            }
            $partial['quality_scope'] = $qualityScope;
        }

        $account = $this->normalizeOption('account');
        if ($account !== null) {
            $known = array_merge($this->config->allowedAccountModes(), [
                'OFF', 'NO', 'FALSE', 'DISABLED', '0',
                'SOLE', 'SOLE_TRADER', 'PIVA', 'PARTITA_IVA', 'IVA', 'FORFETTARIO', 'INDIPENDENTE',
                'SRL', 'SRLS', 'SPA', 'LTD', 'GMBH', 'LLC', 'SOCIETA', 'CORPORATE',
            ]);

            if (!in_array($account, $known, true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --account value: {$account}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedAccountModes()).'.'
                );
            }

            $partial['account'] = $this->config->normalizeAccount($account);
        }

        foreach ([
            'auto-approve' => ['auto_approve', $this->config->allowedAutoApproveModes()],
            'lucille' => ['lucille', $this->config->allowedLucilleModes()],
            'decision-log' => ['decision_log', $this->config->allowedDecisionLogModes()],
            'code-history' => ['code_history', $this->config->allowedCodeHistoryModes()],
            'traceability-comments' => ['traceability_comments', $this->config->allowedTraceabilityCommentsModes()],
            'release-mode' => ['release_mode', $this->config->allowedReleaseModeModes()],
            'project-docs' => ['project_docs', $this->config->allowedProjectDocsModes()],
            'prior-art' => ['prior_art', $this->config->allowedPriorArtModes()],
            'hooks' => ['hooks', $this->config->allowedHooksModes()],
            'sprints' => ['sprints', $this->config->allowedSprintsModes()],
            'public-roadmap' => ['public_roadmap', $this->config->allowedPublicRoadmapModes()],
            'api-auth' => ['api_auth', $this->config->allowedApiAuthModes()],
            'security-scan' => ['security_scan', $this->config->allowedSecurityScanModes()],
            'aikido' => ['aikido', $this->config->allowedAikidoModes()],
            'security' => ['security', $this->config->allowedSecurityModes()],
            'errors' => ['errors', $this->config->allowedErrorsModes()],
            'boogle' => ['boogle', $this->config->allowedBoogleModes()],
            'github' => ['github', $this->config->allowedGithubModes()],
            'gitlab' => ['gitlab', $this->config->allowedGitlabModes()],
            'bitbucket' => ['bitbucket', $this->config->allowedBitbucketModes()],
            'azure' => ['azure', $this->config->allowedAzureModes()],
            'notifications' => ['notifications', $this->config->allowedNotificationsModes()],
            'notify-slack' => ['notify_slack', $this->config->allowedNotifyChannelModes()],
            'notify-discord' => ['notify_discord', $this->config->allowedNotifyChannelModes()],
            'notify-telegram' => ['notify_telegram', $this->config->allowedNotifyChannelModes()],
        ] as $option => [$key, $allowed]) {
            $value = $this->normalizeOption($option);
            if ($value === null) {
                continue;
            }

            if (!in_array($value, $allowed, true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --{$option} value: {$value}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $allowed).'.'
                );
            }

            $partial[$key] = $value;
        }

        $securityProvider = $this->normalizeOption('security-provider');
        if ($securityProvider !== null) {
            $securityProvider = strtolower($securityProvider);

            if ($securityProvider === 'none') {
                $partial['security'] = 'NO';
            } elseif (!in_array($securityProvider, $this->config->allowedSecurityProviders(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --security-provider value: {$securityProvider}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedSecurityProviders()).', or none.'
                );
            } else {
                $partial['security_provider'] = $securityProvider;
            }
        }

        $errorsProvider = $this->normalizeOption('errors-provider');
        if ($errorsProvider !== null) {
            $errorsProvider = strtolower($errorsProvider);

            if (!in_array($errorsProvider, $this->config->allowedErrorsProviders(), true)) {
                return $this->failure(
                    'E_INVALID_INPUT',
                    "Invalid --errors-provider value: {$errorsProvider}.",
                    $this->exitForCode('E_INVALID_INPUT'),
                    'Allowed: '.implode(', ', $this->config->allowedErrorsProviders()).'.'
                );
            }

            $partial['errors_provider'] = $errorsProvider;
        }

        if ($partial === []) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide at least one of --effort, --backlog, --git-mode, --testing, --account, --auto-approve, --lucille, --decision-log, --code-history, --traceability-comments, --release-mode, --project-docs, --prior-art, --hooks, --sprints, --public-roadmap, --api-auth, --security-scan, --security, --security-provider, --aikido, --errors, --errors-provider, --boogle, --github, --gitlab, --bitbucket, --azure, --notifications, --notify-slack, --notify-discord, or --notify-telegram.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $lucilleDisabledByEco = ($partial['effort'] ?? null) === 'ECO'
            && !array_key_exists('lucille', $partial);

        $settings = $this->config->updateSettings($partial);

        $updated = array_keys($partial);
        if ($lucilleDisabledByEco && !in_array('lucille', $updated, true)) {
            $updated[] = 'lucille';
        }

        return $this->success('settings', [
            'settings' => $settings,
            'updated' => $updated,
            'lucille_disabled_by_eco' => $lucilleDisabledByEco,
            'config_path' => $this->config->configPath(),
            'hint' => $lucilleDisabledByEco
                ? 'ECO disables Lucille automatically. Re-enable with: php bin/console partitura:settings-set --lucille=YES'
                : null,
        ]);
    }

    protected function normalizeOption(string $name): ?string
    {
        $raw = $this->option($name);

        if ($raw === null || $raw === false || $raw === '') {
            return null;
        }

        $normalized = strtoupper(trim((string) $raw));
        $normalized = str_replace(['+', '/', ' '], ['_', '_', '_'], $normalized);
        $normalized = (string) preg_replace('/_+/', '_', $normalized);
        $normalized = trim($normalized, '_');

        $aliases = [
            'NOGITFLOW' => 'NO_GITFLOW',
            'GITFLOW_PUSH' => 'GITFLOW_PUSH',
            'GITFLOWPUSH' => 'GITFLOW_PUSH',
            'PUSH' => 'GITFLOW_PUSH',
            'SI' => 'YES',
            'TRUE' => 'YES',
            'ON' => 'YES',
            '1' => 'YES',
            'ACTIVE' => 'YES',
            'ENABLED' => 'YES',
            'FALSE' => 'NO',
            'OFF' => 'NO',
            '0' => 'NO',
            'EXCLUDE' => 'NO',
            'EXCLUDED' => 'NO',
            'DISABLED' => 'NO',
        ];

        return $aliases[$normalized] ?? $normalized;
    }
}
