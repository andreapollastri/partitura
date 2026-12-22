<?php

declare(strict_types=1);

use Partitura\Service\PrdService;
use Partitura\Service\ReleaseService;
use Partitura\Service\RoadmapService;
use Partitura\Tests\Support\Console;

it('shows the roadmap between Plan and Design, and keeps the public link off', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $html = $this->get('/partitura/roadmap')
        ->assertOk()
        ->assertSee('>Roadmap</a>', false)
        ->assertSee('No release in the ledger yet', false)
        ->assertSee('The public link is off.', false)
        ->getContent();

    expect(strpos($html, '>Plan</a>'))->toBeLessThan(strpos($html, '>Roadmap</a>'))
        ->and(strpos($html, '>Roadmap</a>'))->toBeLessThan(strpos($html, '>Design</a>'));

    $this->get('/partitura/roadmap/p/aaaaaaaaaaaaaaaaaaaa')->assertNotFound();
});

it('publishes titles and versions, and a new link retires the old one', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    $this->console('partitura:settings-set', ['--release-mode' => 'YES'])->assertSuccessful();
    service(ReleaseService::class)->add('1.0.0', 'Initial release', 'planned', ['US-001']);
    $this->console('partitura:settings-set', ['--public-roadmap' => 'YES'])->assertSuccessful();

    $roadmap = service(RoadmapService::class);
    $roadmap->ensureToken();
    $url = (string) $roadmap->publicUrl();

    $this->get('/partitura/roadmap')
        ->assertOk()
        ->assertSee($url, false)
        ->assertSee('v1.0.0', false)
        ->assertSee('Initial release', false)
        ->assertSee('Login', false);

    $public = $this->get($url)
        ->assertOk()
        ->assertSee('v1.0.0', false)
        ->assertSee('Initial release', false)
        ->assertSee('Login', false)
        ->assertDontSee('US-001', false)
        ->assertDontSee('New link', false);

    expect($public->getContent())->not->toContain('hours')
        ->and($public->getContent())->not->toContain('git');

    $this->get('/partitura/roadmap/p/bbbbbbbbbbbbbbbbbbbb')->assertNotFound();

    dashboardPost('/partitura/roadmap/regenerate')->assertRedirect('/partitura/roadmap');

    $this->get($url)->assertNotFound();

    $next = (string) service(RoadmapService::class)->publicUrl();

    expect($next)->not->toBe($url);

    $this->get($next)->assertOk()->assertSee('Initial release', false)->assertDontSee('US-001', false);

    $this->console('partitura:settings-set', ['--public-roadmap' => 'NO'])->assertSuccessful();

    $this->get($next)->assertNotFound();
    $this->get('/partitura/roadmap')->assertOk()->assertSee('The public link is off.', false);
});

it('answers the public link in production, where the dashboard is hidden, and keeps the token out of Git', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['title' => 'Sign in with a passkey']);
    $this->console('partitura:settings-set', ['--release-mode' => 'YES', '--public-roadmap' => 'YES'])->assertSuccessful();
    service(ReleaseService::class)->add('2.0.0', 'Passkeys', 'planned', ['US-001']);

    $roadmap = service(RoadmapService::class);
    $token = $roadmap->ensureToken();

    expect(strlen($token))->toBe(40)
        ->and(project_path('.partitura/roadmap-link.yaml'))->toBeFile()
        ->and((string) file_get_contents(project_path('.gitignore')))->toContain('/.partitura/roadmap-link.yaml')
        ->and(is_file($roadmap->path()) ? (string) file_get_contents($roadmap->path()) : '')->not->toContain($token);

    $url = (string) $roadmap->publicUrl();
    $this->environment('prod');

    $this->get('/partitura')->assertNotFound();
    $this->get('/partitura/roadmap')->assertNotFound();
    $this->get($url)->assertOk()->assertSee('Passkeys', false)->assertSee('Sign in with a passkey', false)->assertDontSee('US-001', false);
});

it('curates the public wording from the shell and says whether a link exists', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    $this->console('partitura:settings-set', ['--release-mode' => 'YES'])->assertSuccessful();
    service(ReleaseService::class)->add('1.0.0', 'Initial release', 'planned', ['US-001']);

    Console::call('partitura:roadmap-set', ['--semver' => '1.0.0', '--title' => 'First light', '--summary' => 'Sign in and get started.', '--target' => '2026-Q4']);
    Console::call('partitura:roadmap-set', ['--semver' => '1.0.0', '--item' => 'US-001', '--title' => 'Sign in safely']);

    Console::call('partitura:roadmap-show');
    $data = json_decode(Console::output(), true)['data'];
    $version = $data['versions'][0];

    expect($version['title'])->toBe('First light')
        ->and($version['summary'])->toBe('Sign in and get started.')
        ->and($version['groups'][0]['items'][0]['title'])->toBe('Sign in safely')
        ->and($data['public'])->toBe(['enabled' => false, 'url' => null, 'has_token' => false]);

    $this->console('partitura:settings-set', ['--public-roadmap' => 'YES'])->assertSuccessful();
    service(RoadmapService::class)->ensureToken();

    Console::call('partitura:roadmap-show');
    $public = json_decode(Console::output(), true)['data']['public'];

    expect($public['enabled'])->toBeTrue()
        ->and($public['has_token'])->toBeTrue()
        ->and($public['url'])->toContain('/partitura/roadmap/p/');

    Console::call('partitura:roadmap-set', ['--semver' => '1.0.0', '--hide' => true]);
    Console::call('partitura:roadmap-show');

    expect(json_decode(Console::output(), true)['data']['versions'])->toBe([]);
});

it('names the product from the PRD heading, not from the kind of document', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    option('name', 'Fernway App');
    $prd = service(PrdService::class);
    $roadmap = service(RoadmapService::class);

    $prd->write("# Fernway — Product Requirements Document\n\n## Elevator Pitch\n\nBook a class.\n");
    expect($roadmap->productName())->toBe('Fernway');

    $prd->write("# **Fernway**: PRD\n\n## Vision\n\nCalm gyms.\n");
    expect($roadmap->productName())->toBe('Fernway');

    $prd->write("# Product Requirements Document\n\n## Vision\n\nCalm gyms.\n");
    expect($roadmap->productName())->toBe('Fernway App');
});
