# Partitura Runtime — Upgrades

The protocol and the playbooks behind **`mate-partitura-symfony-upgrade`**, **`mate-partitura-php-upgrade`**, and **`mate-partitura-db-upgrade`**: how an upgrade is checked, planned, run step by step, verified, and reported, and what each version of Symfony, PHP, and each database engine changes. The skills keep the workflow; the detail is here, written once.

This file is an index for people, and for a session that cannot run `php bin/console partitura:context`. A skill reads the parts that command lists for it — never every part by default. Without the command: find the heading the skill cites in the table below and read that part, whole, with the editor file-read tool (**Read protocol**, `.partitura/shared-runtime.md`).

| Part | Headings |
| --- | --- |
| `.partitura/runtime-upgrade-1.md` | Upgrade Protocol (readiness, criticality levels, run modes, branch and baseline, one step at a time, gates, environments, report, rollback, follow-ups) |
| `.partitura/runtime-upgrade-2.md` | Symfony Upgrades (the ladder, per-step notes, tools), Package Playbooks (EasyAdmin, Sonata, UX, Doctrine, API Platform, tests and quality, frontend) |
| `.partitura/runtime-upgrade-3.md` | PHP Upgrades (per-version notes, where PHP is pinned, tools), Database Upgrades (engine and version playbooks, moving the data, rehearsal, cutover) |
