<?php

return [
    'path' => '/docs/configuration/',
    'title' => 'Configuration',
    'description' => 'Every Partitura project setting — effort, backlog, git mode, testing, account, versions, sprints, hooks, scanners — how to change them, and the switches that live in .env.local.',
    'lead' => 'Two layers: the workflow of the project in <code>.partitura/config.yaml</code>, committed so the team shares one mode, and the switches of each machine in <code>.env.local</code>.',
    'og' => ['title' => 'Configuration', 'kicker' => 'Docs · Reference'],
    'body' => function () { ?>

<h2 id="change-a-setting">Change a setting</h2>
<p>Ask <code>/mate-partitura-settings</code>, which explains each option before you choose — or set it from the shell:</p>
<?= code('php bin/console partitura:settings-set --effort=ECO --testing=MINIMAL
php bin/console partitura:settings-set --release-mode=YES --sprints=YES --public-roadmap=YES
php bin/console partitura:config-show --only=settings', 'bash') ?>
<p>The <strong>Settings</strong> page of the dashboard shows every mode with its options explained, and the hooks of the project.</p>

<h2>Project settings</h2>
<?= table(['Group', 'Setting → default', 'Options'], [
    ['Process', '<code>effort</code> → <code>STANDARD</code>', '<code>ECO</code> · <code>MAX</code> — how much ceremony every skill spends'],
    ['', '<code>backlog</code> → <code>STANDARD</code>', '<code>LEAN</code> · <code>GRANULAR</code> — how fine the stories are cut'],
    ['', '<code>git_mode</code> → <code>GITFLOW</code>', '<code>NO_GITFLOW</code> · <code>GITFLOW_PUSH</code> — see <a href="/docs/releases/#git">Git</a>'],
    ['', '<code>testing</code> → <code>NORMAL</code>', '<code>MINIMAL</code> (no verification gate) · <code>BEST</code> (Playwright / E2E too)'],
    ['', '<code>quality_scope</code> → <code>ALL</code>', '<code>CHANGED</code> — PHP-CS-Fixer on the files the branch changed'],
    ['', '<code>auto_approve</code> → <code>NO</code>', '<code>YES</code> — implement approves for you'],
    ['Tracking', '<code>lucille</code> → <code>YES</code>', 'The ledger of time and tokens'],
    ['', '<code>decision_log</code> → <code>YES</code>', 'The decision journal and its regression guard'],
    ['', '<code>code_history</code> → <code>NO</code>', 'Files and lines per task'],
    ['', '<code>traceability_comments</code> → <code>YES</code>', 'PHPDoc naming the story and task of each method'],
    ['Discovery', '<code>prior_art</code> → <code>YES</code>', 'Search for existing solutions at inception, with consent'],
    ['Business', '<code>account</code> → <code>NONE</code>', '<code>FREELANCE</code> · <code>COMPANY</code> — unlock <a href="/docs/economics/">Economics</a>'],
    ['Delivery', '<code>release_mode</code> → <code>NO</code>', 'Semver <a href="/docs/releases/#versions">versions</a> and release branches'],
    ['', '<code>sprints</code> → <code>NO</code>', 'Two-week <a href="/docs/releases/#sprints">sprints</a>'],
    ['', '<code>public_roadmap</code> → <code>NO</code>', 'A secret public link to the <a href="/docs/releases/#the-roadmap">roadmap</a>'],
    ['', '<code>project_docs</code> → <code>NO</code>', 'A living handbook in <code>docs/handbook/</code>'],
    ['Automation', '<code>hooks</code> → <code>NO</code>', '<a href="/docs/customize/#workflow-hooks">Workflow hooks</a>'],
    ['Security', '<code>api_auth</code> → <code>NO</code>', 'The API token on a developer’s machine too'],
    ['', '<code>security_scan</code> → <code>NO</code>', 'The <a href="/docs/security/#the-static-scan">static scan</a> in review and ship'],
    ['', '<code>security_provider</code>', '<code>aikido</code> · <code>hackly</code> — <a href="/docs/security/#security-scanners">scanners</a>'],
    ['', '<code>errors</code> → <code>NO</code>, <code>errors_provider</code>', '<a href="/docs/security/#production-errors">Production errors</a>'],
    ['Integrations', '<code>github</code> · <code>gitlab</code> · <code>bitbucket</code> · <code>azure</code>', '<a href="/docs/integrations/#forges-and-notifications">Forges</a>'],
    ['', '<code>notifications</code> · <code>notify_slack</code> · <code>notify_discord</code> · <code>notify_telegram</code>', 'Chat notifications'],
]) ?>

<h2 id="the-env-file">The .env.local file</h2>
<p>What belongs to a machine — routes, credentials, paths — is a variable in <code>.env.local</code>, or a secret of the vault (<code>php bin/console secrets:set</code>). What the whole team shares and is not a setting of the workflow can go in <code>config/packages/partitura.yaml</code>:</p>
<?= code("partitura:
    database_viewer:
        per_page: 100
        masked_columns: ['*password*', '*secret*', '*token*', 'medical_*']
    log_viewer:
        per_page: 100", 'yaml', 'config/packages/partitura.yaml') ?>
<p>The YAML of the workspace wins for the workflow. The variables you may want:</p>
<?= table(['Variable', 'Effect'], [
    ['<code>PARTITURA_ENABLED=false</code>', 'Only the console commands: no pages, no API, no MCP server'],
    ['<code>PARTITURA_DASHBOARD_ROUTE=false</code>', 'No dashboard'],
    ['<code>PARTITURA_MOCKUPS_ROUTE=false</code>', 'No mockups at <code>/partitura/mockups</code>'],
    ['<code>PARTITURA_FORCE_IN_PROD=true</code>', 'Serve the dashboard, the mockups, and the API in production — passkey, or password and authenticator, for everyone'],
    ['<code>PARTITURA_MCP_HTTP=false</code>', 'No MCP server over HTTP'],
    ['<code>PARTITURA_PASSKEYS=false</code>', 'No passkeys'],
    ['<code>PARTITURA_CONSOLE</code>', 'The console of the project in a container: <code>docker compose exec app php bin/console</code>'],
    ['<code>PARTITURA_VERIFY_COMMAND</code>', 'The command that runs a story’s test group; <code>{php}</code>, <code>{phpunit}</code>, <code>{group}</code>, <code>{junit}</code> are filled in'],
    ['<code>PARTITURA_COMPOSER</code>', 'The Composer the updates call, by its full path, when the web server does not find <code>composer</code>'],
    ['<code>PARTITURA_AGENT</code>', 'The <a href="/docs/agent/">agent chat</a> of the dashboard (<a href="/docs/agent/#where-it-is-served">where it is served</a>). Empty: on a developer’s machine only. <code>true</code>: wherever the dashboard asks for a sign-in. <code>false</code>: nowhere. Never in production'],
    ['<code>PARTITURA_AGENT_DEFAULT</code>', 'The agent a first chat starts with: <code>claude</code> (the default), <code>cursor</code>, or <code>codex</code>'],
    ['<code>PARTITURA_AGENT_CLAUDE_BIN</code>, <code>…_CURSOR_BIN</code>, <code>…_CODEX_BIN</code>', 'The full path of a command line the web server does not find by itself — what <code>which claude</code> prints (<a href="/docs/agent/#before-you-start">where it looks first</a>)'],
    ['<code>PARTITURA_AGENT_IDLE_MINUTES</code>', 'Minutes a Claude Code process waits for the next message before it is let go (10); the chat then goes on from its session'],
    ['<code>PARTITURA_API_TOKEN</code>', 'An API token from the environment'],
    ['<code>PARTITURA_API_OPEN_HOSTS</code>', 'Hosts the tokenless API and MCP server also answer under on a developer’s machine — a tunnel, a cloud workspace: <code>*.example.dev,app.ngrok.dev</code>'],
    ['<code>PARTITURA_STORY_BRANCHES=false</code>', 'Git stays in your hands: <code>spec-start</code> and <code>spec-approve</code> open and merge no branch'],
]) ?>
<p>Every other variable is documented beside its key in <a href="<?= REPO ?>/blob/main/config/options.php"><code>config/options.php</code></a> of the bundle — the defaults every key of <code>partitura:</code> starts from — and the ones of the integrations in <code>.partitura/integrations.md</code> after install.</p>
<?php },
];
