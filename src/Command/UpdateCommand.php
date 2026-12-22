<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CodeQualityService;
use Partitura\Service\ConfigService;
use Partitura\Service\CustomSkillService;
use Partitura\Service\DashboardAuthService;
use Partitura\Service\MateService;
use Partitura\Service\ScheduleService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SharedRuntime;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:update', description: 'Refresh Partitura assets after a package upgrade (shared runtime, skills, and instructions)')]
class UpdateCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly CodeQualityService $quality,
        private readonly CustomSkillService $customSkills,
        private readonly ScheduleService $schedule,
        private readonly DashboardAuthService $auth,
        private readonly MateService $mate,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('skip-mate', null, InputOption::VALUE_NONE, 'Refresh the shared runtime only: do not have Symfony AI Mate install the skills and the instructions again')
            ->addOption('preserve-design-systems', null, InputOption::VALUE_NONE, 'Keep the project design-systems folder untouched (customizations survive)')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->hasProjectConfig()) {
            return $this->failure(
                'E_PRECONDITION',
                'Partitura is not installed in this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Run php bin/console partitura:install first.'
            );
        }

        $preserveDesignSystems = (bool) $this->option('preserve-design-systems');

        SharedRuntime::refresh(!$preserveDesignSystems);
        // The config files of the gate when missing; composer.json is left alone.
        $this->quality->scaffold();
        $this->info('Partitura docs refreshed (.partitura/shared-runtime.md, .partitura/task-templates.md).');

        $preserveDesignSystems
            ? $this->line('Design systems preserved (.partitura/design-systems/ untouched).')
            : $this->line('Design systems refreshed — local customizations in .partitura/design-systems/ are overwritten. Use --preserve-design-systems to keep them.');

        $this->moveLegacyProjectDocs($this->config);
        $this->config->ensureDirectories();

        if ($this->config->ignoreTemporaryFiles()) {
            $this->line('.gitignore now lists /.partitura/tmp-* and /.partitura/**/*.lock: what a skill or a command leaves behind is never committed.');
        }
        $this->migrateDashboardUsers($this->auth, $this->config);
        $this->realignSchedule($this->schedule);

        $missingSettings = $this->config->missingSettingKeys();

        if ($missingSettings !== []) {
            $this->warn(
                'config.yaml is missing setting keys introduced by this version (defaults apply): '
                .implode(', ', $missingSettings)
                .'. Persist them with partitura:settings-set.'
            );
        }

        foreach (CustomSkillService::conflicts($this->customSkills->registerAll()) as $conflict) {
            $this->warn($conflict);
        }

        if ($this->option('skip-mate')) {
            $this->line('Skills and instructions left as they are. Run php bin/console partitura:update without --skip-mate, or vendor/bin/mate discover.');

            return self::SUCCESS;
        }

        $result = $this->mate->initialize();

        if (!$result['ok']) {
            return $this->failure(
                'E_PRECONDITION',
                'Symfony AI Mate could not install the skills and the instructions: '.$result['output'],
                $this->exitForCode('E_PRECONDITION'),
                'Run vendor/bin/mate discover to see what stops it, or run this again with --skip-mate.'
            );
        }

        $skills = $this->mate->check();

        if ($skills['overridden'] !== []) {
            $this->line('Skills the project has its own version of, left as they are: '.implode(', ', $skills['overridden']).'. Compare them with what this version ships.');
        }

        $this->info('Partitura is up to date.');

        return self::SUCCESS;
    }

    /**
     * The handbook used to live in `_project_docs/` at the project root; an
     * upgrade carries what it holds into `.partitura/docs/handbook/`.
     */
    protected function moveLegacyProjectDocs(ConfigService $config): void
    {
        $migration = $config->migrateLegacyProjectDocs();

        if ($migration === null) {
            return;
        }

        if ($migration['moved'] !== []) {
            $this->info(sprintf(
                'Handbook moved: %d file(s) from %s to %s.',
                count($migration['moved']),
                $migration['from'],
                $migration['to']
            ));
        }

        if ($migration['kept'] !== []) {
            $this->warn(sprintf(
                'Left in %s because %s already holds a file with the same name: %s. Reconcile them by hand.',
                $migration['from'],
                $migration['to'],
                implode(', ', $migration['kept'])
            ));
        } elseif ($migration['removed']) {
            $this->line('Removed the empty '.$migration['from'].' folder.');
        }
    }

    /**
     * A project planned on an earlier version keeps what that version wrote,
     * and its dates were agreed against a chart where every spec started on
     * the first day. The upgrade puts right what takes no decision, and says
     * what the forecast now misses: that part is for `/mate-partitura-schedule`.
     */
    protected function realignSchedule(ScheduleService $schedule): void
    {
        try {
            $repair = $schedule->repair();
            $forecast = $schedule->show();
        } catch (\Throwable $e) {
            // The backlog or the schedule cannot be read: the forecast pages report it themselves.
            $this->warn('The delivery forecast could not be checked: '.$e->getMessage());

            return;
        }

        if ($repair['fixes'] !== []) {
            $this->info(sprintf('Delivery forecast realigned: %d fix(es).', count($repair['fixes'])));

            foreach ($repair['fixes'] as $fix) {
                $this->line('  '.$fix['message']);
            }
        }

        if ($forecast['remaining']['specs'] === 0) {
            return;
        }

        $unread = array_filter(
            $forecast['findings'],
            static fn (array $finding): bool => $finding['severity'] !== 'info'
        );
        $undated = in_array('SCHEDULE_NO_DATES', array_column($forecast['findings'], 'code'), true);
        // Open specs whose tasks are all done leave nothing to forecast: they end today.
        $ends = 'Delivery forecast: the open specs end on '.($forecast['forecast_end'] ?? $forecast['today']);

        if ($forecast['alerts'] !== [] || $unread !== []) {
            $this->warn(sprintf(
                '%s — %d date(s) do not hold and %d finding(s) need a decision. Re-plan with /mate-partitura-schedule; php bin/console partitura:schedule-show lists them.',
                $ends,
                count($forecast['alerts']),
                count($unread)
            ));
        } elseif ($undated) {
            $this->line($ends.', and no milestone or epic deadline is set to measure it against. /mate-partitura-schedule proposes them.');
        } else {
            $this->line($ends.'; every date holds.');
        }
    }

    /**
     * A `.partitura/auth.yaml` written before 5.1 holds a hash in place of
     * each user: every such user becomes an admin, as they already were —
     * the only role there was — and the file takes the layout with roles.
     */
    protected function migrateDashboardUsers(DashboardAuthService $auth, ConfigService $config): void
    {
        if (!$auth->needsMigration()) {
            return;
        }

        $migrated = $auth->migrate();

        if ($migrated !== []) {
            $this->line('Dashboard users given the admin role in '.$config->relativePath($auth->path()).': '.implode(', ', $migrated).'. Change a role with: php bin/console partitura:dashboard-user role <username> <admin|dev|pm|ext>');
        }
    }
}
