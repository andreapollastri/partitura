<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\SpecService;
use Symfony\Contracts\Service\ResetInterface;

/*
 * FrankenPHP, RoadRunner, and Swoole answer many requests with one kernel: a
 * page shows the files as they are now, not as the first request read them.
 */
it('reads the workflow again at every request of a worker', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $backlog = project_path('.partitura/backlog.yaml');
    $story = static fn (string $title): string => "specs:\n  - code: US-001\n    title: {$title}\n    status: TODO\n";

    file_put_contents($backlog, $story('A calendar of classes'));
    $kernel = $this->kernel();

    $this->get('/partitura')->assertOk()->assertSee('A calendar of classes', false);

    // An agent, in its terminal.
    file_put_contents($backlog, $story('A waitlist for full classes'));
    file_put_contents(project_path('.partitura/config.yaml'), str_replace('effort: STANDARD', 'effort: MAX', (string) file_get_contents(project_path('.partitura/config.yaml')), $changed));

    expect($changed)->toBe(1);

    $this->get('/partitura')->assertOk()
        ->assertSee('A waitlist for full classes', false)
        ->assertDontSee('A calendar of classes', false);

    expect($this->kernel())->toBe($kernel)
        ->and(service(ConfigService::class)->settings()['effort'])->toBe('MAX');
});

it('forgets what a service read, and keeps what it was built with', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $specs = service(SpecService::class);
    $before = $specs->allSpecs();
    $cache = (fn () => $this->specsCache)->call($specs);

    expect($specs)->toBeInstanceOf(ResetInterface::class)->and($cache)->not->toBeNull();

    $specs->reset();

    expect((fn () => $this->specsCache)->call($specs))->toBeNull()
        ->and($specs->allSpecs())->toBe($before);
});
