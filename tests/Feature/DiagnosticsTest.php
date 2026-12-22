<?php

declare(strict_types=1);

use Partitura\Service\DiagnosticsService;
use Partitura\Tests\Support\Console;

it('collects a diagnostics snapshot with app status and checks', function (): void {
    $snapshot = service(DiagnosticsService::class)->snapshot(10, false);

    expect($snapshot)->toHaveKeys(['collected_at', 'app', 'checks', 'healthy'])
        ->and($snapshot)->not->toHaveKey('logs')
        ->and($snapshot['app'])->toHaveKeys([
            'name',
            'env',
            'debug',
            'url',
            'timezone',
            'locale',
            'symfony_version',
            'php_version',
        ])
        ->and($snapshot['checks'])->toHaveKeys([
            'var_writable',
            'cache',
            'database',
            'messenger',
            'log_file',
        ])
        ->and($snapshot['checks']['var_writable']['ok'])->toBeTrue()
        ->and($snapshot['checks']['messenger']['ok'])->toBeTrue();
});

it('returns a redacted log tail when requested', function (): void {
    $logPath = project_path('var/log/test.log');

    if (!is_dir(dirname($logPath))) {
        mkdir(dirname($logPath), 0777, true);
    }

    file_put_contents(
        $logPath,
        "plain info line\n".
        "Authorization: Bearer super-secret-token\n".
        "password=hunter2 failed login\n".
        "APP_SECRET=base64:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa=\n"
    );

    $snapshot = service(DiagnosticsService::class)->snapshot(50, true);

    expect($snapshot['logs']['available'])->toBeTrue()
        ->and($snapshot['logs']['redacted'])->toBeTrue()
        ->and($snapshot['logs']['lines_returned'])->toBeGreaterThan(0)
        ->and(implode("\n", $snapshot['logs']['entries']))->toContain('[REDACTED]')
        ->and(implode("\n", $snapshot['logs']['entries']))->not->toContain('super-secret-token')
        ->and(implode("\n", $snapshot['logs']['entries']))->not->toContain('hunter2');
});

it('redacts common secret patterns', function (): void {
    $service = service(DiagnosticsService::class);

    expect($service->redact('Authorization: Bearer abc.def.ghi'))
        ->toBe('Authorization: Bearer [REDACTED]')
        ->and($service->redact('api_key=sk_live_1234567890abcdef'))
        ->toContain('[REDACTED]')
        ->and($service->redact('mysql://user:s3cret@localhost/db'))
        ->toContain('[REDACTED]')
        ->and($service->redact('AKIAIOSFODNN7EXAMPLE'))
        ->toBe('[REDACTED_AWS_KEY]');
});

it('reports diagnostics via the console', function (): void {
    expect(Console::call('partitura:diagnostics', ['--no-logs' => true]))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['kind'])->toBe('diagnostics')
        ->and($envelope['data'])->toHaveKeys(['collected_at', 'app', 'checks', 'healthy'])
        ->and($envelope['data'])->not->toHaveKey('logs');
});

it('caps log lines from the option of the command', function (): void {
    $logPath = project_path('var/log/test.log');

    if (!is_dir(dirname($logPath))) {
        mkdir(dirname($logPath), 0777, true);
    }

    file_put_contents($logPath, implode("\n", array_map(
        fn (int $i): string => "line-{$i}",
        range(1, 40)
    ))."\n");

    expect(Console::call('partitura:diagnostics', ['--lines' => 5]))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['logs']['lines_requested'])->toBe(5)
        ->and($envelope['data']['logs']['lines_returned'])->toBe(5)
        ->and($envelope['data']['logs']['entries'])->toHaveCount(5);
});

it('redacts JWTs, cookies and base64 secrets', function (): void {
    $service = service(DiagnosticsService::class);

    expect($service->redact('token=eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.dQw4w9WgXcQ'))
        ->not->toContain('eyJhbGciOiJIUzI1NiJ9')
        ->and($service->redact('Set-Cookie: PHPSESSID=abc123; Path=/'))
        ->not->toContain('abc123')
        ->and($service->redact('key base64:'.base64_encode(str_repeat('x', 32))))
        ->toContain('[REDACTED]')
        ->and($service->redact('-----BEGIN RSA PRIVATE KEY-----'))
        ->toBe('[REDACTED_PEM]');
});

it('fails the diagnostics command when diagnostics are disabled', function (): void {
    option('diagnostics.enabled', false);

    $this->console('partitura:diagnostics', ['--no-logs' => true])->assertExitCode(4);
});

it('says where the log is for each way Monolog is set up', function (array $handlers, ?string $expected): void {
    test()->application(['monolog' => ['handlers' => $handlers]]);

    $path = service(DiagnosticsService::class)->currentLogPath();

    expect($path === null ? null : str_replace(project_path().'/', '', $path))->toBe($expected);
})->with([
    'the recipe in dev' => [['main' => ['type' => 'stream', 'path' => '%kernel.logs_dir%/%kernel.environment%.log'], 'console' => ['type' => 'console']], 'var/log/test.log'],
    'the recipe in prod' => [['main' => ['type' => 'fingers_crossed', 'action_level' => 'error', 'handler' => 'nested'], 'nested' => ['type' => 'stream', 'path' => 'php://stderr', 'formatter' => 'monolog.formatter.json']], null],
    'one file a day' => [['main' => ['type' => 'rotating_file', 'path' => '%kernel.logs_dir%/app.log', 'max_files' => 7]], 'var/log/app.log'],
]);

it('says which connection and which transports it checked', function (): void {
    $checks = service(DiagnosticsService::class)->snapshot(1, false)['checks'];

    expect($checks['database']['ok'])->toBeTrue()
        ->and($checks['database']['detail'])->toBe('connection default (pdo_sqlite)')
        ->and($checks['messenger']['detail'])->toBe('transports async');
});
