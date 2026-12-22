<?php

declare(strict_types=1);

use Partitura\Support\ContextManifest;
use Partitura\Support\SupportPolicy;

beforeEach(function (): void {
    $this->stackComposer = is_file(project_path('composer.json')) ? (string) file_get_contents(project_path('composer.json')) : null;
});

afterEach(function (): void {
    if ($this->stackComposer !== null) {
        file_put_contents(project_path('composer.json'), $this->stackComposer);
    }

    if (is_file(project_path('composer.lock'))) {
        unlink(project_path('composer.lock'));
    }
});

it('serves the About page with the stack and its support windows', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    file_put_contents(project_path('composer.lock'), json_encode([
        'packages' => [
            ['name' => 'symfony/framework-bundle', 'version' => 'v7.2.9', 'type' => 'library', 'require' => ['php' => '>=8.2']],
            ['name' => 'easycorp/easyadmin-bundle', 'version' => 'v4.24.0', 'type' => 'library', 'require' => []],
        ],
        'packages-dev' => [],
    ]));

    $html = $this->get('/partitura/about')
        ->assertOk()
        ->assertSee('About')
        ->assertSee('Packages that shape an upgrade')
        ->assertSee('EasyAdmin')
        ->assertSee('7.2.9')
        ->assertSee('Files that pin a version')
        ->assertSee('php bin/console partitura:upgrade-check --symfony='.SupportPolicy::latest('symfony'))
        ->getContent();

    // Symfony 7.2 is past its end of life on the day of the table and after.
    expect($html)->toContain('Symfony 7.2 is past its end of life');
});

it('puts About, SBOM, and the plan download in the dashboard', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $html = $this->get('/partitura')->assertOk()->getContent();

    expect($html)->toContain('>SBOM</a>', '>About</a>')
        ->and(strpos($html, '>About</a>'))->toBeGreaterThan(strpos($html, '>Design</a>'))
        ->and(strpos($html, '>About</a>'))->toBeLessThan(strpos($html, '>Settings</a>'))
        ->and(strpos($html, '>SBOM</a>'))->toBeGreaterThan(strpos($html, '>Security</a>'));

    $this->get('/partitura/plan')->assertOk()->assertSee('Download plan (.md)');
});

it('exports the plan — epics, stories, tasks, milestones, forecast — as Markdown', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    addSpec(['code' => 'US-001', 'title' => 'Login', 'priority' => 'HIGH', 'points' => 3, 'epic' => ['code' => 'EP-001', 'title' => 'Auth', 'objective' => 'People can sign in'], 'body' => validSpecBody()."\n\n**Release:** 0.1.0"]);
    addSpec(['code' => 'US-002', 'title' => 'Profile', 'priority' => 'MEDIUM', 'points' => 2, 'epic' => ['code' => 'EP-001', 'title' => 'Auth'], 'body' => validSpecBody()."\n\n**Blocked by:** US-001"]);
    addSpec(['code' => 'US-003', 'title' => 'Footer', 'priority' => 'LOW', 'points' => 1]);
    planSpec('US-001');
    $this->console('partitura:schedule-set', ['--label' => 'Beta', '--deadline' => '2030-01-15'])->assertSuccessful();

    $response = $this->get('/partitura/plan/plan.md');
    $response->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');

    $markdown = (string) $response->getContent();

    expect($response->headers->get('Content-Disposition'))->toContain('-plan-')
        ->and($markdown)->toContain(
            '# Plan',
            '| User stories | 3 (0 done) |',
            '| Story points | 6 (0 done) |',
            '## Milestones',
            '| Beta | 2030-01-15 |',
            '## Delivery order',
            '## EP-001 — Auth',
            'People can sign in',
            '| US-001 — Login | PLANNED | HIGH | 3 | 0.1.0 | — | 0 of 2 |',
            '| US-002 — Profile | TODO | MEDIUM | 2 | — | US-001 |',
            '### US-001 — Login',
            '| TASK-01 | Create model | TODO | implementation |',
            '| TASK-02 | Write tests | TODO | test |',
            '## Stories without an epic',
            'US-003 — Footer',
        );

    // US-002 waits for US-001: it comes after it in the delivery order.
    expect(strpos($markdown, '| 1 | US-001 — Login |'))->not->toBeFalse()
        ->and(strpos($markdown, '| 2 | US-002 — Profile |'))->toBeGreaterThan((int) strpos($markdown, '| 1 | US-001 — Login |'));
});

it('ships the upgrade and vendor skills with their context and their rules', function (): void {
    $root = dirname(__DIR__, 2);

    foreach (['symfony-upgrade' => 'partitura:upgrade-check --symfony=', 'php-upgrade' => 'partitura:upgrade-check --php=', 'db-upgrade' => 'partitura:upgrade-check --db=', 'vendor-check' => 'partitura:vendor-audit'] as $skill => $command) {
        $body = (string) file_get_contents("{$root}/skills/partitura-{$skill}/SKILL.md");

        expect($body)->toStartWith("---\nname: partitura-{$skill}\n")
            ->toContain("php bin/console partitura:context {$skill}", $command, 'Italian:')
            ->and(strlen($body))->toBeLessThanOrEqual(11000, "partitura-{$skill} is over 11 KB")
            ->and(ContextManifest::skills())->toHaveKey($skill);
    }

    foreach (['symfony-upgrade', 'php-upgrade', 'db-upgrade'] as $skill) {
        $body = (string) file_get_contents("{$root}/skills/partitura-{$skill}/SKILL.md");

        // Nothing changes before the user chooses; the protocol is cited, not restated.
        expect($body)->toContain('No file changes before the user picks `now`', 'Upgrade Protocol', '`upgrade-1.md`');
    }

    expect((string) file_get_contents("{$root}/skills/partitura-db-upgrade/SKILL.md"))->toContain('Never connect to, migrate, copy from, or change a production or shared database')
        ->and((string) file_get_contents("{$root}/skills/partitura-vendor-check/SKILL.md"))->toContain('Never waive on your own')
        ->and((string) file_get_contents("{$root}/INSTRUCTIONS.md"))->toContain('`mate-partitura-symfony-upgrade`', '`mate-partitura-php-upgrade`', '`mate-partitura-db-upgrade`', '`mate-partitura-vendor-check`')
        ->and((string) file_get_contents("{$root}/skills/partitura-review/SKILL.md"))->toContain('php bin/console partitura:checkpoint-scan')
        ->and((string) file_get_contents("{$root}/skills/partitura-ship/SKILL.md"))->toContain('partitura:vendor-audit --gate', 'partitura:checkpoint-scan');
});
