<?php

declare(strict_types=1);

use Partitura\Service\BackstageService;
use Partitura\Service\PrdService;
use Partitura\Tests\Support\Console;
use Symfony\Component\Yaml\Yaml;

/**
 * The catalog descriptor and MkDocs config land in the project root, which
 * under Testbench is the shared skeleton app — clean them around every test.
 */
function clearBackstageArtifacts(): void
{
    foreach ([project_path('catalog-info.yaml'), project_path('mkdocs.yml'), project_path('openapi.json')] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

beforeEach(fn () => clearBackstageArtifacts());
afterEach(fn () => clearBackstageArtifacts());

it('exports a backstage bundle via artisan', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    expect(Console::call('partitura:backstage-export'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope)->toBeArray()
        ->and($envelope['kind'] ?? null)->toBe('backstage-export')
        ->and($envelope['data']['source'] ?? null)->toBe('partitura')
        ->and($envelope['data']['catalog']['entities'][0]['kind'] ?? null)->toBe('Component')
        ->and($envelope['data']['catalog']['entities'][0]['apiVersion'] ?? null)->toBe('backstage.io/v1alpha1')
        ->and($envelope['data']['snapshot']['stories'][0]['code'] ?? null)->toBe('US-001')
        ->and($envelope['data']['catalog']['yaml'] ?? '')->toContain('kind: Component');
});

it('names the component from the app name and honors owner, system, and lifecycle', function (): void {
    option('name', 'Checkout Service');
    option('backstage.owner', 'group:default/payments');
    option('backstage.system', 'commerce');
    option('backstage.lifecycle', 'production');

    $entities = service(BackstageService::class)->entities();
    $component = $entities[0];

    expect($component['metadata']['name'])->toBe('checkout-service')
        ->and($component['metadata']['namespace'])->toBe('default')
        ->and($component['metadata']['title'])->toBe('Checkout Service')
        ->and($component['spec']['owner'])->toBe('group:default/payments')
        ->and($component['spec']['system'])->toBe('commerce')
        ->and($component['spec']['lifecycle'])->toBe('production')
        ->and($component['spec']['type'])->toBe('service')
        ->and($component['metadata']['annotations']['backstage.io/techdocs-ref'])->toBe('dir:.')
        ->and(service(BackstageService::class)->entityRef())->toBe('component:default/checkout-service');
});

it('describes the component from the PRD elevator pitch', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    service(PrdService::class)->write(validPrd());

    $component = service(BackstageService::class)->entities()[0];

    expect($component['metadata']['description'])->toBe('A thing.')
        ->and($component['metadata']['annotations']['partitura.io/prd'])->toBe('.partitura/docs/PRD.md');
});

it('registers the product OpenAPI contract as an API entity', function (): void {
    option('name', 'Checkout');
    file_put_contents(project_path('openapi.json'), json_encode(['openapi' => '3.1.0']));

    $entities = service(BackstageService::class)->entities();

    expect($entities)->toHaveCount(2)
        ->and($entities[0]['spec']['providesApis'])->toBe(['checkout-api'])
        ->and($entities[1]['kind'])->toBe('API')
        ->and($entities[1]['metadata']['name'])->toBe('checkout-api')
        ->and($entities[1]['spec']['type'])->toBe('openapi')
        ->and($entities[1]['spec']['definition'])->toBe(['$text' => './openapi.json']);
});

it('registers the partitura workflow API only when explicitly enabled', function (): void {
    option('name', 'Checkout');

    expect(service(BackstageService::class)->entities())->toHaveCount(1);

    option('backstage.workflow_api', true);

    $entities = service(BackstageService::class)->entities();

    expect($entities)->toHaveCount(2)
        ->and($entities[1]['metadata']['name'])->toBe('checkout-partitura-workflow')
        ->and($entities[1]['spec']['definition'])->toBe([
            '$text' => './.partitura/backstage/partitura-openapi.json',
        ]);
});

it('writes the catalog descriptor, mkdocs config, and techdocs sources', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    service(PrdService::class)->write(validPrd());
    addSpec();
    planSpec();

    expect(Console::call('partitura:backstage-export', ['--write' => true]))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['catalog']['written'] ?? null)->toBeTrue()
        ->and($envelope['data']['catalog']['path'] ?? null)->toBe('catalog-info.yaml')
        ->and(is_file(project_path('catalog-info.yaml')))->toBeTrue()
        ->and(is_file(project_path('mkdocs.yml')))->toBeTrue()
        ->and(is_file(project_path('.partitura/techdocs/index.md')))->toBeTrue()
        ->and(is_file(project_path('.partitura/techdocs/prd.md')))->toBeTrue()
        ->and(is_file(project_path('.partitura/techdocs/backlog/index.md')))->toBeTrue()
        ->and(is_file(project_path('.partitura/techdocs/backlog/US-001.md')))->toBeTrue();

    $mkdocs = Yaml::parseFile(project_path('mkdocs.yml'));

    expect($mkdocs['docs_dir'])->toBe('.partitura/techdocs')
        ->and($mkdocs['plugins'])->toBe(['techdocs-core'])
        ->and($mkdocs['nav'][0])->toBe(['Overview' => 'index.md'])
        ->and($mkdocs['nav'][2]['Backlog'])->toContain(['US-001 — Login' => 'backlog/US-001.md']);

    $story = (string) file_get_contents(project_path('.partitura/techdocs/backlog/US-001.md'));

    expect($story)->toContain('# US-001 — Login')
        ->and($story)->toContain('I want to log in')
        ->and($story)->toContain('## Technical plan')
        ->and($story)->toContain('- [ ] **TASK-01** — Create model');

    expect((string) file_get_contents(project_path('.partitura/techdocs/prd.md')))->toContain('Elevator Pitch');
});

it('keeps an existing catalog descriptor unless forced', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    file_put_contents(project_path('catalog-info.yaml'), "# hand written\n");

    expect(Console::call('partitura:backstage-export', ['--write' => true]))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['catalog']['skipped'] ?? null)->toBeTrue()
        ->and($envelope['data']['catalog']['reason'] ?? null)->toBe('exists')
        ->and($envelope['data']['hint'] ?? null)->toContain('--force')
        ->and((string) file_get_contents(project_path('catalog-info.yaml')))->toBe("# hand written\n");

    expect(Console::call('partitura:backstage-export', ['--write' => true, '--force' => true]))->toBe(0);

    expect((string) file_get_contents(project_path('catalog-info.yaml')))->toContain('kind: Component');
});

it('prunes techdocs pages for specs that no longer exist', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    addSpec(['code' => 'US-002', 'title' => 'Logout']);

    expect(Console::call('partitura:backstage-export', ['--write' => true]))->toBe(0);
    expect(is_file(project_path('.partitura/techdocs/backlog/US-002.md')))->toBeTrue();

    $this->console('partitura:spec-delete', ['code' => 'US-002'])->assertSuccessful();

    expect(Console::call('partitura:backstage-export', ['--write' => true, '--force' => true]))->toBe(0);

    expect(is_file(project_path('.partitura/techdocs/backlog/US-002.md')))->toBeFalse()
        ->and(is_file(project_path('.partitura/techdocs/backlog/US-001.md')))->toBeTrue();
});

it('never derives a techdocs page path from an unsafe spec code', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    // A hand-edited backlog.yaml bypasses the spec-add guard, and page paths
    // are derived from the code — so generation re-validates it.
    file_put_contents(project_path('.partitura/backlog.yaml'), Yaml::dump([
        'specs' => [
            ['code' => 'US-001', 'title' => 'Login', 'status' => 'TODO', 'body' => validSpecBody()],
            ['code' => '../../escaped', 'title' => 'Escape', 'status' => 'TODO', 'body' => 'nope'],
        ],
    ], 4, 2));

    $pages = service(BackstageService::class)->techdocsPageNames();

    expect($pages)->toContain('backlog/US-001.md')
        ->and($pages)->not->toContain('backlog/../../escaped.md');
});

it('skips techdocs generation with --no-techdocs', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    expect(Console::call('partitura:backstage-export', ['--write' => true, '--no-techdocs' => true]))->toBe(0);

    expect(is_file(project_path('catalog-info.yaml')))->toBeTrue()
        ->and(is_file(project_path('mkdocs.yml')))->toBeFalse()
        ->and(is_dir(project_path('.partitura/techdocs')))->toBeFalse();
});

it('reports task progress in the snapshot', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();

    $snapshot = service(BackstageService::class)->snapshot();

    expect($snapshot)->not->toHaveKey('blocking_feedback')
        ->and($snapshot['stories'][0])->not->toHaveKey('blocking_feedback')
        ->and($snapshot['stories'][0]['tasks'])->toBe(['total' => 2, 'done' => 0])
        ->and($snapshot['counts_by_status']['PLANNED'])->toBe(1)
        ->and($snapshot['metrics']['total'])->toBe(1);
});

it('serves the backstage bundle over the API', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $this->getJson('/partitura/api/backstage')
        ->assertOk()
        ->assertJsonStructure([
            'generated_at',
            'source',
            'version',
            'catalog' => ['path', 'entity_refs', 'entities', 'yaml'],
            'techdocs' => ['enabled', 'docs_dir', 'pages'],
            'snapshot' => ['entity_ref', 'metrics', 'counts_by_status', 'stories', 'links'],
            'instructions',
        ])
        ->assertJsonPath('snapshot.links.board', 'http://localhost/partitura')
        ->assertJsonPath('snapshot.links.api', 'http://localhost/partitura/api')
        ->assertJsonPath('snapshot.stories.0.code', 'US-001');
});

it('serves the catalog descriptor as yaml', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $response = $this->get('/partitura/api/backstage/catalog-info.yaml')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/yaml');

    $parsed = Yaml::parse($response->getContent() ?: '');

    expect($parsed['kind'] ?? null)->toBe('Component')
        ->and($parsed['metadata']['annotations']['partitura.io/board-url'] ?? null)
        ->toBe('http://localhost/partitura');
});

it('hides the backstage endpoints when the integration is disabled', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    option('backstage.enabled', false);

    $this->getJson('/partitura/api/backstage')->assertNotFound();
    $this->get('/partitura/api/backstage/catalog-info.yaml')->assertNotFound();

    expect(Console::call('partitura:backstage-export'))->toBe(4);
});

it('exposes backstage configuration on config-show', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    option('name', 'Checkout');

    expect(Console::call('partitura:config-show'))->toBe(0);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['data']['backstage']['enabled'] ?? null)->toBeTrue()
        ->and($envelope['data']['backstage']['entity_ref'] ?? null)->toBe('component:default/checkout')
        ->and($envelope['data']['backstage']['catalog_path'] ?? null)->toBe('catalog-info.yaml')
        ->and($envelope['data']['backstage']['catalog_exists'] ?? null)->toBeFalse()
        ->and($envelope['data']['backstage']['techdocs']['docs_dir'] ?? null)->toBe('.partitura/techdocs');
});

it('writes the bundle to a file with --file', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $path = project_path('.partitura/backstage-bundle.json');

    expect(Console::call('partitura:backstage-export', ['--file' => $path]))->toBe(0)
        ->and(is_file($path))->toBeTrue();

    $decoded = json_decode((string) file_get_contents($path), true);

    expect($decoded['source'] ?? null)->toBe('partitura')
        ->and($decoded['skill'] ?? null)->toBe('mate-partitura-backstage')
        ->and($decoded['catalog']['entity_refs'][0] ?? null)->toStartWith('component:default/');
});
