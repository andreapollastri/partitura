<?php

return [
    'path' => '/docs/whats-new/',
    'title' => 'What’s in 1.0',
    'nav' => 'What’s in 1.0',
    'description' => 'Partitura 1.0: the spec-driven process of Larapilot, written again for Symfony — a bundle, console commands, Symfony AI Mate, Doctrine, Messenger, and a dashboard at /partitura.',
    'lead' => 'The first release: the whole process — from an idea to a release — as a Symfony bundle, on the parts Symfony already has.',
    'og' => ['title' => 'Partitura 1.0', 'kicker' => 'Release'],
    'body' => function () { ?>

<h2 id="1-0-0">1.0.0 — native to Symfony</h2>
<p>Partitura is the Symfony edition of <a href="https://larapilot.web.ap.it/">Larapilot</a> 6.2. The process, the files, and the dashboard are the same; what they stand on is Symfony’s own:</p>
<?= table(['In Larapilot', 'In Partitura'], [
    ['A Laravel package, Artisan commands', 'A Symfony bundle, <code>php bin/console partitura:*</code>'],
    ['Laravel Boost gives the skills to the agents', '<a href="https://github.com/symfony/ai">Symfony AI Mate</a>, the official development assistant, does'],
    ['The MCP server of <code>laravel/mcp</code>', 'The official PHP SDK, <a href="https://github.com/modelcontextprotocol/php-sdk"><code>mcp/sdk</code></a>, over stdio and HTTP'],
    ['Pest, Pint, Larastan', 'PHPUnit, PHP-CS-Fixer, PHPStan with its Symfony and Doctrine extensions'],
    ['Checkpoint', 'A static scan: Psalm’s taint analysis, and checks on the configuration, the secrets, and the templates'],
    ['Eloquent migrations, seeders, factories', 'Doctrine migrations, fixtures, Foundry'],
    ['The queue, the schedule, the mail', 'Messenger by transport, Scheduler, Mailer'],
    ['Blade, Livewire, Filament, Flux in the mockups', 'Twig, Symfony UX, EasyAdmin, Sonata, the UX Toolkit'],
]) ?>

<h2>What you get</h2>
<ul>
  <li><strong>Twenty-nine skills</strong> — from inception to ship, with fifteen personas, for Claude Code, Codex, Cursor, Gemini CLI, VS Code, OpenCode. <a href="/docs/skills/">The skills</a>.</li>
  <li><strong>Stories you can see and prove</strong> — wireframes, diagrams, numbered criteria in EARS form, and a test behind each one: <code>partitura:verify</code> runs the PHPUnit group of a story and keeps the evidence. <a href="/docs/stories/">Stories</a>.</li>
  <li><strong>What comes next</strong> — <code>partitura:next</code> says where the work stands and the one thing to do, to you and to an agent that starts a session. <a href="/docs/mcp-cli-api/#next">The command</a>.</li>
  <li><strong>A dashboard your app serves</strong> — Board, Plan, Roadmap, Forecast, Economics, Security, the database, the logs, Messenger, mail, dumps, Git; and an <a href="/docs/agent/">agent to talk to</a>, on your own machine. <a href="/docs/dashboard/">The dashboard</a>.</li>
  <li><strong>Doors that follow the environment</strong> — open in <code>dev</code>, a sign-in with roles and passkeys on a shared host, not served in <code>prod</code>. <a href="/docs/access/">Sign-in</a>.</li>
  <li><strong>The local environment you have</strong> — Yerd, Lerd, DDEV, Lando, Docker, the Symfony CLI: the agent runs the console where the application runs. <a href="/docs/getting-started/#local-environments">Local environments</a>.</li>
  <li><strong>Upgrades with a report first</strong> — Symfony, PHP, the database. <a href="/docs/upgrading/#symfony-php-and-database">Upgrading</a>.</li>
</ul>

<h2>Coming from Larapilot</h2>
<p>There is nothing to convert: a project is a Laravel app or a Symfony app, and each has its edition. What you know holds — <code>/larapilot-plan US-001</code> is <code>/mate-partitura-plan US-001</code>, <code>.larapilot/</code> is <code>.partitura/</code>, <code>LARAPILOT_*</code> is <code>PARTITURA_*</code>. The prefix <code>mate-</code> is the one Symfony AI Mate gives to every skill it installs.</p>
<p>Every change of each release is in the <a href="<?= REPO ?>/blob/main/CHANGELOG.md">changelog</a>.</p>
<?php },
];
