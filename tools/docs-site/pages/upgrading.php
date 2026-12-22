<?php

return [
    'path' => '/docs/upgrading/',
    'title' => 'Upgrading',
    'description' => 'Keep Partitura current: composer update and partitura:update, nightly self-updates from the Updates page, and the skills that upgrade Symfony, PHP, and the database.',
    'lead' => 'Within a major, an update is two commands — or none, if you let Partitura update itself every night. A new major is always your decision.',
    'og' => ['title' => 'Upgrading Partitura', 'kicker' => 'Docs · Reference'],
    'body' => function () { ?>

<h2 id="within-a-major">Within a major</h2>
<?= code('composer update andreapollastri/partitura symfony/ai-mate --with-dependencies
php bin/console partitura:update
php bin/console partitura:doctor --human', 'bash') ?>
<p><code>partitura:update</code> refreshes the rules behind the skills, the task templates, the integrations guide, and the packaged design systems (<code>--preserve-design-systems</code> keeps yours), copies your custom skills to the agents again, realigns the forecast, then has Symfony AI Mate discover what the packages bring. It never touches <code>config.yaml</code>, the PRD, the plans, the domain docs, or your skills.</p>

<h2>Updates by themselves</h2>
<p>Partitura can keep itself current within the constraint of your <code>composer.json</code>:</p>
<?= code('php bin/console partitura:self-update check          # what Packagist has, and what the constraint lets in
php bin/console partitura:self-update apply          # composer update, then partitura:update in a new process
php bin/console partitura:self-update apply --force  # the same even when nothing is newer
php bin/console partitura:self-update auto --on      # every night: gives the line for the crontab', 'bash') ?>
<p>Symfony has no scheduler that is always running, so <code>auto --on</code> answers with one line to put in the crontab of the machine, at a minute of the night that is the project’s own. The run waits while <code>composer.json</code> or <code>composer.lock</code> has uncommitted changes, and never happens in production. A new major is announced, never installed by itself.</p>
<p>Admins do the same from the <strong>Updates</strong> page — opened from the version number at the foot of the sidebar, with a dot when a release is ready — which also shows the last run and its log. Started from the page, the update runs as it would from your shell: with your home directory, the PHP of the project, and a <code>composer.phar</code> at the root of the project when there is one. When the web server does not find Composer, name it in <code>.env.local</code>: <code>PARTITURA_COMPOSER=/full/path/to/composer</code>.</p>
<?= shot('updates', 'The Updates page: the installed version, the newest release, check, update, force update, and nightly updates', ['url' => 'fernway.test/partitura/updates']) ?>

<h2 id="symfony-php-and-database">Symfony, PHP, and the database</h2>
<p>Three skills move the project to a new version, and all three start the same way: a <strong>readiness report</strong> with the criticalities — <code>blocker</code>, <code>high</code>, <code>medium</code>, <code>low</code> — and nothing changes until you choose to upgrade now, add it to the backlog, or stop at the report.</p>
<?= code('php bin/console partitura:stack                                   # Symfony, PHP, database, packages, with support windows
php bin/console partitura:upgrade-check --symfony=8.2 --report
php bin/console partitura:upgrade-check --php=8.4
php bin/console partitura:upgrade-check --db=pgsql:17 --db-from=mysql:8.0', 'bash') ?>
<ul>
  <li><strong><code>/mate-partitura-symfony-upgrade</code></strong> follows the way Symfony is made to be upgraded: the last minor of your branch first, its deprecations brought to zero — the ones of the container, of the tests, of the code — then the next major, whose only novelty is that they are gone. It asks Packagist which release of each dependency supports the target, moves the components together through <code>extra.symfony.require</code>, names the Rector sets that help, runs the gates after each step, and writes an upgrade report with the rollback.</li>
  <li><strong><code>/mate-partitura-php-upgrade</code></strong> runs the suite on the target, finds the packages that exclude it and the deprecated code, and every file that pins PHP: Docker, CI, Upsun, Clever Cloud, Bref, the Symfony CLI, Yerd, Lerd, DDEV.</li>
  <li><strong><code>/mate-partitura-db-upgrade</code></strong> never touches a shared database: portable code, <code>server_version</code> in step, a rehearsal on a scratch database, the data move, and the cutover runbook.</li>
</ul>
<p>The <strong>About</strong> page shows the same facts: each version with its support window, and the command that checks the next upgrade.</p>
<?php },
];
