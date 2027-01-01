<?php

declare(strict_types=1);

use Carbon\Carbon;
use Partitura\Service\Checkpoint\ProjectChecks;
use Partitura\Service\CheckpointService;
use Partitura\Support\App;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\ScratchProject;

/**
 * An issue as Psalm prints it with `--output-format=json`.
 *
 * @return array<string, mixed>
 */
function psalmIssue(string $type, string $file, int $line, string $message, string $code = '', array $trace = [], string $severity = 'error'): array
{
    return [
        'severity' => $severity,
        'line_from' => $line,
        'type' => $type,
        'message' => $message,
        'file_name' => $file,
        'file_path' => project_path($file),
        'selected_text' => $code,
        'is_security' => str_starts_with($type, 'Tainted') || str_starts_with($type, 'Weak'),
        'taint_trace' => $trace,
    ];
}

/**
 * Stands in for the Psalm of the project and its plugin for Symfony.
 *
 * @param list<array<string, mixed>> $issues
 */
function installFakePsalm(?array $issues = null, int $exit = 2, string $said = ''): void
{
    $issues ??= [
        psalmIssue('TaintedSql', 'src/Controller/UserController.php', 17, 'Detected tainted SQL', '"SELECT * FROM users WHERE name = \'".$name."\'"', [
            ['label' => 'InputBag::getString', 'file_name' => 'vendor/psalm/plugin-symfony/src/Stubs/InputBag.stubphp', 'line_from' => 44],
            ['label' => '$name', 'file_name' => 'src/Controller/UserController.php', 'line_from' => 16],
            ['label' => 'call to executeQuery', 'file_name' => 'src/Controller/UserController.php', 'line_from' => 17],
        ]),
        psalmIssue('WeakHash', 'src/Token.php', 8, 'md5() hashes with a weak algorithm', 'md5($x)', severity: 'info'),
        psalmIssue('UnusedClass', 'src/Token.php', 3, 'Class App\Token is never used'),
    ];

    ScratchProject::write('composer.lock', (string) json_encode(['packages' => [], 'packages-dev' => [
        ['name' => CheckpointService::PACKAGE, 'version' => '7.47.0'],
        ['name' => CheckpointService::PLUGIN, 'version' => 'v5.18.0'],
    ]]));
    ScratchProject::write('psalm.xml', "<?xml version=\"1.0\"?>\n<psalm errorLevel=\"5\"/>\n");
    ScratchProject::write('vendor/bin/psalm', "#!/usr/bin/env php\n<?php\n"
        .'file_put_contents(__DIR__.\'/psalm.args\', implode(\' \', array_slice($argv, 1)));'."\n"
        .'fwrite(STDERR, '.var_export($said, true).");\n"
        .'echo '.var_export($said === '' ? (string) json_encode($issues) : '', true).";\nexit({$exit});\n");
}

/**
 * @return array<string, array<string, mixed>>
 */
function projectChecks(string ...$names): array
{
    return array_column(service(ProjectChecks::class)->run(array_values($names)), null, 'check');
}

// A day on which every PHP these tests run on has security fixes: one past its
// end of life is a warning of its own.
beforeEach(fn () => Carbon::setTestNow('2026-12-15 12:00:00'));

it('says what the scan needs, and how to install it', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(Console::call('partitura:checkpoint-scan'))->toBe(4)
        ->and(Console::output())->toContain('vimeo/psalm and psalm/plugin-symfony', 'composer require --dev vimeo/psalm psalm/plugin-symfony', 'psalm-plugin enable psalm/plugin-symfony');

    expect(Console::call('partitura:checkpoint-scan', ['--cached' => true]))->toBe(4)
        ->and(Console::output())->toContain('No security scan was kept yet');

    $this->get('/partitura/security/checkpoint')
        ->assertOk()
        ->assertSee('The scanner is not installed in this project')
        ->assertSee('composer require --dev vimeo/psalm psalm/plugin-symfony')
        ->assertSee('Secrets in Committed Files')
        ->assertDontSee('Run the scan now');

    $this->get('/partitura/security/checkpoint.md')->assertNotFound();

    // Psalm alone knows no Request: it would pass everything.
    installFakePsalm([]);
    ScratchProject::write('composer.lock', (string) json_encode(['packages-dev' => [['name' => CheckpointService::PACKAGE, 'version' => '7.47.0']]]));

    expect(service(CheckpointService::class)->missing())->toBe([CheckpointService::PLUGIN]);
});

it('runs Psalm, keeps the result, and answers it on the console', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    installFakePsalm();

    expect(Console::call('partitura:checkpoint-scan', ['--report' => true, '--gate' => true]))->toBe(1);

    $envelope = json_decode(Console::output(), true);
    $data = $envelope['data'];
    $areas = collect($data['areas'])->keyBy('area');

    expect($envelope['kind'])->toBe('checkpoint_scan')
        ->and($data['verdict'])->toBe('FAIL')
        ->and($data['version'])->toBe('7.47.0')
        ->and($data['total'])->toBe(count(CheckpointService::checks()))
        ->and($data['counts']['fail'])->toBe(1)
        ->and($data['counts']['warn'])->toBe(1)
        ->and($data['findings'])->toBe(2)
        ->and($data['checks'][0])->toMatchArray(['check' => 'SQL Injection', 'status' => 'fail', 'area' => 'Code'])
        ->and($data['checks'][0]['details'][0])->toBe([
            'text' => 'src/Controller/UserController.php:17 — Detected tainted SQL: "SELECT * FROM users WHERE name = \'".$name."\'" (from src/Controller/UserController.php:16)',
            'rule' => 'TaintedSql',
        ])
        ->and($data['checks'][1])->toMatchArray(['check' => 'Weak Cryptography', 'status' => 'warn'])
        ->and($areas['Configuration']['fail'])->toBe(0)
        ->and($data['report'])->toBe('.partitura/docs/security/checkpoint.md')
        ->and((string) file_get_contents(project_path($data['report'])))->toContain('# Static security scan', 'TaintedSql', '@psalm-suppress', '--set-baseline')
        // A type nobody could prove is for the quality gate, not for here.
        ->and((string) json_encode($data))->not->toContain('never used');

    expect((string) file_get_contents(project_path('vendor/bin/psalm.args')))->toContain('--taint-analysis --output-format=json');

    // Out of git: the details can quote code.
    expect(project_path('.partitura/cache/checkpoint/latest.json'))->toBeFile()
        ->and(file_get_contents(project_path('.partitura/cache/.gitignore')))->toBe("*\n");

    expect(Console::call('partitura:checkpoint-scan', ['--only' => 'hardcoded secrets', '--gate' => true]))->toBe(0);
    $partial = json_decode(Console::output(), true)['data'];

    expect($partial)->toMatchArray(['verdict' => 'PASS', 'partial' => true, 'only' => ['hardcoded secrets'], 'total' => 1]);

    expect(Console::call('partitura:checkpoint-scan', ['--skip' => 'SQL Injection,Weak Cryptography', '--gate' => true, '--fail-on-warn' => true]))->toBe(0);

    expect(Console::call('partitura:checkpoint-scan', ['--cached' => true]))->toBe(0)
        ->and(json_decode(Console::output(), true)['data']['total'])->toBe(count(CheckpointService::checks()) - 2);

    // A name nobody knows would run nothing, and pass.
    expect(Console::call('partitura:checkpoint-scan', ['--only' => 'SQL']))->toBe(2)
        ->and(Console::output())->toContain('Unknown check: sql', 'SQL Injection');
});

it('checks the configuration without Psalm when only that is asked', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    expect(Console::call('partitura:checkpoint-scan', ['--only' => 'Firewalls,CORS']))->toBe(0)
        ->and(json_decode(Console::output(), true)['data'])->toMatchArray(['total' => 2, 'version' => null]);
});

it('says what Psalm said when it gave no result', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    installFakePsalm([], 1, 'Problem parsing psalm.xml: Element nope is not expected.');

    expect(Console::call('partitura:checkpoint-scan'))->toBe(3)
        ->and(Console::output())->toContain('exit code 1', 'Element nope is not expected', 'vendor/bin/psalm --taint-analysis');

    unlink(project_path('psalm.xml'));

    expect(Console::call('partitura:checkpoint-scan'))->toBe(3)
        ->and(Console::output())->toContain('There is no psalm.xml');
});

it('shows the scan under Security, and runs it from the page', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    installFakePsalm();

    $this->get('/partitura/security/checkpoint')
        ->assertOk()
        ->assertSee('No scan kept yet')
        ->assertSee('Run the scan');

    $total = count(CheckpointService::checks());

    $this->post('/partitura/security/checkpoint/scan')
        ->assertRedirect('/partitura/security/checkpoint')
        ->assertSessionHas('partitura_success', 'The scan ran '.$total.' checks: '.($total - 2).' passed, 1 warning, 1 failed.');

    $this->get('/partitura/security/checkpoint')
        ->assertOk()
        ->assertSee('A check failed')
        ->assertSee('SQL Injection')
        ->assertSee('TaintedSql')
        ->assertSee('Not enforced (security_scan = NO)')
        ->assertSee('Scan again');

    $this->console('partitura:settings-set', ['--security-scan' => 'YES'])->assertSuccessful();

    $this->get('/partitura/security/checkpoint')->assertOk()->assertSee('Enforced in review and ship');

    $report = $this->get('/partitura/security/checkpoint.md');
    $report->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');

    expect($report->getContent())->toContain('FAIL — SQL Injection');

    // The first tab leads to the scan, and back.
    $this->get('/partitura/security')
        ->assertOk()
        ->assertSee(App::url('partitura.dashboard.security.checkpoint'), false)
        ->assertSee('Dependencies (SBOM)');
});

it('reads only JSON from the scanner', function (): void {
    $scan = service(CheckpointService::class);
    $secret = psalmIssue('TaintedHardcodedSecret', 'src/Pay.php', 4, 'Detected a hardcoded secret', "'live_abc'");

    expect($scan->parse('nothing here'))->toBeNull()
        ->and(array_unique(array_column($scan->parse('[]'), 'status')))->toBe(['pass']);

    $checks = array_column($scan->parse("Warning: [x] something\n".json_encode([
        psalmIssue('TaintedSomethingNew', 'src/A.php', 3, 'Detected something new'),
        ['type' => 'ParseError', 'file_name' => 'src/B.php', 'line_from' => 9, 'message' => 'Syntax error'],
        $secret,
    ])), null, 'check');

    // A type newer than the list still counts, and a secret is never quoted.
    expect($checks['Other Tainted Input']['status'])->toBe('fail')
        ->and($checks['Files Psalm Cannot Read']['details'][0]['text'])->toBe('src/B.php:9 — Syntax error')
        ->and($checks['Hardcoded Secrets']['details'][0]['text'])->toBe('src/Pay.php:4 — Detected a hardcoded secret');
});

it('counts what the project silenced for Psalm', function (): void {
    ScratchProject::write('psalm.xml', "<psalm\n    errorBaseline=\"./baseline.xml\"\n/>");
    ScratchProject::write('baseline.xml', '<files><file src="src/A.php"><TaintedSql><code><![CDATA[$a]]></code><code><![CDATA[$b]]></code></TaintedSql><UnusedClass><code><![CDATA[A]]></code></UnusedClass></file></files>');
    ScratchProject::write('src/A.php', "<?php\n/** @psalm-suppress TaintedHtml escaped by the caller */\necho \$a;\n");

    expect(service(CheckpointService::class)->suppressed())->toBe(3);
});

it('finds nothing in the project a recipe makes', function (): void {
    ScratchProject::write('.env', "APP_ENV=dev\nAPP_SECRET=\nDATABASE_URL=\"postgresql://app:!ChangeMe!@127.0.0.1:5432/app?serverVersion=16\"\n");
    ScratchProject::write('config/packages/security.yaml', <<<'YAML'
        security:
            password_hashers:
                Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface: 'auto'
            firewalls:
                dev:
                    pattern: ^/(_profiler(/|$)|(_wdt|assets|build)/)
                    security: false
                main:
                    lazy: true
                    form_login: { login_path: app_login, enable_csrf: true }
        when@test:
            security:
                password_hashers:
                    App\Entity\User: { algorithm: plaintext }
        YAML);
    ScratchProject::write('config/packages/web_profiler.yaml', "when@dev:\n    framework:\n        profiler: { collect_serializer_data: true }\n");
    ScratchProject::write('templates/base.html.twig', "{# {{ body|raw }} #}\n<script>const data = {{ data|json_encode|raw }};</script>\n");

    expect(array_unique(array_column(service(ProjectChecks::class)->run(), 'status')))->toBe(['pass']);
});

it('tells what production would run with, and in which file', function (): void {
    ScratchProject::write('.env', "APP_ENV=dev\nAPP_DEBUG=1\nJWT_PASSPHRASE=0123456789abcdef # made by the recipe\nJWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem\nMAILER_DSN=smtp://mail?verify_peer=0\n");
    ScratchProject::write('.env.prod', "PAY_API_KEY='live_0123456789'\n");
    ScratchProject::write('config/bundles.php', "<?php\n\nreturn [\n    Symfony\\Bundle\\WebProfilerBundle\\WebProfilerBundle::class => ['all' => true],\n    Symfony\\Bundle\\MakerBundle\\MakerBundle::class => ['dev' => true],\n];\n");
    ScratchProject::write('config/packages/prod/app.yaml', <<<'YAML'
        framework:
            csrf_protection: false
            session: { cookie_secure: false }
            http_client: { scoped_clients: { pay: { verify_peer: false } } }
        security:
            password_hashers:
                old: { algorithm: md5 }
                weak: { algorithm: sha1 }
                now: { algorithm: auto, migrate_from: [old] }
            firewalls:
                api: { pattern: ^/api, security: false }
                all: { security: false }
        nelmio_cors:
            defaults: { allow_origin: ['*'], allow_credentials: true }
        YAML);
    ScratchProject::write('src/Client.php', "<?php\n\nnamespace App;\n\n// dump(\$x); 'verify_peer' => false\nfinal class Client\n{\n    public function dump(): void\n    {\n        \$this->dump();\n        \\dump(['csrf_protection' => false]);\n    }\n}\n");
    ScratchProject::write('templates/page.html.twig', "<h1>{{ title }}</h1>\n<div>{{ body|raw }}</div>\n");

    $checks = projectChecks(...array_keys(ProjectChecks::AREAS));
    $texts = static fn (string $check): array => array_column($checks[$check]['details'], 'text');

    expect($checks['Debug in Production']['status'])->toBe('fail')
        ->and($texts('Debug in Production'))->toHaveCount(2)
        ->and($texts('Debug in Production')[0])->toStartWith('.env — APP_DEBUG is on')
        ->and($texts('Debug in Production')[1])->toStartWith('config/bundles.php — WebProfilerBundle')
        ->and($checks['Secrets in Committed Files']['status'])->toBe('fail')
        ->and($texts('Secrets in Committed Files'))->toHaveCount(2)
        ->and($checks['Firewalls']['status'])->toBe('fail')
        ->and($texts('Firewalls')[0])->toStartWith('config/packages/prod/app.yaml — the firewall "api" turns security off on ^/api')
        // `old` only reads the passwords of before, to hash them again.
        ->and($texts('Password Hashing'))->toHaveCount(1)
        ->and($texts('Password Hashing')[0])->toContain('weak is sha1')
        ->and($checks['CORS']['status'])->toBe('fail')
        ->and($checks['Session and Cookies']['status'])->toBe('warn')
        ->and($checks['TLS Certificate Verification']['status'])->toBe('fail')
        ->and($texts('TLS Certificate Verification'))->toHaveCount(2)
        ->and($texts('CSRF Protection'))->toBe(['config/packages/prod/app.yaml — framework.csrf_protection is off: no form has a token', 'src/Client.php:11 — this form has no CSRF token'])
        ->and($texts('Debug Calls'))->toBe(['src/Client.php:11 — dump() was left in the code'])
        ->and($texts('Unescaped Twig Output'))->toHaveCount(1)
        ->and($texts('Unescaped Twig Output')[0])->toStartWith('templates/page.html.twig:2 — ');

    // The names of the variables, never what they hold.
    expect((string) json_encode($checks))->not->toMatch('/live_0|0123456789/');
});

it('tells the files with keys that git holds or would take', function (): void {
    initTestGitRepository('chore: bootstrap');

    expect(projectChecks('Files Kept out of Git')['Files Kept out of Git']['status'])->toBe('pass');

    ScratchProject::write('.env.local', "A=1\n");
    expect(projectChecks('Files Kept out of Git')['Files Kept out of Git']['status'])->toBe('warn');

    shell_exec('git -C '.escapeshellarg(project_path()).' add -f .env.local');
    $check = projectChecks('Files Kept out of Git')['Files Kept out of Git'];

    expect($check['status'])->toBe('fail')
        ->and($check['details'][0]['text'])->toStartWith('.env.local — it is in git');
});
