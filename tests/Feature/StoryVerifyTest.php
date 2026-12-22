<?php

declare(strict_types=1);

use Partitura\Service\DecisionService;
use Partitura\Service\SpecService;
use Partitura\Service\ValidationService;
use Partitura\Service\VerifyService;
use Partitura\Support\StoryBody;
use Partitura\Tests\Support\Console;

function earsStoryBody(string $questions = ''): string
{
    $body = <<<'MD'
#### US-001: Sign in

**Epic:** EP-001 | **Priority:** HIGH | **Points:** 3 | **Status:** TODO
**Blocked by:** -

**TL;DR**
A guest signs in with email and password; a wrong password is refused and says so.

**User Story**
As a guest,
I want to sign in,
so that I see my dashboard.

**Demonstrates**
After implementing this spec, a guest signs in and lands on the dashboard.

**Screens**
```text
┌─ Sign in ──────────────┐
│ Email    [          ] │
│ [ Sign in ]            │
└────────────────────────┘
```

**How it works**
```mermaid
sequenceDiagram
    Guest->>App: POST /login
```

**Acceptance Criteria**
- [ ] **AC-1** — When a guest submits valid credentials, the app shall open the dashboard. `verify: test` `traces: FR-003, J-001`
- [ ] **AC-2** — If the password is wrong, then the app shall refuse the sign-in and keep the email. `verify: test`
- [ ] **AC-3** — The sign-in page shall answer in under 300 ms at p95. `verify: benchmark` `traces: NFR-002`
MD;

    return $questions === '' ? $body : $body."\n\n**Open questions**\n".$questions;
}

function evidenceFile(string $file, string $content, string $code = 'US-001'): void
{
    $directory = project_path(".partitura/docs/test-results/{$code}");

    if (!is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    file_put_contents("{$directory}/{$file}", $content);
}

it('never gives two criteria the same key when only some are numbered', function (): void {
    $body = "**Acceptance Criteria**\n- [ ] **AC-2** — When a guest signs in, the app shall open the dashboard.\n- [ ] The app shall log the attempt.\n- [ ] The app shall rate-limit the form.";

    expect(array_column(StoryBody::criteria($body), 'key'))->toBe(['AC-2', 'AC-3', 'AC-4']);
});

it('keeps a question open when its only arrow is part of what it asks', function (): void {
    $body = earsStoryBody("- [ ] **Q-1** — Does an order go PENDING → SHIPPED without a payment?\n- [ ] **Q-2** — Does it go PENDING → SHIPPED? → Only once paid");

    expect(array_column(StoryBody::questions($body), 'open', 'id'))->toBe(['Q-1' => true, 'Q-2' => false]);
});

it('reads numbered EARS criteria, open questions, and pictures from a story', function (): void {
    $body = earsStoryBody("- [ ] **Q-1** — Does a locked account get an email? (blocks AC-2 — PM)\n- Q-002 — Which captcha? → none for now\n- None");

    $criteria = StoryBody::criteria($body);

    expect(array_column($criteria, 'key'))->toBe(['AC-1', 'AC-2', 'AC-3'])
        ->and($criteria[0]['traces'])->toBe(['FR-003', 'J-001'])
        ->and($criteria[0]['text'])->toBe('When a guest submits valid credentials, the app shall open the dashboard.')
        ->and(array_column($criteria, 'pattern'))->toBe(['event', 'unwanted', 'ubiquitous'])
        ->and(array_column($criteria, 'verify'))->toBe(['test', 'test', 'benchmark'])
        ->and(StoryBody::hasPicture($body))->toBeTrue()
        ->and(StoryBody::hasPicture(validSpecBody()))->toBeFalse();

    expect(StoryBody::questions($body))->toBe([
        ['id' => 'Q-1', 'text' => 'Does a locked account get an email? (blocks AC-2 — PM)', 'open' => true],
        ['id' => 'Q-002', 'text' => 'Which captcha? → none for now', 'open' => false],
    ]);

    $answered = StoryBody::answer($body, 'q-1', "Yes,\n with a reset link");

    expect($answered)->toContain('- [x] **Q-1** — Does a locked account get an email? (blocks AC-2 — PM) — **Answer:** Yes, with a reset link')
        ->and(StoryBody::openQuestions($answered))->toBe([])
        // the criteria are untouched
        ->and(StoryBody::criteria($answered))->toBe($criteria);

    expect(fn () => StoryBody::answer($body, 'Q-9', 'x'))->toThrow(InvalidArgumentException::class);

    // An Italian story: the verb of the requirement is "deve".
    $italian = "**Criteri di Accettazione**\n- [ ] **AC-1** — Quando l'ospite invia credenziali valide, il sistema deve aprire la dashboard.";

    expect(StoryBody::criteria($italian)[0])->toMatchArray(['ears' => true, 'pattern' => 'event']);
});

it('warns about criteria without ids or EARS form and about a story with no picture', function (): void {
    $validation = service(ValidationService::class);

    $old = $validation->validateSpecPayload(specsPayload());
    $codes = array_column($old['findings'], 'code');

    // An older story still passes: these are warnings.
    expect($old['ok'])->toBeTrue()
        ->and($codes)->toContain('SPEC_AC_NO_ID', 'SPEC_AC_NOT_EARS', 'SPEC_NO_PICTURE', 'SPEC_NO_TLDR');

    $new = $validation->validateSpecPayload(specsPayload(['body' => earsStoryBody()]));

    expect($new['ok'])->toBeTrue()
        ->and($new['findings'])->toBe([]);

    $clash = str_replace('**AC-2**', '**AC-1**', earsStoryBody());
    $clash = str_replace('`verify: benchmark`', '`verify: vibes`', $clash);
    $broken = $validation->validateSpecPayload(specsPayload(['body' => $clash]));

    expect($broken['ok'])->toBeFalse()
        ->and(array_column($broken['findings'], 'code'))->toContain('SPEC_AC_DUPLICATE_ID', 'SPEC_AC_BAD_VERIFY');

    $questions = $validation->validateSpecPayload(specsPayload(['body' => earsStoryBody('- [ ] **Q-1** — Which captcha?')]));

    expect($questions['ok'])->toBeTrue()
        ->and(array_column($questions['findings'], 'code'))->toBe(['SPEC_OPEN_QUESTIONS']);
});

it('plans a story only once its open questions are answered', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody("- [ ] **Q-1** — Does a locked account get an email?\n- [ ] **Q-2** — Which captcha?")]);

    // spec-list says which stories wait on an answer.
    Console::call('partitura:spec-list');
    expect(json_decode(Console::output(), true)['data']['items'][0]['open_questions'])->toBe(2);

    $this->console('partitura:spec-plan', ['code' => 'US-001', '--file' => payloadFile(planPayload(), 'tmp-plan.yaml')])
        ->assertExitCode(4);

    expect(service(SpecService::class)->find('US-001')['status'])->toBe('TODO');

    expect(Console::call('partitura:spec-answer', ['code' => 'US-001', 'question' => 'Q-1', '--answer' => 'Yes, with a reset link', '--skill' => 'mate-partitura-spec']))->toBe(0);

    $answer = json_decode(Console::output(), true)['data'];

    expect($answer['open_questions'])->toBe(['Q-2'])
        ->and($answer['plannable'])->toBeFalse()
        ->and($answer['decision'])->not->toBeNull();

    // The answer is a decision of the journal, tied to the story.
    $decision = collect(service(DecisionService::class)->entries())->firstWhere('id', $answer['decision']);

    expect($decision)->toMatchArray(['topic' => 'us-001 q-1', 'value' => 'Yes, with a reset link', 'spec' => 'US-001', 'source' => 'askquestion']);

    $this->console('partitura:spec-answer', ['code' => 'US-001', 'question' => 'Q-1', '--answer' => 'again'])->assertExitCode(4);
    $this->console('partitura:spec-answer', ['code' => 'US-001', 'question' => 'Q-2'])->assertExitCode(2);
    $this->console('partitura:spec-answer', ['code' => 'US-001', 'question' => 'Q-2', '--answer' => 'None for now'])->assertSuccessful();

    planSpec();

    $show = service(SpecService::class)->show('US-001');

    expect($show['spec']['status'])->toBe('PLANNED')
        ->and($show['spec']['body'])->toContain('- [x] **Q-2** — Which captcha? — **Answer:** None for now')
        ->and($show['story']['open_questions'])->toBe([])
        ->and($show['story']['criteria'][0])->toBe(['key' => 'AC-1', 'verify' => 'test', 'traces' => ['FR-003', 'J-001']]);
});

it('plans around open questions only when forced', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody('- [ ] **Q-1** — Which captcha?')]);

    $this->console('partitura:spec-plan', ['code' => 'US-001', '--file' => payloadFile(planPayload(), 'tmp-plan.yaml'), '--force' => true])
        ->assertSuccessful();

    expect(service(SpecService::class)->find('US-001')['status'])->toBe('PLANNED');
});

it('proves each criterion from the JUnit report of the story group', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody()]);

    $junit = junitReport([
        'it AC-1 opens the dashboard for valid credentials' => 'passed',
        'it AC-2 refuses a wrong password' => 'failed',
        'it renders the form' => 'passed',
    ]);

    $this->console('partitura:verify', ['code' => 'US-001', '--junit' => $junit])->assertExitCode(4);

    $report = service(VerifyService::class)->last('US-001');
    $rows = collect($report['criteria'])->keyBy('key');

    expect($report['verified'])->toBeFalse()
        ->and($rows['AC-1']['result'])->toBe('pass')
        ->and($rows['AC-2']['result'])->toBe('fail')
        ->and($rows['AC-3']['result'])->toBe('missing')
        ->and($report['tests_without_criterion'])->toBe(['it renders the form'])
        ->and($report['counts'])->toMatchArray(['criteria' => 3, 'pass' => 1, 'fail' => 1, 'missing' => 1, 'tests' => 3, 'tests_failing' => 1])
        ->and(file_get_contents(project_path('.partitura/docs/test-results/US-001/verify.md')))
        ->toContain('| **AC-2** If the password is wrong, then the app shall refuse the sign-in and keep the email. | test | fail | it AC-2 refuses a wrong password — failed |');

    // The benchmark is proven by its evidence; AC-10 never stands for AC-1.
    evidenceFile('AC-3-p95.md', "# AC-3\n\np95 212 ms with 50 users (k6, 2026-12-01).\n");

    $junit = junitReport([
        'it AC-1 opens the dashboard for valid credentials' => 'passed',
        'it AC-2 refuses a wrong password' => 'passed',
        'it AC-10 is another story' => 'skipped',
    ]);

    expect(Console::call('partitura:verify', ['code' => 'US-001', '--junit' => $junit]))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['verified'])->toBeTrue()
        ->and($data['criteria'][0])->toBe(['key' => 'AC-1', 'verify' => 'test', 'result' => 'pass', 'tests' => ['it AC-1 opens the dashboard for valid credentials — passed']])
        ->and($data['criteria'][2])->toBe(['key' => 'AC-3', 'verify' => 'benchmark', 'result' => 'evidence', 'evidence' => '.partitura/docs/test-results/US-001/AC-3-p95.md']);

    // The spec page shows the table, and says when the criteria moved on since.
    $this->get('/partitura/specs/US-001')
        ->assertOk()
        ->assertSee('3 of 3 criteria proven')
        ->assertSee('verify-state--ok', false)
        ->assertSee('AC-3-p95.md');

    $spec = service(SpecService::class)->find('US-001');
    service(SpecService::class)->update('US-001', ['body' => str_replace('under 300 ms', 'under 200 ms', (string) $spec['body'])]);

    $this->get('/partitura/specs/US-001')->assertOk()->assertSee('criteria changed since');
});

it('takes evidence for a criterion whose test runs outside this suite, never over a test that ran', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody()]);
    evidenceFile('AC-3-p95.md', "# AC-3\n\np95 212 ms with 50 users.\n");

    // AC-2 is proven in the frontend repository: no test of this suite names it.
    $junit = junitReport(['it AC-1 opens the dashboard for valid credentials' => 'passed']);

    $this->console('partitura:verify', ['code' => 'US-001', '--junit' => $junit])
        ->expectsOutputToContain('outside this suite')
        ->assertExitCode(4);

    evidenceFile('AC-2.md', "# AC-2\n\n`pnpm vitest run login` in apps/web — 4 passed.\n");

    expect(Console::call('partitura:verify', ['code' => 'US-001', '--junit' => $junit]))->toBe(0);

    $rows = collect(json_decode(Console::output(), true)['data']['criteria'])->keyBy('key');

    expect($rows['AC-2'])->toMatchArray(['verify' => 'test', 'result' => 'evidence', 'evidence' => '.partitura/docs/test-results/US-001/AC-2.md'])
        ->and(service(VerifyService::class)->reviewBlocker('US-001'))->toBeNull();

    // A test of the suite that names the criterion and fails is not argued with.
    $junit = junitReport([
        'it AC-1 opens the dashboard for valid credentials' => 'passed',
        'it AC-2 refuses a wrong password' => 'failed',
    ]);

    $this->console('partitura:verify', ['code' => 'US-001', '--junit' => $junit])->assertExitCode(4);

    expect(collect(service(VerifyService::class)->last('US-001')['criteria'])->keyBy('key')['AC-2']['result'])->toBe('fail');
});

it('runs the tests of the story with the configured command', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody()]);

    $script = project_path('.partitura/tmp-fake-pest.php');
    file_put_contents($script, <<<'PHP'
<?php
// argv: --group=US-001 --log-junit=path
$junit = substr($argv[2], strlen('--log-junit='));
$group = substr($argv[1], strlen('--group='));
file_put_contents($junit, '<?xml version="1.0"?><testsuites><testsuite name="'.$group.'">'
    .'<testcase name="it AC-1 opens the dashboard" file="tests/Feature/LoginTest.php"/>'
    .'<testcase name="it AC-2 refuses a wrong password" file="tests/Feature/LoginTest.php"/>'
    .'</testsuite></testsuites>');
echo "Tests: 2 passed\n";
PHP);

    option('verify.command', escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' --group={group} --log-junit={junit}');
    evidenceFile('AC-3.md', 'p95 180 ms');

    $report = service(VerifyService::class)->verify('US-001');

    expect($report['verified'])->toBeTrue()
        ->and($report['run']['exit_code'])->toBe(0)
        ->and($report['run']['output_tail'])->toContain('Tests: 2 passed')
        ->and($report['junit'])->toBe('.partitura/docs/test-results/US-001/junit.xml');
});

it('sends a story with numbered criteria to review only once it is verified', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody()]);
    planSpec();
    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    completeTasks();

    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertExitCode(4);

    evidenceFile('AC-3.md', 'p95 180 ms');
    $this->console('partitura:verify', ['code' => 'US-001', '--junit' => junitReport([
        'it AC-1 opens the dashboard' => 'passed',
        'it AC-2 refuses a wrong password' => 'passed',
    ])])->assertSuccessful();

    // A criterion edited after the run asks for a new one.
    $spec = service(SpecService::class)->find('US-001');
    service(SpecService::class)->update('US-001', ['body' => str_replace('keep the email', 'keep the email and focus the password', (string) $spec['body'])]);

    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertExitCode(4);

    $this->console('partitura:verify', ['code' => 'US-001', '--junit' => junitReport([
        'it AC-1 opens the dashboard' => 'passed',
        'it AC-2 refuses a wrong password' => 'passed',
    ])])->assertSuccessful();

    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();
});

it('leaves the review gate to stories that number their criteria, and off under MINIMAL testing', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    // An older story: no ids, nothing to map a test to.
    addSpec();
    planSpec();
    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    completeTasks();
    $this->console('partitura:spec-review', ['code' => 'US-001'])->assertSuccessful();

    $this->console('partitura:settings-set', ['--testing' => 'MINIMAL'])->assertSuccessful();
    addSpec(['code' => 'US-002', 'body' => earsStoryBody()]);
    planSpec('US-002');
    $this->console('partitura:spec-start', ['code' => 'US-002'])->assertSuccessful();
    completeTasks('US-002');
    $this->console('partitura:spec-review', ['code' => 'US-002'])->assertSuccessful();
});

it('shows the open questions on the spec page and draws its diagrams', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec(['body' => earsStoryBody('- [ ] **Q-1** — Which captcha?')]);

    $this->get('/partitura/specs/US-001')
        ->assertOk()
        ->assertSee('1 open question — the story is planned once it is answered.')
        ->assertSee('partitura:spec-answer US-001 Q-1', false)
        ->assertSee('class="language-mermaid"', false)
        ->assertSee('cdn.jsdelivr.net/npm/mermaid@11', false);

    // A story with no diagram has nothing to draw: the script finds no block and loads nothing.
    addSpec(['code' => 'US-002']);
    $this->get('/partitura/specs/US-002')->assertOk()->assertDontSee('class="language-mermaid"', false);
});
