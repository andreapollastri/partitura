<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Result\CallToolResult;
use Partitura\Support\App;
use Symfony\Component\Console\Input\InputDefinition;

class RunCommandTool extends Tool
{
    /**
     * @var list<string>
     */
    protected array $allowed = [
        'partitura:context',
        'partitura:config-show',
        'partitura:next',
        'partitura:spec-list',
        'partitura:spec-show',
        'partitura:search',
        'partitura:spec-next',
        'partitura:release-list',
        'partitura:release-show',
        'partitura:release-notes',
        'partitura:metrics',
        'partitura:usage-report',
        'partitura:decision-check',
        'partitura:code-history',
        'partitura:github-status',
        'partitura:gitlab-status',
        'partitura:bitbucket-status',
        'partitura:azure-status',
        'partitura:aikido-status',
        'partitura:aikido-issues',
        'partitura:aikido-plan',
        'partitura:aikido-repos',
        'partitura:security-status',
        'partitura:security-issues',
        'partitura:security-plan',
        'partitura:security-repos',
        'partitura:errors-status',
        'partitura:errors-list',
        'partitura:errors-plan',
        'partitura:boogle-status',
        'partitura:boogle-errors',
        'partitura:boogle-plan',
        'partitura:validate-prd',
        'partitura:prd-impact',
        'partitura:prd-show',
        'partitura:validate-spec',
        'partitura:validate-plan',
        'partitura:doctor',
        'partitura:diagnostics',
        'partitura:logs',
        'partitura:quality',
        'partitura:frontend-scan',
        'partitura:frontend-rules',
        'partitura:backstage-export',
        'partitura:tracker-status',
        'partitura:hook-list',
        'partitura:schedule-show',
        'partitura:stack',
        'partitura:upgrade-check',
        'partitura:sbom',
        'partitura:vendor-audit',
        'partitura:mcp-list',
    ];

    /**
     * What each command takes from an agent. A parameter that is not listed
     * is refused, and so is every parameter of a command that is not here:
     * the options that write (`quality --fix`, `backstage-export --write`,
     * `usage-report --output`, `--report`, `aikido-repos --use`, `security-repos --use`) stay with
     * the console run by hand, and an option added to a command later is closed until it is
     * named here.
     *
     * @var array<string, list<string>>
     */
    protected array $parameters = [
        // The session cache it keeps is derived and git-ignored: a read.
        'partitura:context' => ['skill', '--session', '--fresh', '--with'],
        'partitura:config-show' => ['--only'],
        'partitura:search' => ['query', '--in', '--limit'],
        'partitura:next' => ['--human'],
        'partitura:spec-list' => ['--status', '--release', '--open', '--limit', '--tldr', '--full'],
        'partitura:spec-show' => ['code', '--task', '--fields', '--story'],
        'partitura:spec-next' => ['--status', '--release', '--task', '--fields', '--story'],
        'partitura:release-list' => ['--status'],
        'partitura:release-show' => ['--semver'],
        'partitura:release-notes' => ['--semver'],
        'partitura:metrics' => ['--human'],
        'partitura:usage-report' => ['--format', '--category', '--user', '--skill', '--spec', '--from', '--to', '--limit', '--insights'],
        'partitura:decision-check' => ['--topic', '--value', '--limit'],
        'partitura:code-history' => ['--file', '--spec', '--limit'],
        'partitura:aikido-issues' => ['--severity', '--type', '--new', '--limit', '--gate'],
        'partitura:aikido-plan' => ['--ids'],
        'partitura:aikido-repos' => ['--search'],
        'partitura:security-issues' => ['--severity', '--type', '--new', '--limit', '--detail', '--gate'],
        'partitura:security-plan' => ['--ids'],
        'partitura:security-repos' => ['--search'],
        'partitura:errors-list' => ['--new', '--kind', '--limit'],
        'partitura:errors-plan' => ['--codes'],
        'partitura:boogle-errors' => ['--new', '--kind', '--limit'],
        'partitura:boogle-plan' => ['--codes'],
        'partitura:validate-prd' => ['--file'],
        'partitura:prd-impact' => ['--ids'],
        'partitura:prd-show' => ['--ids', '--section'],
        'partitura:validate-spec' => ['--file'],
        'partitura:validate-plan' => ['code', '--file'],
        'partitura:doctor' => ['--human'],
        'partitura:diagnostics' => ['--lines', '--no-logs'],
        'partitura:logs' => ['--file', '--files', '--level', '--search', '--since', '--limit', '--group'],
        'partitura:quality' => ['--verbose'],
        'partitura:frontend-scan' => ['--path', '--project', '--full', '--no-cli', '--fresh'],
        'partitura:frontend-rules' => ['--file', '--project', '--path'],
        'partitura:backstage-export' => ['--api-base'],
        'partitura:hook-list' => ['--event'],
        'partitura:schedule-show' => ['--only'],
        'partitura:tracker-status' => ['--ping'],
        'partitura:stack' => ['--only', '--no-db'],
        'partitura:upgrade-check' => ['--symfony', '--php', '--php-from', '--db', '--db-from', '--offline', '--gate'],
        'partitura:sbom' => ['--full'],
        'partitura:vendor-audit' => ['--cached', '--new', '--limit', '--fail-on', '--gate'],
        // `--check` reaches the remote servers: run by hand, not by an agent through MCP.
        'partitura:mcp-list' => ['--catalog'],
    ];

    /**
     * The parameters that name a file the command reads. Through MCP the
     * file is one of the project — a payload under `.partitura/`, the PRD —
     * and never an environment or a credentials file: over HTTP the agent is
     * not on this machine, and a validation answers with what it read.
     *
     * @var array<string, list<string>>
     */
    protected array $files = [
        'partitura:validate-prd' => ['--file'],
        'partitura:validate-spec' => ['--file'],
        'partitura:validate-plan' => ['--file'],
    ];

    public function name(): string
    {
        return 'run-command';
    }

    public function description(): string
    {
        return 'Run a Partitura console command that reads or validates, and return its JSON envelope. The commands and the options that write are refused.';
    }

    public function properties(): array
    {
        return [
            'command' => ['type' => 'string', 'enum' => $this->allowed, 'description' => 'Name of the console command'],
            'parameters' => ['type' => 'object', 'description' => 'Arguments by name, options with their dashes ({"code": "US-001", "--fields": "title"}). Only the parameters that read are accepted; an option that writes a file is refused.'],
        ];
    }

    public function required(): array
    {
        return ['command'];
    }

    public function handler(): callable
    {
        return fn (string $command, array $parameters = []): CallToolResult => $this->run($command, $parameters);
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    protected function run(string $command, array $parameters): CallToolResult
    {
        if (!in_array($command, $this->allowed, true)) {
            return $this->error('Command not allowed. Use one of the Partitura read/validate commands.');
        }

        $accepted = $this->parameters[$command] ?? [];
        $refused = array_values(array_diff(array_map('strval', array_keys($parameters)), $accepted));

        if ($refused !== []) {
            return $this->error(
                'Parameter not allowed through MCP: '.implode(', ', $refused).'. '
                .($accepted === [] ? "{$command} takes no parameters here." : "{$command} takes: ".implode(', ', $accepted).'.')
                .' The options that write files are left to the console run directly.'
            );
        }

        [$parameters, $mistyped] = $this->typed($command, $parameters);

        if ($mistyped !== []) {
            return $this->error('Parameter value not accepted: '.implode(', ', $mistyped).'.');
        }

        foreach ($this->files[$command] ?? [] as $name) {
            if (!is_string($parameters[$name] ?? null)) {
                continue;
            }

            $file = $this->projectFile($parameters[$name]);

            if ($file === null) {
                return $this->error("{$name} must name a YAML, JSON, or Markdown file of the project (not an environment or credentials file): {$parameters[$name]} is not one.");
            }

            // The command reads the path that was checked, not one it would
            // resolve again from its own working directory.
            $parameters[$name] = $file;
        }

        [$exitCode, $output] = App::console()->run($command, $parameters);

        return $this->json(['exit_code' => $exitCode, 'output' => trim($output)]);
    }

    /**
     * The file a path names once links and `..` are resolved, when it is a
     * payload or a document of the project: a YAML, JSON, or Markdown file
     * that exists inside it, and neither an environment file nor one that
     * holds credentials. Null otherwise — whether the file is elsewhere or
     * nowhere, so the answer says nothing about the rest of the machine.
     */
    protected function projectFile(string $path): ?string
    {
        $absolute = str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1 ? $path : App::path($path);
        $real = realpath($absolute);
        $root = realpath(App::path());

        if ($real === false || $root === false || !is_file($real)) {
            return null;
        }

        $name = strtolower(basename($real));

        if (!str_starts_with(str_replace('\\', '/', $real), rtrim(str_replace('\\', '/', $root), '/').'/')
            || !in_array(pathinfo($name, PATHINFO_EXTENSION), ['yaml', 'yml', 'json', 'md'], true)
            || str_starts_with($name, '.env')
            || in_array($name, ['auth.yaml', 'auth.json'], true)) {
            return null;
        }

        return $real;
    }

    /**
     * What a terminal would give the command: `true` for a flag, a string
     * for anything else. A list, an object, or a boolean where a value goes
     * would reach the command as a type it never sees, and fail inside it.
     * A flag set to `false`, and a value set to `null`, are left out.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return array{0: array<string, string|true>, 1: list<string>}
     */
    protected function typed(string $command, array $parameters): array
    {
        $definition = App::console()->definition($command) ?? new InputDefinition();
        $typed = [];
        $mistyped = [];

        foreach ($parameters as $name => $value) {
            $name = (string) $name;
            $option = str_starts_with($name, '--') ? substr($name, 2) : null;
            $flag = $option !== null && !($definition->hasOption($option) && $definition->getOption($option)->acceptValue());

            if ($value === null || ($flag && $value === false)) {
                continue;
            }

            if ($flag && $value === true) {
                $typed[$name] = true;
            } elseif (!$flag && (is_string($value) || is_int($value) || is_float($value))) {
                $typed[$name] = (string) $value;
            } else {
                $mistyped[] = $name.($flag ? ' takes true or false' : ' takes a string or a number');
            }
        }

        return [$typed, $mistyped];
    }
}
