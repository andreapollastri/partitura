<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;

it('serves mockups via dynamic route in local environment', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();
    $config->ensureDirectories();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', '<html><body>Mockup</body></html>');

    $this->get('/partitura/mockups/US-001/index.html')
        ->assertOk()
        ->assertHeader('content-type', 'text/html; charset=UTF-8');
});

it('hides mockups in production environment', function (): void {
    $this->environment('prod');

    $config = service(ConfigService::class);
    $config->writeProjectConfig();
    $config->ensureDirectories();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', '<html><body>Mockup</body></html>');

    $this->get('/partitura/mockups/US-001')->assertNotFound();
});

it('blocks path traversal in mockup route', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();
    $config->ensureDirectories();

    $this->get('/partitura/mockups/US-001/../../.env')->assertNotFound();
    $this->get('/partitura/mockups/US-001/..%2F..%2F.env')->assertNotFound();
});

it('serves index.html when no path is given', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', '<html><body>Home</body></html>');

    $this->get('/partitura/mockups/US-001')
        ->assertOk()
        ->assertHeader('content-type', 'text/html; charset=UTF-8');
});

it('serves nested assets with their mime type', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $assetDir = project_path('.partitura/mockups/US-001/css');
    mkdir($assetDir, 0755, true);
    file_put_contents($assetDir.'/app.css', 'body { color: red; }');

    $this->get('/partitura/mockups/US-001/css/app.css')
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8');
});

it('hides mockups when the route is disabled by config', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', '<html><body>Mockup</body></html>');

    option('mockups_route.enabled', false);

    $this->get('/partitura/mockups/US-001')->assertNotFound();
});

it('rewrites parent-relative tokens.css in mockup html to design-system assets', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="stylesheet" href="../tokens.css">
</head>
<body class="ea-mockup"><p>Dashboard</p></body>
</html>
HTML);

    $this->get('/partitura/mockups/US-001')
        ->assertOk()
        ->assertSee('/partitura/mockup-assets/design-systems/easyadmin/tokens.css', false);

    $this->get('/partitura/mockup-assets/design-systems/easyadmin/tokens.css')
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8');
});

it('serves orphan tokens.css requests resolved from design systems', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/mockups/tokens.css')
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8');
});

it('hides mockup asset routes in production environment', function (): void {
    $this->environment('prod');
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/mockup-assets/design-systems/easyadmin/tokens.css')->assertNotFound();
});

it('rewrites easyadmin-tokens.css in mockup html to design-system assets', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="stylesheet" href="easyadmin-tokens.css">
</head>
<body class="ea-mockup"><p>Dashboard</p></body>
</html>
HTML);

    $this->get('/partitura/mockups/US-001')
        ->assertOk()
        ->assertSee('/partitura/mockup-assets/design-systems/easyadmin/tokens.css', false);
});

it('serves orphan easyadmin-tokens.css requests resolved from design systems', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/mockups/easyadmin-tokens.css')
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8');
});

it('rewrites logo.svg references and serves nested brand assets', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $mockupDir = project_path('.partitura/mockups/US-001');
    $assetsDir = $mockupDir.'/assets';
    mkdir($assetsDir, 0755, true);
    file_put_contents($assetsDir.'/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    file_put_contents($mockupDir.'/index.html', <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<body>
  <img src="logo.svg" alt="Logo">
</body>
</html>
HTML);

    $this->get('/partitura/mockups/US-001')
        ->assertOk()
        ->assertSee('/partitura/mockups/US-001/assets/logo.svg', false);

    $this->get('/partitura/mockups/US-001/assets/logo.svg')
        ->assertOk()
        ->assertHeader('content-type', 'image/svg+xml');
});

it('serves orphan logo.svg requests from nested mockup folders', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $mockupDir = project_path('.partitura/mockups/US-001/assets');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

    $this->get('/partitura/mockups/logo.svg')
        ->assertOk()
        ->assertHeader('content-type', 'image/svg+xml');
});

it('keeps mockups and their assets behind the dashboard sign-in, framed from this origin only', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', '<html><body>Confidential mockup</body></html>');
    file_put_contents(project_path('.partitura/design-systems/tailwind/tokens.css'), ':root { --brand: #000; }');

    // Open while the sign-in is off, with the headers of the dashboard.
    $this->get('/partitura/mockups/US-001/index.html')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");

    $this->get('/partitura/mockup-assets/design-systems/tailwind/tokens.css')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

    dashboardUser('andrea');
    dashboardUser('ext', 'correct-horse-battery', 'ext');
    sharedHost();

    $this->get('/partitura/mockups/US-001/index.html')->assertRedirect('/partitura/login');
    $this->get('/partitura/mockups/US-001')->assertRedirect('/partitura/login');
    $this->get('/partitura/mockup-assets/design-systems/tailwind/tokens.css')->assertRedirect('/partitura/login');
    $this->get('/partitura/mockups/US-001/index.html')->assertDontSee('Confidential', false);

    // The external stakeholder sees the design, and its mockups.
    signInDashboard('ext')->assertRedirect();
    $this->get('/partitura/mockups/US-001/index.html')->assertOk()->assertSee('Confidential mockup', false);
    // The asset is streamed from disk: the status and the headers are what the test can read.
    $this->get('/partitura/mockup-assets/design-systems/tailwind/tokens.css')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});

it('rewrites url() references inside mockup css files', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig();

    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    file_put_contents($mockupDir.'/app.css', <<<'CSS'
.brand {
  background-image: url("logo.svg");
}
CSS);
    file_put_contents($mockupDir.'/index.html', '<link rel="stylesheet" href="app.css">');

    $this->get('/partitura/mockups/US-001/app.css')
        ->assertOk()
        ->assertSee('url("/partitura/mockups/US-001/logo.svg")', false);
});
