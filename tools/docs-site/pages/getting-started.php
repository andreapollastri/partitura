<?php

return [
    'path' => '/docs/getting-started/',
    'title' => 'Getting started',
    'description' => 'Install Partitura in a Symfony 6.4, 7, or 8 app with one command, connect the MCP server, and take your first story from an idea to reviewed code.',
    'lead' => 'Five minutes from <code>composer require</code> to a PRD you can read. You need a Symfony app, Composer, and an AI agent that reads skills.',
    'og' => ['title' => 'Getting started with Partitura', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<h2>What you need</h2>
<?= table(['', 'Version'], [
    ['PHP', '8.2 or later'],
    ['Symfony', '6.4 LTS, 7.3 and 7.4 LTS, or 8'],
    ['Symfony AI Mate', 'Installed with the package: it gives the skills and the instructions to your agents'],
    ['An AI agent', 'Claude Code, Codex, Cursor, Gemini CLI, VS Code with Copilot, OpenCode — any agent that reads <code>.agents/skills/</code> or <code>.claude/skills/</code>'],
]) ?>

<h2>Install</h2>
<p>Partitura is a development dependency of the app you are building:</p>
<?= code("composer require andreapollastri/partitura --dev\nphp bin/console partitura:install", 'bash') ?>
<p>That is all of it. <code>partitura:install</code>:</p>
<ul>
  <li>scaffolds the <code>.partitura/</code> workspace — settings, the folders for your briefs and brand, 15 design systems, the developer docs skeleton;</li>
  <li>writes <code>config/routes/partitura.yaml</code>, for the <code>dev</code> and <code>test</code> environments only: the dashboard is at <code>/partitura</code>;</li>
  <li>sets up the <strong>quality gate</strong> — <a href="https://phpstan.org">PHPStan</a> with its Symfony and Doctrine extensions, and <a href="https://cs.symfony.com">PHP-CS-Fixer</a> with the <code>@Symfony</code> rules — adding with Composer what the project has not got, and leaving a configuration of yours alone;</li>
  <li>has <a href="https://symfony.com/doc/current/ai/components/mate.html">Symfony AI Mate</a> install the skills in <code>.agents/skills/</code> and <code>.claude/skills/</code>, and the instructions in <code>AGENTS.md</code> and <code>CLAUDE.md</code>. Commit them, with <code>mate/</code>.</li>
</ul>
<?= callout('<p><strong>Without Symfony Flex?</strong> Register the bundle yourself before the second command, in <code>config/bundles.php</code>: <code>Partitura\\PartituraBundle::class =&gt; [\'dev\' =&gt; true, \'test\' =&gt; true]</code>.</p>') ?>
<p><code>php bin/console partitura:doctor --human</code> checks the whole install at any time, and says what to do when something is missing.</p>

<h3 id="an-application-closed-to-visitors">An application closed to visitors</h3>
<p>The dashboard has a sign-in of its own, so it asks nothing of your users table. When the access control of the application covers every address, its own sign-in would come first: leave <code>/partitura</code> out, <strong>before</strong> the main firewall. <code>partitura:doctor</code> tells you when it is needed.</p>
<?= code('security:
    firewalls:
        partitura:              # it has a door of its own
            pattern: ^/partitura
            security: false
        main:
            # …', 'yaml', 'config/packages/security.yaml') ?>

<h3>The MCP server</h3>
<p>The skills need no MCP server: they run console commands. For an agent that would rather ask through MCP, one command writes the <code>partitura</code> server into the file of every agent of the project:</p>
<?= code('php bin/console partitura:mcp-add --preset=partitura', 'bash') ?>
<p>Or by hand, in <code>.mcp.json</code> (Claude Code) or the file of your agent:</p>
<?= code('{
  "mcpServers": {
    "partitura": { "command": "php", "args": ["bin/console", "partitura:mcp"] }
  }
}', 'json', '.mcp.json') ?>

<h2 id="your-first-story">Your first story</h2>
<p>Open your agent in the project and say what you want to build. Every skill asks before it decides, writes through the console, and tells you what it wrote. The skills carry the prefix Mate gives them: <code>/mate-partitura-…</code>.</p>
<ol>
  <li><strong>Discover.</strong> <code>/mate-partitura-inception "class bookings for independent gyms"</code> — five short rounds: a setup card, the goal, the stack and the way it runs as proposals you accept or change, then a readback. The team proposes what it can infer and asks only what you alone know; the PRD lands in <code>.partitura/docs/PRD.md</code>, opening on its TL;DR.</li>
  <li><strong>Specify.</strong> <code>/mate-partitura-spec</code> — the backlog: stories in MoSCoW order, each opening on a TL;DR and a summary, then its rules, screens, diagrams, numbered criteria, and open questions.</li>
  <li><strong>Plan.</strong> <code>/mate-partitura-plan US-001</code> — tasks with hours and dependencies. The plan waits until the questions of the story are answered.</li>
  <li><strong>Build.</strong> <code>/mate-partitura-implement US-001</code> — a branch that already holds what the story builds on, one commit per task, tests named after the criterion they prove.</li>
  <li><strong>Prove and review.</strong> <code>php bin/console partitura:verify US-001</code> maps every test to its criterion; <code>/mate-partitura-review US-001</code> is your gate — approve it to <strong>DONE</strong>, or send it back with feedback.</li>
</ol>
<?= code('/mate-partitura-inception "class bookings for independent gyms"
/mate-partitura-spec
/mate-partitura-plan US-001
/mate-partitura-implement US-001
/mate-partitura-review US-001', 'text', 'Your agent') ?>
<p>Then the next story, the same way — or a whole batch with <code>/mate-partitura-autopilot US-002 US-003 US-004</code>, which asks every open question up front and runs without stopping.</p>

<h2>Open the dashboard</h2>
<p>Run your app and open <code>/partitura</code>. On your machine (<code>APP_ENV=dev</code>) it is open; on a shared host it asks for a user — create the first one from the shell:</p>
<?= code('php bin/console partitura:dashboard-user add andrea --role=admin', 'bash') ?>
<?= shot('board', 'The Board of the dashboard: sixteen stories of Fernway from TODO to DONE', ['caption' => 'The Board of Fernway, the demo app these docs are written on.']) ?>
<p>More: <a href="/docs/dashboard/">The dashboard</a> · <a href="/docs/access/">Sign-in, roles &amp; passkeys</a>.</p>

<h3 id="start-a-skill-from-the-page">Start a skill from the page</h3>
<p>On your machine the dashboard has a chat with the agent installed there — <em>Workspace → Agent</em>. It is the same Claude Code, Cursor, or Codex as in your terminal, on your own plan: type <kbd>/</kbd>, pick <code>mate-partitura-plan</code>, name the story, and answer on the page what the agent asks.</p>
<?= shot('agent-skills', 'The Agent page of the dashboard: a slash in the message lists the Partitura skills', ['url' => 'fernway.test/partitura/agent', 'caption' => 'A slash lists the skills of the project. <a href="/docs/agent/">The agent on the dashboard</a> has the whole turn.']) ?>

<h2>Which skill to start with</h2>
<?= table(['Your project', 'Type'], [
    ['A new idea — an app, a site, or a Symfony bundle', '<code>/mate-partitura-inception "your idea"</code>'],
    ['A Symfony app in production, built without Partitura', '<code>/mate-partitura-adopt</code>'],
    ['A legacy system you are rewriting in Symfony', '<code>/mate-partitura-inception</code> with a snapshot in <code>.partitura/legacy/</code>'],
    ['One more feature on a product that has a PRD', '<code>/mate-partitura-feature "…"</code>'],
    ['A bug', '<code>/mate-partitura-bug "…"</code>'],
]) ?>

<h2 id="an-existing-codebase">An existing codebase</h2>
<p><code>partitura:quality</code> asks PHP-CS-Fixer and PHPStan for a clean result before every task is done. On an app that was never formatted, or that has PHPStan errors today, that gate would stay red. Two settings make it fair — <code>/mate-partitura-adopt</code> proposes both:</p>
<?= code('php bin/console partitura:settings-set --quality-scope=CHANGED   # PHP-CS-Fixer reads only the files the branch changed
php bin/console partitura:quality --baseline                     # today\'s PHPStan errors stay out; new ones do not', 'bash') ?>
<p><code>CHANGED</code> measures a branch against the one it came from, committed and uncommitted files alike. PHPStan still reads the whole project — a change can break a caller it did not touch — and the baseline keeps the errors that were already there.</p>

<h2 id="symfony-versions">Symfony 6.4 to 8</h2>
<p>The same package runs on every supported Symfony. Doctrine, Messenger, Scheduler, Mailer, Twig, and Security are optional: the dashboard shows the pages of what your application uses, and says what is missing on the others. From Symfony 8.2 each component has a configuration key of its own (<code>messenger:</code>, no longer <code>framework.messenger</code>): both are read.</p>

<h2 id="local-environments">Local environments</h2>
<p>Partitura reads which environment runs it from the process itself, and tells the agent the command that reaches the application there. <code>partitura:doctor</code> says what it found.</p>
<?= table(['Environment', 'What the agent runs', 'File of the project'], [
    ['<a href="https://symfony.com/download">Symfony CLI</a> — open source, with the services of <code>compose.yaml</code>', '<code>symfony console</code>, which knows the ports Docker gave to the database and the mailer', '<code>.symfony.local.yaml</code>'],
    ['<a href="https://yerd.app">Yerd</a> — open source, no Docker', '<code>yerd exec php bin/console</code> when the project commits its file: a bare <code>php</code> is the default version of the machine, not the one of the site', '<code>.yerd.toml</code>'],
    ['<a href="https://lerd.sh">Lerd</a> — open source, rootless Podman', '<code>php bin/console</code>, which Lerd sends to its container', '<code>.lerd.yaml</code>'],
    ['<a href="https://ddev.com">DDEV</a> — open source, Docker', '<code>ddev exec php bin/console</code>', '<code>.ddev/config.yaml</code>'],
    ['<a href="https://lando.dev">Lando</a> — open source, Docker', '<code>lando php bin/console</code>', '<code>.lando.yml</code>'],
    ['<a href="https://github.com/dunglas/symfony-docker">Symfony Docker</a> — open source, FrankenPHP', '<code>docker compose exec php php bin/console</code>', '<code>frankenphp/Caddyfile</code>'],
    ['<a href="https://herd.laravel.com">Herd</a> · <a href="https://laravel.com/docs/valet">Valet</a>', '<code>php bin/console</code>', '<code>herd.yml</code> · <code>.valetrc</code>'],
]) ?>
<p>The PHP, the Node, and the databases those files name count as pins: <code>/mate-partitura-php-upgrade</code> and <code>/mate-partitura-db-upgrade</code> list them with the ones of Docker and CI. Yerd and Lerd have an MCP server of their own — sites, databases, captured mail, dumps — which goes to every agent of the project with <code>partitura:mcp-add --preset=yerd</code> or <code>--preset=lerd</code>.</p>

<h2 id="docker">Any other container</h2>
<p>When the console runs in a container, the agent on the host has to go through it. A setup that is not in the table names its command in <code>.env.local</code>, and every skill uses it:</p>
<?= code('PARTITURA_CONSOLE="docker compose exec app php bin/console"   # empty: found as above
PARTITURA_AGENT_PATHS=auto                                    # auto · relative · absolute', 'dotenv', '.env.local') ?>
<?= callout('<p>Docker publishes a port on every interface unless told otherwise, so a dashboard left open in <code>dev</code> is reachable from your whole network. Bind it to your machine: <code>127.0.0.1:80:80</code>.</p>', 'warn') ?>

<h2>Next</h2>
<?= cards([
    ['/docs/how-it-works/', 'How it works', 'The loop, the layers, the status of a story, and what lands in <code>.partitura/</code>.'],
    ['/docs/stories/', 'Stories you can see and prove', 'What a good story holds, and how it is proven.'],
]) ?>
<?php },
];
