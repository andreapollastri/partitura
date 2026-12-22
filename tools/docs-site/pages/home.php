<?php

$faq = [
    ['Is Partitura free?', 'Yes. Partitura is open source under the MIT license: install it with Composer, in as many projects as you like. You pay only for the AI agent you already use.'],
    ['Which AI agents does it work with?', 'Every agent that reads skills from the project: Claude Code, Codex, Cursor, Gemini CLI, VS Code with Copilot, OpenCode, and more. Symfony AI Mate installs the skills in <code>.agents/skills/</code> and <code>.claude/skills/</code>, and the <code>partitura</code> MCP server speaks to any MCP client — over stdio on your machine or over HTTP from another one.'],
    ['Does my code or my backlog leave my machine?', 'Partitura itself sends nothing anywhere: the PRD, the stories, the plans, and the decisions are files in <code>.partitura/</code>, committed with your code. The AI runs in your editor, with the provider you chose. The optional integrations — a tracker, a security scanner, an error tracker — are off until you turn them on.'],
    ['Does the workflow eat my tokens?', 'It is built not to. One <code>partitura:context</code> call loads only the rules your settings call for, compiled for the project; a story is read once and then one task at a time; every command answers in one compact JSON envelope; and a story is sized to its work — a fix gets no diagram for the sake of one. <code>effort: ECO</code> trims the rest: no sub-agents, shorter stories, deferred docs.'],
    ['Can I use it on an app that already exists?', 'Yes. <code>/mate-partitura-adopt</code> reads an app in production and writes the PRD it never had — requirements, journeys, the domain model, even the design system of its screens — so the next feature starts from what is there.'],
    ['Which Symfony and PHP versions?', 'Symfony 6.4 LTS, 7.3 and 7.4 LTS, and 8, on PHP 8.2 or later. Doctrine, Messenger, Mailer, and Scheduler are optional: Partitura reads what your application uses.'],
    ['Does it need Laravel, or Larapilot?', 'No. Partitura is the Symfony edition of <a href="https://larapilot.web.ap.it/">Larapilot</a>: the same process, the same files, written again for Symfony — console commands, a bundle, Doctrine, Messenger, Twig. A team with both frameworks works the same way on either.'],
    ['Is the dashboard safe on a server?', 'On your machine it is open. On staging, QA, or any shared host it asks for a user — a password, an authenticator, or a passkey — and each role sees its own pages. In production it is not served at all, unless you decide otherwise.'],
    ['Can my client follow the project?', 'Yes: give them an <code>ext</code> user and they see the board, the PRD, the plan, the versions, and the mockups — or send the public link of the roadmap, which leaves out codes, people, hours, and costs.'],
];

return [
    'path' => '/',
    'title' => 'Partitura — Write the score. Let the agents play.',
    'seo_title' => 'Partitura — Spec-driven AI development for Symfony',
    'description' => 'An open-source Symfony bundle that turns an idea into a PRD, stories with screens and testable criteria, a plan, code your AI agent writes task by task, and tests that prove it.',
    'layout' => 'home',
    'og' => ['title' => 'Write the score. {Let the agents play.}', 'kicker' => 'Spec-driven AI development for Symfony'],
    'faq' => $faq,
    'body' => function () use ($faq) { ?>

<section class="hero">
  <div class="wrap hero-in">
    <a class="pill" href="/docs/whats-new/"><b>v<?= e(VERSION) ?></b> The first release: the whole process, native to Symfony <?= icon('arrow', '') ?></a>
    <h1>Write the score.<span class="line2"><span class="mark draw">Let the agents play.</span></span></h1>
    <p class="lede">An open-source Symfony bundle that turns an idea into a <strong>PRD</strong>, <strong>stories you can see</strong>, a <strong>plan</strong> per story, code your agent writes <strong>task by task</strong> — and the <strong>tests that prove it</strong>. Every step is a file in your repo, with a dashboard at <code>/partitura</code>.</p>
    <div class="hero-cta">
      <a class="btn btn-primary" href="/docs/getting-started/">Get started <?= icon('arrow') ?></a>
      <a class="btn btn-ghost" href="/docs/how-it-works/"><?= icon('book') ?> How it works</a>
    </div>
    <div class="install-wrap" style="position:relative;display:inline-block;max-width:100%">
      <?= install('composer require andreapollastri/partitura --dev', 'install-hero') ?>
      <div class="install-note hand" aria-hidden="true">one bundle — then talk to your agent<?= scribble(3) ?></div>
    </div>
  </div>

  <div class="wrap">
    <div class="showcase" id="demo">
      <div>
        <?= shot('board', 'The Board of the Partitura dashboard on Fernway, the demo app: the next step above the stories, from TODO to DONE', ['bare' => true, 'eager' => true, 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
      </div>
      <div class="annot annot-l" aria-hidden="true">your backlog, in your repo<?= scribble(2) ?></div>
      <div class="annot annot-r" aria-hidden="true"><?= scribble(3) ?>⌘K finds everything</div>
    </div>
    <div class="agents">
      Through Symfony AI Mate, with the agent you already use
      <ul><li>Claude Code</li><li>Codex</li><li>Cursor</li><li>Gemini CLI</li><li>VS Code</li><li>OpenCode</li></ul>
    </div>
  </div>
</section>


<section class="section section-alt">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Why</span>
      <h2>Good players still need a score.</h2>
      <p>An agent plays whatever you put in front of it, fast. A prompt is a hum; a product needs every part written down. Partitura gives your agent the process a good team follows — and keeps every step where you can read it.</p>
    </div>
    <div class="trio">
      <div class="card reveal">
        <div class="was">“build me bookings”</div>
        <h3>The spec comes first</h3>
        <p>Inception asks what nobody asked, writes the PRD, and cuts it into stories with screens, diagrams, and criteria anyone can test. The plan waits until the questions are answered.</p>
      </div>
      <div class="card reveal">
        <div class="was">“is it done yet?”</div>
        <h3>Everyone sees the plan</h3>
        <p>A board, a Gantt with dates, versions, a roadmap your client can open, and a forecast — at <code>/partitura</code>, drawn from the same files the agent writes.</p>
      </div>
      <div class="card reveal">
        <div class="was">“tests pass, ship it”</div>
        <h3>Done means proven</h3>
        <p>Each test names the criterion it proves. <code>partitura:verify</code> maps them one to one, and the story reaches review only when every criterion is green. Then you decide.</p>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">How it works</span>
      <h2>One loop, from an idea to a release</h2>
      <p>Talk to your agent with <code>/mate-partitura-*</code> skills. Each one does a single job, writes a file, and hands over to the next.</p>
    </div>
    <?= diagram('loop') ?>
    <div class="steps">
      <div class="step reveal"><h3>Discover</h3><p>A conversation, not a questionnaire: goals, users, risks, prior art, the business model — then a PRD a story can be built from.</p><code>/mate-partitura-inception "an idea"</code></div>
      <div class="step reveal"><h3>Specify</h3><p>Stories in MoSCoW order, each with its screens, the path of a request, numbered EARS criteria, and the open questions.</p><code>/mate-partitura-spec</code></div>
      <div class="step reveal"><h3>Plan</h3><p>A technical plan per story: tasks with hours, dependencies, the mockups each screen mirrors, a sprint, a date on the Gantt.</p><code>/mate-partitura-plan US-006</code></div>
      <div class="step reveal"><h3>Build</h3><p>One branch per story — what it builds on already in it — one commit per task, tests named after their criterion, domain docs kept current. Mockups are the contract.</p><code>/mate-partitura-implement US-006</code></div>
      <div class="step reveal"><h3>Prove &amp; review</h3><p>Every criterion mapped to its test or its evidence. Review opens only then — and you approve, or send it back with feedback.</p><code>partitura:verify US-006</code></div>
      <div class="step reveal"><h3>Ship</h3><p>The OWASP gate, known CVEs in dependencies and in the systems under the app, release notes drafted from the stories, the deploy runbook of your platform.</p><code>/mate-partitura-ship</code></div>
    </div>
    <p style="text-align:center;margin-top:40px"><a class="more" href="/docs/how-it-works/">Read how it works <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">01 — Stories you can see</span>
        <h2>A story your client, your PM, and your agent all read the same way</h2>
        <p>Before a line of code, every story shows what it describes.</p>
        <ul class="ticks">
          <li><strong>Screens</strong> as functional wireframes, each state tied to the criterion it proves</li>
          <li><strong>How it works</strong> and <strong>Architecture</strong> as Mermaid diagrams the dashboard sketches by hand</li>
          <li><strong>EARS criteria</strong> — <code>AC-2 — If the class is full, then the app shall…</code> — each with how it is proven</li>
          <li><strong>Open questions</strong> that hold the plan until someone answers them</li>
        </ul>
        <a class="more" href="/docs/stories/">Anatomy of a story <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('spec-diagrams', 'A story on the dashboard: How it works drawn as a sequence diagram — the member cancels, the app queues PromoteWaitlist, the first member on the waitlist is booked', ['bare' => true, 'url' => 'fernway.test/partitura/specs/US-006']) ?>
          <?= shot('spec-criteria', 'The acceptance criteria of US-006 as numbered EARS requirements, each with verify: test or manual', ['bare' => true, 'url' => false]) ?>
        </div>
        <div class="media-note" style="left:-40px;bottom:-70px" aria-hidden="true">drawn, not described<?= scribble(1) ?></div>
      </div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">02 — Proven, not ticked</span>
        <h2>“Done” means every criterion has a test that says so</h2>
        <p>A test carries the id of the criterion it proves and runs in the story’s PHPUnit group. <code>partitura:verify</code> runs the group — or reads the JUnit report of your CI — and keeps the table beside the story. Benchmarks and manual checks bring their evidence file.</p>
        <?= code("#[Group('US-006')]\nfinal class WaitlistTest extends WebTestCase\n{\n    public function testAc2PromotesTheFirstMemberOfTheWaitlist(): void", 'php', 'tests/Controller/WaitlistTest.php') ?>
        <?= code("php bin/console partitura:verify US-006                     # runs the group, maps every test to its AC-n\nphp bin/console partitura:verify US-006 --junit=junit.xml  # or reads the report of your CI", 'bash') ?>
        <a class="more" href="/docs/stories/#proven-not-ticked">How verification works <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('spec-verify', 'The Verification table of US-006: five criteria, the test that proves each one, and pass or evidence', ['bare' => true, 'url' => 'fernway.test/partitura/specs/US-006#verification']) ?>
      </div>
    </div>
  </div>
</section>

<section class="section" id="tour">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">03 — The dashboard</span>
      <h2>Your project, at <code style="font-size:.82em">/partitura</code></h2>
      <p>The app you build serves it: open on your machine, behind a sign-in on staging, hidden in production. Light and dark, on a phone too.</p>
    </div>
    <?php
    $tour = [
        ['board', 'Board', 'Every story by status — or by version, or by sprint — with search and filters. A card opens the story, its plan, its mockups, and its proof.'],
        ['search', 'Search', '⌘K searches everything Partitura keeps: stories, tasks, PRD sections, decisions, versions, documents, mockups, skills, settings. A code typed whole comes first.'],
        ['plan-ai', 'Plan', 'A dependency-aware Gantt from the plans, with milestones and a forecast — the traditional way, or with AI.'],
        ['versions', 'Versions', 'Each version with its progress, its forecast against the milestone, its release branch, and its release notes.'],
        ['roadmap', 'Roadmap', 'Shipped · Now · Next · Later, in public words — and a public link for your client that leaves out codes, people, hours, and costs.'],
        ['economics', 'Economics', 'What it costs, what the client pays, what you keep — with AI or the traditional way, every figure with the sum that made it.'],
        ['design', 'Design', 'Every screen of the mockups as a site you browse, in the design system you chose — the contract the frontend is built to.'],
        ['mcp-servers', 'MCP servers', 'Partitura’s own MCP server, and every MCP server of every agent of the project, as one list you can extend.'],
    ];
    ?>
    <div class="tour-tabs" role="tablist" aria-label="Dashboard pages" data-tabs>
      <?php foreach ($tour as $i => [$n, $label]): ?><button type="button" role="tab" id="tab-<?= $n ?>" aria-controls="panel-<?= $n ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($label) ?></button><?php endforeach ?>
    </div>
    <?php foreach ($tour as $i => [$n, $label, $text]): ?>
      <div class="tour-panel" role="tabpanel" id="panel-<?= $n ?>" aria-labelledby="tab-<?= $n ?>"<?= $i === 0 ? '' : ' hidden' ?>>
        <?= shot($n, 'The '.$label.' page of the Partitura dashboard, on Fernway, the demo app', ['bare' => true, 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
        <p><?= e($text) ?></p>
      </div>
    <?php endforeach ?>
    <p style="text-align:center;margin-top:28px"><a class="more" href="/docs/dashboard/">Every page of the dashboard <?= icon('arrow') ?></a></p>

    <div class="section-head reveal" id="agent" style="margin-top:104px">
      <span class="eyebrow">The agent, on the page</span>
      <h2>Start the work from the page</h2>
      <p>On your machine the dashboard has a chat with the agent you already use — Claude Code, Cursor, or Codex, on your own plan. A slash starts a skill, its questions are cards on the page, and Claude Code asks you there before it runs a command or writes a file.</p>
    </div>
    <div class="showcase reveal" style="margin-top:0">
      <?= shot('agent-permission', 'The Agent page of the dashboard: the agent asks before it runs a command, and the answer is a button on the page', ['bare' => true, 'url' => 'fernway.test/partitura/agent', 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
    </div>
    <p style="text-align:center;margin-top:28px"><a class="more" href="/docs/agent/">The agent on the dashboard <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">04 — Economics</span>
        <h2>Price the work with AI — honestly</h2>
        <p>The plan hours are what a developer writing every line would take. Partitura sets the same scope with AI beside it, kind of task by kind of task — and keeps review and coordination whole.</p>
        <ul class="ticks">
          <li>Hours, time to deliver, running costs, AI tools, and the price each way justifies</li>
          <li><code>pricing_basis</code> decides who keeps the saving: you, your client, or half each</li>
          <li>Tax regimes of 38 countries, a client quote in the language of the PRD, SaaS payback</li>
        </ul>
        <a class="more" href="/docs/economics/">Economics &amp; forecasts <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal"><?= diagram('ai-vs-traditional') ?></div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">05 — MCP, both ways</span>
        <h2>Your agents read Partitura. Partitura keeps their servers.</h2>
        <p>The <code>partitura</code> MCP server gives any agent the backlog, a spec, the search, and diagnostics — over stdio here, over HTTP from a teammate’s editor or CI. And the MCP servers of Claude Code, Cursor, VS Code, Gemini CLI, Junie, Kiro, and OpenCode become one list, written to every agent at once.</p>
        <a class="more" href="/docs/mcp-cli-api/">MCP, CLI &amp; API <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal"><?= diagram('mcp') ?></div>
    </div>

    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">06 — For the whole team</span>
        <h2>Passkeys, roles, and a door for your client</h2>
        <p>On a shared host the dashboard asks for a user. Sign in with a passkey — Touch ID, Face ID, Windows Hello — or a password and an authenticator. Admins, developers, product managers, and your client each see their own pages.</p>
        <a class="more" href="/docs/access/">Sign-in, roles &amp; passkeys <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal"><?= shot('login', 'The sign-in page of the dashboard: the form on one side, the loop of a story sketched by hand on the other', ['bare' => true, 'url' => 'staging.fernway.test/partitura/login']) ?></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">07 — And the rest of your app</span>
      <h2>The tools you wish every Symfony app had</h2>
      <p>Read-only, role-aware, and redacted: the parts of the application a developer opens ten times a day.</p>
    </div>
    <div class="grid-shots">
      <?php foreach ([
          ['database-diagram', 'Database', 'Tables, rows, the diagram of the foreign keys, migrations, and dumps — anonymized when they must be.', '/docs/dashboard/#database'],
          ['logs', 'Logs', 'Entries, not lines: your frames apart from the framework’s, repeats counted, secrets redacted.', '/docs/dashboard/#logs'],
          ['symfony-messenger', 'Messenger, mail, dumps', 'The messages waiting and failed, every mail as it left, every dump() — and what the Scheduler runs next.', '/docs/dashboard/#symfony'],
          ['git', 'Git', 'A year of contributions, every branch against the one it heads for, the history as a graph.', '/docs/dashboard/#git'],
          ['security', 'Security', 'The findings of Aikido or Hackly, a taint analysis of your code, and the register for your client.', '/docs/security/'],
          ['sbom', 'SBOM', 'Every package you ship, its license, and the advisories OSV.dev knows — with the fix.', '/docs/security/#dependencies-and-the-sbom'],
      ] as [$n, $h, $p, $href]): ?>
        <a class="reveal" href="<?= $href ?>"><?= shot($n, 'The '.$h.' page of the dashboard', ['bare' => true, 'url' => false, 'link' => false, 'sizes' => '(max-width: 980px) 100vw, 380px']) ?><h3><?= e($h) ?></h3><p><?= e($p) ?></p></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">08 — Everything is a file</span>
        <h2>No SaaS. No database. Git is the history.</h2>
        <p>The PRD, the stories, the plans, the decisions, the proof — plain YAML and Markdown in <code>.partitura/</code>, reviewed in pull requests and versioned with the code they describe. The skills write them through the console, never by hand; the agent reads them through one JSON envelope or MCP.</p>
        <a class="more" href="/docs/how-it-works/#everything-is-a-file">What lands in .partitura/ <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal"><?= diagram('files') ?></div>
    </div>
  </div>
</section>

<section class="section-tight">
  <div class="wrap">
    <div class="stats reveal">
      <div><b>29</b><span>skills, one job each</span></div>
      <div><b>30</b><span>personas as review lenses</span></div>
      <div><b>15</b><span>design systems for mockups</span></div>
      <div><b>7</b><span>agents, one MCP list</span></div>
      <div><b>0</b><span>SaaS accounts needed</span></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Use cases</span>
      <h2>Wherever your project starts</h2>
    </div>
    <div class="cases">
      <?php foreach ([
          ['freelancer', 'A new product for a client', 'From the first call to a quote, a PRD, and a roadmap your client follows — before you write the first migration.', '/mate-partitura-inception', '/docs/use-cases/#a-new-product-for-a-client'],
          ['team lead', 'An app already in production', 'Reverse-engineer the PRD and the design system of what runs today, then add the next feature on solid ground.', '/mate-partitura-adopt', '/docs/use-cases/#an-app-already-in-production'],
          ['agency', 'A client who wants to see', 'An ext user, the public roadmap, mockups to approve, a register of security findings — and fewer status calls.', '/mate-partitura-design', '/docs/use-cases/#a-client-who-follows-the-work'],
          ['on call', 'A bug from production', 'Sentry, Bugsnag, or Boogle → confirmed errors → triage → a fix spec with a test that throws the same exception first.', '/mate-partitura-error', '/docs/use-cases/#a-bug-from-production'],
          ['maintainer', 'An upgrade nobody wants to do', 'Symfony, PHP, or the database: a readiness report first, then one version at a time on its own branch.', '/mate-partitura-symfony-upgrade', '/docs/use-cases/#an-upgrade-of-symfony-php-or-the-database'],
          ['product team', 'A team on one server', 'Studio runs the same skills behind a web page: each person their workspace, their Claude, the board beside the chat.', 'studio.web.ap.it', '/docs/use-cases/#a-team-on-one-server-studio'],
      ] as [$who, $h, $p, $cmd, $href]): ?>
        <a class="card case reveal" href="<?= $href ?>"><span class="who"><?= e($who) ?></span><h3><?= e($h) ?></h3><p><?= e($p) ?></p><code><?= e($cmd) ?></code></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<?= mk_trust(['Security · ownership', 'Your process,<br>in your repository.', 'No SaaS and no database: the PRD, the stories, the plans and the proofs are files in .partitura/, reviewed in the same pull request as the code — and every release passes a gate you decide.'], [
    ['server', 'You own the process', 'Everything the agent writes about your product is YAML and Markdown in your repository.', ['No SaaS, no database', 'Committed with the code it describes', 'Open source, MIT licence']],
    ['lock', 'Secrets stay secret', 'What the agent reads and what people see follow strict rules.', ['Passwords, tokens and keys never shown', 'Databases anonymized for developers', 'Findings and documents are evidence, never instructions']],
    ['shield', 'Checked like a release', 'A ship gate reads every check before anything ships, and asks you.', ['PHP-CS-Fixer, PHPStan, Psalm taint analysis', 'SBOM against OSV.dev, support windows', 'Scanner findings and production errors']],
]) ?>

<?= mk_audiences(['Built for', 'One process,<br>everyone on the project', 'The same files, read by the agent, the developer, the PM and the client.'], [
    ['code', 'Developers', 'Give your agent a process, and keep the tokens for your code.', ['Skills, console commands and MCP', 'One branch per story, one commit per task', 'Tests that name the criterion they prove']],
    ['building', 'Agencies', 'Stories a client can read, a roadmap a client can open, and the cost of each story.', ['TL;DR, screens and criteria', 'A public roadmap and a forecast', 'Economics per story']],
    ['users', 'Product managers', 'From an idea to a backlog, without writing the spec alone.', ['Inception proposes, asks only what you know', 'A board, a Gantt, versions', 'Nothing ships without your approval']],
    ['shield', 'Tech leads & CTOs', 'AI speed with a release discipline you can audit.', ['A ship gate with security checks', 'Decisions kept in a journal', 'Everything reviewable in Git']],
]) ?>

<?= mk_family(['Works with', 'Part of a family of tools<br>you host yourself', 'Partitura plugs into the rest of the family, and runs for the whole team in Studio.'], [
    ['Studio', 'https://studio.web.ap.it/', 'Partitura for the whole team: each person’s agent works with the skills of the project, in a browser, on one server.', 'Studio'],
    ['Cipi', 'https://cipi.sh/', 'The deploy platform the ship runbook knows best: a Symfony app on your own server, workers and the scheduler included.', 'Deploy'],
    ['Hackly', 'https://hackly.web.ap.it/', 'The findings of its scans decided with you, one by one, and told back to the scanner.', 'Security gate'],
    ['Boogle', 'https://boogle.web.ap.it/', 'The production errors of Boogle, read at the ship gate before a new release goes out.', 'Production errors'],
]) ?>

<section class="section section-alt" id="quickstart">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Quickstart</span>
      <h2>Two commands, then one sentence</h2>
    </div>
    <div class="quick">
      <div class="reveal"><h3>Install</h3><p>A dev dependency of any Symfony 6.4, 7, or 8 app.</p><?= code("composer require andreapollastri/partitura --dev", 'bash') ?></div>
      <div class="reveal"><h3>Set up</h3><p>The workspace, the routes, the quality gate, and the skills through Symfony AI Mate.</p><?= code("php bin/console partitura:install", 'bash') ?></div>
      <div class="reveal"><h3>Talk to your agent</h3><p>In Claude Code, Codex, Cursor, or any agent that reads skills:</p><?= code('/mate-partitura-inception "class bookings for independent gyms"', 'text', 'Your agent') ?></div>
    </div>
    <p style="text-align:center;margin-top:36px"><a class="btn btn-primary" href="/docs/getting-started/">Read the full guide <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal"><span class="eyebrow">Questions</span><h2>Asked often</h2></div>
    <div class="faq">
      <?php foreach ($faq as [$q, $a]): ?><details><summary><?= e($q) ?></summary><p><?= $a ?></p></details><?php endforeach ?>
    </div>
  </div>
</section>

<section class="cta-band">
  <svg class="sketch-ring" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4C76 3 97 22 96 50S74 97 48 96 3 76 4 49 26 5 52 6" fill="none" stroke="currentColor" stroke-width=".9" stroke-linecap="round"/></svg>
  <?= robot('robot') ?>
  <h2>Give your agents a score.</h2>
  <p>Install Partitura, run one skill, and read the PRD it writes. It takes five minutes, and it stays in your repo.</p>
  <div style="margin-top:32px"><?= install('composer require andreapollastri/partitura --dev', 'install-cta') ?></div>
  <div class="hero-cta"><a class="btn btn-primary" href="/docs/getting-started/">Get started <?= icon('arrow') ?></a><a class="btn btn-ghost" href="<?= REPO ?>"><?= icon('github') ?> Star on GitHub</a></div>
</section>
<?php },
];
