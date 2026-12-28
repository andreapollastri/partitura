<?php

declare(strict_types=1);

use Partitura\Service\CodeQualityService;
use Partitura\Tests\Support\Console;

/**
 * Stands in for a tool of the gate: answers one JSON report and writes down
 * the arguments it was called with.
 */
function fakeQualityTool(string $tool, string $report, int $exit = 0, string $said = ''): void
{
    @mkdir(project_path('vendor/bin'), 0755, true);
    file_put_contents(project_path('vendor/bin/'.$tool), "#!/usr/bin/env php\n<?php\n"
        .'file_put_contents(__DIR__.'.var_export('/'.$tool.'.args', true).', json_encode(array_slice($argv, 1)));'."\n"
        .'file_put_contents(__DIR__.'.var_export('/'.$tool.'.env', true).', (string) getenv("PHP_CS_FIXER_IGNORE_ENV"));'."\n"
        .'fwrite(STDERR, '.var_export($said, true).");\n"
        .'echo '.var_export($report, true).";\nexit({$exit});\n");
}

/**
 * @return list<string>
 */
function qualityToolArguments(string $tool): array
{
    return json_decode((string) file_get_contents(project_path('vendor/bin/'.$tool.'.args')), true);
}

const CLEAN_FIXER = '{"about":"PHP CS Fixer","files":[],"time":{"total":0.1},"memory":20}';
const CLEAN_PHPSTAN = '{"totals":{"errors":0,"file_errors":0},"files":[],"errors":[]}';

it('scaffolds the PHP-CS-Fixer and PHPStan config on install', function (): void {
    // The project of the suite declares the extension already: start from one that does not.
    $before = json_decode((string) file_get_contents(project_path('composer.json')), true);
    unset($before['require-dev'][CodeQualityService::PHPSTAN_SYMFONY_PACKAGE]);
    file_put_contents(project_path('composer.json'), json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

    $this->console('partitura:install')->assertSuccessful();

    $neon = (string) file_get_contents(project_path('phpstan.dist.neon'));

    expect($neon)->toContain('- vendor/phpstan/phpstan-symfony/extension.neon', 'level: 5', 'containerXmlPath: var/cache/dev/App_KernelDevDebugContainer.xml')
        ->and($neon)->toContain("    paths:\n        - config\n        - src\n")
        // No Doctrine in this project, and no folder that is not there.
        ->and($neon)->not->toMatch('/phpstan-doctrine|- tests|\{/')
        ->and((string) file_get_contents(project_path('.php-cs-fixer.dist.php')))->toContain("'@Symfony' => true");

    $composer = json_decode((string) file_get_contents(project_path('composer.json')), true);
    $present = service(CodeQualityService::class)->status()['composer_require_dev'];

    expect($present[CodeQualityService::CS_FIXER_PACKAGE])->toBeTrue()
        ->and($present[CodeQualityService::PHPSTAN_PACKAGE])->toBeTrue()
        ->and($present)->not->toHaveKey(CodeQualityService::PHPSTAN_DOCTRINE_PACKAGE)
        ->and($composer['require-dev'][CodeQualityService::PHPSTAN_SYMFONY_PACKAGE] ?? null)
        ->toBe(CodeQualityService::PACKAGE_CONSTRAINTS[CodeQualityService::PHPSTAN_SYMFONY_PACKAGE])
        ->and($composer['scripts']['lint'] ?? null)->toBe('php-cs-fixer fix')
        ->and($composer['scripts']['analyse'] ?? null)->toContain('phpstan analyse');
});

it('leaves out of the gate the bootstrap file of the recipe', function (): void {
    @mkdir(project_path('tests'), 0755, true);
    file_put_contents(project_path('tests/bootstrap.php'), "<?php\n");

    $this->console('partitura:install')->assertSuccessful();

    expect((string) file_get_contents(project_path('phpstan.dist.neon')))
        ->toContain("        - tests\n\n    # From the recipe")
        ->toContain("    excludePaths:\n        - tests/bootstrap.php\n\n    # Partitura minimum");
});

it('adds the Doctrine extension where there is Doctrine, and no include the installer makes', function (): void {
    $composer = json_decode((string) file_get_contents(project_path('composer.json')), true);
    $composer['require']['doctrine/orm'] = '^3.0';
    file_put_contents(project_path('composer.json'), json_encode($composer));

    $quality = service(CodeQualityService::class);

    expect($quality->status()['composer_require_dev'])->toHaveKey(CodeQualityService::PHPSTAN_DOCTRINE_PACKAGE);

    $quality->scaffold();
    expect((string) file_get_contents(project_path('phpstan.dist.neon')))->toContain('- vendor/phpstan/phpstan-doctrine/rules.neon');

    // The installer includes the extensions by itself, and twice is an error.
    $composer['require-dev']['phpstan/extension-installer'] = '^1.4';
    file_put_contents(project_path('composer.json'), json_encode($composer));
    $quality->scaffold(true);

    expect((string) file_get_contents(project_path('phpstan.dist.neon')))->toContain('includes: []')->not->toContain('extension.neon');

    (new ReflectionMethod($quality, 'includeBaseline'))->invoke($quality, project_path('phpstan.dist.neon'));

    expect((string) file_get_contents(project_path('phpstan.dist.neon')))->toContain("includes:\n    - phpstan-baseline.neon\n");
});

it('leaves the config a project has, under any of its names', function (): void {
    file_put_contents(project_path('phpstan.neon'), "includes:\n    - phpstan.dist.neon\n");
    file_put_contents(project_path('phpstan.dist.neon'), "parameters:\n    level: max\n");
    file_put_contents(project_path('.php-cs-fixer.php'), "<?php return new PhpCsFixer\\Config();\n");

    $quality = service(CodeQualityService::class);

    expect($quality->scaffold(true)['skipped'])->toContain('phpstan.neon', '.php-cs-fixer.php')
        ->and(project_path('.php-cs-fixer.dist.php'))->not->toBeFile()
        ->and((string) file_get_contents(project_path('phpstan.dist.neon')))->toBe("parameters:\n    level: max\n")
        // The level comes from the committed file the local one includes.
        ->and($quality->status()['phpstan_level'])->toBe(10)
        ->and($quality->status()['cs_fixer_config'])->toBeTrue();
});

it('reports code quality checks on doctor after install', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    Console::call('partitura:doctor');
    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['checks']['quality_cs_fixer'] ?? null)->toBeTrue()
        ->and($envelope['data']['checks']['quality_phpstan'] ?? null)->toBeTrue()
        ->and($envelope['data']['checks']['quality_packages'] ?? null)->toBeTrue()
        ->and($envelope['data']['quality']['min_phpstan_level'] ?? null)->toBe(CodeQualityService::MIN_PHPSTAN_LEVEL);
});

it('rejects PHPStan levels below the minimum on quality', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    file_put_contents(project_path('phpstan.dist.neon'), "parameters:\n    level: 3\n    paths:\n        - src\n");

    $this->console('partitura:quality')
        ->assertExitCode(2)
        ->expectsOutputToContain('PHPStan level must be at least 5');
});

it('answers one line per finding of either tool', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    fakeQualityTool('php-cs-fixer', json_encode(['about' => 'PHP CS Fixer', 'files' => [
        ['name' => 'src/Ugly.php', 'appliedFixers' => ['array_syntax', 'braces_position'], 'diff' => '--- '.project_path('src/Ugly.php')."\n+++ x\n"],
    ]]), 8, "PHP CS Fixer 3.95.33 Adalbertus\nPHP runtime: 8.4.1\n");
    fakeQualityTool('phpstan', json_encode(['totals' => ['errors' => 0, 'file_errors' => 1], 'files' => [
        project_path('src/Ugly.php') => ['errors' => 1, 'messages' => [['message' => 'Undefined variable: $a', 'line' => 6, 'ignorable' => true, 'identifier' => 'variable.undefined']]],
    ], 'errors' => []]), 1);

    expect(Console::call('partitura:quality', ['-v' => true]))->toBe(1);
    $details = json_decode(Console::output(), true)['error']['details'];

    expect($details['cs_fixer']['findings'])->toBe(['src/Ugly.php: array_syntax, braces_position'])
        ->and($details['cs_fixer']['output'])->toContain('--- src/Ugly.php')
        ->and($details['phpstan']['findings'])->toBe(['src/Ugly.php:6 Undefined variable: $a [variable.undefined]'])
        ->and(qualityToolArguments('php-cs-fixer'))->toContain('--dry-run', '--diff', '--format=json')
        ->and(qualityToolArguments('phpstan'))->toContain('--error-format=json');

    fakeQualityTool('php-cs-fixer', CLEAN_FIXER);
    fakeQualityTool('phpstan', CLEAN_PHPSTAN);

    expect(Console::call('partitura:quality', ['--fix' => true]))->toBe(0)
        ->and(json_decode(Console::output(), true)['data']['cs_fixer'])->toMatchArray(['ok' => true, 'summary' => 'pass', 'findings' => []])
        ->and(qualityToolArguments('php-cs-fixer'))->not->toContain('--dry-run');
});

it('formats on a PHP that PHP-CS-Fixer does not know yet, and never sends back to --fix', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakeQualityTool('php-cs-fixer', CLEAN_FIXER);
    fakeQualityTool('phpstan', json_encode(['totals' => ['errors' => 1, 'file_errors' => 0], 'files' => [], 'errors' => ['Class App\\Nope not found.']]), 1);

    foreach ([[], ['--fix' => true]] as $options) {
        @unlink(project_path('vendor/bin/php-cs-fixer.env'));
        expect(Console::call('partitura:quality', $options))->toBe(1);
        expect((string) file_get_contents(project_path('vendor/bin/php-cs-fixer.env')))->toBe('1');
    }

    expect(json_decode(Console::output(), true)['error']['hint'])->toContain('by hand')->not->toContain('--fix for')->not->toContain('run partitura:quality --fix');

    // The scripts of Composer and the CI of the project read it from the config.
    expect((string) file_get_contents(project_path('.php-cs-fixer.dist.php')))->toContain('setUnsupportedPhpVersionAllowed(true)');
});

it('says what a tool said when it gave no report', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakeQualityTool('php-cs-fixer', '', 16, "PHP CS Fixer 3.95.33 Adalbertus\nLoaded config default from \".php-cs-fixer.dist.php\".\nThe rules contain unknown fixers: \"nope\".\n");
    fakeQualityTool('phpstan', "Invalid configuration:\nUnexpected item 'parameters › nope'.\n", 1);

    Console::call('partitura:quality');
    $details = json_decode(Console::output(), true)['error']['details'];

    expect($details['cs_fixer']['findings'])->toBe(['The rules contain unknown fixers: "nope".'])
        ->and($details['phpstan']['findings'])->toBe(['Invalid configuration:', "Unexpected item 'parameters › nope'."]);
});

it('checks only the files of the branch when the scope is CHANGED', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->console('partitura:settings-set', ['--quality-scope' => 'CHANGED'])->assertSuccessful();
    initTestGitRepository('chore: bootstrap');
    shell_exec('git -C '.escapeshellarg(project_path()).' add src');
    commitTestGitChange('chore: the kernel');
    file_put_contents(project_path('src/New.php'), "<?php\n");
    fakeQualityTool('php-cs-fixer', CLEAN_FIXER);
    fakeQualityTool('phpstan', CLEAN_PHPSTAN);

    expect(Console::call('partitura:quality'))->toBe(0);

    // `intersection`: a changed file the config leaves out stays out.
    expect(qualityToolArguments('php-cs-fixer'))->toContain('--path-mode=intersection', '--config=.php-cs-fixer.dist.php', 'src/New.php')
        ->and(qualityToolArguments('php-cs-fixer'))->not->toContain('src/Kernel.php');
});
