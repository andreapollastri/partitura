<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Tests\Support\Console;
use Symfony\Component\Yaml\Yaml;

function handbookStub(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/resources/handbook/README.md');
}

function legacyProjectDocs(array $files): void
{
    foreach ($files as $relative => $content) {
        $path = project_path('_project_docs/'.$relative);

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $content);
    }
}

function pointConfigAtLegacyProjectDocs(): void
{
    $config = Yaml::parseFile(project_path('.partitura/config.yaml'));
    $config['paths']['project_docs'] = '_project_docs/';

    file_put_contents(project_path('.partitura/config.yaml'), Yaml::dump($config, 4, 2));

    test()->refresh();
}

it('scaffolds the handbook under .partitura/docs on install, never _project_docs', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(project_path('.partitura/docs/handbook/README.md'))->toBeFile()
        ->and(project_path('.partitura/docs/handbook/.gitkeep'))->toBeFile()
        ->and(file_get_contents(project_path('.partitura/docs/handbook/README.md')))->toBe(handbookStub())
        ->and(is_dir(project_path('_project_docs')))->toBeFalse()
        ->and(Yaml::parseFile(project_path('.partitura/config.yaml'))['paths']['project_docs'])->toBe('.partitura/docs/handbook/')
        ->and(service(ConfigService::class)->setupInfo()['paths']['project_docs'])->toEndWith('.partitura/docs/handbook/');
});

it('never overwrites the handbook readme once the handbook index replaced it', function (): void {
    $config = service(ConfigService::class);
    $config->ensureDirectories();

    file_put_contents(project_path('.partitura/docs/handbook/README.md'), '# Handbook index');

    $config->ensureDirectories();

    expect(file_get_contents(project_path('.partitura/docs/handbook/README.md')))->toBe('# Handbook index');
});

it('reads a config that still names _project_docs as the handbook', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    pointConfigAtLegacyProjectDocs();

    $config = service(ConfigService::class);
    $config->ensureDirectories();

    expect($config->setupInfo()['paths']['project_docs'])->toEndWith('.partitura/docs/handbook/')
        ->and(is_dir(project_path('_project_docs')))->toBeFalse();
});

it('moves a legacy _project_docs folder into .partitura/docs/handbook on update', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    pointConfigAtLegacyProjectDocs();
    legacyProjectDocs([
        '.gitkeep' => '',
        'README.md' => '# Handbook index',
        '01-overview.md' => '# Overview',
        '03-features/billing.md' => '# Billing',
        '03-features/.gitkeep' => '',
        'diagrams/flow.mmd' => 'flowchart LR',
    ]);

    $this->console('partitura:update', ['--skip-mate' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Handbook moved: 4 file(s) from _project_docs/ to .partitura/docs/handbook/.')
        ->expectsOutputToContain('Removed the empty _project_docs/ folder.');

    expect(is_dir(project_path('_project_docs')))->toBeFalse()
        ->and(file_get_contents(project_path('.partitura/docs/handbook/README.md')))->toBe('# Handbook index')
        ->and(file_get_contents(project_path('.partitura/docs/handbook/01-overview.md')))->toBe('# Overview')
        ->and(file_get_contents(project_path('.partitura/docs/handbook/03-features/billing.md')))->toBe('# Billing')
        ->and(file_get_contents(project_path('.partitura/docs/handbook/diagrams/flow.mmd')))->toBe('flowchart LR')
        ->and(project_path('.partitura/docs/handbook/.gitkeep'))->toBeFile()
        ->and(Yaml::parseFile(project_path('.partitura/config.yaml'))['paths']['project_docs'])->toBe('.partitura/docs/handbook/');
});

it('leaves behind the legacy files the handbook already holds', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    file_put_contents(project_path('.partitura/docs/handbook/README.md'), '# New index');
    file_put_contents(project_path('.partitura/docs/handbook/01-overview.md'), '# New overview');
    legacyProjectDocs([
        'README.md' => '# Old index',
        '01-overview.md' => '# Old overview',
        '02-architecture.md' => '# Architecture',
    ]);

    $this->console('partitura:update', ['--skip-mate' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Handbook moved: 1 file(s)')
        ->expectsOutputToContain('01-overview.md, README.md');

    expect(file_get_contents(project_path('.partitura/docs/handbook/README.md')))->toBe('# New index')
        ->and(file_get_contents(project_path('.partitura/docs/handbook/01-overview.md')))->toBe('# New overview')
        ->and(file_get_contents(project_path('.partitura/docs/handbook/02-architecture.md')))->toBe('# Architecture')
        ->and(file_get_contents(project_path('_project_docs/README.md')))->toBe('# Old index')
        ->and(file_get_contents(project_path('_project_docs/01-overview.md')))->toBe('# Old overview')
        ->and(project_path('_project_docs/02-architecture.md'))->not->toBeFile();
});

it('removes the empty _project_docs folder an older install left behind', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    legacyProjectDocs(['.gitkeep' => '']);

    $migration = service(ConfigService::class)->migrateLegacyProjectDocs();

    expect($migration)->toBe([
        'from' => '_project_docs/',
        'to' => '.partitura/docs/handbook/',
        'moved' => [],
        'kept' => [],
        'removed' => true,
    ])
        ->and(is_dir(project_path('_project_docs')))->toBeFalse()
        ->and(file_get_contents(project_path('.partitura/docs/handbook/README.md')))->toBe(handbookStub());
});

it('reports a leftover _project_docs folder on doctor', function (): void {
    expect(Console::call('partitura:install'))->toBe(0);
    expect(Console::call('partitura:doctor'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['checks']['handbook_scaffold'])->toBeTrue()
        ->and($envelope['data']['legacy_project_docs'])->toBeFalse();

    legacyProjectDocs(['01-overview.md' => '# Overview']);

    expect(Console::call('partitura:doctor'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['legacy_project_docs'])->toBeTrue();
});
