<?php

declare(strict_types=1);

use Partitura\Mcp\RunCommandTool;
use Partitura\Mcp\SearchTool;
use Partitura\Service\PrdService;
use Partitura\Service\SearchService;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\McpCall;

function searchProject(): void
{
    test()->console('partitura:install')->assertSuccessful();

    addSpec([
        'code' => 'US-001',
        'title' => 'Prenotazione di un posto barca',
        'body' => validSpecBody()."\n\nThe guest pays a deposit through Stripe Checkout.",
    ]);
    addSpec(['code' => 'US-002', 'title' => 'Season calendar', 'body' => validSpecBody()]);
    planSpec('US-002');

    service(PrdService::class)->write("# Harbor\n\n## Vision\nSmall marinas rent berths online.\n\n## Functional Requirements\n\n### FR-004 — Export the season\nThe harbor master exports the season as CSV.\n");

    test()->console('partitura:decision-log', [
        '--topic' => 'payment provider',
        '--value' => 'Stripe',
        '--source' => 'askquestion',
        '--skill' => 'mate-partitura-spec',
        '--spec' => 'US-001',
    ])->assertSuccessful();

    $docs = project_path('.partitura/docs/devs');

    if (!is_dir($docs)) {
        mkdir($docs, 0755, true);
    }

    file_put_contents($docs.'/bookings.md', "# Bookings\n\nA booking holds a berth. Payments go through the Stripe webhook.\n");
}

/**
 * @return array<string, array<string, mixed>>
 */
function searchGroups(string $query, ?array $only = null): array
{
    $results = service(SearchService::class)->search($query, null, 10, $only);

    return collect($results['groups'])->keyBy('key')->all();
}

it('finds everything Partitura keeps, and puts a code typed whole first', function (): void {
    searchProject();

    $stripe = searchGroups('stripe');

    expect(array_keys($stripe))->toEqualCanonicalizing(['stories', 'decisions', 'documents'])
        ->and($stripe['stories']['results'][0]['title'])->toBe('US-001 — Prenotazione di un posto barca')
        ->and($stripe['stories']['results'][0]['url'])->toEndWith('/partitura/specs/US-001')
        ->and($stripe['decisions']['results'][0]['title'])->toBe('payment provider: Stripe')
        ->and($stripe['decisions']['results'][0]['url'])->toMatch('#/partitura/specs/US-001\#decision-.+#')
        ->and($stripe['documents']['results'][0]['title'])->toBe('Bookings')
        ->and($stripe['documents']['results'][0]['url'])->toEndWith('/partitura/documents/docs/devs/bookings.md?q=stripe')
        ->and($stripe['documents']['results'][0]['snippet_html'])->toContain('<mark>Stripe</mark>');

    // A task by its id, and the section of the PRD a requirement heads.
    $task = service(SearchService::class)->search('TASK-02');

    expect($task['groups'][0]['key'])->toBe('tasks')
        ->and($task['groups'][0]['results'][0]['title'])->toBe('TASK-02 — Write tests')
        ->and($task['groups'][0]['results'][0]['url'])->toEndWith('/partitura/specs/US-002#TASK-02');

    $requirement = service(SearchService::class)->search('fr-004');

    expect($requirement['groups'][0]['results'][0]['title'])->toBe('FR-004 — Export the season')
        ->and($requirement['groups'][0]['results'][0]['url'])->toEndWith('/partitura/prd#fr-004-export-the-season');

    // A code typed whole beats a word found in many places.
    $story = service(SearchService::class)->search('US-002');

    expect($story['groups'][0]['key'])->toBe('stories')
        ->and($story['groups'][0]['results'][0]['title'])->toBe('US-002 — Season calendar');

    // Every word must be found, in any case, accents or not.
    expect(searchGroups('PRENOTAZIONE barca'))->toHaveKey('stories')
        ->and(searchGroups('prenotazione calendar'))->toBe([])
        ->and(searchGroups('s'))->toBe([]);

    // A setting by its key, written with spaces.
    expect(service(SearchService::class)->search('release mode')['groups'][0])
        ->toMatchArray(['key' => 'settings'])
        ->and(searchGroups('release mode')['settings']['results'][0]['url'])->toEndWith('/partitura/settings#setting-release_mode');
});

it('searches from the CLI, one group at a time if asked', function (): void {
    searchProject();

    expect(Console::call('partitura:search', ['query' => ['stripe'], '--in' => 'documents']))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['total'])->toBe(1)
        ->and($data['groups'][0])->toMatchArray(['group' => 'documents', 'total' => 1])
        ->and($data['groups'][0]['results'][0])->toMatchArray(['title' => 'Bookings', 'where' => '.partitura/docs/devs/bookings.md']);

    $this->console('partitura:search', ['query' => ['stripe'], '--in' => 'everything'])->assertExitCode(2);
    $this->console('partitura:search', ['query' => ['x']])->assertExitCode(2);
});

it('lets an agent search through MCP, read-only', function (): void {
    searchProject();

    McpCall::tool(SearchTool::class, ['query' => 'stripe webhook', 'in' => 'documents'])
        ->assertHasNoErrors()
        ->assertSee('Bookings')
        // The JSON of laravel/mcp 0.5 (Laravel 10) escapes the slashes of the path: look for the file.
        ->assertSee('bookings.md')
        ->assertDontSee('Prenotazione');

    McpCall::tool(SearchTool::class, ['query' => 'x'])->assertHasErrors();

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:search', 'parameters' => ['query' => 'season calendar', '--in' => 'stories']])
        ->assertHasNoErrors()
        ->assertSee('Season calendar');
});

it('escapes what it shows and marks the words of the search', function (): void {
    $search = service(SearchService::class);

    expect($search->highlight('<script>alert(1)</script> Stripe & co', ['stripe']))
        ->toBe('&lt;script&gt;alert(1)&lt;/script&gt; <mark>Stripe</mark> &amp; co')
        // A word typed without its accent marks the letters it stands for.
        ->and($search->highlight('Città e perché', ['citta', 'perche']))->toBe('<mark>Città</mark> e <mark>perché</mark>');
});

it('searches from the top bar of the dashboard, as JSON for the command menu and as a page', function (): void {
    searchProject();

    $this->get('/partitura')
        ->assertOk()
        ->assertSee('Search Partitura…')
        ->assertSee('data-search-url="http://localhost/partitura/search.json"', false)
        ->assertSee('data-cmdk-remote', false);

    $this->getJson('/partitura/search.json?q=stripe')
        ->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonPath('url', 'http://localhost/partitura/search?q=stripe')
        ->assertJsonPath('groups.0.key', 'stories')
        ->assertJsonPath('groups.0.results.0.url', 'http://localhost/partitura/specs/US-001')
        ->assertJsonPath('groups.0.results.0.snippet_html', fn (string $html): bool => str_contains($html, '<mark>Stripe</mark>'));

    $this->getJson('/partitura/search.json?q=a')->assertOk()->assertJsonPath('total', 0);

    $this->get('/partitura/search?q=stripe')
        ->assertOk()
        ->assertSee('US-001 — Prenotazione di un posto barca')
        ->assertSee('<mark>Stripe</mark>', false)
        ->assertSee('Decisions');

    $this->get('/partitura/search?q=stripe&in=documents')
        ->assertOk()
        ->assertSee('Bookings')
        ->assertDontSee('Prenotazione di un posto barca');

    $this->get('/partitura/search?q=nothing+like+this')->assertOk()->assertSee('Nothing in Partitura matches');

    // The places a result opens on carry their anchor.
    $this->get('/partitura/specs/US-002')->assertOk()->assertSee('id="TASK-02"', false)->assertSee('id="plan"', false);
    $this->get('/partitura/specs/US-001')->assertOk()->assertSee('id="decision-', false);
    $this->get('/partitura/settings')->assertOk()->assertSee('id="setting-release_mode"', false);
});

it('opens a document it found, and nothing outside docs and research', function (): void {
    searchProject();

    $this->get('/partitura/documents/docs/devs/bookings.md?q=stripe')
        ->assertOk()
        ->assertSee('<h2>Bookings</h2>', false)
        ->assertSee('Payments go through the Stripe webhook.')
        ->assertSee('.partitura/docs/devs/bookings.md')
        ->assertSee('Back to the results');

    file_put_contents(project_path('.partitura/secret.md'), 'not for the reader');

    $this->get('/partitura/documents/docs/../secret.md')->assertNotFound();
    $this->get('/partitura/documents/docs/devs/missing.md')->assertNotFound();
    $this->get('/partitura/documents/config.yaml')->assertNotFound();
    $this->get('/partitura/documents/docs/devs/bookings.php')->assertNotFound();
});

it('leaves out what the role does not see', function (): void {
    searchProject();
    dashboardUser('andrea');
    dashboardUser('client', role: 'ext');
    sharedHost();
    signInDashboard('client')->assertRedirect();

    $json = $this->getJson('/partitura/search.json?q=stripe')->assertOk()->json();

    // A stakeholder reads the stories and the decisions on them, not the team's documents.
    expect(array_column($json['groups'], 'key'))->toEqualCanonicalizing(['stories', 'decisions']);

    expect(array_column($this->getJson('/partitura/search.json?q=release+mode')->json('groups'), 'key'))->toBe([]);

    $this->get('/partitura/documents/docs/devs/bookings.md')->assertForbidden();
});

it('quotes the prose of a story, not the source of its diagrams', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec([
        'code' => 'US-001',
        'title' => 'Waitlist',
        'body' => validSpecBody()."\n**How it works**\n```mermaid\nsequenceDiagram\n    actor Member\n    Member->>App: cancel booking\n```\n\n**Screens**\n```text\n┌─ Class ─────┐\n│ Full · 20/20 │\n└─────────────┘\n```\n\nA cancelled booking promotes the first member.\n",
    ]);

    $result = service(SearchService::class)->search('booking')['groups'][0]['results'][0];

    expect($result['snippet'])->toContain('A cancelled booking promotes')
        ->not->toContain('sequenceDiagram')
        ->and(service(SearchService::class)->search('sequenceDiagram')['total'])->toBe(1);
});
