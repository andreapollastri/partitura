<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\ReleaseService;
use Partitura\Support\EnvWriter;

it('persists release_mode and project_docs settings', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $settings = $config->updateSettings([
        'release_mode' => true,
        'project_docs' => true,
    ]);

    expect($settings['release_mode'])->toBe('YES')
        ->and($settings['project_docs'])->toBe('YES');
});

it('adds and lists releases when release mode is enabled', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->console('partitura:settings-set', ['--release-mode' => 'YES'])->assertSuccessful();

    $releases = service(ReleaseService::class);
    $entry = $releases->add('1.0.0', 'Initial release', 'planned', ['US-001']);

    expect($entry['version'])->toBe('1.0.0')
        ->and($entry['branch'])->toBe('release/1.0.0')
        ->and($releases->find('1.0.0')['specs'])->toBe(['US-001']);

    $this->console('partitura:release-list')
        ->assertSuccessful()
        ->expectsOutputToContain('"kind":"release_list"');
});

it('rejects release commands when release mode is disabled', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->console('partitura:settings-set', ['--release-mode' => 'NO'])->assertSuccessful();

    $this->console('partitura:release-add', [
        '--semver' => '1.0.0',
        '--title' => 'Test',
    ])
        ->assertExitCode(4)
        ->expectsOutputToContain('E_PRECONDITION');
});

it('stores frontend repo path in env not yaml', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $config = service(ConfigService::class);

    $path = project_path();
    $saved = $config->updateFrontend([
        'repo_path' => $path,
        'stack' => 'React',
    ]);

    expect($saved['repo_path'])->toBe($path)
        ->and($saved['stack'])->toBe('React')
        ->and(EnvWriter::get('PARTITURA_FRONTEND_REPO_PATH'))->toBe($path);

    $yaml = file_get_contents($config->configPath());

    expect($yaml)->not->toContain('repo_path: '.$path);
});

it('lists custom skills directory', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $dir = $config->absolutePath('.partitura/skills/demo/');
    mkdir($dir, 0755, true);
    file_put_contents($dir.'SKILL.md', "---\nname: demo-skill\ndescription: Demo\n---\n\n# Demo\n");

    $this->console('partitura:custom-skill-list')
        ->assertSuccessful()
        ->expectsOutputToContain('demo-skill');

    expect(project_path('.partitura/skills/.gitkeep'))->toBeFile();
});
