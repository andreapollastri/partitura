<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\DecisionService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Tests\Support\Console;

it('installs the project scaffolding', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(project_path('.partitura/config.yaml'))->toBeFile()
        ->and(project_path('.partitura/shared-runtime.md'))->toBeFile()
        ->and(project_path('.partitura/integrations.md'))->toBeFile()
        ->and(project_path('.partitura/task-templates.md'))->toBeFile()
        ->and(project_path('.partitura/runtime-discovery.md'))->toBeFile()
        ->and(project_path('.partitura/runtime-delivery.md'))->toBeFile()
        ->and(project_path('.partitura/runtime-ux.md'))->toBeFile()
        ->and(project_path('.partitura/runtime-ship.md'))->toBeFile()
        ->and(project_path('.partitura/runtime-ops.md'))->toBeFile()
        ->and(project_path('.partitura/design-systems/easyadmin/tokens.css'))->toBeFile()
        ->and(project_path('.partitura/design-systems/easyadmin/html/index.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/easyadmin/figma-sources.md'))->toBeFile()
        ->and(project_path('.partitura/design-systems/easyadmin/html/batch-actions.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/ux-toolkit/tokens.css'))->toBeFile()
        ->and(project_path('.partitura/design-systems/ux-toolkit/html/index.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/ux-toolkit/sources.md'))->toBeFile()
        ->and(project_path('.partitura/design-systems/ux-toolkit/html/dashboard.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/bootstrap-5/tokens.css'))->toBeFile()
        ->and(project_path('.partitura/design-systems/bootstrap-5/html/index.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/tailwind/html/index.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/tailwind/html/landing.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/tailwind/html/settings.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/adminlte/tokens.css'))->toBeFile()
        ->and(project_path('.partitura/design-systems/adminlte/html/index.html'))->toBeFile()
        ->and(project_path('.partitura/design-systems/adminlte/html/dashboard.html'))->toBeFile()
        ->and(project_path('.partitura/specs/.gitkeep'))->toBeFile()
        ->and(project_path('.partitura/plans/.gitkeep'))->toBeFile()
        ->and(project_path('.partitura/mockups/.gitkeep'))->toBeFile()
        ->and(project_path('.partitura/docs/test-results/.gitkeep'))->toBeFile()
        ->and(project_path('.partitura/docs/devs/.gitkeep'))->toBeFile()
        ->and(project_path('.partitura/docs/devs/README.md'))->toBeFile()
        ->and(project_path('.partitura/docs/devs/TEMPLATE.md'))->toBeFile()
        ->and(project_path('.partitura/runtime-dev-docs.md'))->toBeFile()
        ->and(project_path('.partitura/research/reference-products/.gitkeep'))->toBeFile()
        ->and(project_path('.partitura/skills/.gitkeep'))->toBeFile()
        ->and(project_path('phpstan.dist.neon'))->toBeFile()
        ->and(project_path('.php-cs-fixer.dist.php'))->toBeFile();
});

it('refuses to reinstall without force', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:install')
        ->assertExitCode(4)
        ->expectsOutputToContain('partitura:update');
    $this->console('partitura:install', ['--force' => true])->assertSuccessful();
});

it('refuses to update before install', function (): void {
    $this->console('partitura:update')
        ->assertExitCode(4)
        ->expectsOutputToContain('partitura:install');
});

it('refreshes the shared runtime via update', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    file_put_contents(project_path('.partitura/shared-runtime.md'), 'stale copy from an older release');
    file_put_contents(project_path('.partitura/design-systems/easyadmin/tokens.css'), 'stale tokens');

    $this->console('partitura:update', ['--skip-mate' => true])->assertSuccessful();

    expect(file_get_contents(project_path('.partitura/shared-runtime.md')))
        ->toBe(file_get_contents(dirname(__DIR__, 2).'/resources/shared-runtime.md'))
        ->and(file_get_contents(project_path('.partitura/task-templates.md')))
        ->toBe(file_get_contents(dirname(__DIR__, 2).'/resources/task-templates.md'))
        ->and(file_get_contents(project_path('.partitura/runtime-ops.md')))
        ->toBe(file_get_contents(dirname(__DIR__, 2).'/resources/runtime-ops.md'))
        ->and(file_get_contents(project_path('.partitura/design-systems/easyadmin/tokens.css')))
        ->toBe(file_get_contents(dirname(__DIR__, 2).'/resources/design-systems/easyadmin/tokens.css'));
});

it('keeps project config untouched during update', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    file_put_contents(project_path('.partitura/config.yaml'), "connector: file\ncustom: kept\n");

    $this->console('partitura:update', ['--skip-mate' => true])->assertSuccessful();

    expect(file_get_contents(project_path('.partitura/config.yaml')))->toContain('custom: kept');
});

it('says what to run when Mate is not there to install the skills', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:update')
        ->assertExitCode(4)
        ->expectsOutputToContain('composer require --dev symfony/ai-mate');
});

it('leaves the skills as they are when --skip-mate is set', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:update', ['--skip-mate' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Skills and instructions left as they are');
});

it('reports installation health via doctor', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:doctor')
        ->assertSuccessful()
        ->expectsOutputToContain('"healthy":true');
});

it('reports the developer domain docs catch-up state on doctor', function (): void {
    expect(Console::call('partitura:install'))->toBe(0);
    expect(Console::call('partitura:doctor'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['checks']['dev_docs_scaffold'])->toBeTrue()
        ->and($envelope['data']['dev_docs'])->toBe([
            'path' => '.partitura/docs/devs',
            'documented' => false,
            'count' => 0,
            'domains' => [],
        ]);

    file_put_contents(project_path('.partitura/docs/devs/billing.md'), '# Billing');

    expect(Console::call('partitura:doctor'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['dev_docs']['documented'])->toBeTrue()
        ->and($envelope['data']['dev_docs']['domains'])->toBe(['billing']);
});

it('writes and validates a prd', function (): void {
    $this->console('partitura:prd-write', ['--content' => validPrd()])->assertSuccessful();

    $this->console('partitura:validate-prd')->assertSuccessful();
});

it('fails prd validation when sections are missing', function (): void {
    $this->console('partitura:prd-write', ['--content' => '# Just a title'])->assertSuccessful();

    $this->console('partitura:validate-prd')
        ->assertExitCode(2)
        ->expectsOutputToContain('PRD_MISSING_SECTION');
});

it('adds specs and lists them', function (): void {
    addSpec();

    $this->console('partitura:spec-list')
        ->assertSuccessful()
        ->expectsOutputToContain('US-001');

    $this->console('partitura:spec-list', ['--status' => 'DONE'])
        ->assertSuccessful()
        ->expectsOutputToContain('"count":0');
});

it('rejects an invalid specs payload with exit code 2', function (): void {
    $file = payloadFile(specsPayload(['body' => 'Just prose mentioning User Story in passing.']));

    $this->console('partitura:spec-add', ['--file' => $file])->assertExitCode(2);

    expect(service(SpecService::class)->allSpecs())->toBeEmpty();
});

it('defaults spec status to todo when missing', function (): void {
    addSpec(['status' => null]);

    expect(service(SpecService::class)->find('US-001')['status'])->toBe('TODO');
});

it('shows a spec and 404s on unknown codes', function (): void {
    addSpec();

    $this->console('partitura:spec-show', ['code' => 'US-001'])
        ->assertSuccessful()
        ->expectsOutputToContain('"spec_detail"');

    $this->console('partitura:spec-show', ['code' => 'US-999'])->assertExitCode(4);
});

it('selects the next spec by priority then code', function (): void {
    addSpec(['code' => 'US-002', 'priority' => 'HIGH']);
    addSpec(['code' => 'US-003', 'priority' => 'CRITICAL']);
    addSpec(['code' => 'US-001', 'priority' => 'CRITICAL']);

    $this->console('partitura:spec-next')
        ->assertSuccessful()
        ->expectsOutputToContain('"code":"US-001"');
});

it('fails spec-next when nothing is eligible', function (): void {
    $this->console('partitura:spec-next')->assertExitCode(4);
});

it('validates spec and plan payloads without persisting', function (): void {
    $this->console('partitura:validate-spec', ['--file' => payloadFile(specsPayload())])
        ->assertSuccessful();

    $this->console('partitura:validate-plan', ['code' => 'US-001', '--file' => payloadFile(planPayload(), 'tmp-plan.yaml')])
        ->assertSuccessful();

    expect(service(SpecService::class)->allSpecs())->toBeEmpty();
});

it('exits non-zero when validating an invalid payload', function (): void {
    $invalid = payloadFile(['specs' => [['code' => 'US-001']]]);

    $this->console('partitura:validate-spec', ['--file' => $invalid])->assertExitCode(2);

    $noTasks = payloadFile(['plan_body' => 'x', 'tasks' => []], 'tmp-plan.yaml');

    $this->console('partitura:validate-plan', ['code' => 'US-001', '--file' => $noTasks])->assertExitCode(2);
});

it('rejects plan payloads with unknown task dependencies', function (): void {
    $payload = planPayload();
    $payload['tasks'][1]['dependencies'] = ['TASK-99'];

    $this->console('partitura:validate-plan', ['code' => 'US-001', '--file' => payloadFile($payload, 'tmp-plan.yaml')])
        ->assertExitCode(2)
        ->expectsOutputToContain('TASK_UNKNOWN_DEPENDENCY');
});

it('plans a spec and stores the plan file', function (): void {
    addSpec();
    planSpec();

    $specs = service(SpecService::class);

    expect($specs->find('US-001')['status'])->toBe('PLANNED')
        ->and(service(PlanService::class)->read('US-001')['tasks'])->toHaveCount(2);
});

it('keeps spec status untouched when the plan payload is invalid', function (): void {
    addSpec();

    $this->console('partitura:spec-plan', ['code' => 'US-001', '--file' => payloadFile(['plan_body' => '', 'tasks' => []], 'tmp-plan.yaml')])
        ->assertExitCode(2);

    expect(service(SpecService::class)->find('US-001')['status'])->toBe('TODO');
});

it('enforces workflow transitions', function (): void {
    addSpec();

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertExitCode(4);
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertExitCode(4);
    $this->console('partitura:spec-approve', ['code' => 'US-001'])->assertExitCode(4);

    $feedback = payloadFile(['markdown' => 'nope'], 'tmp-feedback.yaml');
    $this->console('partitura:spec-request-changes', ['code' => 'US-001', '--file' => $feedback])->assertExitCode(4);

    expect(service(SpecService::class)->find('US-001')['status'])->toBe('TODO');
});

it('refuses to re-plan a spec that is in review or done', function (): void {
    addSpec(['status' => 'REVIEW']);

    $this->console('partitura:spec-plan', ['code' => 'US-001', '--file' => payloadFile(planPayload(), 'tmp-plan.yaml')])
        ->assertExitCode(4);
});

it('marks plan tasks as done', function (): void {
    addSpec();
    planSpec();

    initTestGitRepository('feat(US-001): TASK-01 Create model');

    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01'])->assertSuccessful();

    $tasks = service(PlanService::class)->read('US-001')['tasks'];

    expect($tasks[0]['status'])->toBe('DONE')
        ->and($tasks[0]['commit']['subject'] ?? null)->toBe('feat(US-001): TASK-01 Create model')
        ->and($tasks[1]['status'])->toBe('TODO');

    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-99'])->assertExitCode(4);
});

it('links an explicit commit when marking a task done', function (): void {
    addSpec();
    planSpec();

    $sha = initTestGitRepository('chore: unrelated commit');

    $this->console('partitura:task-done', [
        'code' => 'US-001',
        'taskId' => 'TASK-02',
        '--commit' => $sha,
    ])->assertSuccessful();

    $task = service(PlanService::class)->read('US-001')['tasks'][1];

    expect($task['status'])->toBe('DONE')
        ->and($task['commit']['sha'])->toBe($sha);
});

it('links the merge commit when approving a spec', function (): void {
    addSpec();
    planSpec();

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    completeTasks();
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();

    initTestGitRepository('Merge pull request #99 from user/feature/US-001-login');

    $this->console('partitura:spec-approve', ['code' => 'US-001'])->assertSuccessful();

    $spec = service(SpecService::class)->find('US-001');

    expect($spec['status'])->toBe('DONE')
        ->and($spec['merge_commit']['subject'] ?? null)->toBe('Merge pull request #99 from user/feature/US-001-login');
});

it('deletes a spec with its files', function (): void {
    addSpec();
    planSpec();

    $specs = service(SpecService::class);
    $specFile = $specs->specPath('US-001');
    $planFile = service(PlanService::class)->path('US-001');

    expect($specFile)->toBeFile()->and($planFile)->toBeFile();

    $this->console('partitura:spec-delete', ['code' => 'US-001'])->assertSuccessful();

    expect($specs->find('US-001'))->toBeNull()
        ->and(is_file($specFile))->toBeFalse()
        ->and(is_file($planFile))->toBeFalse();

    $this->console('partitura:spec-delete', ['code' => 'US-001'])->assertExitCode(4);
});

it('reports metrics for the backlog', function (): void {
    addSpec(['code' => 'US-001', 'status' => 'DONE']);
    addSpec(['code' => 'US-002', 'status' => 'TODO']);

    $this->console('partitura:metrics')
        ->assertSuccessful()
        ->expectsOutputToContain('"total":2,"done":1');
});

it('installs default project settings into config.yaml', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $yaml = file_get_contents(project_path('.partitura/config.yaml'));

    expect($yaml)->toContain('effort: STANDARD')
        ->and($yaml)->toContain('backlog: STANDARD')
        ->and($yaml)->toContain('git_mode: GITFLOW')
        ->and($yaml)->toContain('testing: NORMAL')
        ->and($yaml)->toContain('account: NONE')
        ->and($yaml)->toContain('auto_approve: false')
        ->and($yaml)->toContain('lucille: true')
        ->and($yaml)->toContain('traceability_comments: true')
        ->and($yaml)->toContain('api_auth: false')
        ->and($yaml)->toContain('security_scan: false')
        ->and($yaml)->toContain('github: false')
        ->and($yaml)->toContain('gitlab: false')
        ->and($yaml)->toContain('bitbucket: false')
        ->and($yaml)->toContain('azure: false')
        ->and($yaml)->toContain('notifications: false')
        ->and($yaml)->toContain('notify_slack: false')
        ->and($yaml)->toContain('notify_discord: false')
        ->and($yaml)->toContain('notify_telegram: false');
});

it('persists project settings via settings-set', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', [
        '--effort' => 'ECO',
        '--backlog' => 'LEAN',
        '--git-mode' => 'GITFLOW_PUSH',
        '--testing' => 'BEST',
        '--auto-approve' => 'YES',
        '--lucille' => 'NO',
        '--decision-log' => 'NO',
        '--code-history' => 'YES',
        '--traceability-comments' => 'NO',
        '--api-auth' => 'YES',
        '--security-scan' => 'YES',
        '--github' => 'YES',
        '--gitlab' => 'YES',
        '--bitbucket' => 'NO',
        '--azure' => 'YES',
        '--notifications' => 'YES',
        '--notify-slack' => 'YES',
        '--notify-discord' => 'NO',
        '--notify-telegram' => 'YES',
        '--prior-art' => 'NO',
    ])->assertSuccessful();

    $settings = service(ConfigService::class)->settings();

    expect($settings)->toBe([
        'effort' => 'ECO',
        'backlog' => 'LEAN',
        'git_mode' => 'GITFLOW_PUSH',
        'testing' => 'BEST',
        'account' => 'NONE',
        'quality_scope' => 'ALL',
        'auto_approve' => 'YES',
        'lucille' => 'NO',
        'decision_log' => 'NO',
        'code_history' => 'YES',
        'traceability_comments' => 'NO',
        'api_auth' => 'YES',
        'security_scan' => 'YES',
        'aikido' => 'NO',
        'security' => 'NO',
        'errors' => 'NO',
        'boogle' => 'NO',
        'github' => 'YES',
        'gitlab' => 'YES',
        'bitbucket' => 'NO',
        'azure' => 'YES',
        'notifications' => 'YES',
        'notify_slack' => 'YES',
        'notify_discord' => 'NO',
        'notify_telegram' => 'YES',
        'release_mode' => 'NO',
        'project_docs' => 'NO',
        'prior_art' => 'NO',
        'hooks' => 'NO',
        'sprints' => 'NO',
        'public_roadmap' => 'NO',
        'errors_provider' => '',
        'security_provider' => '',
    ])
        ->and(service(ConfigService::class)->setupInfo()['settings'])->toBe($settings)
        ->and(service(ConfigService::class)->priorArtEnabled())->toBeFalse()
        ->and(service(ConfigService::class)->autoApproveEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->lucilleEnabled())->toBeFalse()
        ->and(service(ConfigService::class)->githubEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->gitlabEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->bitbucketEnabled())->toBeFalse()
        ->and(service(ConfigService::class)->azureEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->notifySlackEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->notifyTelegramEnabled())->toBeTrue();
});

it('treats missing lucille setting as enabled and accepts exclude aliases', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(service(ConfigService::class)->lucilleEnabled())->toBeTrue();

    $this->console('partitura:settings-set', ['--lucille' => 'EXCLUDE'])
        ->assertSuccessful()
        ->expectsOutputToContain('"lucille":"NO"');

    expect(service(ConfigService::class)->lucilleEnabled())->toBeFalse();

    $this->console('partitura:usage-log', [
        '--category' => 'analysis',
        '--tokens' => 10,
        '--minutes' => 1,
    ])->assertExitCode(4)
        ->expectsOutputToContain('E_PRECONDITION');
});

it('journals decisions and flags a regression against an earlier choice', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:decision-log', [
        '--topic' => 'background color',
        '--value' => 'orange',
        '--source' => 'askquestion',
        '--skill' => 'mate-partitura-inception',
    ])->assertSuccessful()
        ->expectsOutputToContain('"has_regression":false');

    $this->console('partitura:decision-check', [
        '--topic' => 'background color',
        '--value' => 'red',
    ])->assertSuccessful()
        ->expectsOutputToContain('"has_regression":true');

    $entries = service(DecisionService::class)->entries();
    expect($entries[0]['value'])->toBe('orange');

    // Recording the reversal with --supersedes clears the regression.

    $this->console('partitura:decision-log', [
        '--topic' => 'background color',
        '--value' => 'red',
        '--supersedes' => $entries[0]['id'],
    ])->assertSuccessful();

    $this->console('partitura:decision-check', ['--topic' => 'background color', '--value' => 'red'])
        ->assertSuccessful()
        ->expectsOutputToContain('"has_regression":false');
});

it('refuses decision-log when the journal is disabled', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->console('partitura:settings-set', ['--decision-log' => 'NO'])->assertSuccessful();

    $this->console('partitura:decision-log', ['--topic' => 'x', '--value' => 'y'])
        ->assertExitCode(4)
        ->expectsOutputToContain('E_PRECONDITION');
});

it('refuses code-log when code history is disabled and records it when enabled', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:code-log', ['--spec' => 'US-001'])
        ->assertExitCode(4)
        ->expectsOutputToContain('E_PRECONDITION');

    initTestGitRepository('chore: bootstrap');
    $name = 'code-log-cmd-'.bin2hex(random_bytes(6)).'.php';
    file_put_contents(project_path($name), "<?php\n");
    shell_exec('git -C '.escapeshellarg(project_path()).' add '.escapeshellarg($name).' 2>/dev/null');
    shell_exec('git -C '.escapeshellarg(project_path()).' commit -m '.escapeshellarg('feat: x').' 2>/dev/null');

    $this->console('partitura:settings-set', ['--code-history' => 'YES'])->assertSuccessful();

    $this->console('partitura:code-log', ['--spec' => 'US-001', '--range' => 'HEAD~1..HEAD'])
        ->assertSuccessful()
        ->expectsOutputToContain($name);
});

it('disables lucille automatically when switching to ECO', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(service(ConfigService::class)->lucilleEnabled())->toBeTrue();

    $this->console('partitura:settings-set', ['--effort' => 'ECO'])
        ->assertSuccessful()
        ->expectsOutputToContain('"lucille_disabled_by_eco":true');

    expect(service(ConfigService::class)->settings()['effort'])->toBe('ECO')
        ->and(service(ConfigService::class)->settings()['lucille'])->toBe('NO')
        ->and(service(ConfigService::class)->lucilleEnabled())->toBeFalse();

    $this->console('partitura:settings-set', ['--lucille' => 'YES'])
        ->assertSuccessful();

    expect(service(ConfigService::class)->settings()['effort'])->toBe('ECO')
        ->and(service(ConfigService::class)->lucilleEnabled())->toBeTrue();
});

it('keeps lucille on when ECO is set together with lucille YES', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', [
        '--effort' => 'ECO',
        '--lucille' => 'YES',
    ])->assertSuccessful()
        ->expectsOutputToContain('"lucille_disabled_by_eco":false');

    expect(service(ConfigService::class)->settings()['effort'])->toBe('ECO')
        ->and(service(ConfigService::class)->settings()['lucille'])->toBe('YES')
        ->and(service(ConfigService::class)->lucilleEnabled())->toBeTrue();
});

it('accepts SI alias for auto-approve yes', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', ['--auto-approve' => 'SI'])
        ->assertSuccessful()
        ->expectsOutputToContain('"auto_approve":"YES"');
});

it('accepts friendly git-mode aliases on settings-set', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', ['--git-mode' => 'GITFLOW + PUSH'])
        ->assertSuccessful()
        ->expectsOutputToContain('"git_mode":"GITFLOW_PUSH"');
});

it('rejects invalid settings-set values', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', ['--effort' => 'TURBO'])
        ->assertExitCode(2)
        ->expectsOutputToContain('E_INVALID_INPUT');

    $this->console('partitura:settings-set', ['--backlog' => 'HUGE'])
        ->assertExitCode(2)
        ->expectsOutputToContain('E_INVALID_INPUT');

    $this->console('partitura:settings-set')
        ->assertExitCode(2)
        ->expectsOutputToContain('at least one');
});

it('preserves unrelated config keys when updating settings', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    file_put_contents(project_path('.partitura/config.yaml'), "connector: file\ncustom: kept\nsettings:\n  effort: STANDARD\n");

    $this->console('partitura:settings-set', ['--testing' => 'MINIMAL'])->assertSuccessful();

    $yaml = file_get_contents(project_path('.partitura/config.yaml'));

    expect($yaml)->toContain('custom: kept')
        ->and($yaml)->toContain('testing: MINIMAL');
});

it('includes plan metrics in the metrics envelope', function (): void {
    addSpec();
    planSpec();

    expect(Console::call('partitura:metrics'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data'])->toHaveKeys(['total', 'done', 'total_tasks', 'done_tasks', 'specs_with_plans'])
        ->and($envelope['data']['total_tasks'])->toBe(2);
});

it('preserves custom design systems on update when requested', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $custom = project_path('.partitura/design-systems/easyadmin/README.md');
    file_put_contents($custom, 'CUSTOMIZED');

    $this->console('partitura:update', ['--skip-mate' => true, '--preserve-design-systems' => true])
        ->assertSuccessful();

    expect(file_get_contents($custom))->toBe('CUSTOMIZED');

    $this->console('partitura:update', ['--skip-mate' => true])->assertSuccessful();

    expect(file_get_contents($custom))->not->toBe('CUSTOMIZED');
});
