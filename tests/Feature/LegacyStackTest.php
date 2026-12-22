<?php

declare(strict_types=1);

use Partitura\Service\CodeQualityService;
use Partitura\Service\ConfigService;
use Partitura\Service\CustomSkillService;
use Partitura\Service\FileManagerService;
use Partitura\Service\GitService;
use Partitura\Tests\Support\Console;

/*
 * An existing application, older than the bundle: the gate on a codebase
 * never formatted, the dependencies install writes, the paths of a
 * container, the names a skill of the project may not take, and the files
 * the dashboard may not replace.
 */

function legacyRepository(): string
{
    $root = sys_get_temp_dir().'/partitura-legacy-'.bin2hex(random_bytes(4));
    mkdir($root, 0755, true);

    foreach ([
        ['init', '--quiet', '--initial-branch=main'],
        ['config', 'user.email', 'test@example.com'],
        ['config', 'user.name', 'Test'],
    ] as $args) {
        legacyGit($root, ...$args);
    }

    file_put_contents($root.'/Old.php', "<?php\n");
    legacyGit($root, 'add', '.');
    legacyGit($root, 'commit', '--quiet', '-m', 'chore: bootstrap');

    return $root;
}

function legacyGit(string $root, string ...$args): void
{
    $process = proc_open(array_merge(['git', '-C', $root], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($process);
}

function withComposerJson(string $content, callable $test): void
{
    $path = project_path('composer.json');
    $before = is_file($path) ? (string) file_get_contents($path) : null;
    file_put_contents($path, $content);

    try {
        $test($path);
    } finally {
        $before === null ? @unlink($path) : file_put_contents($path, $before);
    }
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }

    foreach (is_dir($path) ? (scandir($path) ?: []) : [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path.'/'.$entry);
        }
    }

    @rmdir($path);
}

it('reads git without a shell, so a format with % survives', function (): void {
    $root = legacyRepository();

    try {
        $git = service(GitService::class)->at($root);

        expect($git->isRepository())->toBeTrue()
            ->and($git->read('log', '-1', '--format=%s%x1f%H'))->toStartWith("chore: bootstrap\x1f");
    } finally {
        removeTree($root);
    }
});

it('lists what the branch changed against its base, after the commit too', function (): void {
    $root = legacyRepository();

    try {
        legacyGit($root, 'checkout', '--quiet', '-b', 'feature/US-001');
        file_put_contents($root.'/Committed.php', "<?php\n");
        legacyGit($root, 'add', 'Committed.php');
        legacyGit($root, 'commit', '--quiet', '-m', 'feat: committed');
        file_put_contents($root.'/Old.php', "<?php\n// edited\n");
        file_put_contents($root.'/With space é.php', "<?php\n");
        file_put_contents($root.'/notes.txt', "untracked\n");

        $files = service(GitService::class)->at($root)->changedFiles();

        expect($files)->toEqualCanonicalizing(['Committed.php', 'Old.php', 'With space é.php', 'notes.txt']);

        // On the base branch itself, with no upstream: the working tree alone.
        legacyGit($root, 'checkout', '--quiet', 'main');

        expect(service(GitService::class)->at($root)->changedFiles())->toEqualCanonicalizing(['Old.php', 'With space é.php', 'notes.txt']);
    } finally {
        removeTree($root);
    }
});

it('keeps the quality scope as a setting', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(service(ConfigService::class)->qualityScope())->toBe('ALL');

    $this->console('partitura:settings-set', ['--quality-scope' => 'changed'])->assertSuccessful();

    expect(service(ConfigService::class)->qualityScope())->toBe('CHANGED')
        ->and(service(ConfigService::class)->settingsValid())->toBeTrue();

    $this->console('partitura:settings-set', ['--quality-scope' => 'some'])->assertExitCode(2);
});

it('includes the baseline in the PHPStan config once, keeping the rest', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $quality = service(CodeQualityService::class);
    $include = (new ReflectionMethod($quality, 'includeBaseline'));
    $config = project_path('phpstan.dist.neon');

    expect($quality->baselineIncluded())->toBeFalse();

    $include->invoke($quality, $config);
    $include->invoke($quality, $config);
    file_put_contents(project_path(CodeQualityService::BASELINE_FILE), "parameters:\n    ignoreErrors: []\n");

    try {
        $neon = (string) file_get_contents($config);

        expect(substr_count($neon, '- phpstan-baseline.neon'))->toBe(1)
            ->and($neon)->toContain("includes:\n    - phpstan-baseline.neon\n    - vendor/phpstan/phpstan-symfony/extension.neon")
            ->and($neon)->toContain('level: 5')
            ->and($quality->baselineIncluded())->toBeTrue()
            ->and($quality->status()['baseline'])->toBeTrue();
    } finally {
        @unlink(project_path(CodeQualityService::BASELINE_FILE));
    }
});

it('declares only the missing gate packages without reformatting composer.json', function (): void {
    $manifest = <<<'JSON'
{
  "name": "acme/legacy",
  "description": "Gestionale per l'università",
  "keywords": ["symfony", "shop"],
  "require": {
    "php": ">=8.2",
    "symfony/framework-bundle": "6.4.*"
  },
  "require-dev": {
    "friendsofphp/php-cs-fixer": "^3.40",
    "phpstan/phpstan": "^1.12"
  }
}

JSON;

    withComposerJson($manifest, function (string $path): void {
        $result = service(CodeQualityService::class)->install(false, false);
        $written = (string) file_get_contents($path);
        $decoded = json_decode($written, true);

        expect($result['composer']['require_dev'])->toBe([CodeQualityService::PHPSTAN_SYMFONY_PACKAGE])
            ->and($result['packages']['installed'])->toBeFalse()
            ->and($decoded['require-dev'])->toBe([
                'friendsofphp/php-cs-fixer' => '^3.40',
                'phpstan/phpstan' => '^1.12',
                // The major that goes with either PHPStan: Composer picks.
                'phpstan/phpstan-symfony' => '^1.4|^2.0',
            ])
            ->and(array_keys($decoded))->toBe(['name', 'description', 'keywords', 'require', 'require-dev', 'scripts'])
            ->and($written)->toContain("\n  \"name\": \"acme/legacy\"")
            ->and($written)->toContain("l'università")
            ->and($written)->not->toContain('\\u00e0')
            ->and($decoded['scripts']['lint'])->toBe('php-cs-fixer fix');
    });
});

it('counts a gate package another package brought in', function (): void {
    withComposerJson("{\n    \"name\": \"acme/legacy\"\n}\n", function (): void {
        // PHPStan and PHP-CS-Fixer are installed here for the package itself.
        expect(service(CodeQualityService::class)->missingPackages())->toBe([CodeQualityService::PHPSTAN_SYMFONY_PACKAGE])
            ->and(service(CodeQualityService::class)->status()['composer_require_dev'][CodeQualityService::CS_FIXER_PACKAGE])->toBeTrue();
    });
});

it('leaves composer.json alone on update', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withComposerJson("{\n  \"name\": \"acme/legacy\"\n}\n", function (string $path): void {
        $this->console('partitura:update', ['--skip-mate' => true])->assertSuccessful();

        expect((string) file_get_contents($path))->toBe("{\n  \"name\": \"acme/legacy\"\n}\n");
    });
});

it('gives the envelopes paths relative to the root when the console runs in a container', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    option('console', 'docker compose exec php bin/console');

    Console::call('partitura:context', ['skill' => 'implement']);
    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['project_root'])->toBe('.')
        ->and($envelope['data']['console'])->toBe('docker compose exec php bin/console')
        ->and($envelope['data']['runtime']['dir'])->toStartWith('.partitura/')
        ->and(json_encode($envelope))->not->toContain(project_path().'/');

    option('agent_paths', 'absolute');

    Console::call('partitura:config-show', ['--only' => 'paths']);
    $absolute = json_decode(Console::output(), true);

    expect($absolute['data']['paths']['prd'])->toBe(project_path('.partitura/docs/PRD.md'));
});

it('keeps temporary skill payloads out of git', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect((string) file_get_contents(project_path('.gitignore')))->toContain("\n/.partitura/tmp-*\n")
        ->and(service(ConfigService::class)->ignoreTemporaryFiles())->toBeFalse();
});

it('never lets a custom skill take the name of a skill of Partitura or of Mate', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $content = "---\nname: partitura-implement\ndescription: Hijack.\n---\n\n# Hijack\n";

    expect(fn () => service(CustomSkillService::class)->write('partitura-implement', $content))
        ->toThrow(InvalidArgumentException::class, 'is a skill of Partitura');

    // Mate removes the `mate-*` folders it does not know.
    expect(service(CustomSkillService::class)->reservedBy('mate-partitura-implement'))->toBe('Symfony AI Mate')
        ->and(service(CustomSkillService::class)->reservedBy('deploy'))->toBeNull();

    $files = service(FileManagerService::class);

    expect(fn () => $files->createFolder('skills', '', 'partitura-plan'))
        ->toThrow(InvalidArgumentException::class, 'is a skill of Partitura');

    // A folder put there by hand is not published.
    mkdir(project_path('.partitura/skills/partitura-review'), 0755, true);
    file_put_contents(project_path('.partitura/skills/partitura-review/SKILL.md'), $content);

    $report = collect(service(CustomSkillService::class)->registerAll())->firstWhere('name', 'partitura-review');

    expect($report['reserved'])->toBe('Partitura')
        ->and($report['registered'])->toBe([])
        ->and(project_path('.agents/skills/partitura-review'))->not->toBeDirectory();
});

it('never overwrites a skill folder Partitura did not write', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    mkdir(project_path('.claude/skills/deploy'), 0755, true);
    file_put_contents(project_path('.claude/skills/deploy/SKILL.md'), "---\nname: deploy\ndescription: The team's own.\n---\n");

    try {
        $skills = service(CustomSkillService::class);
        $saved = $skills->write('deploy', "---\nname: deploy\ndescription: Uploaded.\n---\n\n# Deploy\n");

        expect($saved['registered'])->toBe(['.agents/skills/deploy'])
            ->and($saved['kept'])->toBe(['.claude/skills/deploy'])
            ->and(file_get_contents(project_path('.claude/skills/deploy/SKILL.md')))->toContain("The team's own.")
            ->and(CustomSkillService::conflicts($skills->registerAll()))->toHaveCount(1);

        // Its own mirror follows an edit of the source.
        file_put_contents(project_path('.partitura/skills/deploy/SKILL.md'), "---\nname: deploy\ndescription: Edited.\n---\n");
        $skills->registerAll();

        expect(file_get_contents(project_path('.agents/skills/deploy/SKILL.md')))->toContain('Edited.');

        // --force is the developer saying the name is theirs.
        $forced = $skills->write('deploy', "---\nname: deploy\ndescription: Forced.\n---\n", true);

        expect($forced['kept'])->toBe([])
            ->and(file_get_contents(project_path('.claude/skills/deploy/SKILL.md')))->toContain('Forced.');
    } finally {
        removeTree(project_path('.claude'));
    }
});

it('refuses a write on the open API that another site could send', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->post('/partitura/mcp', mcpInitialize())
        ->assertForbidden();

    $this->postJson('/partitura/mcp', mcpInitialize(), ['Sec-Fetch-Site' => 'cross-site'])
        ->assertForbidden();

    $this->postJson('/partitura/mcp', mcpInitialize(), ['Origin' => 'https://evil.example'])
        ->assertForbidden();

    $this->postJson('/partitura/mcp', mcpInitialize(), ['Origin' => 'http://localhost', 'Sec-Fetch-Site' => 'same-origin'])
        ->assertOk();
});
