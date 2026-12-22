<?php

declare(strict_types=1);

use Partitura\Service\ApiAuditService;

it('adds baseline security headers to the API and dashboard', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $api = $this->getJson('/partitura/api/board');
    $api->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($api->headers->get('X-Frame-Options'))->toBeNull();

    $this->get('/partitura')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY');
});

it('serves an ETag and answers 304 on a matching If-None-Match', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $first = $this->getJson('/partitura/api/board')->assertOk();
    $etag = $first->headers->get('ETag');

    expect($etag)->not->toBeNull();

    $this->getJson('/partitura/api/board', ['If-None-Match' => $etag])
        ->assertStatus(304);
});

it('paginates the spec list', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['code' => 'US-001']);
    addSpec(['code' => 'US-002', 'title' => 'Two']);
    addSpec(['code' => 'US-003', 'title' => 'Three']);

    $this->getJson('/partitura/api/specs?per_page=2&page=1')
        ->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonPath('per_page', 2)
        ->assertJsonPath('page', 1)
        ->assertJsonPath('total_pages', 2)
        ->assertJsonPath('count', 2)
        ->assertJsonCount(2, 'items');

    $this->getJson('/partitura/api/specs?per_page=2&page=2')
        ->assertOk()
        ->assertJsonPath('page', 2)
        ->assertJsonPath('count', 1)
        ->assertJsonCount(1, 'items');

    // Out-of-range page clamps to the last page rather than erroring.
    $this->getJson('/partitura/api/specs?per_page=2&page=99')
        ->assertOk()
        ->assertJsonPath('page', 2);
});

it('rate-limits the API per IP when configured', function (): void {
    option('api.rate_limit', '2,1');

    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $this->getJson('/partitura/api/board')->assertOk();
    $this->getJson('/partitura/api/board')->assertOk();
    $this->getJson('/partitura/api/board')->assertStatus(429);
});

it('does not rate-limit when the limit is disabled', function (): void {
    option('api.rate_limit', '0');

    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    foreach (range(1, 5) as $i) {
        $this->getJson('/partitura/api/board')->assertOk();
    }
});

/**
 * The API answers reads only; a call to the MCP server over HTTP is the
 * write behind the same door.
 */
function auditedWrite(): void
{
    test()->postJson('/partitura/mcp', mcpInitialize())->assertOk();
}

it('writes an audit line for mutating API requests only', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'PLANNED']);

    $this->getJson('/partitura/api/board')->assertOk();

    $audit = service(ApiAuditService::class);
    expect($audit->entries())->toBe([]);

    auditedWrite();

    $entries = $audit->entries();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]['method'])->toBe('POST')
        ->and($entries[0]['path'])->toBe('/partitura/mcp')
        ->and($entries[0]['status'])->toBe(200)
        ->and($entries[0]['token'])->toBeFalse();

    expect(file_get_contents(project_path('.gitignore')))->toContain('/.partitura/api-audit.log');
});

it('can disable the API audit log', function (): void {
    option('api.audit', false);

    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'PLANNED']);

    auditedWrite();

    expect(is_file(service(ApiAuditService::class)->path()))->toBeFalse();
});

it('serves the delivery metrics endpoint', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $this->getJson('/partitura/api/metrics')
        ->assertOk()
        ->assertJsonStructure([
            'collected_at',
            'backlog' => ['total', 'done', 'by_status'],
            'plan',
            'delivery',
        ]);
});
