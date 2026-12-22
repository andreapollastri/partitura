<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\PlanService;
use Partitura\Service\SpecService;
use Partitura\Service\ValidationService;

it('validates spec payload structure', function (): void {
    $validation = service(ValidationService::class);

    $result = $validation->validateSpecPayload(specsPayload());

    expect($result['ok'])->toBeTrue();
});

it('adds and lists specs via services', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $specs = service(SpecService::class);
    $specs->add(specsPayload()['specs']);

    $list = $specs->list();

    expect($list['summary']['codes'])->toContain('US-001');
});

it('emits json envelope from config-show command', function (): void {
    $this->console('partitura:config-show')
        ->assertSuccessful()
        ->expectsOutputToContain('"schema":"partitura/v1"');
});

it('walks a spec through the whole workflow', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec();
    planSpec();

    $specs = service(SpecService::class);
    expect($specs->find('US-001')['status'])->toBe('PLANNED');

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    expect($specs->find('US-001')['status'])->toBe('IN PROGRESS');

    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01'])->assertSuccessful();
    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-02'])->assertSuccessful();

    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();
    expect($specs->find('US-001')['status'])->toBe('REVIEW');

    $this->console('partitura:spec-approve', ['code' => 'US-001'])->assertSuccessful();

    $spec = $specs->find('US-001');
    expect($spec['status'])->toBe('DONE')
        ->and($spec['status_history'])->toHaveCount(4);
});

it('ticks completion criteria checkboxes when a task is done', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec();

    $payload = planPayload();
    $payload['tasks'][0]['body'] = "## Description\nCreate the model.\n\n## Completion Criteria\n- [ ] Model exists\n- [ ] Migration runs";
    $this->console('partitura:spec-plan', ['code' => 'US-001', '--file' => payloadFile($payload, 'tmp-plan.yaml')])
        ->assertSuccessful();

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01'])->assertSuccessful();

    $tasks = service(PlanService::class)->read('US-001')['tasks'];

    expect($tasks[0]['status'])->toBe('DONE')
        ->and($tasks[0]['body'])->toContain('- [x] Model exists')
        ->and($tasks[0]['body'])->toContain('- [x] Migration runs')
        ->and($tasks[0]['body'])->not->toContain('- [ ]')
        ->and($tasks[1]['status'])->toBe('TODO');
});

it('ticks acceptance criteria checkboxes when a spec is approved', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec();
    planSpec();

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01'])->assertSuccessful();
    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-02'])->assertSuccessful();
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();

    expect(service(SpecService::class)->find('US-001')['body'])->toContain('- [ ] Happy path');

    initTestGitRepository('Merge pull request #12 from user/feature/US-001-login');

    $this->console('partitura:spec-approve', ['code' => 'US-001'])->assertSuccessful();

    $spec = service(SpecService::class)->find('US-001');

    expect($spec['status'])->toBe('DONE')
        ->and($spec['body'])->toContain('- [x] Happy path')
        ->and($spec['body'])->toContain('- [x] Error case')
        ->and($spec['body'])->not->toContain('- [ ]')
        ->and($spec['merge_commit']['subject'] ?? null)->toBe('Merge pull request #12 from user/feature/US-001-login');
});

it('sends a spec back to todo with rework feedback', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec();
    planSpec();

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    completeTasks();
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();

    $feedback = payloadFile(['markdown' => 'Please handle the empty-password case.'], 'tmp-feedback.yaml');

    $this->console('partitura:spec-request-changes', ['code' => 'US-001', '--file' => $feedback])
        ->assertSuccessful();

    $spec = service(SpecService::class)->find('US-001');

    expect($spec['status'])->toBe('TODO')
        ->and($spec['rework'])->toBeTrue()
        ->and($spec['body'])->toContain('## Rework Feedback')
        ->and($spec['body'])->toContain('empty-password');
});

it('blocks review and approval until the tasks are done', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec();
    planSpec();

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();

    // Incomplete tasks block REVIEW unless forced.
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertExitCode(4);
    $this->console('partitura:spec-review', ['code' => 'US-001', '--force' => true])->assertSuccessful();

    // Incomplete tasks block approval unless forced.
    $this->console('partitura:spec-approve', ['code' => 'US-001'])->assertExitCode(4);
    $this->console('partitura:spec-approve', ['code' => 'US-001', '--force' => true])->assertSuccessful();

    expect(service(SpecService::class)->find('US-001')['status'])->toBe('DONE');
});

it('keeps the status line of the spec body in step with the backlog', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec(['body' => "#### US-001: Login\n\n**Epic:** EP-001 | **Priority:** HIGH | **Points:** 3 | **Status:** TODO\n**Blocked by:** -\n\n".validSpecBody()."\n\n> From the ticket: **Status:** TODO\n"]);
    $status = static fn (): string => (string) preg_replace('/^.*?\*\*Status:\*\* ([^|\n]+).*$/s', '$1', service(SpecService::class)->find('US-001')['body']);

    planSpec();
    expect($status())->toBe('PLANNED');

    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    expect($status())->toBe('IN PROGRESS');

    completeTasks();
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();
    expect($status())->toBe('REVIEW');

    $this->console('partitura:spec-request-changes', ['code' => 'US-001', '--file' => payloadFile(['markdown' => 'Handle the empty password.'], 'tmp-feedback.yaml')])->assertSuccessful();
    expect($status())->toBe('TODO');

    planSpec();
    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    $this->console('partitura:spec-review', ['code' => 'US-001', '--force' => true])->assertSuccessful();
    $this->console('partitura:spec-approve', ['code' => 'US-001', '--force' => true])->assertSuccessful();

    $body = service(SpecService::class)->find('US-001')['body'];

    expect($status())->toBe('DONE')
        ->and($body)->toContain('**Points:** 3 | **Status:** DONE')
        ->and($body)->toContain('> From the ticket: **Status:** TODO');
});
