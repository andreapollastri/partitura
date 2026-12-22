<?php

declare(strict_types=1);

use Partitura\Service\ChoicesService;
use Partitura\Service\ConfigService;
use Partitura\Service\PlanService;
use Partitura\Service\PrdService;
use Partitura\Service\UsageService;
use Partitura\Tests\Support\Console;

it('appends usage ledger entries and reports totals', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:usage-log', [
        '--category' => 'analysis',
        '--tokens' => 1200,
        '--minutes' => 30,
        '--skill' => 'mate-partitura-inception',
        '--user' => 'git:Test <test@example.com>',
        '--estimated' => true,
    ])->assertSuccessful();

    $usage = service(UsageService::class);
    $summary = $usage->summary();

    expect($summary['entry_count'])->toBe(1)
        ->and($summary['total_tokens'])->toBe(1200)
        ->and($summary['total_minutes'])->toBe(30.0)
        ->and($summary['by_category']['analysis']['tokens'])->toBe(1200)
        ->and(is_file($usage->ledgerPath()))->toBeTrue();

    $this->console('partitura:usage-report', ['--format' => 'json'])
        ->assertSuccessful()
        ->expectsOutputToContain('usage_report');
});

it('records deadlines and schedule notes', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:schedule-set', [
        '--deadline' => '2026-09-01',
        '--label' => 'Go-live',
        '--status' => 'on_track',
        '--note' => 'Client demo',
    ])->assertSuccessful();

    $this->console('partitura:schedule-set', [
        '--note-only' => true,
        '--status' => 'at_risk',
        '--note' => 'Waiting on content',
    ])->assertSuccessful();

    $schedule = service(UsageService::class)->schedule();

    expect($schedule['deadlines'])->toHaveCount(1)
        ->and($schedule['deadlines'][0]['label'])->toBe('Go-live')
        ->and($schedule['notes'])->toHaveCount(1)
        ->and($schedule['notes'][0]['status'])->toBe('at_risk');
});

it('persists choices from the PRD for the inception dashboard', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();
    $config->ensureDirectories();

    service(PrdService::class)->write(<<<'MD'
# Product

## Elevator Pitch
A package.

## Vision
Ship it.

## User Personas
Developers.

## Functional Requirements
- Publish

## MVP Scope
**Project Kind:** Package
**Package Origin:** New
**Delivery Target:** V1 Complete
**Prior Art:** Build anyway
**Success signal:** 50 installs in 90 days
**Deadlines:** 2026-10-01 go-live

## Risks & Assumptions
**Kill condition:** No installs after two Laravel News posts

## Technical Architecture
**Budget Sensitivity:** Relaxed
**Data store:** PostgreSQL
**Hierarchy:** Adjacency List
MD);

    $this->console('partitura:choices-set', ['--from-prd' => true])->assertSuccessful();

    $choices = service(ChoicesService::class)->read();

    expect($choices['project_kind'])->toBe('Package')
        ->and($choices['package_origin'])->toBe('New')
        ->and($choices['delivery_target'])->toBe('V1 Complete')
        ->and($choices['prior_art'])->toBe('Build anyway')
        ->and($choices['success_signal'])->toBe('50 installs in 90 days')
        ->and($choices['kill_condition'])->toBe('No installs after two Laravel News posts')
        ->and($choices['data_store'])->toBe('PostgreSQL');

    $this->get('/partitura/inception')
        ->assertOk()
        ->assertSee('Inception choices')
        ->assertSee('Prior Art')
        ->assertSee('Build anyway')
        ->assertSee('Package');

    $this->get('/partitura/settings')
        ->assertOk()
        ->assertSee('Project settings')
        ->assertSee('How deep Partitura works')
        ->assertSee('Decision journal')
        ->assertDontSee('Inception choices');
});

it('renders the usage dashboard with gantt and report download', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec([
        'points' => 3,
        'epic' => [
            'code' => 'EP-001',
            'title' => 'Core',
            'objective' => 'Ship authentication',
            'deadline' => '2026-11-01',
        ],
    ]);

    $this->console('partitura:usage-log', [
        '--category' => 'planning',
        '--tokens' => 2500,
        '--minutes' => 20,
        '--spec' => 'US-001',
        '--user' => 'git:Test',
        '--estimated' => true,
    ])->assertSuccessful();

    $this->console('partitura:schedule-set', [
        '--deadline' => '2026-12-01',
        '--label' => 'Launch',
    ])->assertSuccessful();

    $this->get('/partitura/usage')
        ->assertOk()
        ->assertSee('Lucille')
        ->assertSee('Token usage')
        ->assertDontSee('Project Gantt')
        ->assertDontSee('Schedule criticality')
        ->assertSee('US-001')
        ->assertDontSee('Launch')
        ->assertSee('2.5K')
        ->assertSee('Zoey vs Lucille')
        ->assertSee('Ledger history')
        ->assertSee('Hours');

    $this->get('/partitura/plan')
        ->assertOk()
        ->assertSee('>Plan</a>', false)
        ->assertSee('US-001')
        ->assertSee('Launch')
        ->assertSee('EP-001')
        ->assertSee('Ship authentication')
        ->assertDontSee('Zoey vs Lucille')
        ->assertDontSee('Ledger history');

    $this->get('/partitura/settings')
        ->assertOk()
        ->assertSee('Project tracking');

    $this->get('/partitura/usage/report.md')
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename="partitura-usage-report.md"')
        ->assertSee('Partitura usage report')
        ->assertSee('Zoey vs Lucille');
});

it('builds dependency-aware gantt bars and formats tokens as K', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec([
        'points' => 5,
        'epic' => [
            'code' => 'EP-010',
            'title' => 'Billing',
            'objective' => 'Invoices paid online',
            'deadline' => '2026-10-01',
        ],
    ]);

    service(PlanService::class)->save('US-001', [
        'plan_body' => "## Technical Solution\nTest\n\n## Git & Branching\nNO_GITFLOW\n\n## Test Data Strategy\nN/A\n\n## Test Strategy\nMINIMAL",
        'tasks' => [
            [
                'id' => 'TASK-00',
                'title' => 'Bootstrap',
                'body' => "## Description\nx\n\n## Git Deliverables\n- Commit: chore\n\n## Test Data\nN/A\n\n## Completion Criteria\n- [ ] done",
                'type' => 'Impl',
                'status' => 'TODO',
                'assignee' => 'Alex',
                'estimate_hours' => 2,
                'dependencies' => [],
            ],
            [
                'id' => 'TASK-01',
                'title' => 'Model',
                'body' => "## Description\nx\n\n## Git Deliverables\n- Commit: feat\n\n## Test Data\nN/A\n\n## Completion Criteria\n- [ ] done",
                'type' => 'Impl',
                'status' => 'TODO',
                'assignee' => 'Alex',
                'estimate_hours' => 4,
                'dependencies' => ['TASK-00'],
            ],
            [
                'id' => 'TASK-02',
                'title' => 'UI',
                'body' => "## Description\nx\n\n## Git Deliverables\n- Commit: feat\n\n## Test Data\nN/A\n\n## Completion Criteria\n- [ ] done",
                'type' => 'Impl',
                'status' => 'TODO',
                'assignee' => 'Joe',
                'estimate_hours' => 3,
                'dependencies' => ['TASK-00'],
            ],
        ],
    ]);

    $usage = service(UsageService::class);

    expect($usage->formatTokens(999))->toBe('999')
        ->and($usage->formatTokens(1000))->toBe('1K')
        ->and($usage->formatTokens(2500))->toBe('2.5K');

    $gantt = $usage->gantt();

    expect($gantt['epics'])->not->toBeEmpty()
        ->and($gantt['epics'][0]['code'])->toBe('EP-010')
        ->and($gantt['epics'][0]['objective'])->toBe('Invoices paid online')
        ->and(collect($gantt['bars'])->where('type', 'task')->count())->toBe(3)
        ->and(collect($gantt['bars'])->where('parallel', true)->count())->toBeGreaterThan(0)
        ->and($gantt['legend'])->not->toBeEmpty();

    $this->get('/partitura/plan')
        ->assertOk()
        ->assertSee('Bootstrap')
        ->assertSee('US-001 — Login')
        ->assertSee('parallel')
        ->assertSee('EP-010')
        ->assertSee('Invoices paid online');

    $criticality = $usage->criticality($gantt);
    $zoey = $usage->zoeyReconciliation();

    expect($criticality)->toHaveKeys(['remaining_points', 'forecast_end', 'alerts'])
        ->and($zoey['why_they_differ'])->not->toBeEmpty();
});

it('queues open specs one after another, by priority and after their blockers', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $spec = fn (string $code, string $priority, string $blockedBy = '-'): array => [
        'code' => $code,
        'title' => 'Story '.$code,
        'priority' => $priority,
        'points' => 3,
        'status' => 'TODO',
        'body' => "**Blocked by:** {$blockedBy}\n\n".validSpecBody(),
    ];

    $this->console('partitura:spec-add', ['--file' => payloadFile(['specs' => [
        $spec('US-001', 'LOW'),
        $spec('US-002', 'CRITICAL', 'US-003'),
        $spec('US-003', 'MEDIUM'),
        $spec('US-004', 'HIGH'),
    ]])])->assertSuccessful();

    $usage = service(UsageService::class);
    $gantt = $usage->gantt();
    $bars = collect($gantt['bars'])->where('type', 'spec')->values();

    // US-002 is the most urgent and waits for US-003, which is as urgent for it.
    expect($bars->pluck('id')->all())->toBe(['US-003', 'US-002', 'US-004', 'US-001'])
        ->and($gantt['queue'])->toBe(['US-003', 'US-002', 'US-004', 'US-001'])
        ->and($bars[1]['depends_on'])->toBe(['US-003'])
        ->and($bars[0]['start'])->toBeGreaterThanOrEqual(date('Y-m-d'))
        ->and($gantt['forecast_end'])->toBe($bars[3]['end'])
        ->and($gantt['remaining_hours'])->toBe(48.0);

    foreach ($bars as $index => $bar) {
        expect((int) date('N', strtotime($bar['start'])))->toBeLessThanOrEqual(5)
            ->and((int) date('N', strtotime($bar['end'])))->toBeLessThanOrEqual(5);

        if ($index > 0) {
            expect($bar['start'])->toBeGreaterThan($bars[$index - 1]['end']);
        }
    }

    $this->console('partitura:schedule-set', [
        '--deadline' => date('Y-m-d', strtotime('+1 day')),
        '--label' => 'Demo',
    ])->assertSuccessful();

    $criticality = $usage->criticality($usage->gantt());

    expect($criticality['forecast_end'])->toBe($gantt['forecast_end'])
        ->and($criticality['alerts'][0]['level'])->toBe('critical')
        ->and($criticality['alerts'][0]['message'])->toContain('slips');

    $this->get('/partitura/plan')
        ->assertOk()
        ->assertSee('Delivery order')
        ->assertSee('after US-003');
});

it('runs the tasks of a spec one after another unless they have different assignees', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['points' => 5]);

    $task = fn (string $id, string $assignee): array => [
        'id' => $id,
        'title' => 'Work '.$id,
        'body' => "## Description\nx\n\n## Git Deliverables\n- Commit: feat\n\n## Test Data\nN/A\n\n## Completion Criteria\n- [ ] done",
        'type' => 'Impl',
        'status' => 'TODO',
        'assignee' => $assignee,
        'estimate_hours' => 6,
        'dependencies' => [],
    ];

    service(PlanService::class)->save('US-001', [
        'plan_body' => "## Technical Solution\nTest\n\n## Git & Branching\nNO_GITFLOW\n\n## Test Data Strategy\nN/A\n\n## Test Strategy\nMINIMAL",
        'tasks' => [$task('TASK-00', 'Alex'), $task('TASK-01', 'Alex'), $task('TASK-02', 'Joe')],
    ]);

    $gantt = service(UsageService::class)->gantt();
    $tasks = collect($gantt['bars'])->where('type', 'task')->keyBy('task_id');

    expect($tasks['TASK-01']['start'])->toBeGreaterThan($tasks['TASK-00']['end'])
        ->and($tasks['TASK-02']['start'])->toBe($tasks['TASK-00']['start'])
        ->and($tasks->where('parallel', true)->count())->toBe(3)
        ->and($gantt['forecast_end'])->toBe($tasks['TASK-01']['end'])
        ->and($gantt['remaining_hours'])->toBe(18.0);
});

it('keeps done work in the past, on the days the ledger recorded it', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $spec = fn (string $code, string $status): array => [
        'code' => $code,
        'title' => 'Story '.$code,
        'priority' => 'HIGH',
        'points' => 3,
        'status' => $status,
        'body' => validSpecBody(),
    ];

    $this->console('partitura:spec-add', ['--file' => payloadFile(['specs' => [
        $spec('US-001', 'DONE'),
        $spec('US-002', 'DONE'),
        $spec('US-003', 'TODO'),
    ]])])->assertSuccessful();

    $usage = service(UsageService::class);

    foreach (['2026-01-05T10:00:00+00:00', '2026-01-09T10:00:00+00:00'] as $ts) {
        $usage->log(['category' => 'implementation', 'spec' => 'US-001', 'ts' => $ts, 'user' => 'git:Test']);
    }

    $gantt = $usage->gantt();
    $bars = collect($gantt['bars'])->where('type', 'spec')->keyBy('id');
    $today = date('Y-m-d');

    expect($bars['US-001']['start'])->toBe('2026-01-05')
        ->and($bars['US-001']['end'])->toBe('2026-01-09')
        // no dates in the ledger: laid out before today, never in the forecast
        ->and($bars['US-002']['end'])->toBeLessThan($today)
        ->and($bars['US-003']['start'])->toBeGreaterThanOrEqual($today)
        ->and($gantt['forecast_end'])->toBe($bars['US-003']['end'])
        ->and($gantt['remaining_hours'])->toBe(12.0);
});

it('measures a deadline against the forecast, not against the deadlines after it', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'DONE']);

    foreach (['+30 days' => 'Beta', '+90 days' => 'Launch'] as $when => $label) {
        $this->console('partitura:schedule-set', [
            '--deadline' => date('Y-m-d', strtotime($when)),
            '--label' => $label,
        ])->assertSuccessful();
    }

    $criticality = service(UsageService::class)->criticality();

    expect($criticality['alerts'])->toBe([])
        ->and($criticality['on_track'])->toBeTrue()
        ->and($criticality['remaining_hours'])->toBe(0.0);
});

it('rejects invalid usage categories', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:usage-log', [
        '--category' => 'not-a-category',
        '--tokens' => 1,
    ])->assertExitCode(2);
});

it('filters the usage report and returns lucille insights', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:usage-log', [
        '--category' => 'analysis',
        '--tokens' => 100,
        '--minutes' => 10,
        '--skill' => 'mate-partitura-inception',
        '--user' => 'git:Alice',
        '--ts' => '2026-08-01T10:00:00+00:00',
    ])->assertSuccessful();

    $this->console('partitura:usage-log', [
        '--category' => 'implementation',
        '--tokens' => 400,
        '--minutes' => 40,
        '--skill' => 'mate-partitura-implement',
        '--spec' => 'US-001',
        '--user' => 'git:Bob',
        '--ts' => '2026-08-05T10:00:00+00:00',
    ])->assertSuccessful();

    $this->console('partitura:schedule-set', [
        '--deadline' => '2026-07-01',
        '--label' => 'Past demo',
        '--status' => 'delayed',
    ])->assertSuccessful();

    expect(Console::call('partitura:usage-report', [
        '--format' => 'json',
        '--insights' => true,
        '--category' => 'implementation',
        '--from' => '2026-08-01',
        '--to' => '2026-08-31',
    ]))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['kind'] ?? null)->toBe('usage_report')
        ->and($envelope['data']['summary']['entry_count'] ?? null)->toBe(1)
        ->and($envelope['data']['summary']['total_minutes'] ?? null)->toEqual(40)
        ->and($envelope['data']['summary']['by_category']['implementation']['tokens'] ?? null)->toBe(400)
        ->and($envelope['data']['insights']['top_categories'][0]['category'] ?? null)->toBe('implementation')
        ->and($envelope['data']['insights']['at_risk_or_delayed'])->not->toBeEmpty();

    $filtered = service(UsageService::class)->query([
        'spec' => 'US-001',
    ]);

    expect($filtered)->toHaveCount(1)
        ->and($filtered[0]['category'])->toBe('implementation');
});
