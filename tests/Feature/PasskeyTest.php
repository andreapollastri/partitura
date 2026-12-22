<?php

declare(strict_types=1);

use Partitura\Service\Auth\PasskeyService;
use Partitura\Service\DashboardAuthService;
use Partitura\Support\App;
use Partitura\Support\WebAuthn\Base64Url;
use Partitura\Tests\Support\TestResponse;
use Partitura\Tests\Support\VirtualAuthenticator;

const PASSKEY_ORIGIN = 'http://localhost';

/**
 * A JSON POST of the passkey script, with the CSRF header it sends.
 *
 * @param array<string, mixed> $data
 */
function passkeyPost(string $uri, array $data = []): TestResponse
{
    return test()->postJson($uri, $data, ['X-CSRF-TOKEN' => csrfToken()]);
}

/**
 * The challenge of the options a response carries, as the browser reads it.
 */
function passkeyChallenge(TestResponse $options): string
{
    return (string) $options->json('challenge');
}

/**
 * Sign in with a password, add a passkey from the account, sign out.
 */
function enrolPasskey(VirtualAuthenticator $authenticator, string $user = 'andrea', string $name = 'MacBook · Touch ID'): void
{
    signInDashboard($user);

    $options = passkeyPost('/partitura/account/passkeys/options')->assertOk();

    passkeyPost('/partitura/account/passkeys', [
        'name' => $name,
        'credential' => $authenticator->register(passkeyChallenge($options), PASSKEY_ORIGIN),
    ])->assertOk()->assertJsonPath('redirect', 'http://localhost/partitura/account#passkeys');

    dashboardPost('/partitura/logout');
}

/**
 * The door, with a passkey: the options, then the assertion.
 */
function passkeySignIn(VirtualAuthenticator $authenticator, ?string $userHandle = null, string $origin = PASSKEY_ORIGIN): TestResponse
{
    $options = passkeyPost('/partitura/passkeys/options')->assertOk();

    return passkeyPost('/partitura/passkeys/login', [
        'credential' => $authenticator->assert(passkeyChallenge($options), $origin, $userHandle),
    ]);
}

beforeEach(function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    dashboardUser('andrea');
    sharedHost();
});

it('offers a passkey at the door, and nowhere when passkeys are off', function (): void {
    $this->get('/partitura/login')->assertOk()
        ->assertSee('Sign in with a passkey')
        ->assertSee('data-passkey-signin', false)
        ->assertSee('autocomplete="username webauthn"', false)
        ->assertSee('name="csrf-token"', false);

    option('dashboard_route.auth.passkeys.enabled', false);

    $this->get('/partitura/login')->assertOk()->assertDontSee('Sign in with a passkey');
    passkeyPost('/partitura/passkeys/options')->assertNotFound();
});

it('keeps the door endpoints closed where the dashboard is open', function (): void {
    sharedHost('dev');

    passkeyPost('/partitura/passkeys/options')->assertNotFound();
    passkeyPost('/partitura/passkeys/login')->assertNotFound();
});

it('adds a passkey from the account and signs in with it, no password and no code', function (): void {
    $authenticator = new VirtualAuthenticator();

    signInDashboard('andrea');

    $options = passkeyPost('/partitura/account/passkeys/options')->assertOk()
        ->assertJsonPath('rp.id', 'localhost')
        ->assertJsonPath('user.name', 'andrea')
        ->assertJsonPath('attestation', 'none')
        ->assertJsonPath('authenticatorSelection.userVerification', 'required')
        ->assertJsonPath('authenticatorSelection.residentKey', 'required');

    expect($options->json('pubKeyCredParams.0.alg'))->toBe(-7)
        ->and($options->json('user.id'))->toBe(service(DashboardAuthService::class)->webauthnId('andrea'))
        ->and(strlen(Base64Url::decode(passkeyChallenge($options))))->toBe(32);

    passkeyPost('/partitura/account/passkeys', [
        'name' => 'MacBook · Touch ID',
        'credential' => $authenticator->register(passkeyChallenge($options), PASSKEY_ORIGIN),
    ])->assertOk();

    $passkeys = service(DashboardAuthService::class)->passkeys('andrea');

    expect($passkeys)->toHaveCount(1)
        ->and($passkeys[0]['id'])->toBe($authenticator->id())
        ->and($passkeys[0]['name'])->toBe('MacBook · Touch ID')
        ->and($passkeys[0]['transports'])->toBe(['internal', 'hybrid'])
        ->and(file_get_contents(project_path('.partitura/auth.yaml')))->toContain('passkeys:')->not->toContain('private');

    $this->get('/partitura/account')->assertOk()
        ->assertSee('MacBook · Touch ID')
        ->assertSee('Passkey “MacBook · Touch ID” added', false);

    // The same device again is excluded by the next options.
    passkeyPost('/partitura/account/passkeys/options')->assertOk()
        ->assertJsonPath('excludeCredentials.0.id', $authenticator->id());

    dashboardPost('/partitura/logout');

    $this->get('/partitura/usage')->assertRedirect('/partitura/login');

    passkeySignIn($authenticator, service(DashboardAuthService::class)->webauthnId('andrea'))
        ->assertOk()
        ->assertJsonPath('redirect', 'http://localhost/partitura/usage');

    $this->get('/partitura')->assertOk()->assertSee('US-001')
        ->assertSee('class="who-name">andrea<', false)
        ->assertSee('Admin · Passkey', false);

    $used = service(DashboardAuthService::class)->passkeys('andrea')[0];

    expect($used['sign_count'])->toBe(1)
        ->and($used['last_used_at'])->not->toBeNull()
        ->and(file_get_contents(project_path('.partitura/auth-audit.log')))
        ->toContain('"event":"passkey.added"')
        ->toContain('"passkey":true');
});

it('lets a passkey stand for the authenticator app, in production too', function (): void {
    $authenticator = new VirtualAuthenticator();
    enrolPasskey($authenticator);

    // A user with an authenticator: the password asks for the code, the passkey does not.
    $secret = 'JBSWY3DPEHPK3PXP';
    service(DashboardAuthService::class)->enableTotp('andrea', $secret);

    signInDashboard('andrea')->assertRedirect('/partitura/two-factor');
    dashboardPost('/partitura/logout');

    passkeySignIn($authenticator)->assertOk();
    $this->get('/partitura')->assertOk()->assertSee('US-001');
    dashboardPost('/partitura/logout');

    // Production asks every password sign-in for an authenticator; a passkey sign-in is already two factors.
    service(DashboardAuthService::class)->disableTotp('andrea');
    forcedProduction();

    signInDashboard('andrea')->assertRedirect('/partitura/two-factor/setup');
    dashboardPost('/partitura/logout');

    passkeySignIn($authenticator)->assertOk();
    $this->get('/partitura')->assertOk()->assertSee('US-001');
});

it('refuses a passkey from another origin, a replayed challenge, and one nobody registered', function (): void {
    $authenticator = new VirtualAuthenticator();
    enrolPasskey($authenticator);

    passkeySignIn($authenticator, null, 'https://evil.example')
        ->assertStatus(422)
        ->assertJsonPath('message', 'This passkey was not accepted. Use another one, or sign in with your password.');

    $this->get('/partitura')->assertRedirect('/partitura/login');

    // A challenge is good once.
    $options = passkeyPost('/partitura/passkeys/options')->assertOk();
    $body = $authenticator->assert(passkeyChallenge($options), PASSKEY_ORIGIN);

    passkeyPost('/partitura/passkeys/login', ['credential' => $body])->assertOk();
    dashboardPost('/partitura/logout');
    passkeyPost('/partitura/passkeys/login', ['credential' => $body])->assertStatus(422);

    // A stranger's authenticator.
    passkeySignIn(new VirtualAuthenticator())->assertStatus(422);

    // A user handle that is not the owner's.
    passkeySignIn($authenticator, Base64Url::encode(random_bytes(32)))->assertStatus(422);

    // User verification is required.
    $authenticator->flags = 0x01;
    passkeySignIn($authenticator)->assertStatus(422);

    expect(file_get_contents(project_path('.partitura/auth-audit.log')))->toContain('"event":"passkey.failed"');
});

it('throttles failed passkey sign-ins per address', function (): void {
    option('dashboard_route.auth.max_attempts', 2);

    $stranger = new VirtualAuthenticator();

    passkeySignIn($stranger)->assertStatus(422);
    passkeySignIn($stranger)->assertStatus(422);
    passkeyPost('/partitura/passkeys/options')->assertStatus(429);
});

it('signs out the sessions of a passkey that is removed, renamed or not', function (): void {
    $authenticator = new VirtualAuthenticator();
    enrolPasskey($authenticator);

    passkeySignIn($authenticator)->assertOk();

    $id = $authenticator->id();

    dashboardPost("/partitura/account/passkeys/{$id}/rename", ['name' => '  Work laptop  '])
        ->assertRedirect('http://localhost/partitura/account#passkeys');

    expect(service(DashboardAuthService::class)->passkeys('andrea')[0]['name'])->toBe('Work laptop');

    $this->get('/partitura/account')->assertOk()->assertSee('This session')->assertSee('Signed in with a passkey');

    dashboardPost("/partitura/account/passkeys/{$id}/delete")->assertRedirect('/partitura/login');

    expect(service(DashboardAuthService::class)->passkeys('andrea'))->toBe([]);
    $this->get('/partitura')->assertRedirect('/partitura/login');

    passkeySignIn($authenticator)->assertStatus(422);
});

it('lets an admin remove every passkey of another user, from the page and the shell', function (): void {
    dashboardUser('bea', role: 'dev');

    $first = new VirtualAuthenticator();
    $second = new VirtualAuthenticator();
    enrolPasskey($first, 'bea', 'Phone');

    signInDashboard('bea');
    $options = passkeyPost('/partitura/account/passkeys/options')->assertOk();
    passkeyPost('/partitura/account/passkeys', ['name' => '', 'credential' => $second->register(passkeyChallenge($options), PASSKEY_ORIGIN)])->assertOk();
    dashboardPost('/partitura/logout');

    expect(service(DashboardAuthService::class)->passkeys('bea'))->toHaveCount(2)
        ->and(service(DashboardAuthService::class)->passkeys('bea')[1]['name'])->toBe('Passkey 2');

    signInDashboard('andrea');

    $this->get('/partitura/users')->assertOk()->assertSee('2 passkeys')->assertSee('Reset passkeys');

    dashboardPost('/partitura/users/bea/passkeys/reset')
        ->assertRedirect('/partitura/users')
        ->assertSessionHas('partitura_success');

    expect(service(DashboardAuthService::class)->passkeys('bea'))->toBe([]);

    // One's own passkeys go one by one, from the account.
    dashboardPost('/partitura/users/andrea/passkeys/reset')->assertSessionHas('partitura_error');

    enrolPasskey($first, 'bea', 'Phone again');

    $this->console('partitura:dashboard-user', ['action' => 'passkey-reset', 'username' => 'bea'])
        ->assertSuccessful()
        ->expectsOutputToContain('"removed":1');

    expect(service(DashboardAuthService::class)->passkeys('bea'))->toBe([]);
});

it('keeps passkeys across a password change, a rename, and a role change', function (): void {
    $authenticator = new VirtualAuthenticator();
    enrolPasskey($authenticator);

    $auth = service(DashboardAuthService::class);
    $handle = $auth->webauthnId('andrea');

    $auth->setPassword('andrea', 'a-brand-new-password');
    $auth->setRole('andrea', 'dev');
    $auth->rename('andrea', 'andrea.p');

    expect($auth->passkeys('andrea.p'))->toHaveCount(1)
        ->and($auth->webauthnId('andrea.p'))->toBe($handle);

    passkeySignIn($authenticator, $handle)->assertOk();
    $this->get('/partitura')->assertOk()->assertSee('class="who-name">andrea.p<', false);
});

it('binds passkeys to the configured relying party and origins', function (): void {
    option('dashboard_route.auth.passkeys.rp_id', 'example.com');
    option('dashboard_route.auth.passkeys.origins', 'https://staging.example.com, https://example.com');

    $request = App::request();
    $service = service(PasskeyService::class);

    expect($service->rpId($request))->toBe('example.com')
        ->and($service->origins($request))->toBe(['https://staging.example.com', 'https://example.com']);

    $authenticator = new VirtualAuthenticator();

    signInDashboard('andrea');
    $options = passkeyPost('/partitura/account/passkeys/options')->assertOk()->assertJsonPath('rp.id', 'example.com');

    // Made for localhost, offered to example.com: refused.
    passkeyPost('/partitura/account/passkeys', ['credential' => $authenticator->register(passkeyChallenge($options), 'https://staging.example.com')])
        ->assertStatus(422);

    $options = passkeyPost('/partitura/account/passkeys/options')->assertOk();

    passkeyPost('/partitura/account/passkeys', ['credential' => $authenticator->register(passkeyChallenge($options), 'https://staging.example.com', 'example.com')])
        ->assertOk();
});
