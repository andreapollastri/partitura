<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\PrdService;
use Partitura\Support\App;

it('serves the board API in local environment', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $this->getJson('/partitura/api/board')
        ->assertOk()
        ->assertJsonStructure([
            'metrics',
            'status_order',
            'columns' => [
                'TODO' => [
                    ['code', 'mockups'],
                ],
            ],
            'workflow',
        ])
        ->assertJsonPath('columns.TODO.0.code', 'US-001')
        ->assertJsonPath('columns.TODO.0.title', 'Login');
});

it('lists all specs via the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    addSpec(['code' => 'US-002', 'title' => 'Logout', 'status' => 'DONE']);

    $this->getJson('/partitura/api/specs')
        ->assertOk()
        ->assertJsonPath('count', 2)
        ->assertJsonCount(2, 'items')
        ->assertJsonStructure([
            'status',
            'count',
            'items' => [
                ['code', 'title', 'status', 'task_progress', 'mockups'],
            ],
            'summary',
        ]);
});

it('filters specs by status via the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'TODO']);
    addSpec(['code' => 'US-002', 'title' => 'Logout', 'status' => 'DONE']);

    $this->getJson('/partitura/api/specs?status=TODO')
        ->assertOk()
        ->assertJsonPath('status', 'TODO')
        ->assertJsonPath('count', 1)
        ->assertJsonPath('items.0.code', 'US-001');

    $this->getJson('/partitura/api/specs?status=done')
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('items.0.code', 'US-002');
});

it('shows a spec with plan and tasks via the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();

    $this->getJson('/partitura/api/specs/US-001')
        ->assertOk()
        ->assertJsonPath('spec.code', 'US-001')
        ->assertJsonPath('spec.title', 'Login')
        ->assertJsonPath('plan.code', 'US-001')
        ->assertJsonCount(2, 'tasks')
        ->assertJsonPath('tasks.0.id', 'TASK-01')
        ->assertJsonPath('task_progress.total', 2)
        ->assertJsonPath('task_progress.done', 0)
        ->assertJsonPath('mockups.available', false)
        ->assertJsonPath('mockups.screens', [])
        ->assertJsonPath('spec.mockups.available', false)
        ->assertJsonMissingPath('spec.feedback');
});

it('includes mockup metadata in the API when HTML exists', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    addMockup('US-001', [
        'index.html' => '<html><body>Mockup</body></html>',
        'desktop.html' => '<html><body>Desktop</body></html>',
    ]);

    $this->getJson('/partitura/api/specs/US-001')
        ->assertOk()
        ->assertJsonPath('mockups.entry', 'index.html')
        ->assertJsonPath('mockups.entry_url', App::baseUrl(App::url('partitura.mockups.show', ['spec' => 'US-001'], absolute: false)))
        ->assertJsonCount(2, 'mockups.screens')
        ->assertJsonPath('mockups.screens.1.file', 'index.html')
        ->assertJsonPath('mockups.screens.1.url', App::baseUrl(App::url('partitura.mockups.show', ['spec' => 'US-001'], absolute: false)))
        ->assertJsonPath('spec.mockups.screen_count', 2)
        ->assertJsonCount(2, 'spec.mockups.screens');

    $this->getJson('/partitura/api/board')
        ->assertOk()
        ->assertJsonPath('columns.TODO.0.mockups.available', true)
        ->assertJsonPath('columns.TODO.0.mockups.screen_count', 2)
        ->assertJsonCount(2, 'columns.TODO.0.mockups.screens')
        ->assertJsonPath('columns.TODO.0.task_progress.total', 0);

    $this->getJson('/partitura/api/specs')
        ->assertOk()
        ->assertJsonPath('items.0.mockups.screen_count', 2)
        ->assertJsonCount(2, 'items.0.mockups.screens');
});

it('returns the PRD via the API', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();
    $config->ensureDirectories();

    service(PrdService::class)->write(validPrd());

    $this->getJson('/partitura/api/prd')
        ->assertOk()
        ->assertJsonStructure(['content', 'headings'])
        ->assertJsonFragment(['title' => 'Elevator Pitch']);
});

it('returns diagnostics via the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->getJson('/partitura/api/diagnostics?no_logs=1')
        ->assertOk()
        ->assertJsonStructure([
            'collected_at',
            'app' => ['name', 'env', 'debug', 'symfony_version', 'php_version'],
            'checks' => [
                'var_writable' => ['ok', 'detail'],
                'cache' => ['ok', 'detail'],
                'database' => ['ok', 'detail'],
                'messenger' => ['ok', 'detail'],
                'log_file' => ['ok', 'detail'],
            ],
            'healthy',
        ])
        ->assertJsonMissingPath('logs');
});

it('hides diagnostics via the API when disabled', function (): void {
    option('diagnostics.enabled', false);
    $this->console('partitura:install')->assertSuccessful();

    $this->getJson('/partitura/api/diagnostics')->assertNotFound();
});

it('returns 404 for unknown specs via the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->getJson('/partitura/api/specs/US-999')->assertNotFound();
});

it('returns 404 for missing PRD via the API', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $this->getJson('/partitura/api/prd')->assertNotFound();
});

it('serves the OpenAPI document', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->getJson('/partitura/api/openapi.json')
        ->assertOk()
        ->assertJsonPath('openapi', '3.1.0')
        ->assertJsonPath('info.title', 'Partitura Workflow API')
        ->assertJsonPath('components.securitySchemes.bearerToken.scheme', 'bearer')
        ->assertJsonPath('components.securitySchemes.partituraTokenHeader.name', 'X-Partitura-Token')
        ->assertJsonStructure([
            'security',
            'paths' => [
                '/board',
                '/specs',
                '/specs/{code}',
                '/prd',
                '/diagnostics',
            ],
        ]);
});

it('serves the Swagger UI page from the dashboard', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/api/docs')
        ->assertOk()
        ->assertSee('swagger-ui', false)
        ->assertSee(App::url('partitura.api.openapi'), false);
});

it('links the API docs from the dashboard navigation', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura')
        ->assertOk()
        ->assertSee(App::url('partitura.api.docs'), false)
        ->assertSee('>API</a>', false);
});

it('hides the API in production environment', function (): void {
    $this->environment('prod');

    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $this->getJson('/partitura/api/board')->assertNotFound();
    $this->getJson('/partitura/api/specs')->assertNotFound();
    $this->getJson('/partitura/api/specs/US-001')->assertNotFound();
    $this->getJson('/partitura/api/prd')->assertNotFound();
    $this->getJson('/partitura/api/diagnostics')->assertNotFound();
    $this->getJson('/partitura/api/openapi.json')->assertNotFound();
    $this->get('/partitura/api/docs')->assertNotFound();
});

it('hides the API when the dashboard route is disabled by config', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    option('dashboard_route.enabled', false);

    $this->getJson('/partitura/api/board')->assertNotFound();
});

it('includes specs with unknown statuses on the board API', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'BLOCKED']);

    $this->getJson('/partitura/api/board')
        ->assertOk()
        ->assertJsonPath('columns.BLOCKED.0.code', 'US-001');
});

it('keeps the API read-only: stories take no comments', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'PLANNED']);

    $this->postJson('/partitura/api/specs/US-001/comments', [
        'author' => 'PM',
        'message' => 'Should not land anywhere.',
    ])->assertNotFound();

    expect(is_dir(project_path('.partitura/internal-feedback')))->toBeFalse();
});

it('requires the API token on every request when configured', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    option('api.token', 'secret-token');

    $this->getJson('/partitura/api/board')->assertUnauthorized();

    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer wrong'])
        ->assertUnauthorized();

    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer secret-token'])
        ->assertOk();

    $this->getJson('/partitura/api/board', ['X-Partitura-Token' => 'secret-token'])
        ->assertOk();
});

it('locks every API read behind the token when api_auth is on', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    service(ConfigService::class)->updateSettings(['api_auth' => 'YES']);
    option('api.token', 'secret-token');

    $this->getJson('/partitura/api/board')->assertUnauthorized();
    $this->getJson('/partitura/api/diagnostics')->assertUnauthorized();

    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer secret-token'])->assertOk();
    $this->getJson('/partitura/api/diagnostics?no_logs=1', ['X-Partitura-Token' => 'secret-token'])->assertOk();
});

it('fails closed when api_auth is on but no token is configured', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    service(ConfigService::class)->updateSettings(['api_auth' => 'YES']);
    option('api.token', null);

    $this->getJson('/partitura/api/board')
        ->assertStatus(503)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'api_auth')
            && str_contains($message, 'PARTITURA_API_TOKEN')
            && str_contains($message, 'Authorization: Bearer <token>'));

    // A client that names no format, as curl does, is an API client too.
    $this->get('/partitura/api/board', ['Accept' => '*/*'])
        ->assertStatus(503)
        ->assertHeader('Content-Type', 'application/json');
});

it('explains the missing token on a page when a browser opens the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    service(ConfigService::class)->updateSettings(['api_auth' => 'YES']);
    option('api.token', null);

    $this->get('/partitura/api/docs', ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8'])
        ->assertStatus(503)
        ->assertSee('This API is protected')
        ->assertSee('api_auth')
        ->assertSee('PARTITURA_API_TOKEN=')
        ->assertSee('php bin/console partitura:settings-set --api-auth=NO')
        ->assertDontSee('swagger-ui');
});

it('leaves API reads open when api_auth is off and no token is set (default)', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    expect(service(ConfigService::class)->settings()['api_auth'])->toBe('NO');

    $this->getJson('/partitura/api/board')->assertOk();
});

it('opens the tokenless API to a name of this machine only, not to a domain pointed at it', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    option('api.token', null);
    $this->address('https://crm.acme.dev');

    // DNS rebinding: the browser thinks the page and the API share an origin.
    $this->getJson('http://attacker.example.com/partitura/api/board')
        ->assertForbidden()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'attacker.example.com')
            && str_contains($message, 'partitura:api-token generate'));

    foreach (['http://localhost', 'http://127.0.0.1:8000', 'http://[::1]:8000', 'http://crm.test', 'http://app:8080', 'https://crm.acme.dev'] as $origin) {
        $this->getJson($origin.'/partitura/api/board')->assertOk();
    }

    option('api.open_hosts', ['*.tunnel.dev']);
    $this->getJson('https://crm.tunnel.dev/partitura/api/board')->assertOk();

    // With a token, the name does not matter: the token is the door.
    option('api.token', 'secret-token');
    $this->getJson('http://attacker.example.com/partitura/api/board', ['Authorization' => 'Bearer secret-token'])->assertOk();
});

it('persists the api_auth setting via settings-set', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', ['--api-auth' => 'YES'])->assertSuccessful();

    expect(service(ConfigService::class)->settings()['api_auth'])->toBe('YES')
        ->and(service(ConfigService::class)->apiAuthEnabled())->toBeTrue();
});

it('blocks API writes outside local environments when no token is configured', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'REVIEW']);

    $this->environment('staging');

    // Outside a developer's machine the door needs a token, and says how to make one.
    $this->postJson('/partitura/mcp', mcpInitialize())
        ->assertStatus(503)->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'partitura:api-token generate'));

    option('api.token', 'secret-token');

    $this->postJson('/partitura/mcp', mcpInitialize(), ['Authorization' => 'Bearer secret-token'])->assertOk();
});
