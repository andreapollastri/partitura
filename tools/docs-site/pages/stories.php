<?php

return [
    'path' => '/docs/stories/',
    'title' => 'Stories you can see and prove',
    'nav' => 'Stories you can see and prove',
    'description' => 'The PRD and the stories of Partitura: wireframes, Mermaid diagrams, numbered EARS acceptance criteria, open questions that hold the plan, partitura:verify, mockups and design systems.',
    'lead' => 'A story is read by a client, a PM, a developer, and an agent. Partitura writes it so each of them <em>sees</em> it before reading it — and so that “done” can be proven, not claimed.',
    'og' => ['title' => 'Stories you can see and prove', 'kicker' => 'Docs · Build'],
    'body' => function () { ?>

<h2 id="the-prd">The PRD</h2>
<p>Every story comes from the PRD in <code>.partitura/docs/PRD.md</code>, written by <code>/mate-partitura-inception</code> (or reverse-engineered from a running app by <code>/mate-partitura-adopt</code>). It is a contract a story can be cut from, not a pitch:</p>
<ul>
  <li><strong>User journeys</strong> (<code>J-001</code>) — one per way a persona gets value: the unit a story is cut from.</li>
  <li><strong>A domain model</strong> — entities, states, relations, and a glossary, before any feature.</li>
  <li><strong>Functional requirements</strong> (<code>FR-004</code>) — each with an actor, a MoSCoW priority, and <em>Done means</em> bullets.</li>
  <li><strong>Non-functional requirements</strong> (<code>NFR-001</code>) — each with a target and how it is verified.</li>
  <li><strong>Risks &amp; assumptions</strong> — the riskiest one, the kill condition, the open questions (<code>Q-003</code>) with an owner.</li>
</ul>
<p>Ids are permanent: never renumbered, never reused. A retired requirement keeps its heading with <code>Won’t</code>. Read it by the piece from the shell — <code>partitura:prd-show --ids=FR-004,J-001</code> — or on the dashboard, where it is searchable.</p>

<h2>The anatomy of a story</h2>
<?= diagram('story') ?>

<?= code('#### US-006: Waitlist with automatic promotion

**Epic:** EP-002 | **Priority:** HIGH | **Points:** 5 | **Status:** TODO
**Blocked by:** US-005
**Traces to:** J-002 · FR-006 (Must)

**TL;DR**
A member joins the waitlist of a full class and is booked, and told,
the moment a spot frees up.

**Summary**
Evening classes fill in minutes and members refresh the page hoping for
a cancellation. With a waitlist they queue once; a cancelled booking goes
to the first in line, who has two hours to confirm. Paid packs and the
late-cancellation fee are not part of it.

**User Story**
As a member,
I want to join the waitlist of a full class and be moved in automatically,
so that I do not have to refresh the page hoping for a spot.

**Demonstrates**
After implementing this spec, the 18:30 class is full; Aisha joins at
position 3; two members cancel; Aisha is booked and told by email.

**Business rules**
1. **BR-1** — One waitlist per class, first in, first promoted.
2. **BR-2** — A promoted member has 2 hours to confirm, then the next one is.

**Screens**
```text
┌─ Power Vinyasa · Wed 18:30 ──────────────┐
│ Full · 20/20                             │
│ You are 3rd on the waitlist      ← AC-1  │
│ [ Leave the waitlist ]                   │
└──────────────────────────────────────────┘
```

**How it works**
```mermaid
sequenceDiagram
    actor Member
    Member->>App: cancel booking
    App->>Messenger: dispatch PromoteWaitlist (AC-2)
```

**Acceptance Criteria**
- [ ] **AC-1** — When a member joins the waitlist of a full class, the app shall show their position in it. `verify: test` `traces: FR-006`
- [ ] **AC-2** — When a booking of a full class is cancelled, the app shall promote the first member of the waitlist in a message handled by a worker. `verify: test`
- [ ] **AC-5** — The promotion email shall read well on a phone, plain-text part included. `verify: manual`

**Open questions**
- [ ] **Q-1** — Does a promoted member pay a late-cancellation fee? (blocks AC-3 — Priya)', 'markdown', '.partitura/specs/US-006 · body') ?>

<h3>Three passes: TL;DR, summary, detail</h3>
<p>A story is read by a client, a PM, a developer, and an agent — so it is written in three passes. The <strong>TL;DR</strong> says it in ten seconds and leads the story’s page on the dashboard; the <strong>Summary</strong> gives the context in a minute, in plain language; then the detail: <strong>Scope</strong> (in and out), <strong>Business rules</strong> numbered <code>BR-n</code> and cited by the criteria, the <strong>Data</strong> it touches, the screens and the diagrams, the <strong>Edge cases</strong>, the criteria, and the <strong>Notes for the plan</strong> — what another story already brings, so nobody installs it twice. <code>partitura:spec-list --tldr</code> gives an agent the whole backlog in one line a story.</p>
<p><strong>A story is sized to its work.</strong> The header, the TL;DR, the summary, the user story, the scope, and the numbered criteria are always there; every other section is written only when it says something the criteria do not. A fix or a one-step back-end story is its TL;DR, its scope, and its criteria — no diagram for the sake of one — and under <code>effort: ECO</code> a story gets one picture at most. Detailed means precise, not long: it is what keeps a backlog of forty stories readable, and cheap to write and to read again.</p>

<h3>Screens</h3>
<p>Every story with a screen gets one functional wireframe per screen in a <code>```text</code> block: boxes drawn with <code>┌─┐│└┘</code>, inputs as <code>[ … ]</code>, buttons as <code>[ Label ]</code>, links as <code>→</code>, and the criterion a state proves marked <code>← AC-n</code>. It shows what is on the screen and what can be done there, not the look — that is the mockup’s job, and when <code>/mate-partitura-design</code> made one, the story links it instead. On the dashboard every screen of the story opens <strong>inside the story</strong>, in a frame you can switch to tablet or phone width, with <strong>Open externally</strong> for a tab of its own.</p>
<?= shot('spec-mockups', 'The mockup of US-006 inside the story, at tablet width, with Open externally', ['url' => 'fernway.test/partitura/specs/US-006#mockups']) ?>

<h3>How it works and Architecture</h3>
<p>A story with more than one actor or step gets <strong>How it works</strong>: a Mermaid <code>sequenceDiagram</code>, <code>flowchart</code>, or <code>stateDiagram-v2</code>. A story that adds a part of the system — a queue, a third-party API, a table — gets <strong>Architecture</strong>: a <code>flowchart LR</code> with the new parts marked <code>:::new</code>. The dashboard draws both on the story, the plan, and the PRD — <strong>by hand, like the drawings of this site</strong>: rough strokes on paper, handwriting, and the blue pencil on what the story adds, whatever colours the source gives it. So the skills draw for a whiteboard, not a spec sheet: one idea per diagram, four to ten nodes, labels of a few plain words, no styling of their own; a diagram that needs a legend is two diagrams.</p>
<?= shot('spec-diagrams', 'US-006 on the dashboard: the sequence diagram of a cancellation promoting the first member of the waitlist', ['url' => 'fernway.test/partitura/specs/US-006']) ?>

<h2>Acceptance criteria are EARS requirements</h2>
<p>Each criterion is one observable behaviour, numbered <code>AC-1</code>, <code>AC-2</code>… in order and never renumbered once the story is planned. It follows the <strong>EARS</strong> patterns, which a client, a tester, and an agent all read the same way:</p>
<?= table(['Pattern', 'Shape', 'Example'], [
    ['Event', 'When &lt;trigger&gt;, the app shall …', 'When a member books a class with a free spot, the app shall use one credit.'],
    ['Unwanted', 'If &lt;condition&gt;, then the app shall …', 'If the class is full, then the app shall refuse the booking and offer the waitlist.'],
    ['State', 'While &lt;state&gt;, the app shall …', 'While a class is cancelled, the app shall show it struck through.'],
    ['Option', 'Where &lt;feature&gt;, the app shall …', 'Where a member turned reminders off, the app shall send none.'],
    ['Ubiquitous', 'The app shall …', 'The timetable shall answer in under 400 ms at p95.'],
]) ?>
<p>Each one says how it is proven — <code>verify: test</code> (an automated test, the default), <code>verify: benchmark</code> (a measured number), or <code>verify: manual</code> (a person looks) — and, when the PRD has ids, what it keeps: <code>traces: FR-006</code>. In the language of the PRD the verb follows it: <em>il sistema deve</em>, <em>la app debe</em>, <em>l’application doit</em>.</p>
<?= shot('spec-criteria', 'The numbered EARS criteria of US-006 on the dashboard, with verify and traces', ['url' => 'fernway.test/partitura/specs/US-006']) ?>

<h2 id="open-questions">Open questions hold the plan</h2>
<p>A question nobody can answer from the PRD, the client materials, or the code goes under <strong>Open questions</strong> — never guessed into a criterion. <code>spec-plan</code> refuses a story with a question still open; the answer is recorded with one command, which ticks it, writes it beside the question, and journals it as a decision:</p>
<?= code('php bin/console partitura:spec-answer US-014 Q-1 --answer="Twilio — the studios already have accounts"', 'bash') ?>
<p><code>/mate-partitura-spec</code> asks every open question of its batch in one round before it finishes, and <code>/mate-partitura-autopilot</code> asks all of them before it starts — then runs without stopping.</p>

<h2 id="proven-not-ticked">Proven, not ticked</h2>
<?= diagram('verify') ?>
<p>A test that proves a criterion carries its id and runs in the story’s PHPUnit group:</p>
<?= code("#[Group('US-006')]
final class WaitlistTest extends WebTestCase
{
    public function testAc2PromotesTheFirstMemberOfTheWaitlist(): void
    {
        // …
    }
}", 'php', 'tests/Controller/WaitlistTest.php') ?>
<p><code>partitura:verify</code> runs that group, reads the JUnit report, maps every test to the criterion its name carries, and checks the evidence of each <code>benchmark</code> or <code>manual</code> criterion in <code>.partitura/docs/test-results/US-006/AC-n*.md</code>. A criterion whose test runs somewhere else — the frontend repository, a browser run — is proven the same way, by an evidence file that says the command, where it ran, and its result; a test of the suite that names the criterion always has the last word:</p>
<?= code('php bin/console partitura:verify US-006                       # runs the group
php bin/console partitura:verify US-006 --junit=build/junit.xml  # or reads the report of your CI', 'bash') ?>
<p>The table — criterion, tests, result — is kept beside the evidence (<code>verify.json</code>, <code>verify.md</code>), shown on the story in the dashboard, and read by <code>/mate-partitura-review</code>. <strong><code>spec-review</code> refuses a story whose criteria are not all proven</strong>, unless <code>testing</code> is <code>MINIMAL</code>. When the criteria change after a verification, the dashboard marks the table as stale.</p>
<?= shot('spec-verify', 'The Verification table of US-006: five criteria proven by four tests and one evidence file', ['url' => 'fernway.test/partitura/specs/US-006#verification']) ?>
<?= table(['Switch', 'Effect'], [
    ['<code>PARTITURA_VERIFY_COMMAND</code>', 'The command that runs a story’s group — <code>{php} {phpunit} --group={group} --log-junit={junit}</code> by default; <code>{php}</code> is the PHP that runs the console, <code>{phpunit}</code> is <code>bin/phpunit</code>, <code>vendor/bin/phpunit</code>, or Pest when the project has it'],
    ['<code>partitura:verify --timeout=1800</code>', 'A longer run than the 15 minutes it allows; <code>0</code> for no limit'],
    ['<code>PARTITURA_VERIFY_GATE=false</code>', 'Turns the review gate off on this machine'],
    ['<code>spec-review --force</code>', 'Moves one story to review anyway — your call, on the record'],
]) ?>
<h3 id="the-test-database">The test database</h3>
<p>The console has already read <code>.env</code> and <code>.env.local</code> when it starts the tests, and PHPUnit lets the variables it inherits win: without care, tests started from it would run on the database you work on. So <code>partitura:verify</code> starts them without the variables that came from those files — the same tests, on the same database as from your shell: <code>.env.test</code> and <code>phpunit.dist.xml</code> have the last word.</p>
<p>When they would reach the development database all the same — nothing names another one, and a test resets it — <code>verify</code> refuses before it starts, with the two ways out: a <code>DATABASE_URL</code> of its own in <code>.env.test</code> (or the <code>dbname_suffix</code> of the Doctrine recipe), or <code>--shared-database</code> when that database is yours to empty. <code>partitura:doctor</code> says it beforehand.</p>
<p><code>validate-spec</code> warns about a criterion with no id or not in EARS form, and about a story with no picture.</p>

<h2 id="changing-the-prd">Changing the PRD</h2>
<p>The PRD changes through three doors, and each one leaves a row in its revision history:</p>
<?= table(['The change is', 'Use', 'What it does'], [
    ['One new capability, or a shipped one that must now behave differently', '<code>/mate-partitura-feature</code>', 'A new <code>FR-</code>, or the FR edited in place'],
    ['A defect that shows a requirement was never written', '<code>/mate-partitura-bug</code>', 'A <em>Done means</em> bullet under the parent FR, or an NFR row'],
    ['Anything else — sharpen, re-scope, re-model, re-decide, upgrade', '<code>/mate-partitura-prd</code>', 'Shows before → after, then Apply · Revise · Cancel'],
]) ?>
<p>The backlog follows: <code>partitura:prd-impact --ids=FR-004</code> lists the stories that cite what changed and the action each needs — a TODO re-issued, a story in review sent back, a DONE one never reopened. Edited <code>PRD.md</code> by hand? <code>/mate-partitura-prd "I edited the PRD by hand"</code> reads the diff and adds what a hand edit skips.</p>

<h2 id="mockups-and-design-systems">Mockups and design systems</h2>
<p><code>/mate-partitura-design</code> draws static HTML mockups in a design system — one of the 15 packaged, one built for the client from an interview, or the system of an adopted app as it is. They are <strong>the contract of the frontend</strong>: every UI task of a plan names the screens it mirrors, implement opens them before the first line of Twig, a deviation is asked before it is coded, and a silent one is a High review finding.</p>
<?= table(['Kind', 'Systems'], [
    ['Symfony panels and kits', 'EasyAdmin 5, Sonata Admin 4, the shadcn kit of the Symfony UX Toolkit, shadcn/ui'],
    ['CSS frameworks', 'Bootstrap 5, AdminLTE 4, Tailwind CSS 4, Material Design 3'],
    ['Enterprise', 'Fluent 2'],
    ['Aesthetic', 'Nordic SaaS (the default), Modern, Bold California, Berlin, New York, Zen'],
]) ?>
<?= shot('design', 'The Design page: every screen of the Fernway mockups as a card', ['url' => 'fernway.test/partitura/design']) ?>
<p>Every system has the same shape: a README mapping it to real code, the components, the sources it was checked against, one <code>tokens.css</code>, and static screens in light and dark that render offline. Pick several and each becomes a style of the same screens; <strong>Use this style</strong> keeps one.</p>
<?php },
];
