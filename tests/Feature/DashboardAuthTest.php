<?php

declare(strict_types=1);

use Partitura\Service\Auth\AccessPolicy;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\ConfigService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\Hash;
use Partitura\Support\Totp;
use Symfony\Component\Yaml\Yaml;

// ---- the mode follows APP_ENV ----

it('is open on a developer machine: no sign-in, an implicit admin, the sign-in routes lead back', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    expect(service(AccessPolicy::class)->mode())->toBe(AccessPolicy::MODE_OPEN);

    $this->get('/partitura')->assertOk()->assertSee('US-001')
        ->assertSee('>Users</a>', false)
        ->assertSee('>API token</a>', false)
        ->assertDontSee('Sign out', false)
        // The version at the foot of the sidebar opens Updates for an admin.
        ->assertSee('class="version" href="http://localhost/partitura/updates"', false)
        ->assertSee('<span class="brand-sub">Dashboard</span>', false);

    $this->get('/partitura/users')->assertOk()->assertSee('Open here', false);
    $this->get('/partitura/api-token')->assertOk();
    $this->get('/partitura/login')->assertRedirect('/partitura');
    $this->get('/partitura/account')->assertRedirect('/partitura');
});

it('stays closed on a shared host until the first admin exists, and says how to create one', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    sharedHost();

    expect(service(AccessPolicy::class)->mode())->toBe(AccessPolicy::MODE_AUTH);

    $this->get('/partitura')
        ->assertStatus(503)
        ->assertSee('This dashboard is protected')
        ->assertSee('php bin/console partitura:dashboard-user add &lt;username&gt; --role=admin', false)
        ->assertDontSee('dashboard_auth')
        ->assertDontSee('US-001');

    $this->get('/partitura/login')->assertStatus(503);
    $this->get('/partitura/settings')->assertStatus(503);

    $this->getJson('/partitura')
        ->assertStatus(503)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'partitura:dashboard-user add <username> --role=admin'));
});

it('asks for a sign-in on a shared host and comes back to the page asked for', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    dashboardUser('andrea');
    sharedHost();

    $this->get('/partitura')->assertRedirect('/partitura/login');
    $this->getJson('/partitura')->assertStatus(401);
    $this->get('/partitura/login')->assertOk()->assertSee('Sign in to the dashboard')->assertSee('APP_ENV=staging', false);

    signInDashboard('andrea', 'wrong-password-here')
        ->assertRedirect('/partitura/login')
        ->assertSessionHasErrors('username');

    // The page asked for is where the sign-in lands.
    $this->get('/partitura/usage')->assertRedirect('/partitura/login');
    signInDashboard('andrea')->assertRedirect('/partitura/usage');

    $this->get('/partitura')->assertOk()->assertSee('US-001')
        ->assertSee('class="who-name">andrea<', false)
        ->assertSee('Admin', false)
        ->assertSee('Sign out', false);

    // The sign-in itself leads to the board.
    $this->get('/partitura/login')->assertRedirect('/partitura');

    dashboardPost('/partitura/logout')->assertRedirect('/partitura/login');
    $this->get('/partitura')->assertRedirect('/partitura/login');
});

it('hides the dashboard in production unless forced, and then asks for an authenticator of everyone', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    dashboardUser('andrea');

    $this->environment('prod');
    expect(service(AccessPolicy::class)->mode())->toBe(AccessPolicy::MODE_HIDDEN);
    $this->get('/partitura')->assertNotFound();
    $this->get('/partitura/login')->assertNotFound();

    forcedProduction();
    expect(service(AccessPolicy::class)->mode())->toBe(AccessPolicy::MODE_PRODUCTION);

    $this->get('/partitura')->assertRedirect('/partitura/login');
    $this->get('/partitura/login')->assertOk()->assertSee('authenticator app', false);

    signInDashboard('andrea')->assertRedirect('/partitura/two-factor/setup');

    // Nothing opens before the authenticator is enrolled.
    $this->get('/partitura')->assertRedirect('/partitura/two-factor/setup');
    $this->get('/partitura/two-factor')->assertRedirect('/partitura/two-factor/setup');

    $setup = $this->get('/partitura/two-factor/setup')->assertOk()
        ->assertSee('Set up your authenticator')
        ->assertSee('<svg', false)
        ->getContent();

    $secret = totpSetupSecret();
    expect($secret)->not->toBe('')
        ->and($setup)->toContain(Totp::pretty($secret))
        ->and($setup)->not->toContain('otpauth://'); // the URI lives in the QR modules, not in the page

    dashboardPost('/partitura/two-factor/setup', ['code' => '000000'])
        ->assertRedirect('/partitura/two-factor/setup')
        ->assertSessionHasErrors('code');

    dashboardPost('/partitura/two-factor/setup', ['code' => totpCode($secret)])->assertRedirect('/partitura');

    $this->get('/partitura')->assertOk()->assertSee('US-001')->assertSee('Admin · 2FA', false);

    expect(service(DashboardAuthService::class)->hasTotp('andrea'))->toBeTrue();

    // From now on the sign-in has two steps, and the authenticator cannot be turned off here.
    dashboardPost('/partitura/logout');
    signInDashboard('andrea')->assertRedirect('/partitura/two-factor');
    $this->get('/partitura')->assertRedirect('/partitura/two-factor');
    $this->travel(61);
    dashboardPost('/partitura/two-factor', ['code' => totpCode($secret)])->assertRedirect('/partitura');
    $this->get('/partitura/account')->assertOk()->assertSee('cannot be turned off here', false)->assertDontSee('Turn the authenticator off', false);
    $this->travel(61);
    dashboardPost('/partitura/account/two-factor/disable', ['password' => 'correct-horse-battery', 'code' => totpCode($secret)])
        ->assertRedirect('/partitura/account')
        ->assertSessionHas('partitura_error');
    expect(service(DashboardAuthService::class)->hasTotp('andrea'))->toBeTrue();
});

it('lets a user enrol an authenticator by choice on a shared host, asks its code once, and lets them turn it off', function (): void {
    // A code lives thirty seconds: on a clock that runs, the spent one is now
    // and then a new one.
    $this->freezeTime();
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    sharedHost();
    signInDashboard('andrea')->assertRedirect('/partitura');

    $this->get('/partitura/account')->assertOk()->assertSee('Set up an authenticator', false);
    $this->get('/partitura/two-factor/setup')->assertRedirect('/partitura/account/two-factor');
    $this->get('/partitura/account/two-factor')->assertOk()->assertSee('Confirm and turn it on', false);

    $secret = totpSetupSecret();
    dashboardPost('/partitura/account/two-factor', ['code' => totpCode($secret)])->assertRedirect('/partitura/account');
    $this->get('/partitura/account')->assertOk()->assertSee('Turn the authenticator off', false);

    // The file holds the secret encrypted, never in clear.
    $file = (string) file_get_contents(service(DashboardAuthService::class)->path());
    expect($file)->not->toContain($secret)->toContain('totp:');
    expect(service(DashboardAuthService::class)->totpSecret('andrea'))->toBe($secret);

    dashboardPost('/partitura/logout');
    signInDashboard('andrea')->assertRedirect('/partitura/two-factor');
    $this->get('/partitura/two-factor')->assertOk()->assertSee('six digits', false);

    // The code that confirmed the enrolment is spent; the next one is good.
    dashboardPost('/partitura/two-factor', ['code' => totpCode($secret)])->assertRedirect('/partitura/two-factor')->assertSessionHasErrors('code');
    $this->travel(61);
    $code = totpCode($secret);
    dashboardPost('/partitura/two-factor', ['code' => 'abc'])->assertRedirect('/partitura/two-factor')->assertSessionHasErrors('code');
    dashboardPost('/partitura/two-factor', ['code' => $code])->assertRedirect('/partitura');
    $this->get('/partitura')->assertOk();

    // The same code never opens a second session.
    dashboardPost('/partitura/logout');
    signInDashboard('andrea')->assertRedirect('/partitura/two-factor');
    dashboardPost('/partitura/two-factor', ['code' => $code])->assertRedirect('/partitura/two-factor')->assertSessionHasErrors('code');
    $this->travel(61);
    dashboardPost('/partitura/two-factor', ['code' => totpCode($secret)])->assertRedirect('/partitura');

    $this->travel(61);
    dashboardPost('/partitura/account/two-factor/disable', ['password' => 'wrong-password-here', 'code' => totpCode($secret)])
        ->assertRedirect('/partitura/account')->assertSessionHas('partitura_error');
    expect(service(DashboardAuthService::class)->hasTotp('andrea'))->toBeTrue();

    dashboardPost('/partitura/account/two-factor/disable', ['password' => 'correct-horse-battery', 'code' => totpCode($secret)])
        ->assertRedirect('/partitura/account')->assertSessionHas('partitura_success');
    expect(service(DashboardAuthService::class)->hasTotp('andrea'))->toBeFalse();
});

// ---- the roles ----

it('shows each role its pages and answers 403 on the others', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    dashboardUser('root', 'correct-horse-battery', 'admin');
    dashboardUser('dev', 'correct-horse-battery', 'dev');
    dashboardUser('pm', 'correct-horse-battery', 'pm');
    dashboardUser('ext', 'correct-horse-battery', 'ext');
    sharedHost();

    $open = fn (string $path) => $this->get($path);

    signInDashboard('dev')->assertRedirect('/partitura');
    $html = $this->get('/partitura')->assertOk()->getContent();
    expect($html)->toContain('>Database</a>')->toContain('>Logs</a>')->toContain('>Settings</a>')->toContain('>Usage</a>')
        ->not->toContain('>Users</a>')->not->toContain('>API token</a>')->not->toContain('>Anonymization</a>')->not->toContain('>File manager</a>');
    $open('/partitura/users')->assertForbidden()->assertSee('This page is for another role')->assertSee('Developer');
    $open('/partitura/api-token')->assertForbidden();
    $open('/partitura/files')->assertForbidden();
    $open('/partitura/settings')->assertOk();
    $open('/partitura/usage')->assertOk();
    $this->getJson('/partitura/users')->assertForbidden();
    dashboardPost('/partitura/users', ['username' => 'x', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery', 'role' => 'admin'])->assertForbidden();
    expect(service(DashboardAuthService::class)->user('x'))->toBeNull();
    dashboardPost('/partitura/logout');

    signInDashboard('pm')->assertRedirect('/partitura');
    $html = $this->get('/partitura')->assertOk()->getContent();
    expect($html)->toContain('>Board</a>')->toContain('>Plan</a>')->toContain('>Usage</a>')->toContain('>Economics</a>')->toContain('>Docs</a>')->toContain('>Logs</a>')
        ->not->toContain('>Settings</a>')->not->toContain('>Database</a>')->not->toContain('>Git</a>')->not->toContain('>About</a>')->not->toContain('>Skills</a>')->not->toContain('>Users</a>')->not->toContain('>Anonymization</a>');
    $open('/partitura/settings')->assertForbidden();
    $open('/partitura/git')->assertForbidden();
    $open('/partitura/logs')->assertOk();
    $open('/partitura/economics')->assertOk();
    $open('/partitura/account')->assertOk();
    dashboardPost('/partitura/logout');

    signInDashboard('ext')->assertRedirect('/partitura');
    $html = $this->get('/partitura')->assertOk()->getContent();
    expect($html)->toContain('>Board</a>')->toContain('>PRD</a>')->toContain('>Inception</a>')->toContain('>Plan</a>')->toContain('>Design</a>')
        ->not->toContain('>Usage</a>')->not->toContain('>Economics</a>')->not->toContain('>Docs</a>')->not->toContain('>API</a>')->not->toContain('>Logs</a>')->not->toContain('>Settings</a>')->not->toContain('>Anonymization</a>');
    $open('/partitura/prd')->assertOk();
    $open('/partitura/plan')->assertOk();
    $open('/partitura/design')->assertOk();
    $open('/partitura/specs/US-001')->assertOk();
    $open('/partitura/usage')->assertForbidden();
    $open('/partitura/docs')->assertForbidden();
    $open('/partitura/logs')->assertForbidden();
    $open('/partitura/database')->assertForbidden();
    dashboardPost('/partitura/logout');

    signInDashboard('root')->assertRedirect('/partitura');
    $html = $this->get('/partitura')->assertOk()->getContent();
    expect($html)->toContain('>Users</a>')->toContain('>API token</a>')->toContain('>Anonymization</a>')->toContain('>File manager</a>')->toContain('>Database</a>');
    $open('/partitura/users')->assertOk();
    $open('/partitura/files')->assertOk();
});

it('takes the logs away from a product manager in production', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('pm', 'correct-horse-battery', 'pm');
    dashboardUser('dev', 'correct-horse-battery', 'dev');
    forcedProduction();

    $policy = service(AccessPolicy::class);
    expect($policy->allows('pm', 'logs'))->toBeFalse()
        ->and($policy->allows('dev', 'logs'))->toBeTrue()
        ->and($policy->allows('pm', 'usage'))->toBeTrue();

    $this->environment('staging');
    expect($policy->allows('pm', 'logs'))->toBeTrue();
});

it('maps every dashboard route to an area, and an unknown route to admins alone', function (): void {
    $policy = service(AccessPolicy::class);
    $this->console('partitura:install')->assertSuccessful();

    $unmapped = [];

    foreach (array_keys(App::runtime()->router->getRouteCollection()->all()) as $name) {
        if (!str_starts_with($name, 'partitura.') || str_starts_with($name, 'partitura.auth.')) {
            continue;
        }

        if ($policy->areaOfRoute($name) === null) {
            $unmapped[] = $name;
        }
    }

    expect($unmapped)->toBe([])
        ->and($policy->allows('dev', 'something-new'))->toBeFalse()
        ->and($policy->allows('admin', 'something-new'))->toBeTrue()
        ->and($policy->areaOfRoute('partitura.dashboard.spec.download'))->toBe('board')
        ->and($policy->areaOfRoute('partitura.mockups.show'))->toBe('design')
        ->and($policy->areaOfRoute('partitura.dashboard.database.dump.legacy'))->toBe('database');
});

// ---- the users ----

it('lets an admin manage the users, never themself, and any other admin', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    dashboardUser('other-admin');
    sharedHost();
    signInDashboard('andrea')->assertRedirect('/partitura');

    $this->get('/partitura/users')->assertOk()
        ->assertSee('class="chip current">You<', false)
        ->assertSee('Another admin changes your role.', false)
        ->assertSee('other-admin', false);

    // Created with a role.
    dashboardPost('/partitura/users', ['username' => 'giulia', 'password' => 'a-long-enough-pass', 'password_confirmation' => 'a-long-enough-pass', 'role' => 'pm'])
        ->assertRedirect('/partitura/users')->assertSessionHas('partitura_success');
    $this->get('/partitura/users')->assertOk()->assertSee('giulia');
    expect(service(DashboardAuthService::class)->role('giulia'))->toBe('pm');

    // Not created: short password, mismatch, bad name, taken name, unknown role.
    dashboardPost('/partitura/users', ['username' => 'short', 'password' => 'tiny', 'password_confirmation' => 'tiny', 'role' => 'dev'])
        ->assertRedirect('/partitura/users')->assertSessionHas('partitura_error');
    dashboardPost('/partitura/users', ['username' => 'mismatch', 'password' => 'a-long-enough-pass', 'password_confirmation' => 'another-long-pass', 'role' => 'dev'])
        ->assertSessionHas('partitura_error');
    dashboardPost('/partitura/users', ['username' => '../evil', 'password' => 'a-long-enough-pass', 'password_confirmation' => 'a-long-enough-pass', 'role' => 'dev'])
        ->assertSessionHas('partitura_error');
    dashboardPost('/partitura/users', ['username' => 'giulia', 'password' => 'a-long-enough-pass', 'password_confirmation' => 'a-long-enough-pass', 'role' => 'dev'])
        ->assertSessionHas('partitura_error');
    dashboardPost('/partitura/users', ['username' => 'marco', 'password' => 'a-long-enough-pass', 'password_confirmation' => 'a-long-enough-pass', 'role' => 'superuser'])
        ->assertSessionHas('partitura_error');
    expect(service(DashboardAuthService::class)->usernames())->toBe(['andrea', 'giulia', 'other-admin']);

    // Role, password, rename, 2FA reset, removal — on others.
    dashboardPost('/partitura/users/giulia/role', ['role' => 'dev'])->assertSessionHas('partitura_success');
    expect(service(DashboardAuthService::class)->role('giulia'))->toBe('dev');
    dashboardPost('/partitura/users/giulia/password', ['password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password'])->assertSessionHas('partitura_success');
    expect(service(DashboardAuthService::class)->validate('giulia', 'brand-new-password'))->toBeTrue();
    dashboardPost('/partitura/users/giulia/rename', ['name' => 'giulia.r'])->assertSessionHas('partitura_success');
    expect(service(DashboardAuthService::class)->user('giulia'))->toBeNull()->and(service(DashboardAuthService::class)->role('giulia.r'))->toBe('dev');
    service(DashboardAuthService::class)->enableTotp('giulia.r', Totp::generateSecret());
    dashboardPost('/partitura/users/giulia.r/two-factor/reset')->assertSessionHas('partitura_success');
    expect(service(DashboardAuthService::class)->hasTotp('giulia.r'))->toBeFalse();
    dashboardPost('/partitura/users/nobody/role', ['role' => 'dev'])->assertNotFound();

    // Never oneself.
    dashboardPost('/partitura/users/andrea/role', ['role' => 'ext'])->assertSessionHas('partitura_error');
    dashboardPost('/partitura/users/andrea/rename', ['name' => 'someone'])->assertSessionHas('partitura_error');
    dashboardPost('/partitura/users/andrea/delete')->assertSessionHas('partitura_error');
    expect(service(DashboardAuthService::class)->role('andrea'))->toBe('admin');
    $this->get('/partitura')->assertOk();

    // Another admin, yes.
    dashboardPost('/partitura/users/other-admin/role', ['role' => 'pm'])->assertSessionHas('partitura_success');
    dashboardPost('/partitura/users/other-admin/delete')->assertSessionHas('partitura_success');
    expect(service(DashboardAuthService::class)->usernames())->toBe(['andrea', 'giulia.r']);
});

it('signs a user out everywhere when their password changes or they are removed, and follows a role change at once', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    dashboardUser('dev', 'correct-horse-battery', 'dev');
    sharedHost();
    signInDashboard('dev')->assertRedirect('/partitura');
    $this->get('/partitura/database')->assertOk();

    service(DashboardAuthService::class)->setRole('dev', 'ext');
    $this->get('/partitura/database')->assertForbidden();
    $this->get('/partitura')->assertOk();

    service(DashboardAuthService::class)->setPassword('dev', 'a-different-password');
    $this->get('/partitura')->assertRedirect('/partitura/login');

    signInDashboard('dev', 'a-different-password')->assertRedirect('/partitura');
    $this->get('/partitura')->assertOk();
    service(DashboardAuthService::class)->removeUser('dev');
    $this->get('/partitura')->assertRedirect('/partitura/login');
});

it('lets every user change their own password with the current one', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('ext', 'correct-horse-battery', 'ext');
    sharedHost();
    signInDashboard('ext')->assertRedirect('/partitura');

    dashboardPost('/partitura/account/password', ['current_password' => 'nope-nope-nope', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
        ->assertRedirect('/partitura/account')->assertSessionHas('partitura_error');
    dashboardPost('/partitura/account/password', ['current_password' => 'correct-horse-battery', 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHas('partitura_error');
    dashboardPost('/partitura/account/password', ['current_password' => 'correct-horse-battery', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
        ->assertSessionHas('partitura_success');

    // This session follows; the password is the new one.
    $this->get('/partitura')->assertOk();
    expect(service(DashboardAuthService::class)->validate('ext', 'a-brand-new-password'))->toBeTrue();
});

it('slows down wrong passwords per name and per address', function (): void {
    option('dashboard_route.auth.max_attempts', 7);
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    sharedHost();

    foreach (range(1, 5) as $attempt) {
        signInDashboard('andrea', 'wrong-password-here')->assertSessionHasErrors('username');
    }

    // The sixth is not even tried: the right password is refused too.
    signInDashboard('andrea')->assertRedirect('/partitura/login')->assertSessionHasErrors('username');
    expect($this->session()->errors()->first('username'))->toContain('Too many attempts');

    // Another name from the same address still has two tries before the address is out.
    signInDashboard('someone-else', 'wrong-password-here')->assertSessionHasErrors('username');
    signInDashboard('someone-else', 'wrong-password-here')->assertSessionHasErrors('username');
    signInDashboard('third', 'wrong-password-here');
    expect($this->session()->errors()->first('username'))->toContain('Too many attempts');
});

it('keeps a trail of what happens at the door, out of Git', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    sharedHost();

    signInDashboard('andrea', 'wrong-password-here');
    signInDashboard('andrea');
    dashboardPost('/partitura/users', ['username' => 'giulia', 'password' => 'a-long-enough-pass', 'password_confirmation' => 'a-long-enough-pass', 'role' => 'pm']);
    dashboardPost('/partitura/logout');

    $events = array_column(service(AuthAuditService::class)->entries(), 'event');
    expect($events)->toContain('login.failed', 'login.ok', 'user.created', 'logout');

    $trail = (string) file_get_contents(service(AuthAuditService::class)->path());
    expect($trail)->toContain('"user":"andrea"')->toContain('"ip":')->not->toContain('correct-horse-battery')->not->toContain('a-long-enough-pass')
        ->and(file_get_contents(project_path('.gitignore')))->toContain('/.partitura/auth-audit.log')->toContain('/.partitura/auth.yaml');
});

// ---- the file ----

it('reads a file written before 5.1 as admins and rewrites it with roles', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $auth = service(DashboardAuthService::class);

    file_put_contents($auth->path(), Yaml::dump(['users' => ['andrea' => Hash::make('legacy-password-1'), 'guest' => Hash::make('legacy-password-2')]], 4, 2));

    expect($auth->needsMigration())->toBeTrue()
        ->and($auth->role('andrea'))->toBe('admin')
        ->and($auth->role('guest'))->toBe('admin')
        ->and($auth->validate('andrea', 'legacy-password-1'))->toBeTrue()
        ->and($auth->validate('guest', 'wrong'))->toBeFalse();

    expect($auth->migrate())->toBe(['andrea', 'guest'])
        ->and($auth->needsMigration())->toBeFalse()
        ->and($auth->migrate())->toBe([]);

    $parsed = Yaml::parseFile($auth->path());
    expect($parsed['users']['andrea']['role'])->toBe('admin')
        ->and($parsed['users']['guest']['role'])->toBe('admin')
        ->and($auth->validate('andrea', 'legacy-password-1'))->toBeTrue();

    // A legacy file not migrated yet: the sign-in works, and the first write brings the layout along.
    file_put_contents($auth->path(), Yaml::dump(['users' => ['guest' => Hash::make('legacy-password-2')]], 4, 2));
    sharedHost();
    signInDashboard('guest', 'legacy-password-2')->assertRedirect('/partitura');
    $this->get('/partitura/users')->assertOk();
    expect(Yaml::parseFile($auth->path())['users']['guest']['role'])->toBe('admin')
        ->and($auth->needsMigration())->toBeFalse();
    $this->environment('test');

    // partitura:update does the same, and says so.
    file_put_contents($auth->path(), Yaml::dump(['users' => ['solo' => Hash::make('legacy-password-3')]], 4, 2));
    $this->console('partitura:update', ['--skip-mate' => true])
        ->expectsOutputToContain('Dashboard users given the admin role')
        ->assertSuccessful();
    expect(Yaml::parseFile($auth->path())['users']['solo']['role'])->toBe('admin');
});

it('never stores a password, a secret, or a token in clear', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $auth = service(DashboardAuthService::class);
    $auth->setUser('andrea', 'correct-horse-battery', 'admin');
    $secret = Totp::generateSecret();
    $auth->enableTotp('andrea', $secret);
    $token = $auth->issueApiToken('andrea');

    $file = (string) file_get_contents($auth->path());
    expect($file)->not->toContain('correct-horse-battery')->not->toContain($secret)->not->toContain($token)
        ->toContain('role: admin')->toContain('api_token:')->toContain('prefix: '.substr($token, 0, 11))
        ->and($auth->apiTokenMatches($token))->toBeTrue()
        ->and($auth->apiTokenMatches($token.'x'))->toBeFalse()
        ->and($auth->apiToken()['created_by'])->toBe('andrea');

    expect(fn () => $auth->setUser('x', 'short'))->toThrow(InvalidArgumentException::class, 'at least 12')
        ->and(fn () => $auth->setUser('andrea', 'Andrea'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $auth->setUser('andrea', 'correct-horse-battery', 'root'))->toThrow(InvalidArgumentException::class, 'Unknown role')
        ->and(fn () => $auth->setUser('bad name', 'correct-horse-battery'))->toThrow(InvalidArgumentException::class);
});

it('computes codes an authenticator agrees with', function (): void {
    // RFC 6238 test vector: secret "12345678901234567890" at T=59 gives 287082 (SHA-1, 8 digits 94287082).
    $secret = Totp::base32Encode('12345678901234567890');

    expect($secret)->toBe('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')
        ->and(Totp::code($secret, Totp::step(59)))->toBe('287082')
        ->and(Totp::code($secret, Totp::step(1111111109)))->toBe('081804')
        ->and(Totp::verify($secret, '287082', null, 59))->toBe(1)
        ->and(Totp::verify($secret, '287 082', null, 59))->toBe(1)
        ->and(Totp::verify($secret, '287082', 1, 59))->toBeNull()
        ->and(Totp::verify($secret, '000000', null, 59))->toBeNull()
        ->and(Totp::verify('not base32!', '287082', null, 59))->toBeNull()
        ->and(Totp::uri('My App', 'andrea', $secret))->toBe('otpauth://totp/My%20App:andrea?secret='.$secret.'&issuer=My%20App&algorithm=SHA1&digits=6&period=30')
        ->and(Totp::base32Decode('gezd gnbv gy3t qojq gezd gnbv gy3t qojq'))->toBe('12345678901234567890');
});

// ---- the shell ----

it('manages users and roles through the artisan command', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:dashboard-user', ['action' => 'add', 'username' => 'andrea', '--password' => 'correct-horse-battery'])
        ->assertSuccessful();
    $this->console('partitura:dashboard-user', ['action' => 'add', 'username' => 'giulia', '--password' => 'correct-horse-battery', '--role' => 'pm'])
        ->assertSuccessful();
    $this->console('partitura:dashboard-user', ['action' => 'add', 'username' => 'giulia', '--password' => 'correct-horse-battery'])
        ->assertFailed();
    $this->console('partitura:dashboard-user', ['action' => 'add', 'username' => 'short', '--password' => 'short'])
        ->assertFailed();
    $this->console('partitura:dashboard-user', ['action' => 'add', 'username' => 'marco', '--password' => 'correct-horse-battery', '--role' => 'king'])
        ->assertFailed();

    $auth = service(DashboardAuthService::class);
    expect($auth->role('andrea'))->toBe('admin')->and($auth->role('giulia'))->toBe('pm');

    $this->console('partitura:dashboard-user', ['action' => 'role', 'username' => 'giulia', 'value' => 'dev'])->assertSuccessful();
    expect($auth->role('giulia'))->toBe('dev');
    $this->console('partitura:dashboard-user', ['action' => 'role', 'username' => 'giulia', 'value' => 'king'])->assertFailed();
    $this->console('partitura:dashboard-user', ['action' => 'role', 'username' => 'ghost', 'value' => 'dev'])->assertFailed();

    $this->console('partitura:dashboard-user', ['action' => 'password', 'username' => 'giulia', '--password' => 'another-long-password'])->assertSuccessful();
    expect($auth->validate('giulia', 'another-long-password'))->toBeTrue();

    $this->console('partitura:dashboard-user', ['action' => 'rename', 'username' => 'giulia', 'value' => 'giulia.r'])->assertSuccessful();
    expect($auth->user('giulia'))->toBeNull()->and($auth->role('giulia.r'))->toBe('dev');

    $auth->enableTotp('giulia.r', Totp::generateSecret());
    $this->console('partitura:dashboard-user', ['action' => 'totp-reset', 'username' => 'giulia.r'])->assertSuccessful();
    expect($auth->hasTotp('giulia.r'))->toBeFalse();

    $this->console('partitura:dashboard-user', ['action' => 'list'])
        ->expectsOutputToContain('giulia.r')
        ->assertSuccessful();

    $this->console('partitura:dashboard-user', ['action' => 'remove', 'username' => 'giulia.r'])->assertSuccessful();
    $this->console('partitura:dashboard-user', ['action' => 'remove', 'username' => 'ghost'])->assertFailed();
    expect($auth->usernames())->toBe(['andrea']);

    $this->console('partitura:dashboard-user', ['action' => 'add', 'username' => 'nopass', '--no-interaction' => true])->assertFailed();
    $this->console('partitura:dashboard-user', ['action' => 'dance'])->assertFailed();
});

it('refuses the old settings-set flag for the sign-in', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', ['--dashboard-auth' => 'YES'])->assertFailed()->expectsOutputToContain('The "--dashboard-auth" option does not exist');
    expect(service(ConfigService::class)->settings())->not->toHaveKey('dashboard_auth');
});

// ---- the API token ----

it('opens the API with a token made on the dashboard or in the shell, and closes it on a shared host without one', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    dashboardUser('andrea');
    dashboardUser('ext', 'correct-horse-battery', 'ext');

    // Open here: reads without a token, as before.
    $this->getJson('/partitura/api/board')->assertOk();

    sharedHost();

    // Closed, with the way to open it.
    $this->getJson('/partitura/api/board')->assertStatus(503)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'partitura:api-token generate'));
    $this->get('/partitura/api/docs', ['Accept' => 'text/html'])->assertStatus(503)->assertSee('This API is protected');

    // A signed-in team member reads from the browser; an external user does not; nobody writes without the token.
    signInDashboard('andrea')->assertRedirect('/partitura');
    $this->getJson('/partitura/api/board')->assertOk();
    $this->get('/partitura/api/docs')->assertOk();
    dashboardPost('/partitura/logout');
    signInDashboard('ext')->assertRedirect('/partitura');
    $this->getJson('/partitura/api/board')->assertStatus(503);
    dashboardPost('/partitura/logout');

    // The token, from the shell: shown once.
    $this->environment('test');
    $this->console('partitura:api-token', ['action' => 'show'])->expectsOutputToContain('"configured":false')->assertSuccessful();
    $this->console('partitura:api-token', ['action' => 'generate'])->assertSuccessful();
    $token = service(DashboardAuthService::class);
    $this->environment('staging');

    // We cannot read the token back from the file, so make one through the page and read it from the flash.
    signInDashboard('andrea')->assertRedirect('/partitura');
    $this->get('/partitura/api-token')->assertOk()->assertSee('Active', false)->assertSee('Rotate token', false);
    dashboardPost('/partitura/api-token')->assertRedirect('/partitura/api-token')->assertSessionHas('partitura_api_token');
    $plain = (string) $this->session()->get('partitura_api_token');
    expect($plain)->toStartWith('pt_')->toHaveLength(43);
    $this->get('/partitura/api-token')->assertOk()->assertSee($plain, false)->assertSee('copy it now', false);
    $this->get('/partitura/api-token')->assertOk()->assertDontSee($plain, false);
    dashboardPost('/partitura/logout');

    $this->getJson('/partitura/api/board')->assertStatus(401);
    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer '.$plain])->assertOk();
    $this->getJson('/partitura/api/board', ['X-Partitura-Token' => $plain])->assertOk();
    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer pt_wrong'])->assertStatus(401);

    // The env token is still honoured; a rotation ends the old file token; a revocation ends them all.
    option('api.token', 'env-secret-token');
    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer env-secret-token'])->assertOk();
    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer '.$plain])->assertOk();

    $this->environment('test');
    $this->console('partitura:api-token', ['action' => 'rotate'])->assertSuccessful();
    $this->environment('staging');
    $this->getJson('/partitura/api/board', ['Authorization' => 'Bearer '.$plain])->assertStatus(401);

    $this->environment('test');
    $this->console('partitura:api-token', ['action' => 'revoke'])->assertSuccessful();
    $this->console('partitura:api-token', ['action' => 'revoke'])->assertFailed();
    option('api.token', null);
    $this->environment('staging');
    $this->getJson('/partitura/api/board')->assertStatus(503);
    expect($token->apiToken())->toBeNull();
});

it('requires the token on a developer machine too once one exists', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['status' => 'REVIEW']);

    $this->postJson('/partitura/mcp', mcpInitialize())->assertOk();

    $this->console('partitura:api-token', ['action' => 'generate'])->assertSuccessful();

    // Once a token exists it is needed everywhere, reads included.
    $this->getJson('/partitura/api/board')->assertStatus(401);
    $this->postJson('/partitura/mcp', mcpInitialize())->assertStatus(401);

    $this->get('/partitura/api-token')->assertOk()->assertSee('A token exists, so every call needs it', false);

    // The reference holds no data: the sidebar's API link still opens.
    $this->get('/partitura/api/docs')->assertOk();
    $this->getJson('/partitura/api/openapi.json')->assertOk();

    // On a shared host it opens for a signed-in user whose role sees the API, never for a stranger.
    dashboardUser('andrea');
    dashboardUser('client', role: 'ext');
    sharedHost();

    $this->getJson('/partitura/api/openapi.json')->assertStatus(401);
    signInDashboard('client')->assertRedirect();
    $this->get('/partitura/api/docs')->assertStatus(401);
});

it('keeps where the database lives from a developer, and shows it to an admin', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    dashboardUser('dev', 'correct-horse-battery', 'dev');

    $this->variable('DATABASE_URL', 'mysql://fjord:do-not-show@127.0.0.1:1/fjord_secret_db?serverVersion=8.4.0');
    sharedHost();

    signInDashboard('dev')->assertRedirect();
    $this->get('/partitura/about')->assertOk()->assertDontSee('fjord_secret_db', false)->assertDontSee('127.0.0.1:1', false)->assertSee('Shown to admins', false);
    $this->get('/partitura/database')->assertOk()->assertDontSee('fjord_secret_db', false)->assertDontSee('127.0.0.1', false);
    dashboardPost('/partitura/logout');

    signInDashboard('andrea')->assertRedirect();
    $this->get('/partitura/about')->assertOk()->assertSee('fjord_secret_db', false)->assertSee('127.0.0.1:1', false)->assertDontSee('do-not-show', false);
    $this->get('/partitura/database')->assertOk()->assertSee('fjord_secret_db', false);
});
