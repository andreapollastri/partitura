<?php

return [
    'path' => '/docs/mcp-cli-api/',
    'title' => 'MCP, CLI & API',
    'description' => 'The partitura MCP server over stdio and HTTP and its read-only tools, the MCP servers of every agent as one list, the partitura:* console commands and their JSON envelope, and the read-only JSON API.',
    'lead' => 'Three ways in, all of them safe by default: an MCP server for agents, console commands for skills and scripts, and a read-only API for everything else.',
    'og' => ['title' => 'MCP, CLI & API', 'kicker' => 'Docs · Connect'],
    'body' => function () { ?>

<?= diagram('mcp') ?>

<h2>The partitura MCP server</h2>
<p>Any agent reads Partitura mid-conversation through its MCP server — over <strong>stdio</strong> on this machine, and over <strong>Streamable HTTP</strong> at <code>/partitura/mcp</code> for agents elsewhere: a teammate’s editor, Studio, a CI runner.</p>
<?= table(['Tool', 'What it answers'], [
    ['<code>next-step</code>', 'Where the work stands and what comes next: the story, its task, the command that goes on'],
    ['<code>backlog-list</code>', 'The backlog, by status, or only what is open'],
    ['<code>spec-show</code>', 'One story with its plan and tasks'],
    ['<code>search</code>', 'Everything Partitura keeps, by words or a code; <code>in</code> narrows to one kind'],
    ['<code>diagnostics</code>', 'The health of the app and a log tail, secrets redacted'],
    ['<code>run-command</code>', 'The read and validate commands of Partitura — and nothing that writes'],
]) ?>
<p>All six are annotated read-only. <code>run-command</code> checks the parameters too: an option that writes a file — <code>quality --fix</code>, <code>sbom --write</code>, <code>release-notes --write</code> — is refused before the command runs, and the commands that decide or push (<code>security-link</code>, <code>errors-resolve</code>…) are not allowed at all.</p>
<?= code('php bin/console partitura:mcp                      # stdio, for the agents of this machine

claude mcp add --transport http partitura https://staging.example.com/partitura/mcp \
  --header "Authorization: Bearer ${PARTITURA_API_TOKEN}"', 'bash') ?>
<p>The HTTP server stands behind the door of the API: the API token as a bearer token wherever one exists; open on a developer’s machine while none does — to a request that names the machine (<code>localhost</code>, an address, a <code>.test</code> domain, the host of <code>DEFAULT_URI</code>), so to no page of another site and to no domain pointed at <code>127.0.0.1</code>; closed on a shared host until a token is made; hidden in production. Behind a tunnel or in a cloud workspace, make a token, or list the host in <code>PARTITURA_API_OPEN_HOSTS</code>. A <code>--file</code> read through MCP is a YAML, JSON, or Markdown file of the project, never an environment or a credentials file. <code>PARTITURA_MCP_HTTP=false</code> turns it off.</p>

<h2 id="mcp-servers-of-the-project">The MCP servers of the project</h2>
<p>Every coding agent keeps its MCP servers in its own file, in its own shape. Partitura reads them all as one list — and writes a server to all of them at once:</p>
<?= table(['Agent', 'File'], [
    ['Claude Code', '<code>.mcp.json</code>'],
    ['Cursor', '<code>.cursor/mcp.json</code>'],
    ['VS Code (Copilot)', '<code>.vscode/mcp.json</code>'],
    ['Gemini CLI', '<code>.gemini/settings.json</code>'],
    ['Junie', '<code>.junie/mcp/mcp.json</code>'],
    ['Kiro', '<code>.kiro/settings/mcp.json</code>'],
    ['OpenCode', '<code>opencode.json</code>'],
]) ?>
<?= code('php bin/console partitura:mcp-list                    # every server, the agents that have it, secrets masked
php bin/console partitura:mcp-list --check            # and whether each remote one answers, with its tools
php bin/console partitura:mcp-add --preset=linear     # linear · github · sentry · notion · figma · context7 · playwright · yerd · lerd
php bin/console partitura:mcp-add docs --url=https://mcp.example.com/mcp --header=\'Authorization: Bearer ${DOCS_TOKEN}\'
php bin/console partitura:mcp-remove docs', 'bash') ?>
<ul>
  <li><strong>Secrets</strong> — these files are committed: write a reference to a variable (<code>${GITHUB_TOKEN}</code>), never the value. The list masks every value that is not a reference.</li>
  <li><strong>Who</strong> — the MCP servers page is for admins and developers; only an admin adds, removes, or checks. Every change is a line of the audit trail.</li>
  <li><strong>The skills know</strong> — <code>partitura:context</code> lists the servers the agents have, so a skill reads the tracker or the error tracker through them when their tools are loaded.</li>
</ul>

<h2 id="the-cli">The CLI</h2>
<p>Skills call the commands for you; run them by hand for scripts, CI, or curiosity. Every command prints one JSON envelope:</p>
<?= code('{ "schema": "partitura/v1", "kind": "spec_list", "data": { "items": [ … ], "summary": { … } } }

{ "schema": "partitura/v1", "kind": "error",
  "error": { "code": "E_PRECONDITION", "message": "…", "hint": "…" } }', 'json', 'stdout') ?>
<?= table(['Error code', 'Exit', 'Typical cause'], [
    ['<code>E_INVALID_INPUT</code>', '2', 'A bad flag value or payload'],
    ['<code>E_CONNECTOR</code>', '3', 'A forge, tracker, or scanner out of reach'],
    ['<code>E_PRECONDITION</code>', '4', 'A step the workflow does not allow yet'],
    ['<code>E_NOT_FOUND</code>', '4', 'No such story, task, or version'],
]) ?>
<?= table(['Area', 'Commands (all <code>partitura:</code>)'], [
    ['Setup & health', '<code>install</code> · <code>update</code> · <code>self-update</code> · <code>doctor --human</code> · <code>claude-setup</code> · <code>context {skill}</code> · <code>config-show</code> · <code>settings-set</code> · <code>quality</code>'],
    ['Access', '<code>dashboard-user</code> · <code>api-token</code> · <code>mcp-list</code> · <code>mcp-add</code> · <code>mcp-remove</code>'],
    ['Discovery', '<code>prd-write</code> · <code>prd-show</code> · <code>prd-impact</code> · <code>validate-prd</code> · <code>choices-set</code>'],
    ['Backlog', '<code>next</code> · <code>spec-list</code> · <code>search</code> · <code>spec-add</code> · <code>spec-show</code> · <code>spec-next</code> · <code>spec-answer</code> · <code>spec-sprint</code> · <code>validate-spec</code>'],
    ['Plan & build', '<code>spec-plan</code> · <code>validate-plan</code> · <code>spec-start</code> · <code>task-done</code> · <code>verify</code> · <code>spec-review</code>'],
    ['Review', '<code>spec-approve</code> · <code>spec-request-changes</code>'],
    ['Traceability', '<code>decision-log</code> · <code>decision-check</code> · <code>code-log</code> · <code>code-history</code> · <code>trace-code</code>'],
    ['Releases & roadmap', '<code>release-*</code> · <code>roadmap-set</code> · <code>roadmap-show</code>'],
    ['Economics & usage', '<code>economics-set</code> · <code>economics-show</code> · <code>usage-log</code> · <code>usage-report</code> · <code>metrics</code> · <code>schedule-*</code>'],
    ['Security & quality', '<code>sbom</code> · <code>vendor-audit</code> · <code>checkpoint-scan</code> · <code>security-*</code> · <code>errors-*</code> · <code>stack</code> · <code>upgrade-check</code>'],
    ['Runtime', '<code>logs</code> · <code>diagnostics</code>'],
    ['Integrations', '<code>github-status</code> · <code>tracker-push</code> · <code>tracker-pull</code> · <code>backstage-export</code> · <code>notify</code>'],
]) ?>
<p>The complete list, with every option, is in the <a href="<?= REPO ?>#console-commands-and-mcp">README</a>. A few you will use by hand:</p>
<?= code('php bin/console partitura:doctor --human                    # is the install healthy?
php bin/console partitura:next --human                      # where the work stands, what comes next
php bin/console partitura:spec-list --status=REVIEW         # the backlog without the bodies
php bin/console partitura:spec-show US-006 --task=TASK-02   # one task, without the story (--story adds it)
php bin/console partitura:prd-show --ids=FR-004,J-001        # the PRD by the piece
php bin/console partitura:search "late cancellation"        # everything Partitura keeps
php bin/console partitura:context implement                 # what a skill would load', 'bash') ?>

<h2 id="next">What comes next</h2>
<p><code>partitura:next</code> reads the backlog, the plans, the verification, and git, and answers with one thing to do:</p>
<?= code('$ php bin/console partitura:next --human
US-008 is in progress, 1 of 5 tasks done. Next is TASK-02: Front-desk class list.
Story: US-008 Check-in at the front desk · IN PROGRESS · v0.2.0 · 1/5 tasks
Next: php bin/console partitura:spec-show US-008 --task=TASK-02
Skill: /mate-partitura-implement US-008
Git: feature/US-008-front-desk-check-in · clean
Backlog: 8 DONE · 1 REVIEW · 2 IN PROGRESS · 2 PLANNED · 3 TODO
Note: US-006 waits for a review.
Note: 2 stories have open questions.', 'text', 'partitura:next') ?>
<p>An agent starts there when you say “go on”, and finds the same answer under <code>data.next</code> after every <code>spec-start</code> and <code>task-done</code>. The Board shows it above its columns.</p>
<h3 id="claude-setup">Claude Code, from its first line</h3>
<?= code('php bin/console partitura:claude-setup            # .claude/settings.json, for the team
php bin/console partitura:claude-setup --local    # .claude/settings.local.json, only you
php bin/console partitura:claude-setup --remove   # takes away what it added, nothing else', 'bash') ?>
<p>Run once, it does two things. A <strong>session-start hook</strong> tells Claude Code where the work stands whenever a session opens — and, after a compaction, that the rules of the skill are to be read again. And the commands of Partitura that <strong>only read</strong> (<code>next</code>, <code>spec-show</code>, <code>search</code>…) stop asking for permission; the ones that write still ask. Leave out one of the two with <code>--no-hook</code> or <code>--no-permissions</code>.</p>

<h2 id="the-json-api">The JSON API</h2>
<?= table(['Endpoint', 'Returns'], [
    ['<code>GET /partitura/api/board</code>', 'Metrics and stories by status'],
    ['<code>GET /partitura/api/specs</code> · <code>/specs/{code}</code>', 'Stories with task progress, mockups, release, and sprint (<code>?status=</code>, <code>?version=</code>)'],
    ['<code>GET /partitura/api/versions</code> · <code>/versions/{v}</code>', 'Versions with progress, forecast, milestone, and risk'],
    ['<code>GET /partitura/api/prd</code>', 'The PRD and its heading index'],
    ['<code>GET /partitura/api/metrics</code>', 'A delivery snapshot, with estimates against build time'],
    ['<code>GET /partitura/api/economics</code>', 'The economics snapshot; what-if parameters are computed, never stored'],
    ['<code>GET /partitura/api/diagnostics</code>', 'A read-only runtime snapshot for bug triage'],
    ['<code>GET /partitura/api/backstage</code>', 'Backstage entities and a delivery snapshot'],
    ['<code>GET /partitura/api/openapi.json</code> · <code>/docs</code>', 'OpenAPI 3 and Swagger UI'],
]) ?>
<p>The API reads only: the state of the workflow changes through skills and the console, never from the dashboard or the API. An admin makes the token on the <strong>API token</strong> page or with <code>php bin/console partitura:api-token generate</code>; it is shown once and only its hash is kept. Send it as <code>Authorization: Bearer …</code> or <code>X-Partitura-Token</code>.</p>
<?= table(['Where', 'No token exists', 'A token exists'], [
    ['<code>dev</code> / <code>test</code>', 'Open under a name of this machine (or 503 with <code>api_auth=YES</code>); 403 under any other host', 'Every request needs it'],
    ['Any other environment', '503, with how to make one', 'Every request needs it'],
    ['<code>prod</code>', 'Not served, unless forced', 'As above'],
]) ?>
<p>Rate limited per IP (<code>PARTITURA_API_RATE_LIMIT</code>, 120 a minute), with <code>ETag</code> and <code>304</code> on reads. A signed-in user whose role sees the API reads it from the browser — the Swagger page included — without the token.</p>

<h2 id="diagnostics">Diagnostics</h2>
<p>A read-only snapshot of the app — info, health checks (var/ writable, cache, database, Messenger, log file), and a log tail with secrets redacted — from the shell (<code>partitura:diagnostics</code>), the MCP tool <code>diagnostics</code>, or <code>GET /partitura/api/diagnostics</code>. <code>partitura:logs</code> reads the log files as entries for an agent; <code>/mate-partitura-bug</code> runs it every time. <code>PARTITURA_DIAGNOSTICS_ENABLED=false</code> turns both off.</p>
<?php },
];
