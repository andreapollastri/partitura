<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\CustomSkillService;

it('creates skills gitkeep on install', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(project_path('.partitura/skills/.gitkeep'))->toBeFile();
});

it('creates gitkeep when ensuring the custom skills directory', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $skills = service(CustomSkillService::class);
    $dir = $skills->directory();

    if (is_dir($dir)) {
        @unlink($dir.'/.gitkeep');
    }

    $skills->ensureDirectory();

    expect($dir.'/.gitkeep')->toBeFile();
});

it('persists a custom skill under .partitura/skills and copies it to the agents', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $draft = project_path('.partitura/tmp-deploy-checklist-SKILL.md');
    file_put_contents($draft, <<<'MD'
---
name: deploy-checklist
description: Run the team deploy checklist before a production ship.
---

# Deploy checklist

Walk Jack through the pre-ship gate.
MD);

    $this->console('partitura:custom-skill-add', [
        '--name' => 'deploy-checklist',
        '--file' => $draft,
    ])->assertSuccessful();

    expect(project_path('.partitura/skills/deploy-checklist/SKILL.md'))->toBeFile()
        ->and(project_path('.partitura/skills/.gitkeep'))->toBeFile()
        ->and(project_path('.agents/skills/deploy-checklist/SKILL.md'))->toBeFile()
        ->and(file_get_contents(project_path('.agents/skills/deploy-checklist/SKILL.md')))
        ->toContain('Run the team deploy checklist')
        ->and(project_path('.claude/skills/deploy-checklist/SKILL.md'))->toBeFile();
});

it('leaves the names Mate and Partitura use to them', function (string $name): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:custom-skill-add', ['--name' => $name, '--content' => "---\nname: {$name}\ndescription: Ours.\n---\n\n# Ours\n"])
        ->assertExitCode(2)
        ->expectsOutputToContain('choose another name');

    expect(is_dir(project_path('.partitura/skills/'.$name)))->toBeFalse();
})->with(['mate-notes', 'partitura-plan']);

it('refuses to overwrite a custom skill without force', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $content = "---\nname: once\ndescription: First version.\n---\n\n# Once\n";

    $this->console('partitura:custom-skill-add', [
        '--name' => 'once',
        '--content' => $content,
    ])->assertSuccessful();

    $this->console('partitura:custom-skill-add', [
        '--name' => 'once',
        '--content' => $content,
    ])
        ->assertExitCode(2)
        ->expectsOutputToContain('E_INVALID_INPUT');

    $this->console('partitura:custom-skill-add', [
        '--name' => 'once',
        '--content' => "---\nname: once\ndescription: Second version.\n---\n\n# Once\n",
        '--force' => true,
    ])->assertSuccessful();

    expect(file_get_contents(project_path('.partitura/skills/once/SKILL.md')))
        ->toContain('Second version.');
});

it('auto-registers skills already present when listing', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $dir = $config->absolutePath('.partitura/skills/demo/');
    mkdir($dir, 0755, true);
    file_put_contents($dir.'SKILL.md', "---\nname: demo-skill\ndescription: Demo checklist for staging.\n---\n\n# Demo\n");

    $this->console('partitura:custom-skill-list')->assertSuccessful();

    expect(project_path('.partitura/skills/.gitkeep'))->toBeFile()
        ->and(project_path('.agents/skills/demo/SKILL.md'))->toBeFile()
        ->and(service(CustomSkillService::class)->list()[0]['name'] ?? null)->toBe('demo-skill')
        ->and(service(CustomSkillService::class)->list()[0]['registered'] ?? false)->toBeTrue();
});
