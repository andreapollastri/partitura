<?php

declare(strict_types=1);

use Partitura\Service\DashboardAuthService;
use Partitura\Service\Mcp\McpProbe;
use Partitura\Service\Mcp\McpServerService;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\FakeHttp;

/**
 * Write an agent file of the test project.
 *
 * @param array<string, mixed>|string $content
 */
function agentFile(string $path, array|string $content): void
{
    $full = project_path($path);

    if (!is_dir(dirname($full))) {
        mkdir(dirname($full), 0755, true);
    }

    file_put_contents($full, is_string($content) ? $content : json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

/**
 * @return array<string, mixed>
 */
function agentJson(string $path): array
{
    return json_decode((string) file_get_contents(project_path($path)), true);
}

beforeEach(function (): void {
    foreach (['.mcp.json', '.cursor/mcp.json', '.vscode/mcp.json', '.gemini/settings.json', '.junie/mcp/mcp.json', '.kiro/settings/mcp.json', 'opencode.json'] as $path) {
        @unlink(project_path($path));
    }
});

afterEach(function (): void {
    foreach (['.mcp.json', '.cursor/mcp.json', '.vscode/mcp.json', '.gemini/settings.json', '.junie/mcp/mcp.json', '.kiro/settings/mcp.json', 'opencode.json'] as $path) {
        @unlink(project_path($path));
    }
});

it('reads the servers of every agent as one list, with the secrets masked', function (): void {
    agentFile('.mcp.json', ['mcpServers' => [
        'partitura' => ['command' => 'php', 'args' => ['bin/console', 'partitura:mcp']],
        'linear' => ['type' => 'http', 'url' => 'https://mcp.linear.app/mcp'],
        'github' => ['type' => 'http', 'url' => 'https://api.githubcopilot.com/mcp/', 'headers' => ['Authorization' => 'Bearer ghp_realsecret']],
    ]]);
    agentFile('.vscode/mcp.json', ['servers' => [
        'linear' => ['type' => 'http', 'url' => 'https://mcp.linear.app/mcp'],
        'tool' => ['type' => 'stdio', 'command' => 'npx', 'args' => ['-y', 'some-tool'], 'env' => ['KEY' => '${KEY}', 'SECRET' => 'plain']],
    ], 'inputs' => []]);

    $servers = collect(service(McpServerService::class)->servers())->keyBy('name');

    expect($servers->keys()->all())->toBe(['github', 'linear', 'partitura', 'tool'])
        ->and($servers['linear']['agents'])->toBe(['claude', 'vscode'])
        ->and($servers['linear']['kind'])->toBe('linear')
        ->and($servers['partitura']['kind'])->toBe('partitura')
        ->and($servers['github']['headers'])->toBe(['Authorization' => '••••••'])
        ->and($servers['tool']['env'])->toBe(['KEY' => '${KEY}', 'SECRET' => '••••••'])
        ->and($servers['tool']['transport'])->toBe('stdio');

    $this->console('partitura:mcp-list')
        ->assertSuccessful()
        ->expectsOutputToContain('"kind":"mcp_servers"')
        ->doesntExpectOutputToContain('ghp_realsecret');
});

it('adds a server to every agent in the shape each one reads, and keeps the rest of the files', function (): void {
    agentFile('.mcp.json', ['mcpServers' => ['keep' => ['command' => 'php', 'args' => [], 'env' => new stdClass()]], 'other' => ['x' => 1]]);
    agentFile('.vscode/mcp.json', ['servers' => new stdClass(), 'inputs' => []]);
    agentFile('.gemini/settings.json', ['theme' => 'dark']);
    agentFile('opencode.json', ['$schema' => 'https://opencode.ai/config.json']);
    mkdir(project_path('.cursor/rules'), 0755, true);
    agentFile('.junie/guidelines.md', '# House rules');

    $this->console('partitura:mcp-add', ['--preset' => 'sentry'])->assertSuccessful()->expectsOutputToContain('"name":"sentry"');
    $this->console('partitura:mcp-add', ['name' => 'pw', '--command' => 'npx', '--arg' => ['@playwright/mcp@latest', '--headless'], '--env-var' => ['DEBUG=1']])->assertSuccessful();

    $claude = agentJson('.mcp.json');

    expect($claude['mcpServers']['sentry'])->toBe(['type' => 'http', 'url' => 'https://mcp.sentry.dev/mcp'])
        ->and($claude['mcpServers']['pw'])->toBe(['command' => 'npx', 'args' => ['@playwright/mcp@latest', '--headless'], 'env' => ['DEBUG' => '1']])
        ->and($claude['other'])->toBe(['x' => 1])
        ->and((string) file_get_contents(project_path('.mcp.json')))->toContain('"env": {}');

    expect(agentJson('.vscode/mcp.json')['servers']['sentry'])->toBe(['type' => 'http', 'url' => 'https://mcp.sentry.dev/mcp'])
        ->and(agentJson('.vscode/mcp.json')['servers']['pw']['type'])->toBe('stdio')
        ->and(agentJson('.gemini/settings.json'))->toMatchArray(['theme' => 'dark', 'mcpServers' => ['sentry' => ['httpUrl' => 'https://mcp.sentry.dev/mcp'], 'pw' => ['command' => 'npx', 'args' => ['@playwright/mcp@latest', '--headless'], 'env' => ['DEBUG' => '1']]]])
        ->and(agentJson('opencode.json')['mcp']['pw'])->toBe(['type' => 'local', 'command' => ['npx', '@playwright/mcp@latest', '--headless'], 'environment' => ['DEBUG' => '1'], 'enabled' => true])
        ->and(agentJson('opencode.json')['mcp']['sentry'])->toBe(['type' => 'remote', 'url' => 'https://mcp.sentry.dev/mcp', 'enabled' => true])
        // Another trace of the agent, no file yet: made with the first server.
        ->and(agentJson('.cursor/mcp.json')['mcpServers']['sentry'])->toBe(['url' => 'https://mcp.sentry.dev/mcp'])
        ->and(agentJson('.junie/mcp/mcp.json')['mcpServers'])->toHaveKeys(['sentry', 'pw']);

    $listed = collect(service(McpServerService::class)->servers())->keyBy('name');

    expect($listed['sentry']['agents'])->toBe(['claude', 'cursor', 'vscode', 'gemini', 'junie', 'opencode'])
        ->and($listed['sentry']['differs'])->toBeFalse()
        ->and($listed['pw']['kind'])->toBe('playwright');

    $this->console('partitura:mcp-remove', ['name' => 'sentry', '--agent' => ['opencode']])->assertSuccessful();
    expect(agentJson('opencode.json')['mcp'])->not->toHaveKey('sentry')
        ->and(agentJson('.mcp.json')['mcpServers'])->toHaveKey('sentry');

    $this->console('partitura:mcp-remove', ['name' => 'sentry'])->assertSuccessful();
    expect(agentJson('.mcp.json')['mcpServers'])->not->toHaveKey('sentry');

    $this->console('partitura:mcp-remove', ['name' => 'sentry'])->assertFailed();
});

it('adds Partitura itself with the console of the project, the one in a container included', function (): void {
    option('console', 'ddev exec php bin/console');

    $this->console('partitura:mcp-add', ['--preset' => 'partitura'])->assertSuccessful();

    expect(agentJson('.mcp.json')['mcpServers']['partitura'])->toBe(['command' => 'ddev', 'args' => ['exec', 'php', 'bin/console', 'partitura:mcp']])
        ->and(service(McpServerService::class)->servers()[0]['kind'])->toBe('partitura');
});

it('never rewrites a file that is not valid JSON, and refuses what is not a server', function (): void {
    agentFile('.mcp.json', '{ "mcpServers": { broken ');

    $this->console('partitura:mcp-add', ['--preset' => 'linear'])->assertFailed()->expectsOutputToContain('not valid JSON');
    expect((string) file_get_contents(project_path('.mcp.json')))->toBe('{ "mcpServers": { broken ');

    @unlink(project_path('.mcp.json'));

    $this->console('partitura:mcp-add', ['name' => 'bad name!', '--command' => 'npx'])->assertFailed();
    $this->console('partitura:mcp-add', ['name' => 'x', '--url' => 'ftp://nope'])->assertFailed();
    $this->console('partitura:mcp-add', ['name' => 'x'])->assertFailed();
    $this->console('partitura:mcp-add', ['--preset' => 'nope'])->assertFailed();
    $this->console('partitura:mcp-add', ['name' => 'x', '--command' => 'npx', '--agent' => ['emacs']])->assertFailed();

    // No agent set up yet: Claude Code's file is the one made.
    $this->console('partitura:mcp-add', ['--preset' => 'context7'])->assertSuccessful();
    expect(agentJson('.mcp.json')['mcpServers']['context7']['url'])->toBe('https://mcp.context7.com/mcp');
});

it('shows the MCP servers page, and lets an admin add, check, and remove servers', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    agentFile('.mcp.json', ['mcpServers' => ['linear' => ['type' => 'http', 'url' => 'https://mcp.linear.app/mcp']]]);

    $this->get('/partitura/mcp-servers')->assertOk()
        ->assertSee('MCP servers')
        ->assertSee('>MCP servers</a>', false)
        ->assertSee('Partitura over HTTP')
        ->assertSee('bin/console partitura:mcp')
        ->assertSee('https://mcp.linear.app/mcp')
        ->assertSee('Add Partitura to every agent');

    dashboardPost('/partitura/mcp-servers', ['preset' => 'partitura'])->assertRedirect('/partitura/mcp-servers')->assertSessionHas('partitura_success');
    dashboardPost('/partitura/mcp-servers', ['name' => 'docs', 'transport' => 'http', 'url' => 'https://mcp.example.test/mcp', 'headers' => 'Authorization: Bearer ${DOCS_TOKEN}', 'agents' => ['claude', 'cursor']])->assertSessionHas('partitura_success');

    expect(agentJson('.mcp.json')['mcpServers'])->toHaveKeys(['linear', 'partitura', 'docs'])
        ->and(agentJson('.mcp.json')['mcpServers']['docs']['headers'])->toBe(['Authorization' => 'Bearer ${DOCS_TOKEN}'])
        ->and(agentJson('.cursor/mcp.json')['mcpServers']['docs'])->toBe(['url' => 'https://mcp.example.test/mcp', 'headers' => ['Authorization' => 'Bearer ${DOCS_TOKEN}']]);

    FakeHttp::fake([
        'mcp.linear.app/*' => FakeHttp::response(['error' => 'unauthorized'], 401, ['WWW-Authenticate' => 'Bearer resource_metadata="x"']),
        'mcp.example.test/*' => FakeHttp::sequence()
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => McpProbe::PROTOCOL, 'serverInfo' => ['name' => 'Docs', 'version' => '1.2.0'], 'capabilities' => []]], 200, ['Mcp-Session-Id' => 'abc'])
            ->push('', 202)
            ->push("event: message\ndata: ".json_encode(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['tools' => [['name' => 'search'], ['name' => 'fetch']]]])."\n\n", 200, ['Content-Type' => 'text/event-stream']),
    ]);

    dashboardPost('/partitura/mcp-servers/linear/check')->assertRedirect('http://localhost/partitura/mcp-servers#server-linear');
    $this->get('/partitura/mcp-servers')->assertOk()->assertSee('asks for a sign-in');

    dashboardPost('/partitura/mcp-servers/docs/check');
    $this->get('/partitura/mcp-servers')->assertOk()->assertSee('Answers, with 2 tools.')->assertSee('search · fetch');

    // The reference is not resolved on the server: the header goes out only when it holds no reference.
    FakeHttp::assertSent(fn ($request) => $request->url() === 'https://mcp.example.test/mcp' && !$request->hasHeader('Authorization'));

    dashboardPost('/partitura/mcp-servers/docs/delete')->assertSessionHas('partitura_success');
    expect(agentJson('.cursor/mcp.json')['mcpServers'])->not->toHaveKey('docs');

    dashboardPost('/partitura/mcp-servers/nothing/delete')->assertNotFound();
    expect(file_get_contents(project_path('.partitura/auth-audit.log')))->toContain('"event":"mcp.added"')->toContain('"event":"mcp.removed"');
});

it('shows a developer the servers and keeps the changes for admins', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    dashboardUser('dev', role: 'dev');
    dashboardUser('ext', role: 'ext');
    sharedHost();

    signInDashboard('dev');
    $this->get('/partitura/mcp-servers')->assertOk()->assertSee('Only an admin adds or removes MCP servers')->assertDontSee('Add the server');
    dashboardPost('/partitura/mcp-servers', ['preset' => 'linear'])->assertForbidden();
    dashboardPost('/partitura/logout');

    signInDashboard('ext');
    $this->get('/partitura/mcp-servers')->assertForbidden();
});

it('serves the Partitura MCP server over HTTP behind the door of the API', function (): void {
    $initialize = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => McpProbe::PROTOCOL, 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]];

    // A developer's machine with no token: open, like the API.
    $this->postJson('/partitura/mcp', $initialize)->assertOk()->assertJsonPath('result.serverInfo.name', 'Partitura');

    // A page of another site cannot reach it.
    $this->postJson('/partitura/mcp', $initialize, ['Origin' => 'https://evil.example', 'Sec-Fetch-Site' => 'cross-site'])->assertForbidden();

    // Once a token exists, every call needs it.
    $token = service(DashboardAuthService::class)->issueApiToken('test');

    $this->postJson('/partitura/mcp', $initialize)->assertUnauthorized();
    $this->postJson('/partitura/mcp', $initialize, ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('result.serverInfo.name', 'Partitura');
    $this->postJson('/partitura/mcp', $initialize, ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

    expect(collect(mcpTools($token))->pluck('name')->all())->toContain('run-command');

    // On a shared host it is closed until a token exists.
    service(DashboardAuthService::class)->revokeApiToken();
    sharedHost();
    $this->postJson('/partitura/mcp', $initialize)->assertStatus(503);
});

it('tells the skills which MCP servers the agents have beside Partitura', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    agentFile('.mcp.json', ['mcpServers' => [
        'partitura' => ['command' => 'php', 'args' => ['bin/console', 'partitura:mcp']],
        'linear' => ['type' => 'http', 'url' => 'https://mcp.linear.app/mcp'],
    ]]);

    Console::call('partitura:context', ['skill' => 'feature']);
    $context = json_decode(Console::output(), true);

    expect($context['data']['mcp']['servers'] ?? null)->toBe(['linear' => 'http'])
        ->and($context['data']['mcp']['use'] ?? '')->toContain('through them');
});
