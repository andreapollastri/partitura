<?php

declare(strict_types=1);

use Carbon\Carbon;
use Partitura\PartituraBundle;
use Partitura\Service\ConfigService;
use Partitura\Service\SelfUpdateService;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\FakeHttp;

/**
 * The version these tests run on — the one of the package, whatever it is — and
 * releases named after it stay true at every bump.
 */
function installedPartitura(): string
{
    return PartituraBundle::VERSION;
}

/**
 * A stable release ahead of the installed one, so an update is there to apply
 * whatever the package VERSION is. `$step` is `patch` or `minor`.
 */
function newerPartitura(string $step = 'patch'): string
{
    [$major, $minor, $patch] = array_pad(array_map('intval', explode('.', installedPartitura())), 3, 0);

    if ($step === 'minor') {
        return sprintf('%d.%d.0', $major, $minor + 1);
    }

    return sprintf('%d.%d.%d', $major, $minor, $patch + 1);
}

function fakePartituraReleases(array $versions): void
{
    FakeHttp::fake([
        'repo.packagist.org/*' => FakeHttp::response(['packages' => ['andreapollastri/partitura' => array_map(
            static fn (string $version): array => ['version' => $version],
            $versions
        )]]),
    ]);
}

function fakeComposer(int $exit = 0): string
{
    $script = project_path('.partitura/tmp-fake-composer.php');
    file_put_contents($script, "<?php echo 'composer '.implode(' ', array_slice(\$argv, 1)).PHP_EOL; exit({$exit});");

    option('self_update.composer', escapeshellarg(PHP_BINARY).' '.escapeshellarg($script));
    option('self_update.refresh', escapeshellarg(PHP_BINARY).' -r '.escapeshellarg('echo "refreshed".PHP_EOL;'));

    return $script;
}

afterEach(function (): void {
    foreach (['self-update.json', 'self-update.log', 'tmp-fake-composer.php'] as $file) {
        @unlink(project_path(".partitura/{$file}"));
    }
});

it('finds the release the constraint lets in, and only announces a new major', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $target = newerPartitura('minor');
    fakePartituraReleases(['v7.0.0', '6.3.0-beta1', $target, newerPartitura(), installedPartitura(), 'dev-main']);

    $current = service(SelfUpdateService::class)->current();
    expect(Console::call('partitura:self-update', ['action' => 'check']))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($current)->toBe(installedPartitura())
        ->and($data)->toMatchArray([
            'current' => installedPartitura(),
            'latest' => '7.0.0',
            'target' => $target,
            'update_available' => true,
            'major' => '7.0.0',
            'auto' => false,
        ])
        ->and(file_get_contents(project_path('.gitignore')))->toContain('/.partitura/self-update.*');
});

it('says when Packagist is out of reach', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    FakeHttp::fake(['repo.packagist.org/*' => FakeHttp::response('', 503)]);

    expect(Console::call('partitura:self-update', ['action' => 'check']))->toBe(1)
        ->and(service(SelfUpdateService::class)->state()['check_error'])->toContain('Packagist could not be reached');
});

it('updates within the constraint, then refreshes in a new process', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakePartituraReleases([installedPartitura(), newerPartitura()]);
    fakeComposer();

    expect(Console::call('partitura:self-update', ['action' => 'apply']))->toBe(0);

    $state = service(SelfUpdateService::class)->state();
    $log = (string) file_get_contents(project_path('.partitura/self-update.log'));

    expect($state)->toMatchArray(['status' => 'done', 'previous' => installedPartitura(), 'trigger' => 'manual', 'forced' => false, 'pid' => null])
        ->and($state['message'])->toContain(installedPartitura())
        ->and($log)->toContain('composer update andreapollastri/partitura --with-dependencies --no-interaction --no-progress')
        ->and($log)->toContain('refreshed')
        ->and($log)->toContain('--- done');
});

it('installs nothing when nothing is newer, unless forced', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakePartituraReleases([installedPartitura(), '7.0.0']);
    fakeComposer();

    $updates = service(SelfUpdateService::class);

    expect($updates->apply())->toMatchArray(['status' => 'current'])
        ->and($updates->state()['message'])->toContain('Partitura 7.0.0 is out: a new major is installed by hand')
        ->and(is_file($updates->logPath()))->toBeFalse();

    expect($updates->apply(force: true))->toMatchArray(['status' => 'done', 'forced' => true])
        ->and($updates->state()['message'])->toBe('Partitura '.installedPartitura().' reinstalled; runtime, skills, and the files of Mate refreshed.');
});

it('reports a failed composer run and changes nothing else', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakePartituraReleases([installedPartitura(), newerPartitura()]);
    fakeComposer(exit: 2);

    expect(Console::call('partitura:self-update', ['action' => 'apply']))->toBe(1);

    $state = service(SelfUpdateService::class)->state();

    expect($state['status'])->toBe('failed')
        ->and($state['message'])->toBe('composer update failed (exit 2): see the log. Nothing else changed.')
        ->and((string) file_get_contents(project_path('.partitura/self-update.log')))->not->toContain('refreshed');
});

it('gives Composer a home and the PHP of the project when the web server hands down neither', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakePartituraReleases([installedPartitura(), newerPartitura()]);
    fakeComposer();

    $script = project_path('.partitura/tmp-fake-composer.php');
    file_put_contents($script, "<?php echo 'home='.getenv('HOME').PHP_EOL.'path='.getenv('PATH').PHP_EOL.'quiet='.getenv('COMPOSER_NO_INTERACTION').PHP_EOL;");

    // What a command started from PHP-FPM is given: no HOME, the PATH of a service.
    $kept = [getenv('HOME'), getenv('PATH'), $_SERVER['HOME'] ?? null, $_SERVER['PATH'] ?? null, $_ENV['HOME'] ?? null, $_ENV['PATH'] ?? null];
    putenv('HOME');
    putenv('PATH=/usr/bin:/bin');
    unset($_SERVER['HOME'], $_ENV['HOME'], $_ENV['PATH']);
    $_SERVER['PATH'] = '/usr/bin:/bin';

    try {
        expect(service(SelfUpdateService::class)->apply())->toMatchArray(['status' => 'done']);
    } finally {
        putenv($kept[0] === false ? 'HOME' : 'HOME='.$kept[0]);
        putenv($kept[1] === false ? 'PATH' : 'PATH='.$kept[1]);

        foreach ([['_SERVER', 'HOME', $kept[2]], ['_SERVER', 'PATH', $kept[3]], ['_ENV', 'HOME', $kept[4]], ['_ENV', 'PATH', $kept[5]]] as [$global, $name, $value]) {
            if ($value === null) {
                unset($GLOBALS[$global][$name]);
            } else {
                $GLOBALS[$global][$name] = $value;
            }
        }
    }

    $log = (string) file_get_contents(project_path('.partitura/self-update.log'));

    expect($log)->toContain('home='.posix_getpwuid(posix_geteuid())['dir'].PHP_EOL)
        ->and($log)->toContain('path='.dirname(PHP_BINARY).PATH_SEPARATOR)
        ->and($log)->toContain('/usr/bin'.PATH_SEPARATOR.'/bin')
        ->and($log)->toContain('quiet=1');
})->skip(!function_exists('posix_getpwuid') || !is_dir((string) (posix_getpwuid(posix_geteuid())['dir'] ?? '')), 'Needs a POSIX user with a home.');

it('finds the Composer of the project, and says when there is none to find', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakePartituraReleases([installedPartitura(), newerPartitura()]);
    fakeComposer();

    // A composer.phar at the root of the project is the one to call.
    option('self_update.composer', 'composer');
    file_put_contents(project_path('composer.phar'), "<?php echo 'phar '.implode(' ', array_slice(\$argv, 1)).PHP_EOL;");

    try {
        expect(service(SelfUpdateService::class)->apply())->toMatchArray(['status' => 'done'])
            ->and((string) file_get_contents(project_path('.partitura/self-update.log')))->toContain('phar update andreapollastri/partitura');
    } finally {
        @unlink(project_path('composer.phar'));
    }

    // A command the shell does not find is not a failed update: it names the setting.
    option('self_update.composer', 'partitura-no-such-composer');

    expect(service(SelfUpdateService::class)->apply())->toMatchArray(['status' => 'failed'])
        ->and(service(SelfUpdateService::class)->state()['message'])->toContain('Composer was not found from here: set PARTITURA_COMPOSER');
})->skip(DIRECTORY_SEPARATOR === '\\', 'The shell of Windows answers another code.');

it('runs nightly only when turned on, and never in production', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    fakePartituraReleases([installedPartitura(), newerPartitura()]);
    fakeComposer();

    // A clean lock file, then one with changes not committed.
    $updates = new class(service(ConfigService::class)) extends SelfUpdateService {
        public bool $dirty = false;

        protected function lockDirty(): bool
        {
            return $this->dirty;
        }
    };

    expect($updates->apply(nightly: true))->toMatchArray(['status' => 'skipped', 'message' => 'Automatic updates are off.'])
        ->and($updates->automatic())->toBeFalse();

    $this->console('partitura:self-update', ['action' => 'auto'])->assertExitCode(2);
    $this->console('partitura:self-update', ['action' => 'auto', '--on' => true])->assertSuccessful();

    // Nothing runs by itself: the page and the command give the line for a crontab.
    [$minute] = explode(' ', $updates->cronLine());

    expect($updates->automatic())->toBeTrue()
        ->and($updates->cronLine())->toStartWith("{$minute} 4 * * * cd '".project_path()."' && ")
        ->and($updates->cronLine())->toContain('partitura:self-update apply --nightly')
        ->and($updates->nightlyTime())->toBe(sprintf('04:%02d', (int) $minute));

    $this->get('/partitura/updates')->assertOk()->assertSee($updates->cronLine());

    $updates->dirty = true;
    expect($updates->apply(nightly: true))->toMatchArray(['status' => 'skipped', 'message' => 'composer.json or composer.lock has changes not committed yet: the nightly update waits for a clean lock file.']);

    $updates->dirty = false;
    expect($updates->apply(nightly: true))->toMatchArray(['status' => 'done', 'trigger' => 'nightly']);

    $this->environment('prod');

    expect($updates->apply(force: true))->toMatchArray(['status' => 'skipped']);
});

it('serves the Updates page to an admin, who checks, starts, and schedules from it', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $target = newerPartitura('minor');
    fakePartituraReleases([installedPartitura(), $target, '7.1.0']);

    $fake = new class(service(ConfigService::class)) extends SelfUpdateService {
        public ?bool $started = null;

        public function startInBackground(bool $force = false): void
        {
            $this->started = $force;
        }
    };
    $this->swap(SelfUpdateService::class, $fake);

    $this->get('/partitura/updates')->assertOk()->assertSee('v'.installedPartitura())->assertSee('Not checked yet')->assertSee('<span>Updates</span></a>', false)
        ->assertSee('href="https://partitura.web.ap.it/docs/whats-new/"', false);

    // Updates is the version at the foot of the sidebar, not an entry of the menu.
    $this->get('/partitura')
        ->assertOk()
        ->assertDontSee('title="Updates">', false)
        ->assertSee('class="version" href="http://localhost/partitura/updates"', false)
        ->assertDontSee('class="version-dot"', false);

    $this->post('/partitura/updates/check')->assertRedirect('/partitura/updates');

    $this->get('/partitura/updates')
        ->assertOk()
        ->assertSee('class="version is-active"', false)
        ->assertSee($target.' available')
        ->assertSee('Update to v'.$target)
        ->assertSee('Partitura 7.1.0 is out — a new major.')
        ->assertSee('Partitura '.$target.' is ready to install.');

    $this->get('/partitura')
        ->assertOk()
        ->assertSee('title="Partitura '.$target.' is available — Updates"', false)
        ->assertSee('class="version-dot"', false);

    $this->post('/partitura/updates/start', ['force' => '1'])->assertRedirect('/partitura/updates');
    expect($fake->started)->toBeTrue();

    $this->post('/partitura/updates/auto', ['auto' => '1'])->assertRedirect('/partitura/updates');
    expect($fake->automatic())->toBeTrue();
    $this->get('/partitura/updates')->assertSee('Nightly updates on: every night at '.$fake->nightlyTime(), false);

    // Not a page for a developer on a shared host.
    dashboardUser('andrea');
    dashboardUser('dev', role: 'dev');
    sharedHost();
    signInDashboard('dev')->assertRedirect();

    $this->get('/partitura/updates')->assertForbidden();
    $this->get('/partitura')->assertOk()->assertDontSee('/partitura/updates', false)->assertSee('class="version" href="https://partitura.web.ap.it"', false);
});

it('shows the last run as a terminal, with its colours, and follows a run while it goes', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $updates = service(SelfUpdateService::class);

    // Nothing ran yet: no terminal to show, and nothing to follow.
    $this->get('/partitura/updates')->assertOk()->assertDontSee('data-term ', false);
    $this->getJson('/partitura/updates/log')->assertOk()->assertExactJson(['status' => 'idle', 'running' => false, 'html' => '']);

    file_put_contents($updates->logPath(), implode("\n", [
        '=== 2026-11-30T04:12:00+00:00 nightly',
        '$ composer update andreapollastri/partitura',
        'the run of the night before',
        '--- current: nothing to install',
        '=== 2026-12-01T10:00:00+00:00 manual',
        '$ composer update andreapollastri/partitura --with-dependencies',
        "\e[32m  - Upgrading\e[39m andreapollastri/partitura <b>6.1.0</b>",
        "  \e[90m.\e[39m\e[90m.\e[39m \e[32;1mDONE\e[39;22m",
        '> @php artisan package:discover',
        '',
    ]));
    $updates->save(['status' => 'running', 'pid' => getmypid(), 'started_at' => Carbon::now()->toIso8601String()]);

    $running = $this->getJson('/partitura/updates/log')->assertOk()->assertJsonPath('status', 'running')->assertJsonPath('running', true)->json('html');

    // The colours of Composer are colours, what it wrote is text, and the run before is not told again.
    expect($running)->toStartWith('<div class="tl tl-head">=== 2026-12-01T10:00:00+00:00 manual</div>')
        ->and($running)->toContain('<div class="tl tl-cmd">$ composer update andreapollastri/partitura --with-dependencies</div>')
        ->and($running)->toContain('<div class="tl"><span class="af-2">  - Upgrading</span> andreapollastri/partitura &lt;b&gt;6.1.0&lt;/b&gt;</div>')
        ->and($running)->toContain('<span class="af-8">.</span><span class="af-8">.</span> <span class="af-2 a-b">DONE</span>')
        ->and($running)->toContain('<div class="tl tl-script">&gt; @php artisan package:discover</div>')
        ->and($running)->not->toContain('the run of the night before')
        ->and($running)->not->toContain("\e")
        ->and($running)->not->toContain('[90m');

    $this->get('/partitura/updates')
        ->assertOk()
        ->assertSee('class="term is-running" data-term data-log-url="http://localhost/partitura/updates/log"', false)
        ->assertSee('<span class="af-2">  - Upgrading</span>', false)
        ->assertDontSee('[32m', false)
        ->assertDontSee('<b>6.1.0</b>', false);

    // The run ends: the page is told, with how it ended.
    file_put_contents($updates->logPath(), "--- failed: composer update failed (exit 2): see the log. Nothing else changed.\n", FILE_APPEND);
    $updates->save(['status' => 'failed', 'pid' => null]);

    $ended = $this->getJson('/partitura/updates/log')->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('running', false)->json('html');

    expect($ended)->toEndWith('<div class="tl tl-end tl-fail">--- failed: composer update failed (exit 2): see the log. Nothing else changed.</div>');
    $this->get('/partitura/updates')->assertOk()->assertSee('class="term " data-term', false)->assertSee('term-state is-fail', false);

    // The log is an admin's, as the page is.
    dashboardUser('andrea');
    dashboardUser('dev', role: 'dev');
    sharedHost();
    signInDashboard('dev')->assertRedirect();

    $this->getJson('/partitura/updates/log')->assertForbidden();
});
