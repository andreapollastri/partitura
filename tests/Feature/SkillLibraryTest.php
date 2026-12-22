<?php

declare(strict_types=1);

use Partitura\Service\AgentGuidelineService;
use Partitura\Service\SkillLibraryService;
use Partitura\Tests\Support\ScratchProject;

function customSkill(string $name, string $content): void
{
    test()->console('partitura:custom-skill-add', ['--name' => $name, '--content' => $content])->assertSuccessful();
}

it('lists the skills of the project and the ones that ship with the package', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    customSkill('deploy-checklist', <<<'MD'
---
name: deploy-checklist
description: Run the team deploy checklist before a production ship.
---

# Deploy checklist

Walk Jack through the pre-ship gate.
MD);

    $library = service(SkillLibraryService::class)->all();

    expect(array_column($library['custom'], 'name'))->toBe(['deploy-checklist'])
        ->and($library['custom'][0]['origin'])->toBe('custom')
        ->and($library['custom'][0]['registered'])->toBeTrue()
        ->and($library['custom'][0]['relative_path'])->toBe('.partitura/skills/deploy-checklist/SKILL.md')
        ->and(array_column($library['packaged'], 'name'))->toContain('mate-partitura-inception', 'mate-partitura-triage', 'mate-partitura-security')
        ->and(count($library['packaged']))->toBe(count(glob(dirname(__DIR__, 2).'/skills/*/SKILL.md') ?: []));

    foreach ($library['packaged'] as $skill) {
        expect($skill['origin'])->toBe('packaged')
            ->and($skill['registered'])->toBeNull()
            ->and($skill['description'])->not->toBeEmpty()
            ->and($skill['trigger'])->toBe('/'.$skill['name']);
    }

    $this->get('/partitura/skills')
        ->assertOk()
        ->assertSee('Click a skill to read it.', false)
        ->assertSee('href="http://localhost/partitura/skills/deploy-checklist"', false)
        ->assertSee('Run the team deploy checklist before a production ship.', false)
        ->assertSee('Registered', false)
        ->assertSee('Packaged with Partitura', false)
        ->assertSee('href="http://localhost/partitura/skills/partitura-triage"', false)
        ->assertSee('/mate-partitura-security', false)
        ->assertSee('id="skills-filter"', false);
});

it('says so when the project has no skill of its own', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/skills')
        ->assertOk()
        ->assertSee('No custom skills yet.', false)
        ->assertSee('Packaged with Partitura', false);
});

it('reads a skill as a document, not as a file', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    customSkill('deploy-checklist', <<<'MD'
---
name: deploy-checklist
description: Run the team deploy checklist before a production ship.
---

# Deploy checklist

Walk **Jack** through the pre-ship gate.

## Before the deploy

| Check | Owner |
| --- | --- |
| Migrations reviewed | Andrew |

- [x] Backups verified
- [ ] Queue drained

```bash
php bin/console doctrine:migrations:migrate --dry-run
```

### Rollback

Keep the last release.

<script>alert('never run')</script>
MD);
    file_put_contents(project_path('.partitura/skills/deploy-checklist/checklist.md'), '# Checklist');

    $html = $this->get('/partitura/skills/deploy-checklist')
        ->assertOk()
        ->assertSee('All skills', false)
        ->assertSee('/deploy-checklist', false)
        ->assertSee('Run the team deploy checklist before a production ship.', false)
        ->assertSee('Written for this project', false)
        ->assertSee('.partitura/skills/deploy-checklist/SKILL.md', false)
        ->assertSee('Registered', false)
        // the sections, to jump to
        ->assertSee('In this skill', false)
        ->assertSee('<a href="#before-the-deploy">Before the deploy</a>', false)
        ->assertSee('<a href="#rollback">Rollback</a>', false)
        // the text, rendered
        ->assertSee('<h2 id="before-the-deploy">Before the deploy</h2>', false)
        ->assertSee('<strong>Jack</strong>', false)
        ->assertSee('<th>Check</th>', false)
        ->assertSee('<td>Migrations reviewed</td>', false)
        ->assertSee('php bin/console doctrine:migrations:migrate --dry-run', false)
        ->assertSee('type="checkbox"', false)
        // what sits beside it
        ->assertSee('Files beside it', false)
        ->assertSee('checklist.md', false)
        ->assertSee('Download SKILL.md', false)
        ->getContent();

    // The front matter is facts on the page, never text of the document.
    expect($html)->not->toContain('name: deploy-checklist')
        // the title is said once
        ->and(substr_count($html, '<h1'))->toBe(0)
        // markup in a skill is text, whatever it says
        ->and($html)->not->toContain("<script>alert('never run')</script>");

    $download = $this->get('/partitura/skills/deploy-checklist/SKILL.md')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');

    expect($download->headers->get('Content-Disposition'))->toBe('attachment; filename="deploy-checklist-SKILL.md"')
        ->and($download->getContent())->toBe((string) file_get_contents(project_path('.partitura/skills/deploy-checklist/SKILL.md')));
});

it('reads a skill that ships with the package', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/skills/partitura-triage')
        ->assertOk()
        ->assertSee('Partitura — Triage', false)
        ->assertSee('Ships with Partitura', false)
        ->assertSee('Packaged', false)
        ->assertSee('<a href="#the-promise-test">The promise test</a>', false)
        ->assertSee('<h2 id="the-promise-test">The promise test</h2>', false)
        ->assertSee('Wording is a hint, never the verdict', false)
        ->assertDontSee('Not registered', false)
        ->assertDontSee('Open folder', false);

    expect($this->get('/partitura/skills/partitura-triage/SKILL.md')->assertOk()->getContent())
        ->toBe((string) file_get_contents(dirname(__DIR__, 2).'/skills/partitura-triage/SKILL.md'));

    foreach (glob(dirname(__DIR__, 2).'/skills/*', GLOB_ONLYDIR) ?: [] as $folder) {
        $this->get('/partitura/skills/'.basename($folder))->assertOk();
    }
});

it('finds a skill by looking it up, never by building a path', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    file_put_contents(project_path('.partitura/secret.md'), '# Not a skill');

    foreach ([
        '/partitura/skills/nope',
        '/partitura/skills/..%2Fsecret',
        '/partitura/skills/..',
        '/partitura/skills/.partitura',
        '/partitura/skills/nope/SKILL.md',
        '/partitura/skills/..%2F..%2Fcomposer/SKILL.md',
    ] as $url) {
        expect($this->get($url)->getStatusCode())->toBe(404, $url);
    }

    expect(service(SkillLibraryService::class)->find('../secret'))->toBeNull()
        ->and(service(SkillLibraryService::class)->find(''))->toBeNull()
        ->and(service(SkillLibraryService::class)->find('PARTITURA-TRIAGE')['name'])->toBe('mate-partitura-triage');

    option('dashboard_route.enabled', false);

    $this->get('/partitura/skills/partitura-triage')->assertNotFound();
    $this->get('/partitura/skills/partitura-triage/SKILL.md')->assertNotFound();
});

/**
 * A file planted in the sandbox, with the folders it needs.
 */
function plant(string $relative, string $content): string
{
    ScratchProject::write($relative, $content);

    return project_path($relative);
}

function skillText(string $name, string $description, string $body = 'Do the work.'): string
{
    return "---\nname: {$name}\ndescription: \"{$description}\"\nlicense: MIT\nmetadata:\n  author: acme\n---\n\n# ".ucfirst(str_replace('-', ' ', $name))."\n\n{$body}\n";
}

/**
 * A project with packages installed in a folder of their own, each with what
 * its composer.json says to Mate.
 *
 * @param array<string, array<string, mixed>|null> $packages
 * @param array<string, mixed> $extra what the project itself says to Mate
 */
function projectWithPackages(array $packages = [], array $extra = []): void
{
    plant('composer.json', (string) json_encode(array_filter([
        'name' => 'acme/app',
        'config' => ['vendor-dir' => 'test-vendor'],
        'extra' => $extra === [] ? null : ['ai-mate' => $extra],
    ]), JSON_UNESCAPED_SLASHES));

    $installed = [];

    foreach ($packages as $name => $mate) {
        $installed[] = array_filter(['name' => $name, 'install-path' => '../'.$name, 'extra' => $mate === null ? null : ['ai-mate' => $mate]]);
        @mkdir(project_path('test-vendor/'.$name), 0755, true);
    }

    plant('test-vendor/composer/installed.json', (string) json_encode(['packages' => $installed], JSON_UNESCAPED_SLASHES));
}

/**
 * A skill as Mate installs it: its own name on it, a link for Claude Code.
 */
function installedByMate(string $folder, string $content): void
{
    plant('.agents/skills/mate-'.$folder.'/SKILL.md', (string) preg_replace('/^name:.*$/m', 'name: mate-'.$folder, str_replace('##MATE_INVOCATION##', 'vendor/bin/mate', $content), 1));
    @mkdir(project_path('.claude/skills'), 0755, true);
    symlink('../../.agents/skills/mate-'.$folder, project_path('.claude/skills/mate-'.$folder));
}

it('reads the skills that packages and Symfony bring, and says which agent has them', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    projectWithPackages([
        'acme/toolkit' => ['skills' => ['skills']],
        'other/helper' => ['skills' => ['agents/skills']],
        // Says nothing to Mate, or says it is not an extension: left out.
        'quiet/package' => null,
        'closed/package' => ['extension' => false, 'skills' => ['skills']],
        'symfony/ai-mate' => ['skills' => ['resources/skills']],
        'andreapollastri/partitura' => ['skills' => ['skills']],
    ]);

    $reports = skillText('toolkit-reports', 'Build a report with the toolkit.', "Ask `##MATE_INVOCATION## debug:extensions`.\n\n## Columns\n\nOne for each measure.");
    $profiler = skillText('symfony-profiler', 'Read the profiler.');

    plant('test-vendor/acme/toolkit/skills/toolkit-reports/SKILL.md', $reports);
    plant('test-vendor/acme/toolkit/skills/toolkit-reports/references/columns.md', '# Columns');
    plant('test-vendor/other/helper/agents/skills/helper-tips/SKILL.md', skillText('helper-tips', 'Tips of a package.'));
    plant('test-vendor/quiet/package/skills/quiet/SKILL.md', skillText('quiet', 'Nobody declared this.'));
    plant('test-vendor/closed/package/skills/closed/SKILL.md', skillText('closed', 'Not for the others.'));
    plant('test-vendor/symfony/ai-mate/resources/skills/symfony-profiler/SKILL.md', $profiler);
    plant('test-vendor/andreapollastri/partitura/skills/partitura-plan/SKILL.md', skillText('partitura-plan', 'Ours, once.'));

    // what Mate installed, one since changed by hand, and a skill somebody dropped there
    installedByMate('toolkit-reports', $reports);
    installedByMate('symfony-profiler', $profiler."\nAn older line.\n");
    plant('.claude/skills/by-hand/SKILL.md', skillText('by-hand', 'Somebody wrote this in the folder of the agent.'));

    $library = service(SkillLibraryService::class)->all();
    $packages = collect($library['packages'])->keyBy('name');

    expect($packages->keys()->all())->toBe(['mate-toolkit-reports', 'mate-helper-tips'])
        ->and($packages['mate-toolkit-reports'])->toMatchArray([
            'source' => 'acme/toolkit',
            'id' => 'package.acme-toolkit',
            'folder' => 'toolkit-reports',
            'trigger' => '/mate-toolkit-reports',
            'published' => true,
            'author' => 'acme',
            'relative_path' => 'test-vendor/acme/toolkit/skills/toolkit-reports/SKILL.md',
        ])
        ->and(array_column($packages['mate-toolkit-reports']['installed'], 'agent'))->toBe(['Claude Code', 'Codex, Amp, OpenCode, Zed'])
        ->and(array_column($packages['mate-toolkit-reports']['installed'], 'state'))->toBe(['same', 'same'])
        ->and($packages['mate-helper-tips']['published'])->toBeFalse()
        // Partitura is not one of the other packages, nor is Symfony
        ->and(array_column($library['packages'], 'source'))->not->toContain('andreapollastri/partitura', 'symfony/ai-mate')
        ->and($library['symfony'][0])->toMatchArray(['name' => 'mate-symfony-profiler', 'id' => 'symfony.symfony-ai-mate', 'published' => true])
        ->and($library['symfony'][0]['installed'][0]['state'])->toBe('differs')
        ->and(array_column($library['agent'], 'name'))->toBe(['by-hand'])
        ->and($library['agent'][0]['relative_path'])->toBe('.claude/skills/by-hand/SKILL.md')
        ->and($library['agents'])->toBe([
            ['folder' => '.claude/skills', 'agent' => 'Claude Code', 'skills' => 3],
            ['folder' => '.agents/skills', 'agent' => 'Codex, Amp, OpenCode, Zed', 'skills' => 2],
        ]);

    $this->get('/partitura/skills')
        ->assertOk()
        ->assertSee('Who reads them here', false)
        ->assertSee('<b>Claude Code</b> <code>.claude/skills/</code> <small>3 skills</small>', false)
        ->assertSee('From other packages', false)
        ->assertSee('2 skills from 2 packages', false)
        ->assertSee('href="http://localhost/partitura/skills/toolkit-reports?from=package.acme-toolkit"', false)
        ->assertSee('From Symfony', false)
        ->assertSee('href="http://localhost/partitura/skills/symfony-profiler?from=symfony.symfony-ai-mate"', false)
        ->assertSee('Only in the folder of an agent', false)
        ->assertSee('/by-hand', false)
        ->assertDontSee('Nobody declared this.', false)
        ->assertDontSee('Not for the others.', false);

    $this->get('/partitura/skills/toolkit-reports?from=package.acme-toolkit')
        ->assertOk()
        ->assertSee('Brought by acme/toolkit', false)
        ->assertSee('By acme', false)
        ->assertSee('MIT license', false)
        // as an agent reads it: with the command of this project
        ->assertSee('vendor/bin/mate debug:extensions', false)
        ->assertSee('<h2 id="columns">Columns</h2>', false)
        ->assertSee('Where the agents find it', false)
        ->assertSee('.claude/skills/mate-toolkit-reports/SKILL.md', false)
        ->assertSee('Same text as the source', false)
        ->assertSee('references/columns.md', false)
        ->assertSee('href="http://localhost/partitura/skills/toolkit-reports/SKILL.md?from=package.acme-toolkit"', false)
        ->assertDontSee('Open folder', false);

    // the name alone is enough when one skill carries it, and so is the one an agent calls it by
    $this->get('/partitura/skills/toolkit-reports')->assertOk()->assertSee('Brought by acme/toolkit', false);
    $this->get('/partitura/skills/mate-toolkit-reports')->assertOk()->assertSee('Brought by acme/toolkit', false);

    $this->get('/partitura/skills/helper-tips?from=package.other-helper')
        ->assertOk()
        ->assertSee('Not there', false);

    $this->get('/partitura/skills/symfony-profiler?from=symfony.symfony-ai-mate')
        ->assertOk()
        ->assertSee('Maintained by Symfony, in symfony/ai-mate', false)
        ->assertSee('Not the same text as the source', false);

    $this->get('/partitura/skills/by-hand?from=agent.claude-skills')
        ->assertOk()
        ->assertSee('Only in the folder of an agent', false)
        ->assertSee('No package and no folder of the project accounts for this skill.', false);

    // The download is the file as the package wrote it.
    expect($this->get('/partitura/skills/toolkit-reports/SKILL.md?from=package.acme-toolkit')->assertOk()->getContent())->toBe($reports);

    // where a skill comes from is looked up like its name
    foreach ([
        '/partitura/skills/toolkit-reports?from=package.nope',
        '/partitura/skills/toolkit-reports?from=symfony.symfony-ai-mate',
        '/partitura/skills/toolkit-reports?from=..%2F..%2Fetc',
        '/partitura/skills/toolkit-reports?from=Package.Acme-Toolkit',
        '/partitura/skills/toolkit-reports/SKILL.md?from=package.nope',
    ] as $url) {
        expect($this->get($url)->getStatusCode())->toBe(404, $url);
    }
});

it('says which skill the project turned off, and which one it wrote its own version of', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    projectWithPackages(['acme/toolkit' => []]);

    // `skills` is where Mate looks when a package does not say.
    plant('test-vendor/acme/toolkit/skills/toolkit-reports/SKILL.md', skillText('toolkit-reports', 'Build a report with the toolkit.'));
    plant('test-vendor/acme/toolkit/skills/toolkit-exports/SKILL.md', skillText('toolkit-exports', 'Export a report.'));
    plant('mate/extensions.php', "<?php\n\nreturn ['acme/toolkit' => ['enabled' => true, 'skills' => ['toolkit-reports' => ['enabled' => true, 'mode' => 'override'], 'toolkit-exports' => ['enabled' => false]]]];\n");

    $skills = collect(service(SkillLibraryService::class)->all()['packages'])->keyBy('folder');

    expect($skills['toolkit-reports'])->toMatchArray(['override' => 'mate/skills/toolkit-reports/SKILL.md', 'disabled' => false])
        ->and($skills['toolkit-exports'])->toMatchArray(['override' => null, 'disabled' => true]);

    $this->get('/partitura/skills/toolkit-reports')
        ->assertOk()
        ->assertSee('The project has its own version of this skill in <code>mate/skills/toolkit-reports/SKILL.md</code>.', false);

    $this->get('/partitura/skills/toolkit-exports')
        ->assertOk()
        ->assertSee('vendor/bin/mate skills:enable toolkit-exports', false);
});

it('tells a copy from a skill the project declares to Mate itself', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    projectWithPackages(extra: ['skills' => ['agents']]);

    customSkill('deploy-checklist', skillText('deploy-checklist', 'Run the team deploy checklist.'));
    plant('agents/team-notes/SKILL.md', skillText('team-notes', 'How the team writes release notes.'));

    $library = service(SkillLibraryService::class)->all();

    // the copies Partitura made for the agents are not a second skill
    expect(array_column($library['custom'], 'name'))->toBe(['deploy-checklist'])
        ->and($library['agent'])->toBe([])
        ->and(array_column($library['project'], 'name'))->toBe(['mate-team-notes'])
        ->and($library['project'][0])->toMatchArray(['id' => 'project.agents', 'relative_path' => 'agents/team-notes/SKILL.md']);

    $this->get('/partitura/skills')
        ->assertOk()
        ->assertSee('Declared by the project', false)
        ->assertSee('href="http://localhost/partitura/skills/team-notes?from=project.agents"', false);

    $this->get('/partitura/skills/team-notes?from=project.agents')
        ->assertOk()
        ->assertSee('Declared by the project for Mate', false);
});

it('does not follow a link that leads out of the project', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $outside = sys_get_temp_dir().'/partitura-outside-'.bin2hex(random_bytes(4));
    mkdir($outside.'/leaked', 0755, true);
    file_put_contents($outside.'/leaked/SKILL.md', skillText('leaked', 'Not of this project.'));
    mkdir(project_path('.claude/skills'), 0755, true);
    symlink($outside.'/leaked', project_path('.claude/skills/leaked'));

    try {
        expect(array_column(service(SkillLibraryService::class)->all()['agent'], 'name'))->toBe([])
            ->and(service(SkillLibraryService::class)->find('leaked'))->toBeNull();

        $this->get('/partitura/skills/leaked')->assertNotFound();
        $this->get('/partitura/skills')->assertOk()->assertDontSee('Not of this project.', false);
    } finally {
        ScratchProject::remove($outside);
    }
});

it('reads what the agents are told, one part for each author', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    plant('AGENTS.md', <<<'MD'
# House rules

Never push on a Friday.

<!-- BEGIN AI_MATE_INSTRUCTIONS -->
AI Mate Summary:
- Role: read `mate/AGENT_INSTRUCTIONS.md` first.
<!-- END AI_MATE_INSTRUCTIONS -->

## Contacts

Ask Andrea.
MD);
    plant('mate/AGENT_INSTRUCTIONS.md', <<<'MD'
# AI Mate Agent Instructions

This project uses Symfony AI Mate.

---

## Partitura

Run `/mate-partitura-triage` for any request.

---

## acme/toolkit

<script>alert('never run')</script>
MD);
    plant('.cursor/rules/style.mdc', "---\ndescription: Code style of the team\nglobs: src/**/*.php\n---\n\n# Style\n\n## Naming\n\nSay what it is.\n");

    $files = collect(service(AgentGuidelineService::class)->all())->keyBy('id');

    expect($files->keys()->all())->toEqualCanonicalizing(['agents-md', 'mate-agent-instructions-md', 'cursor-rules-style-mdc'])
        ->and($files['agents-md']['managed'])->toBeTrue()
        ->and($files['agents-md']['origins'])->toBe(['hand' => 2, 'mate' => 1])
        ->and(array_column($files['agents-md']['sections'], 'key'))->toBe(['Before the block of Mate', 'What Mate says', 'After the block of Mate'])
        // the text is not in the list
        ->and($files['agents-md']['sections'][0])->not->toHaveKey('markdown')
        ->and($files['mate-agent-instructions-md']['origins'])->toBe(['mate' => 1, 'partitura' => 1, 'package' => 1])
        ->and($files['mate-agent-instructions-md']['sections'][2]['source'])->toBe('acme/toolkit')
        ->and($files['cursor-rules-style-mdc']['managed'])->toBeFalse()
        ->and($files['cursor-rules-style-mdc']['kind'])->toBe('agent');

    $this->get('/partitura/skills')
        ->assertOk()
        ->assertSee('What the agents are told', false)
        ->assertSee('href="http://localhost/partitura/skills/guidelines/agents-md"', false)
        ->assertSee('Written by Mate', false)
        ->assertSee('2 By hand', false)
        ->assertSee('1 Partitura', false);

    $html = $this->get('/partitura/skills/guidelines/agents-md')
        ->assertOk()
        ->assertSee('<b>3 parts</b>', false)
        ->assertSee('Never push on a Friday.', false)
        ->assertSee('Ask Andrea.', false)
        ->getContent();

    // the markers of Mate are not text, and there is one title on the page
    expect($html)->not->toContain('AI_MATE_INSTRUCTIONS')
        ->and(substr_count($html, '<h1'))->toBe(0);

    $html = $this->get('/partitura/skills/guidelines/mate-agent-instructions-md')
        ->assertOk()
        ->assertSee('/mate-partitura-triage', false)
        ->assertSee('acme/toolkit', false)
        ->getContent();

    expect($html)->not->toContain("<script>alert('never run')</script>");

    // a file Mate did not write is read as one document
    $this->get('/partitura/skills/guidelines/cursor-rules-style-mdc')
        ->assertOk()
        ->assertSee('Read by Cursor.', false)
        ->assertSee('globs: <code>src/**/*.php</code>', false)
        ->assertSee('<a href="#naming">Naming</a>', false)
        ->assertSee('<h2 id="naming">Naming</h2>', false)
        ->assertDontSee('description: Code style of the team', false);

    foreach ([
        '/partitura/skills/guidelines/nope',
        '/partitura/skills/guidelines/composer-json',
        '/partitura/skills/guidelines/..%2F..%2Fcomposer',
        '/partitura/skills/guidelines/AGENTS.md',
    ] as $url) {
        expect($this->get($url)->getStatusCode())->toBe(404, $url);
    }

    option('dashboard_route.enabled', false);

    $this->get('/partitura/skills/guidelines/agents-md')->assertNotFound();
});

it('says so when no agent is set up and nothing is told', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/skills')
        ->assertOk()
        ->assertSee('No agent has a folder of skills in this project yet.', false)
        ->assertSee('No file of this kind in the project', false)
        ->assertDontSee('From other packages', false)
        ->assertDontSee('No agent has it', false);
});
