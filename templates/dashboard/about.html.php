<?php

use Carbon\Carbon;
use Partitura\Support\SupportPolicy;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'About') ?>

<?php $this->push('styles') ?>
<style>
    .about-page { display: flex; flex-direction: column; gap: 20px; }
    .about-page .page-head { margin-bottom: 0; }

    .flash--info { --tone: var(--primary); color: var(--accent-foreground); }

    .support-grid {
        display: grid;
        gap: 14px;
        grid-template-columns: minmax(0, 1fr);
    }

    @media (min-width: 640px) { .support-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1200px) { .support-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }

    .support-card { display: flex; flex-direction: column; gap: 10px; padding: 16px 18px; min-width: 0; }
    .support-card .eyebrow { margin: 0; }

    .support-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; flex-wrap: wrap; }

    .support-version {
        font-size: 1.55rem;
        font-weight: 650;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    .support-note { margin: 0; color: var(--muted-foreground); font-size: 0.8rem; line-height: 1.45; }

    /* A state is a word beside a colour, never the colour alone. */
    .state-chip {
        --tone: var(--status-todo);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px 3px 9px;
        border-radius: 999px;
        background: color-mix(in srgb, var(--tone) 16%, transparent);
        color: color-mix(in srgb, var(--tone) 55%, var(--foreground));
        font-size: 0.72rem;
        font-weight: 650;
        white-space: nowrap;
    }

    .state-chip::before { content: ''; width: 7px; height: 7px; border-radius: 999px; background: var(--tone); }
    .state-chip.is-active { --tone: var(--ok-fill); }
    .state-chip.is-security { --tone: var(--warn-fill); }
    .state-chip.is-eol { --tone: var(--danger-fill); }
    .state-chip.is-ending { --tone: var(--warn-fill); }

    .lifecycle { position: relative; height: 8px; margin: 6px 0 2px; border-radius: 999px; background: var(--accent); }
    .lifecycle span { position: absolute; top: 0; bottom: 0; }
    .lifecycle .seg-active { background: color-mix(in srgb, var(--ok-fill) 75%, transparent); border-radius: 999px 0 0 999px; }
    .lifecycle .seg-security { background: color-mix(in srgb, var(--warn-fill) 75%, transparent); border-radius: 0 999px 999px 0; }
    .lifecycle .seg-active.is-whole { border-radius: 999px; }

    .lifecycle .today {
        top: -5px;
        bottom: -5px;
        width: 2px;
        margin-left: -1px;
        border-radius: 2px;
        background: var(--foreground);
    }

    .lifecycle-dates { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 10px; color: var(--muted-foreground); font-size: 0.72rem; font-variant-numeric: tabular-nums; }
    .lifecycle-dates span { white-space: nowrap; }

    .about-grid {
        display: grid;
        gap: 14px;
        grid-template-columns: minmax(0, 1fr);
    }

    @media (min-width: 900px) { .about-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

    .about-grid > .card, .about-wide { min-width: 0; }
    .about-wide { grid-column: 1 / -1; }

    .panel h3 { margin: 0 0 12px; font-size: 1rem; }

    .facts { margin: 0; font-size: 0.88rem; }
    .facts div { display: grid; grid-template-columns: minmax(110px, 34%) minmax(0, 1fr); gap: 12px; padding: 8px 0; border-top: 1px solid var(--border); }
    .facts div:first-child { border-top: 0; padding-top: 0; }
    .facts dt { color: var(--muted-foreground); }
    .facts dd { margin: 0; overflow-wrap: anywhere; }

    .ext-grid { display: flex; flex-wrap: wrap; gap: 6px; }

    .ext {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border: 1px solid var(--border);
        border-radius: 999px;
        font-family: var(--font-mono);
        font-size: 0.74rem;
        color: var(--foreground);
    }

    .ext.is-missing { color: var(--muted-foreground); border-style: dashed; text-decoration: line-through; text-decoration-color: color-mix(in srgb, var(--muted-foreground) 60%, transparent); }
    .ext .icon { width: 13px; height: 13px; color: var(--ok); }

    .stack-table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
    .stack-table th, .stack-table td { padding: 8px 10px; border-top: 1px solid var(--border); text-align: left; vertical-align: top; }
    .stack-table thead th { border-top: 0; color: var(--muted-foreground); font-size: 0.75rem; font-weight: 650;white-space: nowrap; }
    .stack-table td code { white-space: nowrap; }
    .stack-table .muted { color: var(--muted-foreground); }

    .next-steps { margin: 0; padding-left: 1.1rem; display: flex; flex-direction: column; gap: 8px; font-size: 0.9rem; line-height: 1.55; }
    .next-steps code { white-space: normal; overflow-wrap: anywhere; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $project = $facts['project'];
        $php = $facts['php'];
        $symfony = $facts['symfony'];
        $database = $facts['database'];
        $frontend = $facts['frontend'];
        $tooling = $facts['tooling'];
        $day = fn (?string $date): string => $date ? Carbon::parse($date)->format('M j, Y') : '—';
        $month = fn (?string $date): string => $date ? Carbon::parse($date)->format('M Y') : '';
        $stateLabel = fn (array $support): string => $support['ending'] ? 'Ends in '.$support['days_left'].' days' : SupportPolicy::stateLabel($support['state']);
        $stateClass = fn (array $support): string => $support['ending'] ? 'is-ending' : 'is-'.$support['state'];
        $engineLabel = [
            'mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite', 'sqlsrv' => 'SQL Server', 'oracle' => 'Oracle', 'db2' => 'Db2',
        ];

        // Where the dates of a lifecycle fall on one bar, in percent.
        $lifecycle = function (array $support): ?array {
            if ($support['released'] === null || $support['security_until'] === null) {
                return null;
            }

            $start = strtotime($support['released']);
            $end = strtotime($support['security_until']);
            $span = max(1, $end - $start);
            $at = fn (int $time): float => round(max(0, min(100, ($time - $start) / $span * 100)), 2);
            $active = $support['active_until'] !== null ? $at(strtotime($support['active_until'])) : 100.0;

            return [
                'active' => $active,
                'today' => $at(time()),
                'past' => time() > $end,
            ];
        };

        $cards = [
            ['eyebrow' => 'Framework', 'title' => 'Symfony'.($symfony['support']['lts'] ? ' (LTS)' : ''), 'version' => $symfony['version'], 'support' => $symfony['support'], 'note' => implode('; ', array_filter([$symfony['constraint'] ? 'composer.json asks for '.$symfony['constraint'] : '', $symfony['require'] ? 'Flex holds symfony/* to '.$symfony['require'] : ''])) ?: null],
            ['eyebrow' => 'Runtime', 'title' => 'PHP', 'version' => $php['running'], 'support' => $php['support'], 'note' => 'This page runs on PHP '.$php['running'].' ('.$php['sapi'].')'.($php['constraint'] ? '; composer.json allows '.$php['constraint'] : '').($php['platform'] ? '; Composer resolves for '.$php['platform'] : '')],
            ['eyebrow' => 'Database', 'title' => $engineLabel[$database['engine'] ?? ''] ?? ($database['driver'] !== '' ? $database['driver'] : 'None'), 'version' => $database['version'] ?? ($database['reachable'] === false ? 'Not reachable' : '—'), 'support' => $database['support'], 'note' => $database['default'] !== '' ? 'Connection “'.$database['default'].'”'.($database['database'] ? ' · '.$database['database'] : '') : 'No Doctrine connection in this application'],
            ['eyebrow' => 'Frontend', 'title' => 'Node.js', 'version' => $frontend['node'] ?? 'Not pinned', 'support' => $frontend['node_support'], 'note' => $frontend['node'] ? 'Pinned in .nvmrc, .node-version, or package.json' : 'No .nvmrc, .node-version, or engines.node'],
        ];

        $next = [];

        if (($symfony['support']['cycle'] ?? null) !== null && ! $symfony['support']['is_latest']) {
            $next[] = ['skill' => '/mate-partitura-symfony-upgrade', 'what' => 'Symfony '.$symfony['support']['cycle'].' → '.$symfony['support']['latest'], 'command' => 'php bin/console partitura:upgrade-check --symfony='.$symfony['support']['latest']];

            // The other choice: the release that is looked after for years.
            $lts = SupportPolicy::currentLts();

            if ($lts !== null && version_compare($lts, $symfony['support']['cycle'], '>')) {
                $next[] = ['skill' => '/mate-partitura-symfony-upgrade', 'what' => 'Symfony '.$symfony['support']['cycle'].' → '.$lts.' LTS', 'command' => 'php bin/console partitura:upgrade-check --symfony='.$lts];
            }
        }

        if (($php['support']['cycle'] ?? null) !== null && ! $php['support']['is_latest']) {
            $next[] = ['skill' => '/mate-partitura-php-upgrade', 'what' => 'PHP '.$php['support']['cycle'].' → '.$php['support']['latest'], 'command' => 'php bin/console partitura:upgrade-check --php='.$php['support']['latest']];
        }

        if (is_array($database['support'] ?? null) && $database['support']['cycle'] !== null && ! $database['support']['is_latest']) {
            $next[] = ['skill' => '/mate-partitura-db-upgrade', 'what' => ($engineLabel[$database['engine']] ?? $database['engine']).' '.$database['support']['cycle'].' → '.$database['support']['latest'], 'command' => 'php bin/console partitura:upgrade-check --db='.$database['engine'].':'.$database['support']['latest']];
        }
?>

    <div class="about-page">
        <header class="page-head">
            <div>
                <h2>About</h2>
                <p class="sub">What <strong><?= $this->e($project['name']) ?></strong> runs on, and where each version stands in its upstream support window. Read live from this application, <code>composer.lock</code>, and the files around it.</p>
                <div class="chips" style="margin-top: 12px">
                    <span class="chip current"><?= $this->e($project['environment']) ?></span>
                    <?php if ($project['debug']): ?>
                        <span class="chip stale">Debug on</span>
                    <?php endif ?>
                    <span class="chip">Partitura <?= $this->e($project['partitura']) ?></span>
                    <span class="chip">Lifecycle table of <?= $this->e($day($facts['support_table'])) ?></span>
                </div>
            </div>
            <div class="page-actions">
                <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.sbom')) ?>"><?= $this->icon('archive') ?>Dependencies (SBOM)</a>
            </div>
        </header>

        <?php foreach ($facts['alerts'] as $alert): ?>
            <div class="<?= $this->classes(['flash', 'flash--error' => $alert['level'] === 'critical', 'flash--warn' => $alert['level'] === 'warning', 'flash--info' => $alert['level'] === 'info']) ?>" role="<?= $this->e($alert['level'] === 'critical' ? 'alert' : 'status') ?>">
                <strong><?= $this->e($alert['message']) ?></strong>
            </div>
        <?php endforeach ?>

        <section class="support-grid" aria-label="Support windows">
            <?php foreach ($cards as $card): ?>
                <?php $support = $card['support']; $bar = is_array($support) ? $lifecycle($support) : null; ?>
                <article class="card support-card">
                    <p class="eyebrow"><?= $this->e($card['eyebrow']) ?></p>
                    <div class="support-head">
                        <div>
                            <div class="metric-label" style="margin: 0"><?= $this->e($card['title']) ?></div>
                            <div class="support-version"><?= $this->e($card['version']) ?></div>
                        </div>
                        <?php if (is_array($support)): ?>
                            <span class="state-chip <?= $this->e($stateClass($support)) ?>"><?= $this->e($stateLabel($support)) ?></span>
                        <?php endif ?>
                    </div>
                    <?php if ($bar !== null): ?>
                        <div class="lifecycle" role="img" aria-label="<?= $this->e($support['label']) ?> <?= $this->e($support['cycle']) ?>: released <?= $this->e($day($support['released'])) ?><?= $this->e($support['active_until'] ? ', bug fixes until '.$day($support['active_until']) : '') ?>, security fixes until <?= $this->e($day($support['security_until'])) ?>">
                            <span class="<?= $this->classes(['seg-active', 'is-whole' => $bar['active'] >= 100]) ?>" style="left: 0; width: <?= $this->e($bar['active']) ?>%"></span>
                            <?php if ($bar['active'] < 100): ?>
                                <span class="seg-security" style="left: <?= $this->e($bar['active']) ?>%; width: <?= $this->e(100 - $bar['active']) ?>%"></span>
                            <?php endif ?>
                            <span class="today" style="left: <?= $this->e($bar['today']) ?>%" title="Today"></span>
                        </div>
                        <div class="lifecycle-dates">
                            <span title="Released <?= $this->e($day($support['released'])) ?>"><?= $this->e($month($support['released'])) ?></span>
                            <?php if ($support['active_until']): ?>
                                <span title="Bug fixes until <?= $this->e($day($support['active_until'])) ?>">fixes → <?= $this->e($month($support['active_until'])) ?></span>
                            <?php endif ?>
                            <span title="Security fixes until <?= $this->e($day($support['security_until'])) ?>">security → <?= $this->e($month($support['security_until'])) ?></span>
                        </div>
                        <p class="support-note">
                            <?php if ($support['is_latest']): ?>
                                The newest <?= $this->e($support['label']) ?> the table knows.
                            <?php else: ?>
                                Newest: <?= $this->e($support['label']) ?> <?= $this->e($support['latest']) ?>.
                            <?php endif ?>
                            <?php if ($support['php']): ?>
                                Asks for PHP <?= $this->e($support['php']) ?> or newer.
                            <?php endif ?>
                        </p>
                    <?php elseif (is_array($support) && $support['state'] === 'unknown'): ?>
                        <p class="support-note"><?= $this->e($support['label']) ?> <?= $this->e($support['cycle']) ?> is not in the lifecycle table of this Partitura.</p>
                    <?php endif ?>
                    <?php if ($card['note']): ?>
                        <p class="support-note"><?= $this->e($card['note']) ?></p>
                    <?php endif ?>
                </article>
            <?php endforeach ?>
        </section>

        <div class="about-grid">
            <section class="card panel">
                <h3>Project</h3>
                <dl class="facts">
                    <div><dt>Name</dt><dd><?= $this->e($project['name']) ?></dd></div>
                    <?php if ($project['package']): ?>
                        <div><dt>Package</dt><dd><code><?= $this->e($project['package']) ?></code></dd></div>
                    <?php endif ?>
                    <?php if ($project['description']): ?>
                        <div><dt>Description</dt><dd><?= $this->e($project['description']) ?></dd></div>
                    <?php endif ?>
                    <div><dt>Environment</dt><dd><?= $this->e($project['environment']) ?><?= $this->e($project['debug'] ? ' · debug on' : '') ?></dd></div>
                    <div><dt>URL</dt><dd><?= $this->e($project['url'] !== '' ? $project['url'] : '—') ?></dd></div>
                    <div><dt>Timezone · locale</dt><dd><?= $this->e($project['timezone']) ?> · <?= $this->e($project['locale']) ?></dd></div>
                    <div><dt>Symfony</dt><dd><?= $this->e($symfony['version']) ?><?= $this->e($symfony['running'] !== $symfony['version'] ? ' (running '.$symfony['running'].')' : '') ?><?= $this->e($symfony['bundles'] !== [] ? ' · '.count($symfony['bundles']).' bundles' : '') ?></dd></div>
                    <div><dt>Lock file</dt><dd><?= $this->e($project['composer_lock'] ? 'composer.lock present' : 'No composer.lock: versions are not fixed') ?></dd></div>
                </dl>
            </section>

            <section class="card panel">
                <h3>Runtime</h3>
                <dl class="facts">
                    <div><dt>PHP</dt><dd><?= $this->e($php['running']) ?> · <?= $this->e($php['sapi']) ?></dd></div>
                    <div><dt>composer.json</dt><dd><?= $this->e($php['constraint'] ? 'requires PHP '.$php['constraint'] : 'no PHP requirement') ?><?= $this->e($php['platform'] ? ' · platform '.$php['platform'] : '') ?></dd></div>
                    <?php if ($symfony['php_range']): ?>
                        <div><dt>Symfony <?= $this->e($symfony['minor']) ?> asks for</dt><dd>PHP <?= $this->e($symfony['php_range'][0]) ?> or newer<?= $this->e($symfony['php_supported'] === false ? ' — not the PHP this runs on' : '') ?></dd></div>
                    <?php endif ?>
                    <div><dt>Limits</dt><dd>memory <?= $this->e($php['ini']['memory_limit']) ?> · upload <?= $this->e($php['ini']['upload_max_filesize']) ?> · post <?= $this->e($php['ini']['post_max_size']) ?> · OPcache <?= $this->e($php['ini']['opcache'] ? 'on' : 'off') ?></dd></div>
                </dl>
                <h3 style="margin-top: 16px">Extensions</h3>
                <div class="ext-grid">
                    <?php foreach ($php['extensions'] as $extension => $loaded): ?>
                        <span class="<?= $this->classes(['ext', 'is-missing' => ! $loaded]) ?>" title="<?= $this->e($loaded ? 'Loaded' : 'Not loaded') ?>"><?php if ($loaded): ?><?= $this->icon('check') ?><?php endif ?><?= $this->e($extension) ?></span>
                    <?php endforeach ?>
                </div>
            </section>

            <section class="card panel">
                <h3>Database</h3>
                <dl class="facts">
                    <div><dt>Connection</dt><dd><?= $this->e($database['default'] !== '' ? $database['default'] : '—') ?> · <?= $this->e($database['driver'] !== '' ? $database['driver'] : '—') ?></dd></div>
                    <div><dt>Server</dt><dd>
                        <?php if ($database['reachable'] === true): ?>
                            <?= $this->e($database['server']) ?>
                        <?php elseif ($database['reachable'] === false): ?>
                            Did not answer<?= $this->e($database['error'] ? ': '.$database['error'] : '') ?>
                        <?php else: ?>
                            —
                        <?php endif ?>
                    </dd></div>
                    <?php if ($database['database']): ?>
                        <div><dt>Database</dt><dd><?= $this->e($database['database']) ?></dd></div>
                    <?php endif ?>
                    <?php if ($database['host']): ?>
                        <div><dt>Host</dt><dd><?= $this->e($database['host']) ?><?= $this->e($database['port'] ? ':'.$database['port'] : '') ?></dd></div>
                    <?php endif ?>
                    <?php if ($database['charset'] || $database['collation']): ?>
                        <div><dt>Charset</dt><dd><?= $this->e($database['charset'] ?? '—') ?><?= $this->e($database['collation'] ? ' · '.$database['collation'] : '') ?></dd></div>
                    <?php endif ?>
                    <?php if (! ($secrets_visible ?? true)): ?>
                        <div><dt>Host · name</dt><dd><span class="hint">Shown to admins: where the database lives is the environment of the server.</span></dd></div>
                    <?php endif ?>
                    <div><dt>Connections</dt><dd><?= $this->e($database['connections'] === [] ? '—' : implode(' · ', array_map(fn ($name, $driver) => $name.($driver !== '' && $driver !== $name ? ' ('.$driver.')' : ''), array_keys($database['connections']), $database['connections']))) ?></dd></div>
                </dl>
            </section>

            <section class="card panel">
                <h3>Drivers</h3>
                <dl class="facts">
                    <?php if (array_filter($facts['drivers']) === []): ?>
                        <div><dt>—</dt><dd>Nothing in config/packages says</dd></div>
                    <?php endif ?>
                    <?php foreach ($facts['drivers'] as $service => $driver): ?>
                        <?php if ($driver !== null): ?>
                            <div><dt><?= $this->e(ucfirst($service)) ?></dt><dd><code><?= $this->e($driver) ?></code></dd></div>
                        <?php endif ?>
                    <?php endforeach ?>
                </dl>
            </section>

            <section class="card panel about-wide">
                <h3>Packages that shape an upgrade</h3>
                <?php if ($facts['packages'] === []): ?>
                    <p class="hint" style="margin: 0">None of the packages Partitura tracks is installed<?= $this->e($project['composer_lock'] ? '' : ', or composer.lock is missing') ?>.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="stack-table">
                            <thead><tr><th>Package</th><th>Role</th><th>Installed</th><th>Constraint</th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($facts['packages'] as $package): ?>
                                    <tr>
                                        <td><strong><?= $this->e($package['label']) ?></strong><br><code class="muted"><?= $this->e($package['name']) ?></code></td>
                                        <td><?= $this->e($package['role']) ?></td>
                                        <td><code><?= $this->e($package['version']) ?></code></td>
                                        <td><?= $package['constraint'] ? '<code>'.$this->e($package['constraint']).'</code>' : '<span class="muted">'.($package['direct'] ? '—' : 'transitive').'</span>' ?></td>
                                        <td>
                                            <?php if ($package['dev']): ?><span class="chip">dev</span><?php endif ?>
                                            <?php if ($package['abandoned'] !== false): ?><span class="state-chip is-eol">Abandoned</span><?php endif ?>
                                        </td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif ?>
            </section>

            <section class="card panel">
                <h3>Frontend</h3>
                <dl class="facts">
                    <div><dt>In this repository</dt><dd><?= $this->e($frontend['package_json'] ? ($frontend['package_manager'] ?? 'npm').' · '.$frontend['dependencies'].' declared dependencies' : ($frontend['importmap'] !== null ? 'importmap.php · '.$frontend['importmap'].' packages' : 'No package.json')) ?></dd></div>
                    <?php if ($frontend['stack'] !== []): ?>
                        <div><dt>Stack</dt><dd><?= $this->e(implode(' · ', array_map(fn (array $item): string => $item['label'].' '.$item['constraint'], $frontend['stack']))) ?></dd></div>
                    <?php endif ?>
                    <div><dt>Node</dt><dd><?= $this->e($frontend['node'] ?? 'Not pinned') ?></dd></div>
                    <div><dt>Companion</dt><dd>
                        <?php if ($frontend['companion']['configured']): ?>
                            <?= $this->e($frontend['companion']['repository']) ?><?= $this->e($frontend['companion']['stack'] ? ' · '.$frontend['companion']['stack'] : '') ?> · <?= $this->e($frontend['companion']['mode']) ?><?= $this->e($frontend['companion']['projects'] !== [] ? ' · '.implode(', ', $frontend['companion']['projects']) : '') ?>
                        <?php else: ?>
                            Not linked
                        <?php endif ?>
                    </dd></div>
                </dl>
            </section>

            <section class="card panel">
                <h3>Tooling</h3>
                <dl class="facts">
                    <div><dt>Git</dt><dd>
                        <?php if ($tooling['git']['repository']): ?>
                            <?= $this->e($tooling['git']['branch'] ?? 'detached') ?><?= $this->e($tooling['git']['commit'] ? ' · '.$tooling['git']['commit'] : '') ?><?= $this->e($tooling['git']['subject'] ? ' — '.$tooling['git']['subject'] : '') ?>
                        <?php else: ?>
                            Not a git repository
                        <?php endif ?>
                    </dd></div>
                    <?php if ($tooling['git']['remote']): ?>
                        <div><dt>Remote</dt><dd><?= $this->e($tooling['git']['remote']) ?></dd></div>
                    <?php endif ?>
                    <div><dt>CI</dt><dd><?= $this->e($tooling['ci'] !== [] ? implode(' · ', $tooling['ci']) : 'None found') ?></dd></div>
                    <div><dt>Runs on</dt><dd><?= $this->e($tooling['deploy'] !== [] ? implode(' · ', $tooling['deploy']) : 'Nothing in the repository says') ?></dd></div>
                </dl>
            </section>

            <section class="card panel about-wide">
                <h3>Files that pin a version</h3>
                <p class="hint" style="margin: -6px 0 12px">An upgrade changes these in the same commit as the code, or the servers keep running the old version.</p>
                <?php if ($facts['pins'] === []): ?>
                    <p class="hint" style="margin: 0">No Dockerfile, compose file, CI job, or version file pins PHP, Symfony, Node, or the database.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="stack-table">
                            <thead><tr><th>File</th><th>Pins</th><th>Version</th><th>Line</th></tr></thead>
                            <tbody>
                                <?php foreach ($facts['pins'] as $pin): ?>
                                    <tr>
                                        <td><code><?= $this->e($pin['file']) ?>:<?= $this->e($pin['line']) ?></code></td>
                                        <td><?= $this->e(SupportPolicy::label($pin['kind'])) ?></td>
                                        <td><code><?= $this->e($pin['value']) ?></code></td>
                                        <td class="muted"><code><?= $this->e($pin['text']) ?></code></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif ?>
            </section>

            <section class="card panel about-wide">
                <h3>Upgrades</h3>
                <?php if ($next === []): ?>
                    <p class="hint" style="margin: 0 0 10px">Symfony, PHP, and the database are on the newest versions the lifecycle table knows.</p>
                <?php endif ?>
                <ul class="next-steps">
                    <?php foreach ($next as $step): ?>
                        <li><strong><?= $this->e($step['what']) ?></strong> — <code><?= $this->e($step['skill']) ?></code> plans and runs it, with a readiness report first: <code><?= $this->e($step['command']) ?></code></li>
                    <?php endforeach ?>
                    <li>Switch engine (MySQL → PostgreSQL, MySQL → MariaDB, …) — <code>/mate-partitura-db-upgrade</code>, readiness with <code>php bin/console partitura:upgrade-check --db=pgsql:<?= $this->e(SupportPolicy::latest('pgsql')) ?></code></li>
                    <li>The same facts as JSON, for an agent or a script: <code>php bin/console partitura:stack</code></li>
                </ul>
            </section>
        </div>
    </div>
<?php $this->stop() ?>
