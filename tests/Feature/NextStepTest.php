<?php

declare(strict_types=1);

use Partitura\Mcp\BacklogListTool;
use Partitura\Mcp\NextStepTool;
use Partitura\Service\GitService;
use Partitura\Service\SpecService;
use Partitura\Support\StatusMoved;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\McpCall;

/**
 * @return array<string, mixed>
 */
function nextStep(): array
{
    expect(Console::call('partitura:next'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['kind'])->toBe('next_step');

    return $envelope['data'];
}

function askingBody(): string
{
    return validSpecBody()."\n\n**Open Questions**\n- [ ] Q-1: Which provider signs the users in?\n";
}

beforeEach(function (): void {
    option('verify.gate', false);
});

it('walks one story from an empty project to the review', function (): void {
    expect(nextStep()['state'])->toBe('install');

    $this->console('partitura:install')->assertSuccessful();
    expect(nextStep())->toMatchArray(['state' => 'prd', 'skill' => 'mate-partitura-inception']);

    file_put_contents(project_path('.partitura/docs/PRD.md'), validPrd());
    expect(nextStep())->toMatchArray(['state' => 'backlog', 'skill' => 'mate-partitura-spec']);

    addSpec();
    expect(nextStep())->toMatchArray(['state' => 'plan', 'skill' => 'mate-partitura-plan'])
        ->and(nextStep()['story']['code'])->toBe('US-001');

    planSpec();
    expect(nextStep())->toMatchArray(['state' => 'start', 'command' => 'php bin/console partitura:spec-start US-001']);

    // Each transition says what follows: the agent does not ask again.
    expect(Console::call('partitura:spec-start', ['code' => 'US-001']))->toBe(0);
    $started = json_decode(Console::output(), true)['data']['next'];
    expect($started)->toMatchArray(['state' => 'implement', 'command' => 'php bin/console partitura:spec-show US-001 --task=TASK-01'])
        ->and($started['task'])->toBe(['id' => 'TASK-01', 'title' => 'Create model'])
        ->and(nextStep()['task']['id'])->toBe('TASK-01')
        ->and(nextStep()['story']['tasks'])->toBe(['total' => 2, 'done' => 0]);

    expect(Console::call('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01']))->toBe(0);
    $done = json_decode(Console::output(), true)['data'];
    expect($done['progress'])->toBe(['total' => 2, 'done' => 1])
        ->and($done['next']['task']['id'])->toBe('TASK-02')
        ->and($done)->not->toHaveKey('warnings');

    Console::call('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-02']);
    expect(nextStep())->toMatchArray(['state' => 'submit', 'command' => 'php bin/console partitura:spec-review US-001']);

    Console::call('partitura:spec-review', ['code' => 'US-001']);
    expect(nextStep())->toMatchArray(['state' => 'review', 'person' => true])
        ->and(nextStep())->not->toHaveKey('command');

    Console::call('partitura:spec-approve', ['code' => 'US-001']);
    expect(nextStep()['state'])->toBe('done');
});

it('asks for the verification while the criteria are not proven', function (): void {
    option('verify.gate', true);
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => str_replace(['- [ ] Happy path', '- [ ] Error case'], ['- [ ] AC-1: WHEN a user signs in, the app SHALL open the account — verify: test', '- [ ] AC-2: IF the password is wrong, the app SHALL refuse it — verify: test'], validSpecBody())]);
    planSpec();
    Console::call('partitura:spec-start', ['code' => 'US-001']);
    completeTasks();

    expect(nextStep())->toMatchArray(['state' => 'verify', 'command' => 'php bin/console partitura:verify US-001']);
});

it('says which tasks are ready together, and what holds the others', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    $plan = planPayload();
    $plan['tasks'][] = ['id' => 'TASK-03', 'title' => 'Write the docs', 'type' => 'implementation', 'status' => 'TODO', 'body' => "## Description\nDocs."];
    Console::call('partitura:spec-plan', ['code' => 'US-001', '--file' => payloadFile($plan, 'tmp-plan.yaml')]);
    Console::call('partitura:spec-start', ['code' => 'US-001']);

    expect(nextStep()['task'])->toBe(['id' => 'TASK-01', 'title' => 'Create model', 'also_ready' => ['TASK-03']]);
});

it('goes past a story with an open question, and says that somebody must answer', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => askingBody(), 'priority' => 'CRITICAL']);
    expect(nextStep())->toMatchArray(['state' => 'answer', 'command' => 'php bin/console partitura:spec-answer US-001 Q-1 --answer="…"']);

    addSpec(['code' => 'US-002', 'title' => 'Logout', 'priority' => 'LOW']);
    $step = nextStep();

    expect($step)->toMatchArray(['state' => 'plan'])
        ->and($step['story']['code'])->toBe('US-002')
        ->and($step['attention'])->toBe([['kind' => 'questions', 'specs' => ['US-001'], 'say' => 'US-001 has an open question.']]);
});

it('says when every story left waits for another one', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => "**Blocked by:** US-002\n\n".validSpecBody()]);
    addSpec(['code' => 'US-002', 'title' => 'Logout', 'body' => "**Blocked by:** US-001\n\n".validSpecBody()]);
    planSpec();
    planSpec('US-002');

    expect(nextStep()['state'])->toBe('blocked')
        ->and(nextStep()['say'])->toContain('US-001 is blocked by US-002 (PLANNED)');
});

it('sends the work back to the branch of the story in progress', function (): void {
    withStoryBranches(function (string $root, SpecService $specs, GitService $git): void {
        addSpec();
        addSpec(['code' => 'US-002', 'title' => 'Logout']);
        planSpec();
        planSpec('US-002');
        expect(Console::call('partitura:spec-start', ['code' => 'US-001']))->toBe(0);
        expect(nextStep())->toMatchArray(['state' => 'implement'])
            ->and(nextStep()['git'])->toMatchArray(['branch' => 'feature/US-001-login', 'story_branch' => 'feature/US-001-login']);

        shell_exec('cd '.escapeshellarg($root).' && git add -A && git commit -qm "chore: workflow" && git checkout -q -b elsewhere');
        expect(nextStep())->toMatchArray(['state' => 'branch', 'command' => 'php bin/console partitura:spec-branch US-001'])
            ->and(nextStep()['git']['branch'])->toBe('elsewhere');
    });
});

it('does not write over a status another session changed meanwhile', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();
    $specs = service(SpecService::class);

    $specs->setStatus('US-001', 'IN PROGRESS', ['PLANNED']);

    expect(fn () => $specs->setStatus('US-001', 'IN PROGRESS', ['PLANNED']))->toThrow(StatusMoved::class, 'US-001 moved to IN PROGRESS meanwhile')
        ->and(fn () => $specs->approve('US-001', null, ['REVIEW']))->toThrow(StatusMoved::class)
        ->and(fn () => $specs->requestChanges('US-001', 'Again.', ['REVIEW']))->toThrow(StatusMoved::class)
        ->and($specs->find('US-001')['status'])->toBe('IN PROGRESS')
        ->and(array_column($specs->find('US-001')['status_history'], 'status'))->toBe(['PLANNED', 'IN PROGRESS']);
});

it('tells who closes a task of a story nobody started', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();
    expect(Console::call('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01']))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['warnings'][0])->toContain('US-001 is PLANNED, not IN PROGRESS')
        ->and($data)->not->toHaveKey('next');
});

it('lists what is open, and counts what it leaves out', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    foreach (['US-001' => 'DONE', 'US-002' => 'TODO', 'US-003' => 'TODO', 'US-004' => 'DONE'] as $code => $status) {
        addSpec(['code' => $code, 'title' => "Story {$code}"]);
        service(SpecService::class)->setStatus($code, $status);
    }

    Console::call('partitura:spec-list', ['--open' => true]);
    $open = json_decode(Console::output(), true)['data'];
    expect(array_column($open['items'], 'code'))->toBe(['US-002', 'US-003'])
        ->and($open['summary'])->toMatchArray(['count' => 4, 'last_code' => 'US-004', 'not_listed' => 2, 'codes' => ['US-002', 'US-003'], 'by_status' => ['DONE' => 2, 'TODO' => 2]]);

    Console::call('partitura:spec-list', ['--limit' => 3]);
    expect(json_decode(Console::output(), true)['data'])->items->toHaveCount(3)->summary->not_listed->toBe(1);

    expect(Console::call('partitura:spec-list', ['--limit' => 'many']))->toBe(2);

    McpCall::tool(BacklogListTool::class, ['open' => true, 'limit' => 1])->assertHasNoErrors()->assertSee('US-002')->assertDontSee('US-001"');
    McpCall::tool(NextStepTool::class)->assertHasNoErrors()->assertSee('US-002 is next in the backlog');
});

it('prints the same answer in plain lines for people and session hooks', function (): void {
    expect(Console::call('partitura:next', ['--session-start' => true]))->toBe(0)
        ->and(trim(Console::output()))->toBe('');

    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    Console::call('partitura:next', ['--human' => true]);

    expect(Console::output())->toContain('US-001 is next in the backlog: plan it.')
        ->toContain('Skill: /mate-partitura-plan US-001')
        ->toContain('Backlog: 1 TODO')
        ->not->toContain('{');
});

it('sets up Claude Code beside what the project has, and takes only that away', function (): void {
    $path = project_path('.claude/settings.json');
    @mkdir(dirname($path), 0755, true);
    $own = ['env' => new stdClass(), 'hooks' => ['SessionStart' => [['matcher' => 'startup', 'hooks' => [['type' => 'command', 'command' => './greet.sh']]]]], 'permissions' => ['allow' => ['Bash(npm test:*)'], 'deny' => ['Read(.env)']]];
    file_put_contents($path, json_encode($own));

    try {
        expect(Console::call('partitura:claude-setup'))->toBe(0);
        $first = (string) file_get_contents($path);
        $settings = json_decode($first, true);

        expect($settings['hooks']['SessionStart'])->toHaveCount(2)
            ->and($settings['hooks']['SessionStart'][1]['hooks'][0]['command'])->toContain('php bin/console partitura:next --session-start')
            ->and($settings['permissions']['allow'])->toContain('Bash(npm test:*)', 'Bash(php bin/console partitura:spec-show:*)')
            ->and($settings['permissions']['allow'])->not->toContain('Bash(php bin/console partitura:quality:*)')
            ->and($settings['permissions']['deny'])->toBe(['Read(.env)'])
            ->and($first)->toContain('"env": {}');

        // Twice is once, and a new way to call the console replaces the old one.
        Console::call('partitura:claude-setup');
        expect(json_decode(Console::output(), true)['data']['changed'])->toBeFalse();
        option('console', 'ddev console');
        Console::call('partitura:claude-setup');
        expect((string) file_get_contents($path))->toContain('Bash(ddev console partitura:next:*)')->not->toContain('php bin/console partitura');

        Console::call('partitura:claude-setup', ['--remove' => true]);
        expect(json_decode((string) file_get_contents($path)))->toEqual(json_decode((string) json_encode($own)));

        file_put_contents($path, '{ broken');
        expect(Console::call('partitura:claude-setup'))->toBe(4)
            ->and((string) file_get_contents($path))->toBe('{ broken');
    } finally {
        @unlink($path);
        @rmdir(dirname($path));
    }
});

it('shows the next step on the Board, with the skill to paste', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->get('/partitura')->assertOk()->assertDontSee('data-copy-skill="', false);

    addSpec();
    option('agent.enabled', false);
    $this->get('/partitura')->assertOk()
        ->assertSee('is next in the backlog: plan it.')
        ->assertSee('data-copy-skill="/mate-partitura-plan US-001"', false)
        ->assertDontSee('Open in Agent');

    option('agent.enabled', true);
    $this->get('/partitura')->assertOk()->assertSee('Open in Agent');
});
