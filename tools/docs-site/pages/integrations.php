<?php

return [
    'path' => '/docs/integrations/',
    'title' => 'Integrations',
    'description' => 'Connect Partitura to GitHub, GitLab, Bitbucket, or Azure DevOps, Slack, Discord, or Telegram, Linear, Jira, Asana, Trello, ClickUp, or Monday, Backstage, and an external frontend repository.',
    'lead' => 'All optional, all off until you configure them. Credentials live in <code>.env.local</code>, or in the secrets vault of Symfony — never in <code>.partitura/</code> — and <code>.partitura/</code> stays the source of truth.',
    'og' => ['title' => 'Integrations', 'kicker' => 'Docs · Connect'],
    'body' => function () { ?>

<h2 id="forges-and-notifications">Forges and notifications</h2>
<p><code>github</code>, <code>gitlab</code>, <code>bitbucket</code>, and <code>azure</code> add pull and merge requests through <code>gh</code>, <code>glab</code>, the Bitbucket Cloud API, or <code>az</code> — with <code>git_mode</code> <code>GITFLOW_PUSH</code> for the pushes. <code>notifications</code> plus <code>notify_slack</code>, <code>notify_discord</code>, or <code>notify_telegram</code> fan out task, story, pull request, schedule, and ship events.</p>
<?= code('php bin/console partitura:settings-set --github=YES --git-mode=GITFLOW_PUSH
php bin/console partitura:github-status          # also gitlab-, bitbucket-, azure-status
php bin/console partitura:settings-set --notifications=YES --notify-slack=YES', 'bash') ?>
<?= code('PARTITURA_SLACK_WEBHOOK_URL=
PARTITURA_DISCORD_WEBHOOK_URL=
PARTITURA_TELEGRAM_BOT_TOKEN=
PARTITURA_TELEGRAM_CHAT_ID=', 'dotenv') ?>

<h2 id="project-trackers">Project trackers</h2>
<p>The rest of the organisation lives in Jira? Mirror the backlog there. The tracker is a window, not a second workflow: stories become issues titled <code>US-XXX — Title</code>, plan tasks become native subtasks, push is authoritative, and pull is a drift report that changes the backlog only with <code>--apply</code> — and never sets a story to DONE.</p>
<?= table(['Provider', 'Auth', 'Subtasks', 'Status maps to'], [
    ['Linear', 'Personal API key', 'Sub-issues', 'Workflow state'],
    ['Jira (Cloud)', 'Email + API token', 'Subtasks', 'Status, via a transition'],
    ['Asana', 'Personal access token', 'Subtasks', 'Section'],
    ['Trello', 'Key + token', 'Checklist items', 'List'],
    ['ClickUp', 'Personal token', 'Subtasks', 'List status'],
    ['Monday', 'API token', 'Subitems', 'Status column'],
]) ?>
<?= code('php bin/console partitura:tracker-status --ping   # provider, status map, credentials
php bin/console partitura:tracker-push --dry-run  # what would change
php bin/console partitura:tracker-push            # backlog → tracker
php bin/console partitura:tracker-pull            # tracker → drift report (read-only)', 'bash') ?>
<p>Set <code>PARTITURA_TRACKER_ENABLED=true</code>, <code>PARTITURA_TRACKER_PROVIDER</code>, and the credentials of the provider — or run <code>/mate-partitura-tracker</code>, which asks. Commit <code>.partitura/tracker.yaml</code>, or every machine creates duplicates.</p>

<h2 id="frontend-companion">Frontend companion</h2>
<p>When the frontend lives in its own repository — Angular, React or Next.js, Vue or Nuxt, Svelte or SvelteKit; one app or a monorepo shared with other products — <strong>Symfony stays the only cockpit</strong>. The PRD, the backlog, the plans, and every skill run in the backend workspace; the frontend repository is a linked write target.</p>
<?= code('php bin/console partitura:frontend-set --path=/absolute/path/to/frontend   # writes PARTITURA_FRONTEND_REPO_PATH to .env.local
php bin/console partitura:frontend-scan                                     # workspace, projects, rules, conventions, commands
php bin/console partitura:frontend-set --project=portal --project=admin     # this product\'s projects in a monorepo
php bin/console partitura:frontend-brief US-012                             # a handoff brief for the frontend team', 'bash') ?>
<ul>
  <li><strong>Workspaces</strong> — Nx, Angular CLI, pnpm / yarn / npm / bun workspaces with Turborepo or Lerna, Rush, or one app; each project with its type, targets, stack, and dependencies.</li>
  <li><strong>The frontend team’s rules win on code</strong> — <code>AGENTS.md</code>, <code>CLAUDE.md</code>, Cursor, Copilot, Windsurf, Junie, Kiro rules are read on purpose, because the editor never loads them from the Symfony workspace.</li>
  <li><strong>What the code already does</strong> — standalone components, signals, <code>&lt;script setup&gt;</code>, Svelte runes, test naming: measured, and recent files are the models for new ones.</li>
  <li><strong>Commits in the team’s style</strong>, the API client regenerated from the OpenAPI, never edited — or a <strong>handoff</strong> brief when the frontend team builds it themselves.</li>
</ul>
<p>Or run <code>/mate-partitura-frontend-companion</code>.</p>

<h2 id="backstage">Backstage</h2>
<p>Publish the project into a <a href="https://backstage.io">Backstage</a> developer portal — one way; the workspace stays the source of truth.</p>
<?= code('php bin/console partitura:backstage-export           # preview the bundle
php bin/console partitura:backstage-export --write   # catalog-info.yaml + mkdocs.yml + .partitura/techdocs/', 'bash') ?>
<p>Set at least <code>PARTITURA_BACKSTAGE_OWNER</code>. For a portal plugin, <code>GET /partitura/api/backstage</code> returns the entities and a delivery snapshot — call it through the Backstage backend proxy, so the token stays on the server. Or run <code>/mate-partitura-backstage</code>.</p>

<h2>Security scanners and error trackers</h2>
<p>Aikido, Hackly, the static scan, OSV.dev, and the production error trackers — Boogle, Sentry, Bugsnag, Datadog, Rollbar, Honeybadger, CloudWatch — are on <a href="/docs/security/">Security &amp; quality</a>.</p>

<h2>MCP servers</h2>
<p>Linear, GitHub, Sentry, Notion, Figma, Context7, and Playwright as MCP servers of every agent at once: <a href="/docs/mcp-cli-api/#mcp-servers-of-the-project">MCP, CLI &amp; API</a>.</p>
<?php },
];
