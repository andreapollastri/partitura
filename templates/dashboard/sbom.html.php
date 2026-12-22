<?php

use Carbon\Carbon;
use Partitura\Service\VendorAuditService;
use Partitura\Support\Collection;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'SBOM') ?>

<?php $this->push('styles') ?>
<style>
    .sbom-page { display: flex; flex-direction: column; gap: 20px; }
    .sbom-page .page-head, .sbom-page .metrics { margin-bottom: 0; }
    .sbom-page .page-head > :first-child { flex-basis: 520px; }
    .sbom-page form { margin: 0; }

    .sev { --tone: var(--status-todo); }
    .sev-critical { --tone: var(--danger-fill); }
    .sev-high { --tone: #ec835a; }
    .sev-medium { --tone: var(--warn-fill); }
    .sev-low { --tone: var(--status-todo); }
    .sev-unknown { --tone: var(--input); }

    .sev-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        flex: none;
        min-width: 84px;
        padding: 3px 10px 3px 9px;
        border-radius: 999px;
        background: color-mix(in srgb, var(--tone) 16%, transparent);
        color: color-mix(in srgb, var(--tone) 52%, var(--foreground));
        font-size: 0.75rem;
        font-weight: 650;
    }

    .sev-chip::before { content: ''; width: 7px; height: 7px; border-radius: 999px; background: var(--tone); }

    .verdict {
        --tone: var(--warn-fill);
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 16px 18px;
        border: 1px solid color-mix(in srgb, var(--tone) 40%, var(--border));
        border-radius: var(--radius-xl);
        background: color-mix(in srgb, var(--tone) 9%, var(--card));
    }

    .verdict.is-pass { --tone: var(--ok-fill); }
    .verdict.is-fail { --tone: var(--danger-fill); }
    .verdict.is-none { --tone: var(--primary); }
    .verdict .icon { flex: none; width: 22px; height: 22px; margin-top: 1px; color: color-mix(in srgb, var(--tone) 70%, var(--foreground)); }
    .verdict strong { display: block; font-size: 1.02rem; font-weight: 650; }
    .verdict p { margin: 3px 0 0; color: var(--foreground); font-size: 0.9rem; line-height: 1.5; max-width: 90ch; }

    .metric-value { font-variant-numeric: tabular-nums; }

    .inventories { display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 760px) { .inventories { grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); } }

    .inventory { padding: 16px 18px; display: flex; flex-direction: column; gap: 6px; min-width: 0; }
    .inventory h3 { margin: 0; font-size: 0.98rem; }
    .inventory .count { font-size: 1.5rem; font-weight: 650; font-variant-numeric: tabular-nums; }
    .inventory p { margin: 0; color: var(--muted-foreground); font-size: 0.82rem; line-height: 1.45; overflow-wrap: anywhere; }
    .inventory .problem { color: var(--warn); }

    .section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px 16px; flex-wrap: wrap; margin-bottom: 12px; }
    .section-head h3 { margin: 0; font-size: 1.02rem; }
    .section-head .hint { margin: 0; }

    .vuln-list { padding: 0; overflow: hidden; }
    .vuln { border-top: 1px solid var(--border); }
    .vuln:first-child { border-top: 0; }

    .vuln > summary {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 8px 14px;
        padding: 14px 18px;
        cursor: pointer;
        list-style: none;
    }

    .vuln > summary::-webkit-details-marker { display: none; }
    .vuln > summary:hover, .vuln[open] > summary { background: var(--muted); }
    .vuln-title strong { display: block; font-size: 0.95rem; font-weight: 600; overflow-wrap: anywhere; }
    .vuln-title small { display: block; margin-top: 2px; color: var(--muted-foreground); font-size: 0.78rem; }
    .vuln-fixed { font-size: 0.8rem; color: var(--foreground); white-space: nowrap; }

    @media (max-width: 639px) {
        .vuln > summary { grid-template-columns: minmax(0, 1fr) auto; }
        .vuln > summary .sev-chip { justify-self: start; }
        .vuln > summary .vuln-title { grid-column: 1 / -1; grid-row: 2; }
    }

    .vuln-body { padding: 4px 18px 18px; background: var(--muted); display: flex; flex-direction: column; gap: 12px; }
    .vuln-body h4 { margin: 0 0 4px; color: var(--muted-foreground); font-size: 0.75rem; font-weight: 650;}
    .vuln-body pre { margin: 0; padding: 10px 12px; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--card); font-size: 0.82rem; white-space: pre-wrap; overflow-wrap: anywhere; }

    .advisories { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
    .advisories th, .advisories td { padding: 7px 8px; border-top: 1px solid var(--border); text-align: left; vertical-align: top; }
    .advisories thead th { border-top: 0; color: var(--muted-foreground); font-size: 0.75rem; font-weight: 650;}
    .advisories td:first-child { white-space: nowrap; }

    .state { display: inline-flex; padding: 2px 9px; border-radius: 999px; border: 1px solid var(--border); font-size: 0.72rem; font-weight: 600; white-space: nowrap; }
    .state.is-open { border-color: color-mix(in srgb, var(--warn-fill) 55%, var(--border)); color: var(--warn); }
    .state.is-in_backlog { border-color: color-mix(in srgb, var(--primary) 45%, var(--border)); color: var(--accent-foreground); }
    .state.is-waived { color: var(--muted-foreground); }

    .history { display: flex; align-items: flex-end; gap: 6px; height: 64px; padding: 4px 0; }
    .history-bar { display: flex; flex-direction: column-reverse; width: 18px; min-height: 3px; border-radius: 4px 4px 2px 2px; overflow: hidden; background: var(--accent); }
    .history-bar span { display: block; width: 100%; }
    .history-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 8px; color: var(--muted-foreground); font-size: 0.76rem; }
    .history-legend i { display: inline-block; width: 9px; height: 9px; margin-right: 5px; border-radius: 2px; background: var(--tone); vertical-align: -1px; }

    .license-bar { display: flex; height: 12px; border-radius: 999px; overflow: hidden; background: var(--accent); }
    .license-bar span { display: block; height: 100%; }
    .lc-permissive { --tone: var(--ok-fill); }
    .lc-weak-copyleft { --tone: var(--warn-fill); }
    .lc-strong-copyleft { --tone: var(--danger-fill); }
    .lc-unknown { --tone: var(--input); }
    .license-bar span, .license-key i { background: var(--tone); }
    .license-key { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 10px 0 0; padding: 0; list-style: none; font-size: 0.8rem; color: var(--foreground); }
    .license-key i { display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 3px; vertical-align: -1px; }

    .license-grid { display: grid; gap: 18px; grid-template-columns: minmax(0, 1fr); margin-top: 16px; }
    @media (min-width: 900px) { .license-grid { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
    .license-grid h4 { margin: 0 0 8px; font-size: 0.86rem; }
    .compact-list { margin: 0; padding: 0; list-style: none; font-size: 0.85rem; }
    .compact-list li { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-top: 1px solid var(--border); }
    .compact-list li:first-child { border-top: 0; }
    .compact-list small { color: var(--muted-foreground); }

    .tools { display: flex; align-items: end; justify-content: space-between; gap: 10px 16px; flex-wrap: wrap; margin-bottom: 12px; }
    .tools .field { flex: 1 1 240px; max-width: 380px; margin: 0; }
    .toggles { display: flex; flex-wrap: wrap; gap: 6px; }

    .toggle {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 34px;
        padding: 0 12px;
        border: 1px solid var(--input);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font: inherit;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
    }

    .toggle b { color: var(--muted-foreground); font-weight: 600; font-variant-numeric: tabular-nums; }
    .toggle:hover { border-color: var(--primary); color: var(--primary); }
    .toggle[aria-pressed="true"] { border-color: color-mix(in srgb, var(--primary) 55%, var(--border)); background: var(--secondary); color: var(--accent-foreground); }

    .components { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
    .components th, .components td { padding: 8px 10px; border-top: 1px solid var(--border); text-align: left; vertical-align: top; }
    .components thead th { position: sticky; top: 0; z-index: 1; border-top: 0; background: var(--card); color: var(--muted-foreground); font-size: 0.75rem; font-weight: 650;white-space: nowrap; }
    .components td.name { overflow-wrap: anywhere; min-width: 180px; }
    .components td.name small { display: block; color: var(--muted-foreground); font-size: 0.74rem; }
    .components tr[hidden] { display: none; }
    .components-scroll { max-height: 70vh; overflow: auto; }
    .muted { color: var(--muted-foreground); }
    .none { padding: 26px 16px; text-align: center; color: var(--muted-foreground); }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $totals = $inventory['totals'];
        $licenses = $inventory['licenses'];
        $when = fn (?string $iso): string => $iso ? Carbon::parse($iso)->format('M j, Y · H:i') : '—';
        $inventoryLabels = (new Collection($inventory['inventories']))->mapWithKeys(fn ($item) => [$item['id'] => $item['label']])->all();
        $vulnerablePackages = $audit ? count(array_filter($audit['packages'], fn ($package) => $package['open'] > 0)) : null;
        $copyleft = ($licenses['classes']['weak-copyleft'] ?? 0) + ($licenses['classes']['strong-copyleft'] ?? 0);
        $severityWord = ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low', 'unknown' => 'Unrated'];
        $stateWord = ['open' => 'Open', 'in_backlog' => 'In the backlog', 'waived' => 'Waived'];
        $history = $audit ? array_slice($audit['history'], -16) : [];
        $historyMax = max(1, ...array_map(fn ($row) => (int) ($row['critical'] ?? 0) + (int) ($row['high'] ?? 0) + (int) ($row['medium'] ?? 0) + (int) ($row['low'] ?? 0) + (int) ($row['unknown'] ?? 0), $history ?: [[]]));
        $classWord = ['permissive' => 'Permissive', 'weak-copyleft' => 'Weak copyleft', 'strong-copyleft' => 'Strong copyleft', 'unknown' => 'Not declared'];
        $classTotal = max(1, array_sum($licenses['classes']));
?>

    <div class="sbom-page">
        <header class="page-head">
            <div>
                <h2>SBOM</h2>
                <p class="sub">Every package the project ships — the PHP of Composer, the JavaScript of this repository, and the external frontend the companion links — read from the lockfiles, with its license and its known vulnerabilities.</p>
                <div class="chips" style="margin-top: 12px">
                    <?php foreach ($inventory['inventories'] as $item): ?>
                        <span class="chip"><?= $this->e($item['label']) ?> · <?= $this->e(number_format($item['count'])) ?></span>
                    <?php endforeach ?>
                    <?php if ($audit): ?>
                        <span class="chip">Checked <?= $this->e($when($audit['checked_at'])) ?></span>
                    <?php endif ?>
                </div>
            </div>
            <div class="page-actions">
                <form method="post" action="<?= $this->e($this->url('partitura.dashboard.sbom.audit')) ?>">
                    <?= $this->csrf() ?>
                    <button type="submit" class="btn" title="Send the name and version of each package to OSV.dev and list the advisories that affect them"><?= $this->icon('refresh') ?>Check vulnerabilities</button>
                </form>
                <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.sbom.download')) ?>" title="The bill of materials with licenses and vulnerabilities, as Markdown"><?= $this->icon('download') ?>SBOM (.md)</a>
                <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.sbom.cyclonedx')) ?>" title="CycloneDX 1.5 JSON, for Dependency-Track and other SBOM tools"><?= $this->icon('download') ?>CycloneDX (.json)</a>
                <?php if ($audit): ?>
                    <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.sbom.report')) ?>" title="Each advisory with its fix, for the team"><?= $this->icon('download') ?>Vulnerabilities (.md)</a>
                <?php endif ?>
            </div>
        </header>

        <?php if ($audit === null): ?>
            <div class="verdict is-none" role="status">
                <?= $this->icon('info') ?>
                <div>
                    <strong>Not checked for vulnerabilities yet</strong>
                    <p><em>Check vulnerabilities</em> sends the name and the version of each package — nothing else — to <a href="https://osv.dev" target="_blank" rel="noopener noreferrer">OSV.dev</a>, the open database behind the GitHub advisories, FriendsOfPHP, and npm. From the terminal: <code>php bin/console partitura:vendor-audit</code>; with the agent: <code>/mate-partitura-vendor-check</code>.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="<?= $this->classes(['verdict', 'is-'.strtolower($gate['verdict'])]) ?>" role="status">
                <?= $this->icon($gate['verdict'] === 'PASS' ? 'check' : 'info') ?>
                <div>
                    <strong><?= $this->e(match ($gate['verdict']) { 'PASS' => 'No known vulnerability is open', 'WARN' => 'Open vulnerabilities below the gate', default => 'Vulnerabilities stop a release' }) ?></strong>
                    <p><?= $this->e($gate['summary']) ?> <?= $this->e(number_format($audit['components'])) ?> packages checked against <?= $this->e($audit['source']) ?> on <?= $this->e($when($audit['checked_at'])) ?>. The ship gate stops on an open advisory that is <strong style="display: inline; font-size: inherit"><?= $this->e($gate['fail_on']) ?></strong> or above and was not waived; one in the backlog counts until the package is updated.
                        <?php if ($audit['stale']): ?>
                            <strong style="display: inline; font-size: inherit">The lockfiles changed since: check again.</strong>
                        <?php endif ?>
                    </p>
                </div>
            </div>
        <?php endif ?>

        <section class="metrics" aria-label="Totals">
            <div class="card metric">
                <div class="metric-label">Components</div>
                <div class="metric-value"><?= $this->e(number_format($totals['components'])) ?></div>
                <div class="metric-note"><?= $this->e((new Collection($totals['by_ecosystem']))->map(fn ($count, $ecosystem) => number_format($count).' '.($ecosystem === 'composer' ? 'Composer' : 'npm'))->implode(' · ') ?: 'no lockfile') ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Direct</div>
                <div class="metric-value"><?= $this->e(number_format($totals['direct'])) ?></div>
                <div class="metric-note">asked for by the project; the rest come with them</div>
            </div>
            <div class="card metric">
                <div class="metric-label">Production · development</div>
                <div class="metric-value"><?= $this->e(number_format($totals['prod'])) ?> <span class="muted" style="font-size: 0.9rem">· <?= $this->e(number_format($totals['dev'])) ?></span></div>
                <div class="metric-note"><?= $this->e($totals['components'] - $totals['prod'] - $totals['dev'] > 0 ? number_format($totals['components'] - $totals['prod'] - $totals['dev']).' the lockfile does not say' : 'what ships, and what only builds or tests') ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Vulnerable packages</div>
                <div class="metric-value"><?= $this->e($vulnerablePackages === null ? '—' : number_format($vulnerablePackages)) ?></div>
                <div class="metric-note"><?= $this->e($audit ? number_format($audit['open']).' open advisories' : 'not checked yet') ?></div>
            </div>
            <div class="card metric">
                <div class="metric-label">Copyleft · abandoned</div>
                <div class="metric-value"><?= $this->e(number_format($copyleft)) ?> <span class="muted" style="font-size: 0.9rem">· <?= $this->e(number_format($totals['abandoned'])) ?></span></div>
                <div class="metric-note">licenses that oblige to share code; packages nobody maintains</div>
            </div>
        </section>

        <section class="inventories" aria-label="Inventories">
            <?php foreach ($inventory['inventories'] as $item): ?>
                <article class="card inventory">
                    <h3><?= $this->e($item['label']) ?></h3>
                    <div class="count"><?= $this->e(number_format($item['count'])) ?></div>
                    <p><?= $this->e($item['where']) ?><?= $this->e($item['file'] ? ' · '.$item['file'] : '') ?><?= $this->e($item['manager'] && $item['manager'] !== 'composer' ? ' · '.$item['manager'] : '') ?></p>
                    <?php if ($item['error']): ?>
                        <p class="problem"><?= $this->e($item['error']) ?></p>
                    <?php endif ?>
                    <?php if ($item['note']): ?>
                        <p><?= $this->e($item['note']) ?></p>
                    <?php endif ?>
                </article>
            <?php endforeach ?>
            <?php if (count($inventory['inventories']) < 3): ?>
                <article class="card inventory">
                    <h3>Frontend companion</h3>
                    <p>No external frontend is linked. When the frontend lives in its own repository, link it with <code>/mate-partitura-frontend-companion</code> and its lockfile joins the SBOM.</p>
                </article>
            <?php endif ?>
        </section>

        <?php if ($audit && $audit['packages'] !== []): ?>
            <section>
                <div class="section-head">
                    <h3>Vulnerabilities by package</h3>
                    <p class="hint">Fix them with <code>/mate-partitura-vendor-check</code>: update now, hand to the backlog, or waive with a reason.</p>
                </div>
                <section class="metrics" aria-label="Open advisories by severity" style="margin-bottom: 14px">
                    <?php foreach (VendorAuditService::SEVERITIES as $severity): ?>
                        <?php if ($severity !== 'unknown' || $audit['counts']['unknown'] > 0): ?>
                            <div class="card metric sev sev-<?= $this->e($severity) ?>">
                                <span class="sev-chip"><?= $this->e($severityWord[$severity]) ?></span>
                                <div class="metric-value"><?= $this->e(number_format($audit['counts'][$severity])) ?></div>
                                <div class="metric-note">open <?= $this->e($audit['counts'][$severity] === 1 ? 'advisory' : 'advisories') ?></div>
                            </div>
                        <?php endif ?>
                    <?php endforeach ?>
                </section>
                <div class="card vuln-list">
                    <?php foreach ($audit['packages'] as $package): ?>
                        <?php $packageFindings = array_values(array_filter($audit['findings'], fn ($finding) => $finding['ecosystem'] === $package['ecosystem'] && $finding['package'] === $package['package'] && $finding['version'] === $package['version'])); ?>
                        <details class="vuln sev sev-<?= $this->e($package['severity']) ?>">
                            <summary>
                                <span class="sev-chip"><?= $this->e($severityWord[$package['severity']] ?? $package['severity']) ?></span>
                                <span class="vuln-title">
                                    <strong><?= $this->e($package['package']) ?> <?= $this->e($package['version']) ?></strong>
                                    <small><?= $this->e($package['ecosystem'] === 'composer' ? 'Composer' : 'npm') ?> · <?= $this->e(implode(', ', array_map(fn ($id) => $inventoryLabels[$id] ?? $id, $package['inventories']))) ?><?= $this->e($package['direct'] ? ' · direct' : ' · transitive') ?><?= $this->e($package['scope'] === 'dev' ? ' · dev' : '') ?> · <?= $this->e(count($package['ids'])) ?> <?= $this->e(count($package['ids']) === 1 ? 'advisory' : 'advisories') ?><?= $this->e($package['open'] !== count($package['ids']) ? ' ('.$package['open'].' open)' : '') ?></small>
                                </span>
                                <span class="vuln-fixed"><?= $this->e($package['fixed'] ? 'Fixed in '.$package['fixed'] : 'No fix published') ?></span>
                            </summary>
                            <div class="vuln-body">
                                <div>
                                    <h4>Fix</h4>
                                    <pre><?= $this->e($package['fix']) ?></pre>
                                </div>
                                <div class="table-wrap">
                                    <table class="advisories">
                                        <thead><tr><th>Advisory</th><th>Severity</th><th>Summary</th><th>Decision</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($packageFindings as $finding): ?>
                                                <tr>
                                                    <td><a href="<?= $this->e($finding['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $this->e($finding['id']) ?></a><?php foreach ($finding['aliases'] as $alias): ?><br><small class="muted"><?= $this->e($alias) ?></small><?php endforeach ?></td>
                                                    <td><?= $this->e($severityWord[$finding['severity']] ?? $finding['severity']) ?><?= $this->e($finding['score'] ? ' · '.$finding['score'] : '') ?></td>
                                                    <td><?= $this->e($finding['summary']) ?></td>
                                                    <td><span class="state is-<?= $this->e($finding['state']) ?>"><?= $this->e($finding['state'] === 'in_backlog' ? $finding['spec'] : $stateWord[$finding['state']]) ?></span><?php if ($finding['state'] === 'waived' && $finding['reason']): ?><br><small class="muted"><?= $this->e($finding['reason']) ?></small><?php endif ?></td>
                                                </tr>
                                            <?php endforeach ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </details>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <?php if (count($history) > 1): ?>
            <section class="card panel">
                <div class="section-head">
                    <h3>Checks over time</h3>
                    <p class="hint">Open advisories at each of the last <?= $this->e(count($history)) ?> checks. Kept in <code><?= $this->e($audit['ledger']) ?></code>.</p>
                </div>
                <div class="history" role="img" aria-label="Open advisories per check, oldest first: <?= $this->e(implode(', ', array_map(fn ($row) => (int) ($row['critical'] ?? 0) + (int) ($row['high'] ?? 0) + (int) ($row['medium'] ?? 0) + (int) ($row['low'] ?? 0), $history))) ?>">
                    <?php foreach ($history as $row): ?>
                        <?php $sum = (int) ($row['critical'] ?? 0) + (int) ($row['high'] ?? 0) + (int) ($row['medium'] ?? 0) + (int) ($row['low'] ?? 0) + (int) ($row['unknown'] ?? 0); ?>
                        <div class="history-bar" style="height: <?= $this->e(max(4, round($sum / $historyMax * 100))) ?>%" title="<?= $this->e($when($row['checked_at'] ?? null)) ?> — <?= $this->e($sum) ?> open (<?= $this->e((int) ($row['critical'] ?? 0)) ?> critical, <?= $this->e((int) ($row['high'] ?? 0)) ?> high, <?= $this->e((int) ($row['medium'] ?? 0)) ?> medium, <?= $this->e((int) ($row['low'] ?? 0)) ?> low)">
                            <?php foreach (['critical', 'high', 'medium', 'low'] as $severity): ?>
                                <?php if ((int) ($row[$severity] ?? 0) > 0): ?>
                                    <span class="sev sev-<?= $this->e($severity) ?>" style="flex: <?= $this->e((int) $row[$severity]) ?> 0 0; background: var(--tone)"></span>
                                <?php endif ?>
                            <?php endforeach ?>
                        </div>
                    <?php endforeach ?>
                </div>
                <div class="history-legend">
                    <?php foreach (['critical', 'high', 'medium', 'low'] as $severity): ?>
                        <span class="sev sev-<?= $this->e($severity) ?>"><i></i><?= $this->e($severityWord[$severity]) ?></span>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>

        <section class="card panel">
            <div class="section-head">
                <h3>Licenses</h3>
                <p class="hint">A choice of licenses counts as the most permissive one. The license is read from the lockfile, or from <code>node_modules</code> when it is installed.</p>
            </div>
            <div class="license-bar" role="img" aria-label="<?= $this->e((new Collection($licenses['classes']))->map(fn ($count, $class) => $classWord[$class].' '.$count)->implode(', ')) ?>">
                <?php foreach ($licenses['classes'] as $class => $count): ?>
                    <?php if ($count > 0): ?>
                        <span class="lc-<?= $this->e($class) ?>" style="width: <?= $this->e(round($count / $classTotal * 100, 2)) ?>%" title="<?= $this->e($classWord[$class]) ?>: <?= $this->e($count) ?>"></span>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
            <ul class="license-key">
                <?php foreach ($licenses['classes'] as $class => $count): ?>
                    <li class="lc-<?= $this->e($class) ?>"><i></i><?= $this->e($classWord[$class]) ?> · <?= $this->e(number_format($count)) ?></li>
                <?php endforeach ?>
            </ul>
            <div class="license-grid">
                <div>
                    <h4>Most used</h4>
                    <ul class="compact-list">
                        <?php foreach (array_slice($licenses['licenses'], 0, 10) as $license): ?>
                            <li><span><?= $this->e($license['license']) ?></span><small><?= $this->e(number_format($license['count'])) ?> · <?= $this->e($classWord[$license['class']]) ?></small></li>
                        <?php endforeach ?>
                    </ul>
                </div>
                <div>
                    <h4>Copyleft components</h4>
                    <?php if ($licenses['copyleft'] === []): ?>
                        <p class="hint" style="margin: 0">None.</p>
                    <?php else: ?>
                        <ul class="compact-list">
                            <?php foreach (array_slice($licenses['copyleft'], 0, 12) as $component): ?>
                                <li><span><?= $this->e($component['name']) ?> <small><?= $this->e($component['version']) ?></small></span><small><?= $this->e($component['license']) ?><?= $this->e($component['scope'] ? ' · '.$component['scope'] : '') ?></small></li>
                            <?php endforeach ?>
                        </ul>
                        <?php if (count($licenses['copyleft']) > 12): ?>
                            <p class="hint" style="margin: 8px 0 0">… and <?= $this->e(count($licenses['copyleft']) - 12) ?> more in the export.</p>
                        <?php endif ?>
                    <?php endif ?>
                </div>
            </div>
        </section>

        <section class="card panel">
            <div class="section-head">
                <h3>Components</h3>
                <p class="hint"><?= $this->e(number_format($totals['components'])) ?> packages, one row per name and version.</p>
            </div>
            <?php if ($inventory['components'] === []): ?>
                <div class="empty"><p>No lockfile to read. Run <code>composer install</code> (and the package manager of the frontend) so the versions are fixed.</p></div>
            <?php else: ?>
                <div class="tools">
                    <label class="field">
                        Find a package
                        <input type="search" id="component-filter" placeholder="A name, a license, a version…" autocomplete="off">
                    </label>
                    <div class="toggles" role="group" aria-label="Narrow the list">
                        <button type="button" class="toggle" data-inventory="" aria-pressed="true">All <b><?= $this->e(number_format($totals['components'])) ?></b></button>
                        <?php foreach ($inventory['inventories'] as $item): ?>
                            <?php if ($item['count'] > 0): ?>
                                <button type="button" class="toggle" data-inventory="<?= $this->e($item['id']) ?>" aria-pressed="false"><?= $this->e($item['label']) ?> <b><?= $this->e(number_format($item['count'])) ?></b></button>
                            <?php endif ?>
                        <?php endforeach ?>
                        <button type="button" class="toggle" data-flag="direct" aria-pressed="false">Direct only</button>
                        <?php if ($audit): ?>
                            <button type="button" class="toggle" data-flag="vulnerable" aria-pressed="false">Vulnerable only</button>
                        <?php endif ?>
                    </div>
                </div>
                <div class="components-scroll table-wrap">
                    <table class="components">
                        <thead><tr><th>Package</th><th>Version</th><th>Inventory</th><th>Scope</th><th>License</th><th>Vulnerabilities</th></tr></thead>
                        <tbody>
                            <?php foreach ($inventory['components'] as $component): ?>
                                <?php
                                    $hit = $vulnerable[$component['ecosystem'].'|'.strtolower($component['name']).'|'.$component['version']] ?? null;
                                    $license = $component['license'] !== [] ? implode(' OR ', $component['license']) : '';
?>
                                <tr data-inventory="<?= $this->e($component['inventory']) ?>" data-direct="<?= $this->e($component['direct'] ? '1' : '0') ?>" data-vulnerable="<?= $this->e($hit && $hit['open'] > 0 ? '1' : '0') ?>" data-find="<?= $this->e(strtolower($component['name'].' '.$component['version'].' '.$license.' '.($component['scope'] ?? ''))) ?>">
                                    <td class="name"><strong><?= $this->e($component['name']) ?></strong><?php if ($component['direct']): ?><small>direct<?= $this->e($component['constraint'] ? ' · '.$component['constraint'] : '') ?></small><?php endif ?> <?php if ($component['abandoned'] !== false): ?><small style="color: var(--warn)">abandoned<?= $this->e(is_string($component['abandoned']) ? ' → '.$component['abandoned'] : '') ?></small><?php endif ?></td>
                                    <td><code><?= $this->e($component['version']) ?></code></td>
                                    <td><?= $this->e($inventoryLabels[$component['inventory']] ?? $component['inventory']) ?></td>
                                    <td><?= $this->e($component['scope'] ?? '—') ?></td>
                                    <td><?= $license !== '' ? $this->e($license) : '<span class="muted">—</span>' ?></td>
                                    <td>
                                        <?php if ($hit): ?>
                                            <span class="sev sev-<?= $this->e($hit['severity']) ?>"><span class="sev-chip"><?= $this->e(count($hit['ids'])) ?> · <?= $this->e($severityWord[$hit['severity']] ?? $hit['severity']) ?></span></span>
                                        <?php elseif ($audit): ?>
                                            <span class="muted">none known</span>
                                        <?php endif ?>
                                    </td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                    <p class="none" id="component-none" hidden>No package matches.</p>
                </div>
            <?php endif ?>
        </section>

        <p class="footer-note" style="margin: 0; text-align: left">
            From the terminal: <code>php bin/console partitura:sbom</code> (summary), <code>--write=both</code> to save <code>sbom.md</code> and <code>sbom.cdx.json</code> under the security docs; <code>php bin/console partitura:vendor-audit --gate</code> fails a pipeline on an open advisory. Decisions are kept in <code>.partitura/vendor-audit.yaml</code>: commit it.
        </p>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        const rows = [...document.querySelectorAll('.components tbody tr')];
        const filter = document.getElementById('component-filter');
        const none = document.getElementById('component-none');

        if (rows.length === 0) {
            return;
        }

        const inventoryToggles = [...document.querySelectorAll('.toggle[data-inventory]')];
        const flagToggles = [...document.querySelectorAll('.toggle[data-flag]')];
        let inventory = '';

        const apply = () => {
            const words = (filter ? filter.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
            const flags = flagToggles.filter((toggle) => toggle.getAttribute('aria-pressed') === 'true').map((toggle) => toggle.dataset.flag);
            let shown = 0;

            rows.forEach((row) => {
                const text = row.dataset.find || '';
                const ok = (inventory === '' || row.dataset.inventory === inventory)
                    && flags.every((flag) => row.dataset[flag] === '1')
                    && words.every((word) => text.includes(word));

                row.hidden = !ok;
                shown += ok ? 1 : 0;
            });

            if (none) {
                none.hidden = shown > 0;
            }
        };

        inventoryToggles.forEach((toggle) => toggle.addEventListener('click', () => {
            inventory = toggle.dataset.inventory || '';
            inventoryToggles.forEach((other) => other.setAttribute('aria-pressed', other === toggle ? 'true' : 'false'));
            apply();
        }));

        flagToggles.forEach((toggle) => toggle.addEventListener('click', () => {
            toggle.setAttribute('aria-pressed', toggle.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
            apply();
        }));

        filter?.addEventListener('input', apply);
    })();
</script>
<?php $this->endPush() ?>
