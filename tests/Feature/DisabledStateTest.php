<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->option('enabled', false);
});

it('keeps artisan commands available when partitura is disabled', function (): void {
    $this->console('partitura:doctor')->assertSuccessful();
    $this->console('partitura:config-show')->assertSuccessful();
});

it('does not register dev routes when partitura is disabled', function (): void {
    $mockupDir = project_path('.partitura/mockups/US-001');
    mkdir($mockupDir, 0755, true);
    file_put_contents($mockupDir.'/index.html', '<html><body>Mockup</body></html>');

    $this->get('/partitura/mockups/US-001')->assertNotFound();
    $this->get('/partitura')->assertNotFound();
    $this->get('/partitura/api/backstage')->assertNotFound();
    $this->get('/partitura/api/backstage/catalog-info.yaml')->assertNotFound();
});
