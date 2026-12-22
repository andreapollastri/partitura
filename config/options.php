<?php

declare(strict_types=1);

use Partitura\Support\Env;

/*
 * The options of Partitura and their defaults. A project sets its own in
 * config/packages/partitura.yaml, or through the PARTITURA_* variables of
 * its environment; this file is not copied into it.
 */

/** @var string $projectDir */
return [
    'enabled' => Env::get('PARTITURA_ENABLED', true),

    // What the project is called on the pages, in the exports, and in Backstage.
    // Empty: the name in its composer.json, else the one of its folder.
    'name' => Env::get('PARTITURA_NAME'),

    'data_directory' => $projectDir.'/.partitura',

    'connector' => Env::get('PARTITURA_CONNECTOR', 'file'),

    // How an agent runs the console of this project. Empty: the way Mate was
    // told to run (`mate.invocation`), the one of the local environment (DDEV,
    // Lando, Yerd, the Symfony CLI), else `php bin/console`. Set it when the
    // commands run anywhere else, e.g. `docker compose exec app bin/console`.
    // Every envelope carries it, so the skills run their commands through it.
    'console' => Env::get('PARTITURA_CONSOLE'),

    // The paths in the JSON envelopes: `absolute`, `relative` to the project
    // root, or `auto` — relative when the console runs in a
    // container, whose paths (`/var/www/html/...`) the agent on the host
    // cannot open.
    'agent_paths' => Env::get('PARTITURA_AGENT_PATHS', 'auto'),

    'settings' => [
        'effort' => 'STANDARD',
        'backlog' => 'STANDARD',
        'git_mode' => 'GITFLOW',
        'testing' => 'NORMAL',
        // Account mode — NONE, FREELANCE, or COMPANY. Unlocks /partitura/economics
        // quotes calibrated to country tax (forfettario, SRL, Ltd, …).
        'account' => 'NONE',
        // What `partitura:quality` checks — ALL (the whole repository) or CHANGED (the PHP
        // files the branch changed against its base, plus the working tree). CHANGED is
        // the way into a codebase that was never formatted; pair it with a PHPStan
        // baseline (`partitura:quality --baseline`).
        'quality_scope' => 'ALL',
        'auto_approve' => false,
        // Lucille · Project tracking (usage ledger + schedule) is ON by default; set false to exclude explicitly.
        'lucille' => true,
        // Decision journal (.partitura/decisions.yaml) — append-only log of every explicit user
        // choice across all phases, plus a regression guard that flags a new value when the same
        // topic already carries a recorded decision. ON by default; set false to disable.
        'decision_log' => true,
        // Code change history (.partitura/code-history.yaml) — per spec/task list of files and line
        // ranges touched, derived from the task git commit. OFF by default; set true to enable.
        'code_history' => false,
        // PHPDoc traceability on methods written by Partitura — spec/task title plus @see links
        // to technical documentation. ON by default; set false to keep generated code unannotated.
        'traceability_comments' => true,
        // Release mode — semver release ledger + Gitflow release branches. OFF by default.
        'release_mode' => false,
        // Living project handbook in .partitura/docs/handbook/ — OFF by default.
        'project_docs' => false,
        // Prior-art search for existing open-source / packaged solutions at inception — ON by default.
        'prior_art' => true,
        // Workflow hooks (.partitura/hooks.yaml) — the project's own commands and skills,
        // attached to the moments of the loop: plan saved, spec started, task done, review,
        // approval, rework, release, ship. A `before` hook that fails blocks the transition;
        // an `after` hook is reported. OFF by default; nothing runs until set true.
        'hooks' => false,
        // Two-week sprints on the Board, the Plan, and in planning — OFF by default.
        'sprints' => false,
        // A public product roadmap at a token link — OFF by default.
        'public_roadmap' => false,
        // Require the API token on every /partitura/api/* request on a developer's
        // machine too — OFF by default. Outside `dev` and `test` the token is always required:
        // this setting only closes the API in `dev`/`test`, where it is otherwise
        // open. The dashboard sign-in itself follows APP_ENV, not a setting (see
        // `dashboard_route` below).
        'api_auth' => false,
        // Fold a static security scan into /mate-partitura-review and the pre-ship gate — OFF by
        // default. When true, the review skill runs `partitura:checkpoint-scan` — the taint
        // analysis of Psalm, from the optional dev package vimeo/psalm — and treats its
        // errors as review blockers; when the package is absent it points the user at
        // `composer require --dev vimeo/psalm psalm/plugin-symfony`. Never runs the scanner automatically on its own.
        'security_scan' => false,
        // Read the security findings of this repository from a scanner — OFF by default.
        // When true, /mate-partitura-security downloads the open findings and hands each group to
        // /mate-partitura-triage, the ship gate stops on what nobody decided about, and
        // /partitura/security shows them. The scanner is `security_provider`: `aikido`
        // (https://www.aikido.dev, SaaS) or `hackly` (https://hackly.web.ap.it, self-hosted).
        // It scans on its side; Partitura only reads the result, with the credentials under
        // `aikido` or `hackly` below.
        'security' => false,
        'security_provider' => '',
        // The name the setting had before 5.1, when Aikido was the only scanner:
        // true is security=true with security_provider=aikido.
        'aikido' => false,
        // Read the errors of production from one tracker — OFF by default. When true,
        // /mate-partitura-error downloads the open errors, has you confirm them, groups them
        // with partitura:errors-plan, and hands each group to /mate-partitura-triage;
        // /partitura/errors shows them. The tracker is `errors_provider` below.
        'errors' => false,
        // The name `errors` had when Boogle was the only tracker: `--boogle=YES` is
        // `--errors=YES --errors-provider=boogle`, and the two are kept in step.
        'boogle' => false,
        // One of: boogle, sentry, bugsnag, flare, datadog, rollbar, honeybadger,
        // cloudwatch — /mate-partitura-error asks which when none is set. Credentials live
        // under `errors` and `boogle` below, from .env.local.
        'errors_provider' => '',
        // Optional remote forges + chat notifications — all OFF by default.
        'github' => false,
        'gitlab' => false,
        'bitbucket' => false,
        'azure' => false,
        'notifications' => false,
        'notify_slack' => false,
        'notify_discord' => false,
        'notify_telegram' => false,
    ],

    // Secrets for optional integrations (never commit these).
    'integrations' => [
        'slack_webhook_url' => Env::get('PARTITURA_SLACK_WEBHOOK_URL'),
        'discord_webhook_url' => Env::get('PARTITURA_DISCORD_WEBHOOK_URL'),
        'telegram_bot_token' => Env::get('PARTITURA_TELEGRAM_BOT_TOKEN'),
        'telegram_chat_id' => Env::get('PARTITURA_TELEGRAM_CHAT_ID'),
        // Bitbucket Cloud (optional; also accepted as BITBUCKET_* without prefix).
        'bitbucket_username' => Env::get('PARTITURA_BITBUCKET_USERNAME', Env::get('BITBUCKET_USERNAME')),
        'bitbucket_app_password' => Env::get('PARTITURA_BITBUCKET_APP_PASSWORD', Env::get('BITBUCKET_APP_PASSWORD')),
        'bitbucket_access_token' => Env::get('PARTITURA_BITBUCKET_ACCESS_TOKEN', Env::get('BITBUCKET_ACCESS_TOKEN')),
        // Azure DevOps (optional; also accepted as AZURE_DEVOPS_EXT_PAT / AZURE_DEVOPS_PAT).
        'azure_devops_pat' => Env::get('PARTITURA_AZURE_DEVOPS_PAT', Env::get('AZURE_DEVOPS_EXT_PAT', Env::get('AZURE_DEVOPS_PAT'))),
    ],

    // Aikido (https://www.aikido.dev) — application security findings for this
    // repository, read through the public REST API. Create the credentials in
    // Aikido under Settings → Integrations → Public REST API and keep them in
    // .env.local. Reading needs the `issues:read` and `repositories:read` scopes;
    // telling Aikido a decision needs `issues:write`, and asking for a new
    // scan needs `repositories:write`.
    'aikido' => [
        'client_id' => Env::get('PARTITURA_AIKIDO_CLIENT_ID', Env::get('AIKIDO_CLIENT_ID')),
        'client_secret' => Env::get('PARTITURA_AIKIDO_CLIENT_SECRET', Env::get('AIKIDO_CLIENT_SECRET')),
        // Where the workspace lives: eu (default), us, au, or me.
        'region' => Env::get('PARTITURA_AIKIDO_REGION', 'eu'),
        // Overrides the address the region gives, for a proxy or a private instance.
        'base_url' => Env::get('PARTITURA_AIKIDO_BASE_URL'),
        // The repository in Aikido, by id or by name, for this machine. Empty: the one
        // chosen with `partitura:aikido-repos --use`, or found from the git remote.
        'repository' => Env::get('PARTITURA_AIKIDO_REPOSITORY'),
        // Tell Aikido what is decided here: a waiver ignores the finding there with
        // its reason, a spec leaves a note on it. false keeps every decision local.
        'push_decisions' => (bool) Env::get('PARTITURA_AIKIDO_PUSH_DECISIONS', true),
        // Lowest severity that stops the ship gate: critical, high, medium, low, or none.
        'fail_on' => Env::get('PARTITURA_AIKIDO_FAIL_ON', 'high'),
        'timeout' => (int) Env::get('PARTITURA_AIKIDO_TIMEOUT', 15),
        // Seconds the dashboard keeps the findings before it asks Aikido again.
        'cache_seconds' => (int) Env::get('PARTITURA_AIKIDO_CACHE', 300),
    ],

    // Hackly (https://hackly.web.ap.it) — the self-hosted attack-surface and
    // application security scanner (Semgrep, Trivy, Gitleaks, Composer audit,
    // Checkpoint, Nuclei, ZAP…). Partitura reads the findings of the repository of
    // this project — and of the domains linked to it in Hackly — through its API,
    // with a personal token (Profile → API tokens in Hackly, or `php artisan
    // hackly:token you@example.com --ability=write`). `read` lists; `write` lets
    // Partitura tell Hackly a decision and ask for a scan. Keep the token in .env.local.
    'hackly' => [
        // Where YOUR Hackly is reached, such as https://hackly.example.com — the
        // address of the instance, not of the documentation site.
        'url' => Env::get('PARTITURA_HACKLY_URL'),
        'token' => Env::get('PARTITURA_HACKLY_TOKEN'),
        // The repository in Hackly, by id (uuid) or by owner/name, for this machine.
        // Empty: the one chosen with `partitura:security-repos --use`, or found from the git remote.
        'repository' => Env::get('PARTITURA_HACKLY_REPOSITORY'),
        // Read the findings of the domains linked to the repository in Hackly too
        // (DAST: TLS, headers, exposed paths, Nuclei, ZAP).
        'include_targets' => (bool) Env::get('PARTITURA_HACKLY_INCLUDE_TARGETS', true),
        // Tell Hackly what is decided here: a spec or a waiver acknowledges the finding
        // there, a false positive marks it so with its reason. false keeps every decision local.
        'push_decisions' => (bool) Env::get('PARTITURA_HACKLY_PUSH_DECISIONS', true),
        // Lowest severity that stops the ship gate: high, medium, low, or none.
        'fail_on' => Env::get('PARTITURA_HACKLY_FAIL_ON', 'high'),
        // The profile of a scan asked for from Partitura: quick, standard, or deep.
        'scan_profile' => Env::get('PARTITURA_HACKLY_SCAN_PROFILE', 'standard'),
        'timeout' => (int) Env::get('PARTITURA_HACKLY_TIMEOUT', 15),
        // Seconds the dashboard keeps the findings before it asks Hackly again.
        'cache_seconds' => (int) Env::get('PARTITURA_HACKLY_CACHE', 300),
    ],

    // Boogle (https://boogle.web.ap.it) — the self-hosted exception tracker and
    // uptime monitor. Partitura reads the errors of this project through the
    // admin API, with the token of an admin user of that Boogle (its profile →
    // API tokens). The token reads every project of that Boogle: keep it in .env.local.
    'boogle' => [
        // Where Boogle is reached, such as https://boogle.example.com. Empty: taken
        // from BOOGLE_SERVER, which the client package uses to send the exceptions.
        'url' => Env::get('PARTITURA_BOOGLE_URL'),
        'server' => Env::get('BOOGLE_SERVER'),
        'token' => Env::get('PARTITURA_BOOGLE_TOKEN'),
        // The project in Boogle, by id or by title. Empty: the one whose key is
        // BOOGLE_PROJECT_KEY, then the one whose address is DEFAULT_URI.
        'project' => Env::get('PARTITURA_BOOGLE_PROJECT'),
        'project_key' => Env::get('BOOGLE_PROJECT_KEY'),
        'timeout' => (int) Env::get('PARTITURA_BOOGLE_TIMEOUT', 15),
        // Seconds the dashboard keeps the errors before it asks Boogle again.
        'cache_seconds' => (int) Env::get('PARTITURA_BOOGLE_CACHE', 300),
    ],

    // Production errors — the trackers `settings.errors_provider` can name, besides
    // Boogle above. Every credential comes from .env.local: a token that READS the tracker,
    // never the key the application reports with.
    'errors' => [
        'timeout' => (int) Env::get('PARTITURA_ERRORS_TIMEOUT', 15),
        // Seconds the dashboard keeps what it read before asking the tracker again.
        'cache_seconds' => (int) Env::get('PARTITURA_ERRORS_CACHE', Env::get('PARTITURA_BOOGLE_CACHE', 300)),
        'sentry' => [
            'url' => Env::get('PARTITURA_SENTRY_URL', Env::get('SENTRY_URL', 'https://sentry.io')),
            // An auth token with event:read (event:write to close an issue from Partitura).
            'token' => Env::get('PARTITURA_SENTRY_AUTH_TOKEN', Env::get('SENTRY_AUTH_TOKEN')),
            'organization' => Env::get('PARTITURA_SENTRY_ORGANIZATION', Env::get('SENTRY_ORG')),
            'project' => Env::get('PARTITURA_SENTRY_PROJECT', Env::get('SENTRY_PROJECT')),
        ],
        'bugsnag' => [
            // A personal auth token of the Data Access API, not the notifier API key.
            'token' => Env::get('PARTITURA_BUGSNAG_AUTH_TOKEN'),
            'project_id' => Env::get('PARTITURA_BUGSNAG_PROJECT_ID'),
            'project_name' => Env::get('PARTITURA_BUGSNAG_PROJECT_NAME'),
        ],
        'flare' => [
            'url' => Env::get('PARTITURA_FLARE_URL', 'https://flareapp.io/api'),
            // A personal access token with the read scope (write to resolve), not FLARE_KEY.
            'token' => Env::get('PARTITURA_FLARE_TOKEN'),
            'project_id' => Env::get('PARTITURA_FLARE_PROJECT_ID'),
            'project_name' => Env::get('PARTITURA_FLARE_PROJECT_NAME'),
        ],
        'datadog' => [
            'site' => Env::get('PARTITURA_DATADOG_SITE', Env::get('DD_SITE', 'datadoghq.com')),
            'api_key' => Env::get('PARTITURA_DATADOG_API_KEY', Env::get('DD_API_KEY')),
            'application_key' => Env::get('PARTITURA_DATADOG_APP_KEY', Env::get('DD_APP_KEY')),
            // The service the application is tagged with; empty = `name` above.
            'service' => Env::get('PARTITURA_DATADOG_SERVICE'),
            // error_tracking (default) reads the open issues of Error Tracking; logs reads
            // the error logs of the last two weeks from Log Management instead.
            'source' => Env::get('PARTITURA_DATADOG_SOURCE', 'error_tracking'),
            // The track of Error Tracking the issues are in: trace (APM), logs, or rum.
            'track' => Env::get('PARTITURA_DATADOG_TRACK', 'trace'),
        ],
        'rollbar' => [
            // A project access token with the read scope (write to resolve), not the
            // post_server_item token the application posts with.
            'access_token' => Env::get('PARTITURA_ROLLBAR_ACCESS_TOKEN'),
            'project_name' => Env::get('PARTITURA_ROLLBAR_PROJECT_NAME'),
        ],
        'honeybadger' => [
            // The personal authentication token of a user, not the project API key.
            'auth_token' => Env::get('PARTITURA_HONEYBADGER_AUTH_TOKEN'),
            'project_id' => Env::get('PARTITURA_HONEYBADGER_PROJECT_ID'),
            'project_name' => Env::get('PARTITURA_HONEYBADGER_PROJECT_NAME'),
        ],
        'cloudwatch' => [
            // Read with the AWS CLI signed in on this machine: no key is kept here.
            'log_group' => Env::get('PARTITURA_CLOUDWATCH_LOG_GROUP'),
            'region' => Env::get('PARTITURA_CLOUDWATCH_REGION', Env::get('AWS_DEFAULT_REGION', 'eu-west-1')),
            'profile' => Env::get('PARTITURA_CLOUDWATCH_PROFILE'),
            'filter' => Env::get('PARTITURA_CLOUDWATCH_FILTER', '?ERROR ?Exception ?CRITICAL'),
        ],
    ],

    // External frontend repository (when PRD topology is API + external frontend).
    // Absolute path lives in PARTITURA_FRONTEND_REPO_PATH (.env.local) — never commit user paths.
    // Stack, projects and mode persist in .partitura/config.yaml via partitura:frontend-set.
    'frontend' => [
        'repo_path' => Env::get('PARTITURA_FRONTEND_REPO_PATH'),
        // The workspace the frontend builds in, when it is neither the repo
        // nor one of its parent folders (an app kept in its own repository and
        // built inside a shared monorepo). Machine path: .env.local only.
        'workspace_path' => Env::get('PARTITURA_FRONTEND_WORKSPACE_PATH'),
        'stack' => null,
        // Workspace projects of this product when the repo is a monorepo
        // (Nx, Angular CLI, pnpm / yarn / npm workspaces, Turborepo, …).
        'projects' => [],
        // driven: Partitura writes the frontend from this workspace.
        // handoff: the frontend team builds it from partitura:frontend-brief.
        'mode' => 'driven',
    ],

    'paths' => [
        'prd' => '.partitura/docs/PRD.md',
        'mockups' => '.partitura/mockups/',
        'test_results' => '.partitura/docs/test-results/',
        'review' => '.partitura/docs/review/',
        'security' => '.partitura/docs/security/',
        'launch' => '.partitura/docs/launch/',
        'support' => '.partitura/docs/support/',
        // Developer domain docs — one Markdown file per domain/entity/feature,
        // always English, rewritten by every spec that changes the domain.
        'dev_docs' => '.partitura/docs/devs/',
        'client_materials' => '.partitura/client-materials/',
        'legacy' => '.partitura/legacy/',
        'research' => '.partitura/research/',
        'design_systems' => '.partitura/design-systems/',
        'usage' => '.partitura/usage/',
        'choices' => '.partitura/choices.yaml',
        'schedule' => '.partitura/usage/schedule.yaml',
        'decisions' => '.partitura/decisions.yaml',
        'code_history' => '.partitura/code-history.yaml',
        'releases' => '.partitura/releases.yaml',
        // Public product roadmap wording and token (.partitura/roadmap.yaml).
        'roadmap' => '.partitura/roadmap.yaml',
        // Release notes of each version, one Markdown file per version (release-notes --write).
        'release_notes' => '.partitura/docs/releases/',
        // Living project handbook (settings.project_docs).
        'project_docs' => '.partitura/docs/handbook/',
        'custom_skills' => '.partitura/skills/',
        'economics' => '.partitura/economics.yaml',
        'economics_snapshot' => '.partitura/economics.snapshot.yaml',
        // Client-facing commercial quote, written by /mate-partitura-economics in the
        // PRD language. Absent = the built-in template renders the download.
        'economics_quote' => '.partitura/docs/quote.md',
        'economics_market' => '.partitura/economics.market.yaml',
        // Briefs for the frontend team when frontend.mode is handoff.
        'frontend_briefs' => '.partitura/docs/frontend-briefs/',
        // Readiness reports and upgrade reports of /mate-partitura-symfony-upgrade,
        // /mate-partitura-php-upgrade, and /mate-partitura-db-upgrade.
        'upgrades' => '.partitura/docs/upgrades/',
        // Workflow hooks (settings.hooks) — committed, so the team shares them.
        'hooks' => '.partitura/hooks.yaml',
    ],

    // Workflow hooks — the project-level switch is `settings.hooks`; this is the
    // machine-level one. PARTITURA_HOOKS_ENABLED=false runs no hook on this
    // machine (a CI runner, a teammate without the tools a hook calls), whatever
    // the project says. `timeout` is the default in seconds for a hook that sets
    // none; a hook may raise it up to one hour.
    'hooks' => [
        'enabled' => Env::get('PARTITURA_HOOKS_ENABLED', true),
        'timeout' => (int) Env::get('PARTITURA_HOOKS_TIMEOUT', 300),
    ],

    // partitura:self-update: the Composer binary it calls to update the
    // package within the constraint of composer.json (the nightly run is
    // turned on per machine from the Updates page or with `self-update auto --on`).
    // `composer` is a composer.phar at the root of the project when there is
    // one, else the Composer of the PATH; name its full path when the web
    // server does not find it. The update is given a home and the PHP of the
    // project, which PHP-FPM does not hand down.
    'self_update' => [
        'composer' => Env::get('PARTITURA_COMPOSER', 'composer'),
        // What refreshes the runtime, skills, and files of Mate after the package
        // moved; empty means `php bin/console partitura:update`, in a new process.
        'refresh' => null,
    ],

    // partitura:verify runs the tests of one story with this command:
    // {group} is the story code (its PHPUnit group), {junit} the report to write,
    // {php} the PHP binary that runs the console, {phpunit} what runs the tests:
    // Pest when the project has it, bin/phpunit, or vendor/bin/phpunit.
    // spec-review asks for a passing verification once a story numbers its
    // acceptance criteria (AC-1, AC-2 …), unless settings.testing is MINIMAL.
    // The tests start without the variables of .env, so .env.test and
    // phpunit.dist.xml have the last word on their database — and not at all when they would empty yours.
    'verify' => [
        'command' => Env::get('PARTITURA_VERIFY_COMMAND', '{php} {phpunit} --group={group} --log-junit={junit}'),
        'gate' => Env::get('PARTITURA_VERIFY_GATE', true),
    ],

    // Under a Gitflow git_mode, spec-start opens the story's feature branch
    // from its base (its release branch, else develop) with the branches of
    // the stories it is blocked by merged in, and spec-approve merges it back
    // under GITFLOW. Off: the agent moves between branches by hand.
    'story_branches' => Env::get('PARTITURA_STORY_BRANCHES', true),

    'api' => [
        // Optional shared token for the JSON API. When set, every request to
        // /partitura/api/* must send it as a bearer token or X-Partitura-Token
        // header. Strongly recommended on shared staging hosts. Turn the
        // `settings.api_auth` project setting ON to make this token mandatory
        // (the API then fails closed until it is configured).
        'token' => Env::get('PARTITURA_API_TOKEN'),

        // With no token, on a developer's machine, the API and the MCP server
        // over HTTP are open — to a request that names the machine: an IP
        // address, a name with no dot (localhost), a .test / .localhost /
        // .local / .internal domain, or the host of DEFAULT_URI. Any other name
        // (a tunnel, a cloud workspace) is listed here, comma-separated,
        // `*.example.dev` for every subdomain — or, better, given a token.
        // It keeps out a web page whose domain was pointed at 127.0.0.1.
        'open_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) Env::get('PARTITURA_API_OPEN_HOSTS', ''))))),

        // Per-IP rate limit for /partitura/api/*, as "max,minutes". Empty or a non-positive max disables throttling.
        'rate_limit' => Env::get('PARTITURA_API_RATE_LIMIT', '120,1'),

        // Append one JSON line per mutating API request (method, path, IP,
        // whether a token was sent, status) to `api_file`. No bodies stored.
        'audit' => Env::get('PARTITURA_API_AUDIT', true),
        'audit_file' => Env::get('PARTITURA_API_AUDIT_FILE', '.partitura/api-audit.log'),
    ],

    'diagnostics' => [
        'enabled' => Env::get('PARTITURA_DIAGNOSTICS_ENABLED', true),
        'default_log_lines' => (int) Env::get('PARTITURA_DIAGNOSTICS_LOG_LINES', 100),
        'max_log_lines' => (int) Env::get('PARTITURA_DIAGNOSTICS_MAX_LOG_LINES', 500),
    ],

    // Backstage (backstage.io) software catalog integration. Turns the
    // .partitura/ workspace into a catalog-info.yaml descriptor, a TechDocs
    // site, and a live delivery snapshot for a Backstage plugin or entity
    // provider. Nothing is written until partitura:backstage-export --write.
    'backstage' => [
        'enabled' => Env::get('PARTITURA_BACKSTAGE_ENABLED', true),

        // Entity identity. `name` defaults to a slug of `name` above; `title` and
        // `description` fall back to it and to the PRD elevator pitch.
        'name' => Env::get('PARTITURA_BACKSTAGE_NAME'),
        'namespace' => Env::get('PARTITURA_BACKSTAGE_NAMESPACE', 'default'),
        'title' => Env::get('PARTITURA_BACKSTAGE_TITLE'),
        'description' => Env::get('PARTITURA_BACKSTAGE_DESCRIPTION'),

        // Backstage requires an owner on Component/API entities. Accepts a
        // bare group name ("platform") or a full ref ("group:default/platform").
        'owner' => Env::get('PARTITURA_BACKSTAGE_OWNER', 'guests'),

        // Optional parent System entity ref ("checkout" or "system:default/checkout").
        'system' => Env::get('PARTITURA_BACKSTAGE_SYSTEM'),

        'component_type' => Env::get('PARTITURA_BACKSTAGE_COMPONENT_TYPE', 'service'),
        'lifecycle' => Env::get('PARTITURA_BACKSTAGE_LIFECYCLE', 'experimental'),
        'tags' => ['symfony', 'partitura'],

        // Absolute base URL used for catalog links/annotations (board + API).
        // Falls back to DEFAULT_URI; the HTTP endpoints use the request host.
        'base_url' => Env::get('PARTITURA_BACKSTAGE_BASE_URL'),

        // Files written into the project by partitura:backstage-export --write.
        'catalog_file' => 'catalog-info.yaml',
        'mkdocs_file' => 'mkdocs.yml',

        'techdocs' => [
            'enabled' => Env::get('PARTITURA_BACKSTAGE_TECHDOCS', true),
            'docs_dir' => '.partitura/techdocs',
        ],

        // Register the dev-only Partitura workflow API as its own Backstage
        // API entity. Off by default: it is tooling, not a product contract.
        'workflow_api' => Env::get('PARTITURA_BACKSTAGE_WORKFLOW_API', false),
    ],

    // Project-tracker integration. Pushes the backlog into Linear, Asana,
    // Jira, Trello, ClickUp, or Monday so non-developers can follow delivery
    // in the tool they already use. Off until a provider is configured.
    //
    // Direction: .partitura/ is the source of truth. Push writes stories and
    // plan tasks out; pull reads remote state back as a drift report and only
    // touches the backlog with an explicit --apply.
    //
    // Credentials come from env and are never written into .partitura/.
    'tracker' => [
        'enabled' => Env::get('PARTITURA_TRACKER_ENABLED', false),

        // linear | asana | jira | trello | clickup | monday
        'provider' => Env::get('PARTITURA_TRACKER_PROVIDER'),

        // Seconds before an API call to the provider is abandoned.
        'timeout' => (int) Env::get('PARTITURA_TRACKER_TIMEOUT', 15),

        // Mirror plan tasks as native sub-issues/subtasks under each story.
        'sync_tasks' => Env::get('PARTITURA_TRACKER_SYNC_TASKS', true),

        'pull' => [
            // Map remote status back to a Partitura status in the drift report.
            'statuses' => Env::get('PARTITURA_TRACKER_PULL_STATUSES', true),
        ],

        'providers' => [
            // https://linear.app — Settings → API → Personal API keys.
            // status_map values are Linear workflow state names on the team.
            'linear' => [
                'api_key' => Env::get('PARTITURA_LINEAR_API_KEY'),
                'team' => Env::get('PARTITURA_LINEAR_TEAM'),          // team key, e.g. ENG
                'project' => Env::get('PARTITURA_LINEAR_PROJECT'),    // optional project id
                'status_map' => [
                    'TODO' => 'Todo',
                    'PLANNED' => 'Todo',
                    'IN PROGRESS' => 'In Progress',
                    'REVIEW' => 'In Review',
                    'DONE' => 'Done',
                ],
            ],

            // https://asana.com — personal access token.
            // status_map values are section names inside the project.
            'asana' => [
                'api_key' => Env::get('PARTITURA_ASANA_TOKEN'),
                'project' => Env::get('PARTITURA_ASANA_PROJECT'),     // project gid
                'status_map' => [
                    'TODO' => 'To Do',
                    'PLANNED' => 'To Do',
                    'IN PROGRESS' => 'In Progress',
                    'REVIEW' => 'In Review',
                    'DONE' => 'Done',
                ],
            ],

            // https://atlassian.com — Jira Cloud, REST v2, Basic auth with an
            // account email plus an API token. status_map values are workflow
            // status names; the driver resolves the matching transition.
            'jira' => [
                'base_url' => Env::get('PARTITURA_JIRA_BASE_URL'),    // https://acme.atlassian.net
                'email' => Env::get('PARTITURA_JIRA_EMAIL'),
                'api_key' => Env::get('PARTITURA_JIRA_API_TOKEN'),
                'project' => Env::get('PARTITURA_JIRA_PROJECT'),      // project key, e.g. LP
                'issue_type' => Env::get('PARTITURA_JIRA_ISSUE_TYPE', 'Task'),
                'subtask_type' => Env::get('PARTITURA_JIRA_SUBTASK_TYPE', 'Sub-task'),
                'status_map' => [
                    'TODO' => 'To Do',
                    'PLANNED' => 'To Do',
                    'IN PROGRESS' => 'In Progress',
                    'REVIEW' => 'In Review',
                    'DONE' => 'Done',
                ],
            ],

            // https://trello.com — API key plus token. Statuses are lists
            // (board columns); plan tasks become checklist items.
            'trello' => [
                'api_key' => Env::get('PARTITURA_TRELLO_KEY'),
                'token' => Env::get('PARTITURA_TRELLO_TOKEN'),
                'board' => Env::get('PARTITURA_TRELLO_BOARD'),        // board id
                'checklist' => Env::get('PARTITURA_TRELLO_CHECKLIST', 'Plan tasks'),
                'status_map' => [
                    'TODO' => 'To Do',
                    'PLANNED' => 'To Do',
                    'IN PROGRESS' => 'In Progress',
                    'REVIEW' => 'In Review',
                    'DONE' => 'Done',
                ],
            ],

            // https://clickup.com — personal token (pk_…). status_map values
            // are list statuses.
            'clickup' => [
                'api_key' => Env::get('PARTITURA_CLICKUP_TOKEN'),
                'list' => Env::get('PARTITURA_CLICKUP_LIST'),         // list id
                'status_map' => [
                    'TODO' => 'to do',
                    'PLANNED' => 'to do',
                    'IN PROGRESS' => 'in progress',
                    'REVIEW' => 'review',
                    'DONE' => 'complete',
                ],
            ],

            // https://monday.com — API token. status_map values are labels on
            // the board's status column.
            'monday' => [
                'api_key' => Env::get('PARTITURA_MONDAY_TOKEN'),
                'board' => Env::get('PARTITURA_MONDAY_BOARD'),        // board id
                'group' => Env::get('PARTITURA_MONDAY_GROUP'),        // optional group id
                'status_column' => Env::get('PARTITURA_MONDAY_STATUS_COLUMN', 'status'),
                // Monday items have no description field. Point this at a
                // long-text column id to carry the spec body; without it only
                // the title, status, and subitems are pushed.
                'description_column' => Env::get('PARTITURA_MONDAY_DESCRIPTION_COLUMN'),
                'api_version' => Env::get('PARTITURA_MONDAY_API_VERSION', '2025-04'),
                'status_map' => [
                    'TODO' => 'Not Started',
                    'PLANNED' => 'Not Started',
                    'IN PROGRESS' => 'Working on it',
                    'REVIEW' => 'Working on it',
                    'DONE' => 'Done',
                ],
            ],
        ],
    ],

    // The mockups follow the dashboard: served wherever it is, behind the same
    // sign-in. An `environments` list, if you add one, narrows that down.
    'mockups_route' => [
        'enabled' => Env::get('PARTITURA_MOCKUPS_ROUTE', true),
    ],

    'mockup_assets_route' => [
        'enabled' => Env::get('PARTITURA_MOCKUPS_ROUTE', true),
    ],

    // Where the dashboard is served, and who gets in, follows APP_ENV alone:
    //   local (and testing)  open — no sign-in, whoever reaches it acts as an admin;
    //   production           hidden, unless PARTITURA_FORCE_IN_PROD=true — then a
    //                        sign-in AND a second factor (TOTP) for every user;
    //   anything else        sign-in mandatory, second factor optional.
    // Users, roles (admin · dev · pm · ext), authenticators, and the API token live
    // hashed in `auth.file`, out of Git: `php bin/console partitura:dashboard-user`,
    // `php bin/console partitura:api-token`, or the Users and API token pages.
    // An `environments` list, if you add one, narrows the environments served further.
    'dashboard_route' => [
        'enabled' => Env::get('PARTITURA_DASHBOARD_ROUTE', true),
        'force_in_production' => (bool) Env::get('PARTITURA_FORCE_IN_PROD', false),

        'auth' => [
            'file' => $projectDir.'/.partitura/auth.yaml',
            // Wrong passwords allowed per minute from one address; 0 disables the limit.
            // One name takes five a minute from anywhere, whatever this says.
            'max_attempts' => (int) Env::get('PARTITURA_DASHBOARD_AUTH_MAX_ATTEMPTS', 20),
            // The name the authenticator app shows for the account.
            'issuer' => Env::get('PARTITURA_DASHBOARD_AUTH_ISSUER'),
            // One JSON line per sign-in, failed sign-in, second factor, user, token,
            // anonymization map, or data export — never a password, a code, or a token.
            'audit' => Env::get('PARTITURA_DASHBOARD_AUTH_AUDIT', true),
            'audit_file' => Env::get('PARTITURA_DASHBOARD_AUTH_AUDIT_FILE', '.partitura/auth-audit.log'),
            // Passkeys (WebAuthn): a user adds them from Account and signs in with
            // one — Touch ID, Windows Hello, a phone, a security key. The browser
            // asks for the PIN or the biometrics every time, so a passkey stands
            // for the password and the authenticator together, production included.
            // A browser offers passkeys over HTTPS, or on localhost.
            'passkeys' => [
                'enabled' => Env::get('PARTITURA_PASSKEYS', true),
                // The relying party id: the host of the dashboard by default. Set it
                // to a parent domain (example.com for staging.example.com) to share
                // passkeys between hosts — once set, keep it: passkeys are bound to it.
                'rp_id' => Env::get('PARTITURA_PASSKEY_RP_ID'),
                // The name the browser shows in its prompt.
                'rp_name' => Env::get('PARTITURA_PASSKEY_RP_NAME'),
                // The origins a ceremony may come from, comma-separated; by default the
                // scheme and host of the request — set it when a proxy rewrites them.
                'origins' => Env::get('PARTITURA_PASSKEY_ORIGINS'),
                // Milliseconds the browser waits for the person.
                'timeout' => (int) Env::get('PARTITURA_PASSKEY_TIMEOUT', 120000),
            ],
        ],
    ],

    // MCP. Partitura's own server (`partitura`) runs over stdio for the agents
    // of this machine — `php bin/console partitura:mcp` — and, with `http` on,
    // over Streamable HTTP at /partitura/mcp for agents elsewhere (a teammate,
    // Studio, a CI runner): behind the API token, like the JSON API, and open
    // on a developer's machine while no token exists. The MCP servers page of
    // the dashboard (and partitura:mcp-list / mcp-add / mcp-remove) manages the
    // servers every agent of the project reads: .mcp.json, .cursor/mcp.json,
    // .vscode/mcp.json, .gemini/settings.json, .junie/mcp/mcp.json, …
    'mcp' => [
        'http' => Env::get('PARTITURA_MCP_HTTP', true),
    ],

    // The agent on the dashboard (/partitura/agent): a chat that drives the
    // coding agent installed on this machine — Claude Code (`claude`), Cursor
    // (`cursor-agent`), or Codex (`codex`, ChatGPT) — in the root of the
    // project, on the plan the CLI is signed in to or on an API key of your
    // own. The skills start from it with `/`, and the agent's questions and
    // permission requests are answered on the page. Nothing is installed by
    // Partitura: the CLI must be on this machine. Its sign-in (`claude auth
    // login`, …) can be run from the page, on a terminal the page shows:
    // Partitura keeps no code and no token of the plan.
    //
    // An agent runs commands and edits files as the user of the web server, so:
    //   - `enabled` left empty serves it only on a developer's own machine
    //     (APP_ENV dev), `true` wherever the dashboard asks for a sign-in,
    //     `false` nowhere. It is never served in production.
    //   - it is an admin's page, and on an open dashboard it answers only to a
    //     request that names this machine (see `api.open_hosts`).
    // Conversations, and the API keys (encrypted with APP_SECRET), stay in
    // `.partitura/agent/`, out of Git, on this machine.
    'agent' => [
        'enabled' => Env::get('PARTITURA_AGENT'),
        // The agent a new chat starts with: claude, cursor, or codex.
        'default' => Env::get('PARTITURA_AGENT_DEFAULT', 'claude'),
        // The full path of a CLI the web server does not find on its PATH
        // (the path `which claude` prints). Empty: looked up where the
        // installers put it.
        'binaries' => [
            'claude' => Env::get('PARTITURA_AGENT_CLAUDE_BIN'),
            'cursor' => Env::get('PARTITURA_AGENT_CURSOR_BIN'),
            'codex' => Env::get('PARTITURA_AGENT_CODEX_BIN'),
        ],
        // Minutes a Claude Code process waits for the next message before it
        // is let go; the conversation is resumed from its session afterwards.
        'idle_minutes' => (int) Env::get('PARTITURA_AGENT_IDLE_MINUTES', 10),
    ],

    // File manager on the dashboard (/partitura/files): browse, upload, rename,
    // and delete the material folders the skills read — brand, client-materials,
    // design-systems, legacy, skills — and the project itself, read only, with
    // a zip of any folder shown. It is served wherever the dashboard is and is
    // for admins alone: client documents and the files of the project stay
    // behind the sign-in and the role.
    'file_manager' => [
        'enabled' => Env::get('PARTITURA_FILE_MANAGER', true),
        // Largest single upload, in kilobytes. PHP's upload_max_filesize and
        // post_max_size still apply, and win when they are lower.
        'max_upload_kb' => (int) Env::get('PARTITURA_FILE_MANAGER_MAX_UPLOAD_KB', 51200),
        // Largest zip of a folder, in megabytes: past it the archive stops and says so.
        'max_zip_mb' => (int) Env::get('PARTITURA_FILE_MANAGER_MAX_ZIP_MB', 512),
    ],

    // Database viewer on the dashboard (/partitura/database): the tables and
    // views of the application's database, their structure, and their rows,
    // read through Doctrine DBAL — MySQL, MariaDB,
    // PostgreSQL, SQLite, and SQL Server alike. It only reads. Served wherever
    // the dashboard is, to admins and developers; in production a developer
    // sees and downloads the rows anonymized only (see `/partitura/anonymization`).
    // The map an admin saves is `.partitura/anonymization.yaml`.
    'database_viewer' => [
        'enabled' => Env::get('PARTITURA_DATABASE_VIEWER', true),
        // The connection to read; empty means the default one of Doctrine.
        'connection' => Env::get('PARTITURA_DATABASE_VIEWER_CONNECTION'),
        'per_page' => (int) Env::get('PARTITURA_DATABASE_VIEWER_PER_PAGE', 50),
        // Columns whose values are shown as asterisks, and never searched,
        // sorted, or filtered on. Case-insensitive shell patterns.
        'masked_columns' => [
            '*password*',
            'remember_token',
            'token',
            '*_token',
            '*secret*',
            '*backup_codes*',
            '*recovery_codes*',
            '*api_key*',
            '*private_key*',
        ],
    ],

    // Log viewer on the dashboard (/partitura/logs): the `.log` files of the
    // application read as entries — newest first, by level, searched, the
    // repeats counted — and downloaded. Secrets are redacted on screen and in
    // the download. It only reads. Served wherever the dashboard is, to admins
    // and developers — and to product managers outside production.
    // `php bin/console partitura:logs` reads the same files for the skills and
    // follows `diagnostics.enabled` instead.
    'log_viewer' => [
        'enabled' => Env::get('PARTITURA_LOG_VIEWER', true),
        // The folder to read; empty means the log folder of
        // the kernel, var/log. A path that is not
        // absolute is taken from the root of the project.
        'path' => Env::get('PARTITURA_LOG_VIEWER_PATH'),
        'per_page' => (int) Env::get('PARTITURA_LOG_VIEWER_PER_PAGE', 50),
        // How much of a file one request reads, from its end backwards, in
        // megabytes. A larger file is read further with "Keep reading".
        'scan_mb' => (int) Env::get('PARTITURA_LOG_VIEWER_SCAN_MB', 32),
    ],

    // Symfony on the dashboard (/partitura/symfony): how the framework is set
    // up and what it is doing — the adapters and transports in use, what is
    // compiled, the tasks of the Scheduler, the messages that wait and the
    // ones that failed — and what the application sent and dumped: the
    // outgoing mail and every dump() and dd(), kept in var/partitura to be
    // read on the page. Served wherever the dashboard is, to admins and
    // developers.
    'symfony_viewer' => [
        'enabled' => Env::get('PARTITURA_SYMFONY_VIEWER', true),
        // Keep the outgoing mail. Empty means on a developer's own machine
        // (APP_ENV dev) and nowhere else: a mail carries reset links
        // and personal data. true keeps it wherever the page is served,
        // false never.
        'mail' => Env::get('PARTITURA_SYMFONY_VIEWER_MAIL'),
        // Keep what dump() and dd() print, by the same rule.
        'dumps' => Env::get('PARTITURA_SYMFONY_VIEWER_DUMPS'),
        // How many mails and how many dumps are kept; the oldest go first.
        'keep' => (int) Env::get('PARTITURA_SYMFONY_VIEWER_KEEP', 100),
        // The folder they are kept in; empty means var/partitura. A path
        // that is not absolute is taken from the root of the project.
        'path' => Env::get('PARTITURA_SYMFONY_VIEWER_PATH'),
    ],

    'workflow' => [
        'statuses' => [
            'todo' => 'TODO',
            'planned' => 'PLANNED',
            'in_progress' => 'IN PROGRESS',
            'review' => 'REVIEW',
            'done' => 'DONE',
        ],
    ],

    'file' => [
        'backlog' => '.partitura/backlog.yaml',
        'specs' => '.partitura/specs/',
        'planning' => '.partitura/plans/',
    ],

    'personas' => [
        'product_manager' => ['name' => 'Mark', 'icon' => '💎', 'role' => 'Product Manager'],
        'business_strategist' => ['name' => 'Jennifer', 'icon' => '🧭', 'role' => 'Business Strategist'],
        'business_consultant' => ['name' => 'Benjamin', 'icon' => '🏢', 'role' => 'Business Consultant'],
        'innovator' => ['name' => 'Sebastian', 'icon' => '💡', 'role' => 'Innovator'],
        'requirements_analyst' => ['name' => 'Tom', 'icon' => '🔎', 'role' => 'Requirements Analyst'],
        'architect' => ['name' => 'John', 'icon' => '📐', 'role' => 'Architect'],
        'developer' => ['name' => 'Alex', 'icon' => '🔧', 'role' => 'Full-Stack Developer'],
        'test_architect' => ['name' => 'Anne', 'icon' => '🧪', 'role' => 'Test Architect'],
        'code_reviewer' => ['name' => 'Robert', 'icon' => '🛡️', 'role' => 'Code Reviewer'],
        'security_expert' => ['name' => 'Lars', 'icon' => '🔐', 'role' => 'Security Expert'],
        'devops' => ['name' => 'Jack', 'icon' => '🚀', 'role' => 'DevOps Engineer'],
        'seo_expert' => ['name' => 'Emma', 'icon' => '📈', 'role' => 'SEO & Web Performance Specialist'],
        'social_media_manager' => ['name' => 'Lauren', 'icon' => '💬', 'role' => 'Social Media Manager'],
        'legal_expert' => ['name' => 'Violet', 'icon' => '⚖️', 'role' => 'Legal Expert'],
        'finops' => ['name' => 'Aurora', 'icon' => '💰', 'role' => 'FinOps Expert'],
        'ux_designer' => ['name' => 'Elise', 'icon' => '🎨', 'role' => 'UX Designer'],
        'frontend_expert' => ['name' => 'Joe', 'icon' => '✨', 'role' => 'Frontend Expert'],
        'app_developer' => ['name' => 'Ricky', 'icon' => '📱', 'role' => 'App Developer'],
        'tech_writer' => ['name' => 'Albert', 'icon' => '📝', 'role' => 'Tech Writer'],
        'ai_guru' => ['name' => 'Zoey', 'icon' => '🤖', 'role' => 'AI Guru'],
        'copywriter' => ['name' => 'Marika', 'icon' => '✍️', 'role' => 'Copywriter'],
        'legacy_porting_specialist' => ['name' => 'Sabrine', 'icon' => '🔄', 'role' => 'Legacy Porting & Migration Specialist'],
        'symfony_expert' => ['name' => 'Andrew', 'icon' => '👾', 'role' => 'Symfony Expert'],
        'integration_manager' => ['name' => 'Matt', 'icon' => '🔗', 'role' => 'Integration Manager'],
        'ethical_hacker' => ['name' => 'Oliver', 'icon' => '🎯', 'role' => 'Ethical Hacker'],
        'support_manager' => ['name' => 'Sophia', 'icon' => '🎧', 'role' => 'Support Manager'],
        'translator' => ['name' => 'Emily', 'icon' => '🌍', 'role' => 'Translator'],
        'database_expert' => ['name' => 'Mike', 'icon' => '🗄️', 'role' => 'Database Expert'],
        'account' => ['name' => 'Lucille', 'icon' => '📒', 'role' => 'Project tracking'],
        'cli_expert' => ['name' => 'Sarah', 'icon' => '⌨️', 'role' => 'CLI, Git & Linux Expert'],
    ],
];
