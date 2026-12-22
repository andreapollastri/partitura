<?php

declare(strict_types=1);

use Partitura\Mcp\RunCommandTool;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\McpCall;

/**
 * @return array<string, mixed>
 */
function runCommandToolDefaults(): array
{
    return (new ReflectionClass(RunCommandTool::class))->getDefaultProperties();
}

/**
 * `backstage-export --write` lands in the project root, which under
 * Testbench is the shared skeleton app — clean it around every test.
 */
function clearMcpArtifacts(): void
{
    foreach ([project_path('catalog-info.yaml'), project_path('mkdocs.yml'), project_path('bundle.json'), project_path('usage.md')] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

beforeEach(fn () => clearMcpArtifacts());
afterEach(fn () => clearMcpArtifacts());

it('refuses a command that is not a read or a validation', function (): void {
    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:spec-approve', 'parameters' => ['code' => 'US-001']])
        ->assertHasErrors(['Command not allowed']);
});

it('runs a read command with the parameters that only read', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:spec-show', 'parameters' => ['code' => 'US-001', '--fields' => 'title']])
        ->assertHasNoErrors()
        ->assertSee('US-001');

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:spec-list', 'parameters' => ['--status' => 'TODO']])
        ->assertHasNoErrors()
        ->assertSee('US-001');

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:backstage-export'])
        ->assertHasNoErrors()
        ->assertSee('backstage-export');
});

it('tells the client it only reads, and which commands it runs', function (): void {
    $tool = collect(mcpTools())->firstWhere('name', 'run-command');

    expect($tool['annotations']['readOnlyHint'] ?? null)->toBeTrue()
        ->and($tool['inputSchema']['properties']['command']['enum'] ?? null)->toBe(runCommandToolDefaults()['allowed']);
});

it('gives the command what a terminal would give it', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    // A number is a string, a flag set to false is a flag left out.
    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:metrics', 'parameters' => ['--human' => false]])
        ->assertHasNoErrors()
        ->assertSee('total_points')
        ->assertDontSee('-----');

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:metrics', 'parameters' => ['--human' => true]])
        ->assertHasNoErrors()
        ->assertSee('-----');

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:code-history', 'parameters' => ['--limit' => 5, '--spec' => null]])
        ->assertHasNoErrors()
        ->assertSee('code_history');
});

it('refuses a value of a type the command never sees', function (string $command, array $parameters, string $mistyped): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    // Refused by the tool: not thrown by the command, with a path in the message.
    McpCall::tool(RunCommandTool::class, ['command' => $command, 'parameters' => $parameters])
        ->assertHasErrors(['Parameter value not accepted: '.$mistyped])
        ->assertDontSee('.php');
})->with([
    'a list where a value goes' => ['partitura:spec-list', ['--status' => ['TODO', 'DONE']], '--status takes a string or a number'],
    'a boolean where a value goes' => ['partitura:spec-list', ['--status' => true], '--status takes a string or a number'],
    'an object for an argument' => ['partitura:spec-show', ['code' => ['a' => 'b']], 'code takes a string or a number'],
    'a string for a flag' => ['partitura:metrics', ['--human' => 'false'], '--human takes true or false'],
    'a string for --verbose' => ['partitura:quality', ['--verbose' => 'yes'], '--verbose takes true or false'],
]);

it('refuses the options that write a file, and writes nothing', function (string $command, array $parameters, string $refused): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    McpCall::tool(RunCommandTool::class, ['command' => $command, 'parameters' => $parameters])
        ->assertHasErrors(['Parameter not allowed through MCP: '.$refused]);

    expect(project_path('catalog-info.yaml'))->not->toBeFile()
        ->and(project_path('mkdocs.yml'))->not->toBeFile()
        ->and(project_path('bundle.json'))->not->toBeFile()
        ->and(project_path('usage.md'))->not->toBeFile();
})->with([
    'quality --fix' => ['partitura:quality', ['--fix' => true], '--fix'],
    'backstage-export --write' => ['partitura:backstage-export', ['--write' => true], '--write'],
    'backstage-export --write --force' => ['partitura:backstage-export', ['--write' => true, '--force' => true], '--write, --force'],
    'backstage-export --file' => ['partitura:backstage-export', ['--file' => 'bundle.json'], '--file'],
    'backstage-export --catalog' => ['partitura:backstage-export', ['--api-base' => 'https://app.test/partitura/api', '--catalog' => 'catalog-info.yaml'], '--catalog'],
    'usage-report --output' => ['partitura:usage-report', ['--output' => 'usage.md'], '--output'],
    'aikido-issues --report' => ['partitura:aikido-issues', ['--report' => true], '--report'],
    'aikido-repos --use' => ['partitura:aikido-repos', ['--use' => '12'], '--use'],
    'errors-list --report' => ['partitura:errors-list', ['--new' => true, '--report' => true], '--report'],
    'boogle-errors --report' => ['partitura:boogle-errors', ['--new' => true, '--report' => true], '--report'],
    'an option set to false' => ['partitura:quality', ['--fix' => false], '--fix'],
    'a parameter of a command that takes none' => ['partitura:github-status', ['--fix' => true], '--fix'],
    'a list in place of key-value pairs' => ['partitura:quality', ['--fix'], '0'],
    'a second command' => ['partitura:spec-show', ['code' => 'US-001', 'command' => 'partitura:spec-approve'], 'command'],
]);

it('validates a payload of the project, named as an agent names it', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $payload = payloadFile(specsPayload());

    // Its absolute path, and the one a skill writes: relative to the project.
    foreach ([$payload, '.partitura/tmp-payload.yaml'] as $file) {
        McpCall::tool(RunCommandTool::class, ['command' => 'partitura:validate-spec', 'parameters' => ['--file' => $file]])
            ->assertHasNoErrors()
            ->assertSee('validation_result')
            ->assertDontSee('A valid --file path is required');
    }
});

it('reads through --file nothing but a payload or a document of the project', function (string $file): void {
    $this->console('partitura:install')->assertSuccessful();

    $outside = sys_get_temp_dir().'/partitura-mcp-outside.yaml';
    $planted = [
        $outside => "specs: []\n",
        project_path('.env.mcp-test') => "APP_KEY=base64:not-for-an-agent\n",
        project_path('.partitura/tmp-notes.txt') => "specs: []\n",
        project_path('.partitura/auth.yaml') => "users: []\n",
    ];
    $link = project_path('.partitura/tmp-link.yaml');

    foreach ($planted as $path => $content) {
        file_put_contents($path, $content);
    }

    @unlink($link);
    symlink($outside, $link);

    try {
        foreach (['partitura:validate-spec', 'partitura:validate-prd'] as $command) {
            McpCall::tool(RunCommandTool::class, ['command' => $command, 'parameters' => ['--file' => str_replace('{outside}', $outside, $file)]])
                ->assertHasErrors(['--file must name a YAML, JSON, or Markdown file of the project'])
                ->assertDontSee('not-for-an-agent')
                ->assertDontSee('validation_result');
        }
    } finally {
        foreach ([$link, ...array_keys($planted)] as $path) {
            @unlink($path);
        }
    }
})->with([
    'a file outside the project' => ['{outside}'],
    'a path that climbs out of it' => ['../composer.json'],
    'a link that leads out of it' => ['.partitura/tmp-link.yaml'],
    'an environment file' => ['.env.mcp-test'],
    'a file that is no payload' => ['.partitura/tmp-notes.txt'],
    'the users of the dashboard' => ['.partitura/auth.yaml'],
    'a file that is not there' => ['.partitura/tmp-nowhere.yaml'],
]);

it('names only parameters the commands have', function (): void {
    $defaults = runCommandToolDefaults();
    $commands = Console::all();

    expect(array_diff(array_keys($defaults['parameters']), $defaults['allowed']))->toBe([]);

    foreach ($defaults['parameters'] as $command => $parameters) {
        $definition = $commands[$command]->getDefinition();

        foreach ($parameters as $parameter) {
            $known = match (true) {
                $parameter === '--verbose' => true,
                str_starts_with($parameter, '--') => $definition->hasOption(substr($parameter, 2)),
                default => $definition->hasArgument($parameter),
            };

            expect($known)->toBeTrue("{$command} has no {$parameter}");
        }
    }
});

it('leaves out every option that writes, and nothing else', function (): void {
    $defaults = runCommandToolDefaults();
    $commands = Console::all();
    $closed = [];

    foreach ($defaults['allowed'] as $command) {
        $definition = $commands[$command]->getDefinition();
        $has = [
            ...array_keys($definition->getArguments()),
            ...array_map(fn (string $option): string => '--'.$option, array_keys($definition->getOptions())),
        ];

        if (($left = array_values(array_diff($has, $defaults['parameters'][$command] ?? []))) !== []) {
            $closed[$command] = $left;
        }
    }

    // An option added to one of these commands fails here until it is
    // named in the tool (it only reads) or in this list (it writes).
    expect($closed)->toBe([
        'partitura:next' => ['--session-start'],
        'partitura:release-notes' => ['--file', '--write'],
        'partitura:usage-report' => ['--output'],
        'partitura:aikido-issues' => ['--report'],
        'partitura:aikido-repos' => ['--use', '--forget'],
        'partitura:security-issues' => ['--report'],
        'partitura:security-repos' => ['--use', '--forget'],
        'partitura:errors-list' => ['--report'],
        'partitura:boogle-errors' => ['--report'],
        'partitura:quality' => ['--fix', '--baseline'],
        'partitura:backstage-export' => ['--write', '--force', '--catalog', '--mkdocs', '--no-techdocs', '--file'],
        'partitura:upgrade-check' => ['--report'],
        'partitura:sbom' => ['--write'],
        'partitura:vendor-audit' => ['--report'],
        // It reaches out to the remote servers: run by hand.
        'partitura:mcp-list' => ['--check'],
    ]);
});
