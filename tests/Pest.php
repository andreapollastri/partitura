<?php

declare(strict_types=1);

use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Service\GitService;
use Partitura\Service\Mcp\McpProbe;
use Partitura\Service\PlanService;
use Partitura\Service\ReleaseFlowService;
use Partitura\Service\ReleaseService;
use Partitura\Service\SpecService;
use Partitura\Support\App;
use Partitura\Support\Totp;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\Rows;
use Partitura\Tests\Support\ScratchProject;
use Partitura\Tests\Support\TestResponse;
use Partitura\Tests\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class)->in('Feature');

function validSpecBody(): string
{
    return <<<'MD'
**User Story**
As a user,
I want to log in,
so that I can access my account.

**Demonstrates**
After implementing this spec, login works end to end.

**Acceptance Criteria**
- [ ] Happy path
- [ ] Error case
MD;
}

function validPrd(): string
{
    return <<<'MD'
# Product

## Elevator Pitch
A thing.

## Vision
Make it great.

## User Personas
Developers.

## Functional Requirements
- Login

## MVP Scope
Login only.

## Technical Architecture
Symfony monolith.
MD;
}

/**
 * @param array<string, mixed> $overrides
 *
 * @return array<string, mixed>
 */
function specsPayload(array $overrides = []): array
{
    return [
        'specs' => [
            array_merge([
                'code' => 'US-001',
                'title' => 'Login',
                'priority' => 'HIGH',
                'points' => 3,
                'status' => 'TODO',
                'body' => validSpecBody(),
            ], $overrides),
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function planPayload(): array
{
    return [
        'plan_body' => 'Technical solution and test strategy.',
        'tasks' => [
            [
                'id' => 'TASK-01',
                'title' => 'Create model',
                'type' => 'implementation',
                'status' => 'TODO',
                'body' => "## Description\nCreate the model.",
            ],
            [
                'id' => 'TASK-02',
                'title' => 'Write tests',
                'type' => 'test',
                'status' => 'TODO',
                'body' => "## Description\nWrite the tests.",
                'dependencies' => ['TASK-01'],
            ],
        ],
    ];
}

/**
 * @param array<string, mixed> $payload
 */
function payloadFile(array $payload, string $name = 'tmp-payload.yaml'): string
{
    $path = project_path('.partitura/'.$name);

    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, true);
    }

    file_put_contents($path, Yaml::dump($payload, 4, 2));

    return $path;
}

/**
 * @param array<string, mixed> $overrides
 */
function addSpec(array $overrides = []): void
{
    test()->console('partitura:spec-add', ['--file' => payloadFile(specsPayload($overrides))])
        ->assertSuccessful();
}

/**
 * A JSON-RPC `initialize` for Partitura's MCP server over HTTP: the one
 * route behind the door of the API that takes a POST.
 *
 * @return array<string, mixed>
 */
function mcpInitialize(): array
{
    return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => McpProbe::PROTOCOL, 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]];
}

/**
 * What a client that connects over HTTP is told of the tools.
 *
 * @return list<array<string, mixed>>
 */
function mcpTools(?string $token = null): array
{
    $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];
    $session = (string) test()->postJson('/partitura/mcp', mcpInitialize(), $headers)->assertOk()->response->headers->get('Mcp-Session-Id');

    return test()->postJson('/partitura/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $headers + ['Mcp-Session-Id' => $session])->assertOk()->json('result.tools');
}

/**
 * A host that is not a developer's own: the dashboard asks for a sign-in.
 * Call it after `partitura:install`, which must run as `testing`.
 */
function sharedHost(string $environment = 'staging'): void
{
    test()->environment($environment);
}

/**
 * Production with the one switch that serves the dashboard there.
 */
function forcedProduction(): void
{
    test()->environment('prod');
    option('dashboard_route.force_in_production', true);
}

/**
 * A dashboard user, written straight into `.partitura/auth.yaml`.
 */
function dashboardUser(string $name, string $password = 'correct-horse-battery', string $role = 'admin'): void
{
    service(DashboardAuthService::class)->setUser($name, $password, $role);
}

/**
 * The CSRF token of the session of this test, as a form of the dashboard
 * would send it. The session is started if need be.
 */
function csrfToken(): string
{
    return test()->csrfToken();
}

/**
 * A form POST to the dashboard, with the CSRF token a browser would send.
 *
 * @param array<string, mixed> $data
 */
function dashboardPost(string $uri, array $data = []): TestResponse
{
    return test()->post($uri, ['_token' => csrfToken()] + $data);
}

/**
 * Sign in through the door, as a browser would.
 */
function signInDashboard(string $name, string $password = 'correct-horse-battery'): TestResponse
{
    return dashboardPost('/partitura/login', ['username' => $name, 'password' => $password]);
}

/**
 * The six digits an authenticator shows now for a secret.
 */
function totpCode(string $secret, int $offsetSteps = 0): string
{
    return Totp::code($secret, Totp::step() + $offsetSteps);
}

/**
 * The secret of the enrolment under way in this session.
 */
function totpSetupSecret(): string
{
    $setup = test()->session()->get(DashboardSession::SETUP);

    return is_array($setup) ? (string) ($setup['secret'] ?? '') : '';
}

/**
 * Run callback against an isolated git repository so remote URL tests do not
 * mutate the shared Testbench origin.
 *
 * @param callable(string $root, GitService $git): void $callback
 */
function withGitRemoteSandbox(callable $callback): void
{
    // Outside the repository: a sandbox that leaks on an aborted run must never
    // end up as a committed artifact.
    $sandbox = sys_get_temp_dir().'/partitura-git-remote-sandbox-'.bin2hex(random_bytes(8));

    if (is_dir($sandbox)) {
        shell_exec('rm -rf '.escapeshellarg($sandbox));
    }

    mkdir($sandbox, 0755, true);
    shell_exec('git init -b main --template= '.escapeshellarg($sandbox));
    file_put_contents($sandbox.'/README.md', "sandbox\n");
    shell_exec('git -C '.escapeshellarg($sandbox).' config user.email test@example.com');
    shell_exec('git -C '.escapeshellarg($sandbox).' config user.name "Test User"');
    shell_exec('git -C '.escapeshellarg($sandbox).' add README.md');
    shell_exec('git -C '.escapeshellarg($sandbox).' commit -m init');

    try {
        $sandboxConfig = new class($sandbox) extends ConfigService {
            public function __construct(private readonly string $root)
            {
            }

            public function projectRoot(): string
            {
                return $this->root;
            }
        };

        $callback($sandbox, new GitService($sandboxConfig));
    } finally {
        shell_exec('rm -rf '.escapeshellarg($sandbox));
    }
}

/**
 * Isolated git repository with release mode and Gitflow enabled.
 *
 * @param callable(string $root, ReleaseFlowService $flow, ReleaseService $releases, GitService $git, ConfigService $config): void $callback
 */
function withReleaseFlowSandbox(callable $callback): void
{
    $sandbox = sys_get_temp_dir().'/partitura-release-flow-'.bin2hex(random_bytes(8));

    if (is_dir($sandbox)) {
        shell_exec('rm -rf '.escapeshellarg($sandbox));
    }

    mkdir($sandbox, 0755, true);
    shell_exec('git init -b main --template= '.escapeshellarg($sandbox));
    file_put_contents($sandbox.'/README.md', "sandbox\n");
    shell_exec('git -C '.escapeshellarg($sandbox).' config user.email test@example.com');
    shell_exec('git -C '.escapeshellarg($sandbox).' config user.name "Test User"');
    shell_exec('git -C '.escapeshellarg($sandbox).' add README.md');
    shell_exec('git -C '.escapeshellarg($sandbox).' commit -m init');
    shell_exec('git -C '.escapeshellarg($sandbox).' branch develop');

    $config = new class($sandbox) extends ConfigService {
        public function __construct(private readonly string $root)
        {
        }

        public function projectRoot(): string
        {
            return $this->root;
        }

        public function configPath(): string
        {
            return $this->root.'/.partitura/config.yaml';
        }
    };

    try {
        $config->writeProjectConfig();
        $config->updateSettings([
            'release_mode' => true,
            'git_mode' => 'GITFLOW',
        ]);

        $git = new GitService($config);
        $releases = new ReleaseService($config);
        $callback($sandbox, new ReleaseFlowService($config, $releases, $git), $releases, $git, $config);
    } finally {
        shell_exec('rm -rf '.escapeshellarg($sandbox));
    }
}

function planSpec(string $code = 'US-001'): void
{
    test()->console('partitura:spec-plan', ['code' => $code, '--file' => payloadFile(planPayload(), 'tmp-plan.yaml')])
        ->assertSuccessful();
}

/**
 * Mark every plan task done so the spec can move to REVIEW (spec-review
 * blocks on incomplete tasks).
 */
function completeTasks(string $code = 'US-001'): void
{
    $plan = service(PlanService::class)->read($code) ?? [];

    foreach (($plan['tasks'] ?? []) as $task) {
        if (is_array($task) && isset($task['id'])) {
            test()->console('partitura:task-done', ['code' => $code, 'taskId' => (string) $task['id']])
                ->assertSuccessful();
        }
    }
}

function initTestGitRepository(string $commitMessage): string
{
    return commitTestGitChange($commitMessage);
}

function commitTestGitChange(
    string $commitMessage,
    ?string $authorDate = null,
    string $authorName = 'Test User',
    string $authorEmail = 'test@example.com',
): string {
    $root = project_path();

    if (!is_dir($root.'/.git')) {
        shell_exec('git -C '.escapeshellarg($root).' init 2>/dev/null');
        shell_exec('git -C '.escapeshellarg($root).' config user.email test@example.com 2>/dev/null');
        shell_exec('git -C '.escapeshellarg($root).' config user.name "Test User" 2>/dev/null');
    }

    file_put_contents($root.'/git-test-marker.txt', uniqid('', true));
    shell_exec('git -C '.escapeshellarg($root).' add git-test-marker.txt 2>/dev/null');

    $env = '';

    if ($authorDate !== null && $authorDate !== '') {
        $env = 'GIT_AUTHOR_DATE='.escapeshellarg($authorDate).' GIT_COMMITTER_DATE='.escapeshellarg($authorDate).' ';
    }

    shell_exec($env.'git -C '.escapeshellarg($root)
        .' -c user.name='.escapeshellarg($authorName)
        .' -c user.email='.escapeshellarg($authorEmail)
        .' commit -m '.escapeshellarg($commitMessage).' 2>/dev/null');

    return trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-parse HEAD 2>/dev/null'));
}

/**
 * @param array<string, string> $files
 */
function addMockup(string $code = 'US-001', array $files = []): void
{
    $mockupDir = project_path('.partitura/mockups/'.$code);
    mkdir($mockupDir, 0755, true);

    foreach ($files as $name => $contents) {
        $path = $mockupDir.'/'.$name;

        if (str_contains($name, '/')) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $contents);
    }
}

/**
 * Write `.partitura/hooks.yaml`.
 *
 * @param array<string, mixed> $hooks
 */
function writeHooks(array $hooks): void
{
    file_put_contents(project_path('.partitura/hooks.yaml'), Yaml::dump(['hooks' => $hooks], 6, 2));
}

function enableHooks(): void
{
    test()->console('partitura:settings-set', ['--hooks' => 'YES'])->assertSuccessful();
}

/**
 * Run a command and return its envelope, success or error.
 *
 * @param array<string, mixed> $parameters
 *
 * @return array{0: int, 1: array<string, mixed>}
 */
function hookCall(string $command, array $parameters = []): array
{
    $exit = Console::call($command, $parameters);
    $decoded = json_decode(trim(Console::output()), true);

    return [$exit, is_array($decoded) ? $decoded : []];
}

/**
 * @param array<string, string> $results test name → passed|failed|skipped
 */
function junitReport(array $results): string
{
    $cases = '';

    foreach ($results as $name => $status) {
        $inner = match ($status) {
            'failed' => '<failure type="PHPUnit\\Framework\\ExpectationFailedException">Failed asserting that false is true.</failure>',
            'skipped' => '<skipped/>',
            default => '',
        };
        $cases .= '<testcase name="'.htmlspecialchars($name).'" file="'.project_path('tests/Feature/LoginTest.php').'" class="Tests\\Feature\\LoginTest" assertions="1" time="0.01">'.$inner.'</testcase>';
    }

    $path = project_path('.partitura/tmp-junit.xml');
    file_put_contents($path, '<?xml version="1.0" encoding="UTF-8"?><testsuites><testsuite name="US-001">'.$cases.'</testsuite></testsuites>');

    return $path;
}

/**
 * A scratch repository on develop, bound as the project of the container, with
 * story branches on: the commands of the test run against it.
 *
 * @param callable(string $root, SpecService $specs, GitService $git): void $callback
 * @param array<string, mixed> $settings
 */
function withStoryBranches(callable $callback, array $settings = []): void
{
    $sandbox = sys_get_temp_dir().'/partitura-story-branch-'.bin2hex(random_bytes(8));
    mkdir($sandbox, 0755, true);
    $git = static fn (string $args): string => (string) shell_exec('git -C '.escapeshellarg($sandbox).' '.$args.' 2>&1');
    $git('init -q -b main --template=');
    $git('config user.email test@example.com');
    $git('config user.name "Test User"');
    file_put_contents($sandbox.'/README.md', "sandbox\n");
    $git('add README.md');
    $git('commit -q -m init');
    $git('branch develop');
    $git('checkout -q develop');

    $config = new class($sandbox) extends ConfigService {
        public function __construct(private readonly string $root)
        {
        }

        public function projectRoot(): string
        {
            return $this->root;
        }

        public function configPath(): string
        {
            return $this->root.'/.partitura/config.yaml';
        }
    };

    try {
        test()->swap(ConfigService::class, $config);
        option('story_branches', true);
        $config->writeProjectConfig();
        $config->updateSettings(array_merge(['git_mode' => 'GITFLOW', 'release_mode' => false], $settings));

        $callback($sandbox, service(SpecService::class), service(GitService::class));
    } finally {
        foreach ([ConfigService::class, SpecService::class, GitService::class, ReleaseService::class] as $service) {
            test()->refresh();
        }

        shell_exec('rm -rf '.escapeshellarg($sandbox));
    }
}

/**
 * @template T of object
 *
 * @param class-string<T> $class
 *
 * @return T
 */
function service(string $class): object
{
    return test()->app($class);
}

function project_path(string $path = ''): string
{
    return test()->projectPath($path);
}

/**
 * An option of the bundle: read, or changed until the end of the test.
 */
function option(string $key, mixed ...$value): mixed
{
    if ($value === []) {
        test()->container();

        return App::option($key);
    }

    test()->option($key, $value[0]);

    return $value[0];
}

/**
 * @param iterable<array-key, mixed> $items
 */
function collect(iterable $items = []): Rows
{
    return new Rows($items);
}

/**
 * A file as a form sends it.
 */
function uploaded(string $name, string $contents): UploadedFile
{
    $path = (string) tempnam(ScratchProject::cache(), 'upload');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, true);
}

function uploadedPicture(string $name): UploadedFile
{
    return uploaded($name, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
}
