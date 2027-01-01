# Changelog

All notable changes to `partitura` will be documented in this file.

## [Unreleased]

## [1.0.3] - 2027-01-01

### Security

- **Carbon 3.17 or newer** — `nesbot/carbon` was allowed from 2.72 on, and the versions before 3.17 have a known vulnerability. Composer now refuses them. A project that pins Carbon 2 has to move to 3 before it updates Partitura.

## [1.0.2] - 2026-12-28

The quality gate formats on PHP 8.6.

### Fixed

- **`partitura:quality --fix` on a new PHP** — PHP-CS-Fixer refuses a PHP newer than the ones it knows, as PHP 8.6 is today: the gate found what to format, and `--fix` stopped without formatting it. It now formats. When something is left after `--fix`, the hint says to fix it by hand instead of running `--fix` again.
- **`composer lint` and `composer lint:check` on a new PHP** — the `.php-cs-fixer.dist.php` that `partitura:install` writes lets PHP-CS-Fixer go on. An update leaves the file of your project as it is: add `->setUnsupportedPhpVersionAllowed(true)` to its config, with PHP-CS-Fixer 3.76 or later.
- **The dashboard fits the screen** — every page was eight pixels taller than the window, and scrolled with nothing to show.

## [1.0.1] - 2026-12-28

The sign-in of the dashboard fits the screen of a laptop.

### Fixed

- **The sign-in fits the screen** — on a laptop the drawing beside the form was taller than the window and ran past its bottom edge, taking the page with it. It is now as tall as the screen, scales with it, and stays in view when a longer form scrolls. The same goes for the pages of the authenticator.

## [1.0.0] - 2026-12-22

The first release: the spec-driven process of [Larapilot](https://larapilot.web.ap.it) 6.2, written again for Symfony.

### Added

- **The bundle** — PHP 8.2 or later, Symfony 6.4 LTS, 7.3, 7.4 LTS, and 8. `composer require andreapollastri/partitura --dev`, then `php bin/console partitura:install`: the `.partitura/` workspace, the routes for `dev` and `test`, the quality gate, and the skills for every agent of the project.
- **Symfony AI Mate** — the official development assistant of Symfony gives the twenty-nine skills and the instructions to the agents: `.agents/skills/`, `.claude/skills/`, `AGENTS.md`, `CLAUDE.md`.
- **The workflow** — PRD, backlog, plans, delivery, review, releases, roadmap, and economics as `partitura:*` commands, each with one JSON answer (`partitura/v1`), and a lock around every transition. `partitura:next` says where the work stands and what comes next.
- **Proof by PHPUnit** — `partitura:verify` runs the group of a story (PHPUnit or Pest), maps every test to its criterion, and refuses to start when the tests would empty the development database.
- **The MCP server** — on the official PHP SDK (`mcp/sdk`), over stdio and Streamable HTTP, with six read-only tools; and the MCP servers of Claude Code, Cursor, VS Code, Gemini CLI, Junie, Kiro, and OpenCode as one list.
- **The dashboard** at `/partitura` — Board, Plan, Versions, Roadmap, Design, Forecast, Usage, Economics, Security, SBOM, Errors, and the application itself: any Doctrine connection (rows, structure, diagram, migrations, dumps, Doctrine migrations and fixtures of what is there, anonymized or not), Monolog’s files, Messenger by transport, the Scheduler, every mail and every dump, Git.
- **The agent on the dashboard** — a chat with Claude Code, Cursor, or Codex, on a developer’s machine.
- **Workers** — under FrankenPHP, RoadRunner, or Swoole every request reads the files as they are now, not as the first one found them.
- **Sign-in** — open in `dev`, users with roles, authenticator, and passkeys on a shared host, not served in `prod`. It asks nothing of the security of the application, and `partitura:doctor` says when a firewall is in the way.
- **Quality and security** — PHP-CS-Fixer and PHPStan, with its Symfony and Doctrine extensions; a static scan with Psalm’s taint analysis and checks on the configuration, the secrets, and the templates; the SBOM against OSV.dev; Aikido and Hackly.
- **Upgrades** — `partitura:upgrade-check` and a skill each for Symfony, PHP, and the database.
- **Fifteen design systems** for the mockups, with EasyAdmin, Sonata, and the Symfony UX Toolkit among them.
- **Open-source local environments** — Yerd, Lerd, DDEV, Lando, Docker Compose, FrankenPHP, beside Herd, Valet, and the Symfony CLI: the agent runs the console where the application runs, and their files count as version pins.
- **The documentation** — [partitura.web.ap.it](https://partitura.web.ap.it), built from `tools/docs-site`.
