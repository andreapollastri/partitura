<?php

declare(strict_types=1);

use Partitura\Service\CodeQualityService;
use Partitura\Tests\Support\Console;

it('keeps every runtime file under 15 KB', function (): void {
    $root = dirname(__DIR__, 2).'/resources';
    $files = array_merge(
        glob($root.'/runtime-*.md') ?: [],
        [$root.'/shared-runtime.md']
    );

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        expect(filesize($file))->toBeLessThanOrEqual(15000, basename($file).' is over 15 KB');
    }

    expect(file_get_contents($root.'/shared-runtime.md'))->toContain('## Read protocol');
});

it('omits personas from config-show unless a slice asks for them', function (): void {
    expect(Console::call('partitura:config-show'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data'])->not->toHaveKey('personas')
        ->and($envelope['data'])->toHaveKey('settings')
        ->and($envelope['data'])->toHaveKey('paths');

    expect(Console::call('partitura:config-show', ['--only' => 'settings,personas']))->toBe(0);

    $slice = json_decode(Console::output(), true);

    expect($slice['data'])->toHaveKey('settings')
        ->and($slice['data'])->toHaveKey('personas')
        ->and($slice['data'])->toHaveKey('project_root')
        ->and($slice['data'])->not->toHaveKey('paths');

    expect(Console::call('partitura:config-show', ['--only' => 'nope']))->toBe(2);
});

it('filters spec-show to one task and to named fields', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();

    expect(Console::call('partitura:spec-show', [
        'code' => 'US-001',
        '--fields' => 'title,status,dependencies',
    ]))->toBe(0);

    $listed = json_decode(Console::output(), true);

    expect($listed['data']['tasks'])->toHaveCount(2)
        ->and($listed['data']['tasks'][0])->toHaveKeys(['id', 'title', 'status'])
        ->and($listed['data']['tasks'][0])->not->toHaveKey('body')
        ->and($listed['data']['spec'])->toHaveKey('body');

    expect(Console::call('partitura:spec-show', [
        'code' => 'US-001',
        '--task' => 'TASK-02',
    ]))->toBe(0);

    $one = json_decode(Console::output(), true);

    // A story is read once, with the task list: asking for one task does not
    // send it again.
    expect($one['data']['tasks'])->toHaveCount(1)
        ->and($one['data']['tasks'][0]['id'])->toBe('TASK-02')
        ->and($one['data']['tasks'][0]['body'])->toContain('Write the tests')
        ->and($one['data']['spec']['code'])->toBe('US-001')
        ->and($one['data']['spec'])->not->toHaveKey('body')
        ->and($one['data'])->not->toHaveKey('story')
        ->and($one['data']['story_omitted'])->toBeTrue();

    expect(Console::call('partitura:spec-show', [
        'code' => 'US-001',
        '--task' => 'TASK-02',
        '--story' => true,
    ]))->toBe(0);

    $whole = json_decode(Console::output(), true);

    expect($whole['data']['spec'])->toHaveKey('body')
        ->and($whole['data'])->toHaveKey('story')
        ->and($whole['data'])->not->toHaveKey('story_omitted');

    expect(Console::call('partitura:spec-show', [
        'code' => 'US-001',
        '--task' => 'TASK-99',
    ]))->toBe(4);
});

it('filters spec-next with the same task and field options as spec-show', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();

    expect(Console::call('partitura:spec-next', [
        '--status' => 'PLANNED',
        '--fields' => 'title,status',
    ]))->toBe(0);

    $listed = json_decode(Console::output(), true);

    expect($listed['data']['spec']['code'])->toBe('US-001')
        ->and($listed['data']['tasks'])->toHaveCount(2)
        ->and($listed['data']['tasks'][0])->toHaveKeys(['id', 'title', 'status'])
        ->and($listed['data']['tasks'][0])->not->toHaveKey('body');

    expect(Console::call('partitura:spec-next', [
        '--status' => 'PLANNED',
        '--task' => 'TASK-01',
    ]))->toBe(0);

    $one = json_decode(Console::output(), true);

    expect($one['data']['tasks'])->toHaveCount(1)
        ->and($one['data']['tasks'][0]['id'])->toBe('TASK-01')
        ->and($one['data']['spec'])->not->toHaveKey('body');
});

it('leaves the progress of the tools out of the quality findings', function (): void {
    $presented = service(CodeQualityService::class)->present([
        'ok' => true,
        'cs_fixer' => [
            'ok' => true,
            'exit_code' => 0,
            'output' => "PHP CS Fixer 3.90.0\n ............\n\nFound 0 of 12 files that can be fixed in 0.100 seconds, 20.00 MB memory used",
        ],
        'phpstan' => [
            'ok' => true,
            'exit_code' => 0,
            'output' => "Note: Using configuration file phpstan.neon.\n\n [OK] No errors",
        ],
    ]);

    expect($presented['ok'])->toBeTrue()
        ->and($presented['cs_fixer'])->not->toHaveKey('output')
        ->and($presented['cs_fixer']['summary'])->toBe('pass')
        ->and($presented['cs_fixer']['findings'])->toContain('Found 0 of 12 files that can be fixed in 0.100 seconds, 20.00 MB memory used')
        ->and($presented['cs_fixer']['findings'])->not->toContain('............')
        ->and($presented['phpstan']['findings'])->toContain('[OK] No errors');

    $verbose = service(CodeQualityService::class)->present([
        'ok' => false,
        'cs_fixer' => ['ok' => false, 'exit_code' => 8, 'output' => "  ..\n   1) src/Foo.php (single_quote)"],
        'phpstan' => ['ok' => true, 'exit_code' => 0, 'output' => '[OK] No errors'],
    ], true);

    expect($verbose['ok'])->toBeFalse()
        ->and($verbose['cs_fixer']['output'])->toContain('1) src/Foo.php')
        ->and($verbose['cs_fixer']['findings'])->toContain('1) src/Foo.php (single_quote)');
});

it('delegates autopilot plan and implement to one spec worker at a time', function (): void {
    $root = dirname(__DIR__, 2);
    $subagents = file_get_contents($root.'/resources/runtime-core-subagents.md');
    $autopilot = file_get_contents($root.'/skills/partitura-autopilot/SKILL.md');
    $guideline = file_get_contents($root.'/INSTRUCTIONS.md');

    $worker = file_get_contents($root.'/resources/runtime-spec-worker.md');

    // The worker contract is its own file: only autopilot and its workers read it.
    expect($worker)->toContain('## Spec worker (autopilot)')
        ->and($worker)->toContain('no AskQuestion')
        ->and($subagents)->toContain('Never parallelize specs')
        ->and($subagents)->not->toContain('### Spec worker (autopilot)')
        ->and($subagents)->not->toContain('does not fork implement/plan');

    expect($autopilot)->toContain('One spec worker at a time')
        ->and($autopilot)->toContain('`effort` is `ECO`')
        ->and($autopilot)->not->toContain('Never spawn sub-agents in autopilot');

    expect($guideline)->toContain('Spec worker')
        ->and($guideline)->toContain('does not read `runtime-delivery`')
        ->and($guideline)->not->toContain('Sub-agents are readonly and never run');

    $index = file_get_contents($root.'/resources/shared-runtime.md');

    expect($index)->toContain('delegating autopilot parent does not read')
        ->and($autopilot)->toContain('Do not read `runtime-delivery`')
        ->and($subagents)->toContain('Do not return the diff')
        ->and($subagents)->toContain('at most 8 bullets');
});
