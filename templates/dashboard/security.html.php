<?php

use Carbon\Carbon;
use Partitura\Support\Str;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Security') ?>

<?php $this->push('styles') ?>
<style>
    .security-page { display: flex; flex-direction: column; gap: 20px; }
    .security-page .page-head, .security-page .metrics { margin-bottom: 0; }
    /* Three actions: they go under the words before the words are squeezed. */
    .security-page .page-head > :first-child { flex-basis: 520px; }

    /* Severity is a state, so it is always a word beside the colour. */
    .sev { --tone: var(--status-todo); }
    .sev-critical { --tone: var(--danger-fill); }
    .sev-high { --tone: #ec835a; }
    .sev-medium { --tone: var(--warn-fill); }
    .sev-low { --tone: var(--status-todo); }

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
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 16px 18px;
        border: 1px solid color-mix(in srgb, var(--tone) 40%, var(--border));
        border-radius: var(--radius-xl);
        background: color-mix(in srgb, var(--tone) 9%, var(--card));
        --tone: var(--warn-fill);
    }

    .verdict.is-pass { --tone: var(--ok-fill); }
    .verdict.is-fail { --tone: var(--danger-fill); }
    .verdict .icon { flex: none; width: 22px; height: 22px; margin-top: 1px; }
    .verdict.is-pass .icon { color: var(--ok); }
    .verdict.is-warn .icon { color: var(--warn); }
    .verdict.is-fail .icon { color: var(--danger); }
    .verdict strong { display: block; font-size: 1.02rem; font-weight: 650; }
    .verdict p { margin: 3px 0 0; color: var(--foreground); font-size: 0.9rem; line-height: 1.5; max-width: 84ch; }

    .metric .sev-chip { margin-bottom: 8px; }
    .metric-value { font-variant-numeric: tabular-nums; }

    .tools {
        display: flex;
        align-items: end;
        justify-content: space-between;
        gap: 10px 16px;
        flex-wrap: wrap;
    }

    .tools .field { flex: 1 1 260px; max-width: 420px; }

    .toggles { display: flex; flex-wrap: wrap; gap: 6px; }

    .toggle {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 36px;
        padding: 0 13px;
        border: 1px solid var(--input);
        border-radius: 999px;
        background: var(--card);
        color: var(--foreground);
        font: inherit;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
    }

    .toggle b { color: var(--muted-foreground); font-weight: 600; font-variant-numeric: tabular-nums; }
    .toggle:hover { border-color: var(--primary); color: var(--primary); }

    .toggle[aria-pressed="true"] {
        border-color: color-mix(in srgb, var(--primary) 55%, var(--border));
        background: var(--secondary);
        color: var(--accent-foreground);
    }

    .findings { padding: 0; overflow: hidden; }
    .finding { border-top: 1px solid var(--border); }
    .finding:first-child { border-top: 0; }
    .finding[hidden] { display: none; }

    .finding > summary {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 8px 14px;
        padding: 14px 18px;
        cursor: pointer;
        list-style: none;
    }

    .finding > summary::-webkit-details-marker { display: none; }
    .finding > summary:hover { background: var(--muted); }
    .finding[open] > summary { background: var(--muted); }

    .finding-title { min-width: 0; }
    .finding-title strong { display: block; font-size: 0.95rem; font-weight: 600; overflow-wrap: anywhere; }
    .finding-title small { display: block; margin-top: 2px; color: var(--muted-foreground); font-size: 0.78rem; line-height: 1.4; }

    .state {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        border: 1px solid var(--border);
        background: var(--card);
        color: var(--foreground);
        font-size: 0.72rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .state.is-new { border-color: color-mix(in srgb, var(--warn-fill) 55%, var(--border)); color: var(--warn); }
    .state.is-in_backlog { border-color: color-mix(in srgb, var(--primary) 45%, var(--border)); color: var(--accent-foreground); }
    .state.is-waived, .state.is-false_positive { color: var(--muted-foreground); }

    .scanner-choice { display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 900px) { .scanner-choice { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .scanner-card { display: flex; flex-direction: column; gap: 10px; padding: 20px; }
    .scanner-card h3 { display: flex; align-items: center; gap: 8px; margin: 0; font-size: 1.05rem; }
    .scanner-card p { margin: 0; color: var(--foreground); font-size: 0.9rem; }
    .scanner-card ul { margin: 0; padding-left: 1.1rem; color: var(--foreground); font-size: 0.86rem; line-height: 1.6; }
    .scanner-card pre { margin: 4px 0 0; padding: 10px 12px; overflow-x: auto; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--accent); font-size: 0.8rem; }
    .scanner-card pre code { padding: 0; background: none; font-size: inherit; }
    .scanner-card .kind { padding: 1px 8px; border-radius: 999px; background: var(--accent); color: var(--muted-foreground); font-size: 0.72rem; font-weight: 600; }

    @media (max-width: 639px) {
        .finding > summary { grid-template-columns: minmax(0, 1fr) auto; }
        .finding > summary .sev-chip { justify-self: start; }
        .finding > summary .finding-title { grid-column: 1 / -1; grid-row: 2; }
    }

    .finding-body {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px 28px;
        padding: 4px 18px 20px;
        background: var(--muted);
    }

    @media (min-width: 900px) {
        .finding-body { grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); }
    }

    .finding-body h4 {
        margin: 0 0 4px;
        color: var(--muted-foreground);
        font-size: 0.75rem;
        font-weight: 650;
    }

    .finding-body p { margin: 0 0 14px; font-size: 0.9rem; line-height: 1.6; overflow-wrap: anywhere; }
    .finding-body p:last-child { margin-bottom: 0; }
    .finding-facts { margin: 0; font-size: 0.86rem; }
    .finding-facts div { display: grid; grid-template-columns: 108px minmax(0, 1fr); gap: 10px; padding: 7px 0; border-top: 1px solid var(--border); }
    .finding-facts div:first-child { border-top: 0; padding-top: 0; }
    .finding-facts dt { color: var(--muted-foreground); }
    .finding-facts dd { margin: 0; overflow-wrap: anywhere; }

    .none { padding: 30px 20px; text-align: center; color: var(--muted-foreground); }
    .none[hidden] { display: none; }

    .closed-list { margin: 0; padding: 0; list-style: none; font-size: 0.88rem; }
    .closed-list li { display: flex; flex-wrap: wrap; gap: 4px 10px; padding: 8px 0; border-top: 1px solid var(--border); }
    .closed-list li:first-child { border-top: 0; }
    .closed-list small { color: var(--muted-foreground); }

    .repo-choice { display: flex; align-items: end; gap: 10px 12px; flex-wrap: wrap; }
    .repo-choice .field { flex: 1 1 280px; max-width: 520px; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $findings = is_array($findings ?? null) ? $findings : null;
        $issues = $findings['issues'] ?? [];
        $gate = $findings['gate'] ?? null;
        $repository = $findings['repository'] ?? null;
        $when = fn (?string $iso): string => $iso ? Carbon::parse($iso)->format('M j, Y · H:i') : '—';
        $day = fn (?string $iso): string => $iso ? Carbon::parse($iso)->format('M j, Y') : '—';
        $stateLabel = ['new' => 'No decision yet', 'in_backlog' => 'In the backlog', 'waived' => 'Waived', 'false_positive' => 'False positive'];
        $provider = $provider ?? 'aikido';
        $scanner = $scanner ?? 'Aikido';
        $severities = $findings['severities'] ?? ($provider === 'hackly' ? ['high', 'medium', 'low'] : ['critical', 'high', 'medium', 'low']);
        $cli = 'php bin/console partitura:security-';
        $hacklyStatus = ['open' => 'Open', 'ack' => 'Acknowledged', 'fixed' => 'Fixed', 'false_positive' => 'False positive'];
        $verdictWords = [
            'PASS' => 'Nothing stops a release',
            'WARN' => 'Nothing stops a release, and there is something to look at',
            'FAIL' => 'A release is stopped',
        ];
        $verdictIcon = ['PASS' => 'check', 'WARN' => 'info', 'FAIL' => 'info'];
?>

    <div class="security-page">
        <header class="page-head">
            <div>
                <h2>Security</h2>
                <?php if ($enabled): ?>
                    <p class="sub">What <?= $this->e($scanner) ?> found in this repository<?= $this->e($provider === 'hackly' && ($findings['targets'] ?? []) !== [] ? ' and in the domains linked to it ('.implode(', ', array_column($findings['targets'], 'domain')).')' : '') ?>, and what was decided about each finding. <?= $this->e($scanner) ?> scans on its side; this page reads the result.</p>
                <?php else: ?>
                    <p class="sub">Partitura reads the findings of a security scanner — vulnerable dependencies, weaknesses in the code, leaked secrets, risky configuration, and with Hackly the exposed surface of the domains — and turns them into work through <code>/mate-partitura-security</code>. It runs no scanner of its own. Associate one of the two below.</p>
                <?php endif ?>
                <?php if ($repository): ?>
                    <div class="chips" style="margin-top: 12px">
                        <span class="chip current"><?= $this->e($repository['name']) ?></span>
                        <?php if ($repository['branch'] !== ''): ?>
                            <span class="chip"><?= $this->e($repository['branch']) ?></span>
                        <?php endif ?>
                        <span class="chip">Scanned <?= $this->e($when($repository['last_scanned_at'])) ?></span>
                        <span class="chip">Read <?= $this->e($when($findings['fetched_at'])) ?></span>
                    </div>
                <?php endif ?>
            </div>
            <?php if ($enabled): ?>
                <div class="page-actions">
                    <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.security', ['refresh' => 1])) ?>" title="Ask <?= $this->e($scanner) ?> again instead of showing what was read a few minutes ago"><?= $this->icon('refresh') ?>Read again</a>
                    <?php if ($findings): ?>
                        <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.security.report')) ?>" title="The open findings in detail, for the team"><?= $this->icon('download') ?>Download report (.md)</a>
                        <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.security.register')) ?>" title="Every finding that is open, resolved, or ignored with its reason — the document a client or an auditor asks for"><?= $this->icon('download') ?>Register for the client (.md)</a>
                    <?php endif ?>
                </div>
            <?php endif ?>
        </header>

        <?= $this->include('dashboard/partials/security-tabs', ['current' => 'scanner', 'scanner' => $enabled ? $scanner : 'Scanner'], get_defined_vars()) ?>

        <?php if (! $enabled): ?>
            <div class="scanner-choice">
                <section class="card scanner-card">
                    <h3>Aikido <span class="kind">SaaS</span></h3>
                    <p><a href="https://www.aikido.dev/" target="_blank" rel="noopener noreferrer">Aikido</a> scans the repository through its connection to the git provider: dependencies, code, secrets, infrastructure as code, containers.</p>
                    <ul>
                        <li>Connect the repository in Aikido.</li>
                        <li>Create an API client under Settings → Integrations → Public REST API with <code>issues:read</code>, <code>repositories:read</code> (and <code>issues:write</code> to tell Aikido the decisions).</li>
                        <li>Put it in <code>.env.local</code>, then associate it:</li>
                    </ul>
                    <pre><code>PARTITURA_AIKIDO_CLIENT_ID=…
PARTITURA_AIKIDO_CLIENT_SECRET=…
php bin/console partitura:settings-set --security-provider=aikido</code></pre>
                </section>
                <section class="card scanner-card">
                    <h3>Hackly <span class="kind">self-hosted</span></h3>
                    <p><a href="https://hackly.web.ap.it/" target="_blank" rel="noopener noreferrer">Hackly</a> runs on your own server: SAST and SCA on the repository (Semgrep, Trivy, Gitleaks, Composer audit, Checkpoint) and DAST on the verified domains linked to it (TLS, headers, exposed paths, Nuclei, ZAP).</p>
                    <ul>
                        <li>Add the repository in your Hackly, and link its domains if you want them read too.</li>
                        <li>Create a personal token (Profile → API tokens, or <code>php artisan hackly:token you@example.com --ability=write</code>).</li>
                        <li>Put the address of <em>your</em> Hackly and the token in <code>.env.local</code>, then associate it:</li>
                    </ul>
                    <pre><code>PARTITURA_HACKLY_URL=https://hackly.example.com
PARTITURA_HACKLY_TOKEN=hk_…
php bin/console partitura:settings-set --security-provider=hackly</code></pre>
                </section>
            </div>
        <?php endif ?>

        <?php if ($enabled && $error): ?>
            <div class="flash flash--error" role="alert">
                <strong><?= $this->e($error) ?></strong>
                <?php // With the list under it, the page asks: the commands are said once, beside the form. ?>
                <?php if ($hint && empty($repositories['repositories'])): ?>
                    <span><?= $this->e($hint) ?></span>
                <?php endif ?>
            </div>
            <?php if (! empty($repositories['repositories'])): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 4px; font-size: 1rem">Which repository of <?= $this->e($scanner) ?> is this project?</h3>
                    <p class="hint" style="margin: 0 0 12px">The git remote of this project<?= $this->e(($repositories['origin'] ?? null) ? ' ('.$repositories['origin'].')' : '') ?> matches none of the repositories <?= $this->e($scanner) ?> scans. Choose the one that holds this code: the findings are read from it.</p>
                    <form class="repo-choice" method="post" action="<?= $this->e($this->url('partitura.dashboard.security.repository')) ?>">
                        <?= $this->csrf() ?>
                        <label class="field">
                            Repository in <?= $this->e($scanner) ?>
                            <select class="control" name="repository" required>
                                <option value="" selected disabled>Choose a repository…</option>
                                <?php foreach ($repositories['repositories'] as $candidate): ?>
                                    <option value="<?= $this->e($candidate['id']) ?>"><?= $this->e($candidate['name']) ?><?= $this->e(($candidate['branch'] ?? '') !== '' ? ' · '.$candidate['branch'] : '') ?><?= $this->e(($candidate['provider'] ?? '') !== '' ? ' · '.$candidate['provider'] : '') ?><?= $this->e($provider === 'aikido' ? ' (#'.$candidate['id'].')' : '') ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <button type="submit" class="btn">Use this repository</button>
                    </form>
                    <p class="hint" style="margin: 12px 0 0">
                        <?php if ($repositories['truncated'] ?? false): ?>
                            The workspace holds more repositories than this list shows: name yours from the terminal, <code><?= $this->e($cli) ?>repos --search=name</code> then <code>--use=id</code>.
                        <?php else: ?>
                            A repository that is not in the list has to be <?= $this->e($provider === 'hackly' ? 'added in Hackly' : 'connected in Aikido') ?> first. The choice is kept in <code><?= $this->e($repositories['ledger']) ?></code>, for every machine; from the terminal it is <code><?= $this->e($cli) ?>repos --use=id</code>.
                        <?php endif ?>
                    </p>
                </section>
            <?php endif ?>
            <?php if (! empty($status['hints']) && empty($repositories['repositories'])): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 8px; font-size: 1rem">What to check</h3>
                    <ul class="notes" style="margin: 0; padding-left: 1.1rem; color: var(--foreground); font-size: 0.9rem; line-height: 1.6">
                        <?php foreach ($status['hints'] as $line): ?>
                            <li><?= $this->e($line) ?></li>
                        <?php endforeach ?>
                    </ul>
                    <p class="hint" style="margin: 12px 0 0">Check from the terminal: <code><?= $this->e($cli) ?>status</code></p>
                </section>
            <?php endif ?>
        <?php elseif ($enabled): ?>
            <div class="<?= $this->classes(['verdict', 'is-'.strtolower($gate['verdict'])]) ?>" role="status">
                <?= $this->icon($verdictIcon[$gate['verdict']] ?? 'info') ?>
                <div>
                    <strong><?= $this->e($verdictWords[$gate['verdict']] ?? $gate['verdict']) ?></strong>
                    <p><?= $this->e($gate['summary']) ?>
                        <?php if ($gate['fail_on'] !== 'none'): ?>
                            The ship gate stops on an open finding that is <strong style="display: inline; font-size: inherit"><?= $this->e($gate['fail_on']) ?></strong> or above and was not waived.
                        <?php else: ?>
                            The ship gate is set to stop on nothing.
                        <?php endif ?>
                        A finding in the backlog is not fixed yet: it counts until <?= $this->e($scanner) ?> no longer reports it.
                    </p>
                </div>
            </div>

            <section class="metrics" aria-label="Open findings by severity">
                <?php foreach ($severities as $severity): ?>
                    <div class="card metric sev sev-<?= $this->e($severity) ?>">
                        <span class="sev-chip"><?= $this->e($severity) ?></span>
                        <div class="metric-value"><?= $this->e(number_format($findings['counts'][$severity])) ?></div>
                        <div class="metric-note">open <?= $this->e($findings['counts'][$severity] === 1 ? 'finding' : 'findings') ?></div>
                    </div>
                <?php endforeach ?>
            </section>

            <?php if ($issues === []): ?>
                <div class="card empty">
                    <p><?= $this->e($scanner) ?> reports nothing open for <strong><?= $this->e($repository['name']) ?></strong>.</p>
                </div>
            <?php else: ?>
                <div class="tools">
                    <label class="field">
                        Find a finding
                        <input type="search" id="finding-filter" placeholder="A package, a CVE, a word…" autocomplete="off">
                    </label>
                    <div class="toggles" role="group" aria-label="Show by decision">
                        <button type="button" class="toggle" data-state="" aria-pressed="true">All <b><?= $this->e($findings['total']) ?></b></button>
                        <button type="button" class="toggle" data-state="new" aria-pressed="false">No decision yet <b><?= $this->e($findings['states']['new']) ?></b></button>
                        <button type="button" class="toggle" data-state="in_backlog" aria-pressed="false">In the backlog <b><?= $this->e($findings['states']['in_backlog']) ?></b></button>
                        <button type="button" class="toggle" data-state="waived" aria-pressed="false">Waived <b><?= $this->e($findings['states']['waived']) ?></b></button>
                    </div>
                </div>

                <section class="card findings" aria-label="Open findings, the most severe first">
                    <?php foreach ($issues as $issue): ?>
                        <details class="finding sev sev-<?= $this->e($issue['severity']) ?>" data-state="<?= $this->e($issue['state'] === 'false_positive' ? 'waived' : $issue['state']) ?>" data-find="<?= $this->e(strtolower($issue['title'].' '.$issue['type_label'].' '.implode(' ', $issue['cves']).' '.implode(' ', $issue['where']).' '.($issue['spec'] ?? ''))) ?>">
                            <summary>
                                <span class="sev-chip"><?= $this->e($issue['severity']) ?></span>
                                <span class="finding-title">
                                    <strong><?= $this->e($issue['title']) ?></strong>
                                    <small><?= $this->e($provider === 'hackly' ? Str::limit((string) $issue['id'], 8, '') : '#'.$issue['id']) ?> · <?= $this->e($issue['type_label']) ?><?= $this->e(($issue['source'] ?? '') !== '' ? ' · '.$issue['source'] : '') ?><?= $this->e($issue['cves'] !== [] ? ' · '.implode(', ', array_slice($issue['cves'], 0, 3)).(count($issue['cves']) > 3 ? ' +'.(count($issue['cves']) - 3) : '') : '') ?></small>
                                </span>
                                <span class="state is-<?= $this->e($issue['state']) ?>"><?= $this->e($issue['state'] === 'in_backlog' ? $issue['spec'] : $stateLabel[$issue['state']]) ?></span>
                            </summary>
                            <div class="finding-body">
                                <div>
                                    <?php if ($issue['description'] !== ''): ?>
                                        <h4>What it is</h4>
                                        <p><?= $this->e($issue['description']) ?></p>
                                    <?php endif ?>
                                    <?php if ($issue['how_to_fix'] !== ''): ?>
                                        <h4>How to fix</h4>
                                        <p><?= $this->e($issue['how_to_fix']) ?></p>
                                    <?php endif ?>
                                    <h4>Decision</h4>
                                    <p>
                                        <?php if ($issue['state'] === 'in_backlog'): ?>
                                            In the backlog as <a href="<?= $this->e($issue['spec_url']) ?>"><?= $this->e($issue['spec']) ?></a><?= $this->e($issue['spec_status'] ? ', now '.$issue['spec_status'] : '') ?>. It stays here until <?= $this->e($scanner) ?> no longer reports it.
                                        <?php elseif ($issue['state'] === 'waived'): ?>
                                            Waived: <?= $this->e($issue['reason']) ?>
                                        <?php elseif ($issue['state'] === 'false_positive'): ?>
                                            False positive: <?= $this->e($issue['reason']) ?>
                                        <?php else: ?>
                                            None yet. Run <code>/mate-partitura-security</code> to hand it to triage.
                                        <?php endif ?>
                                    </p>
                                </div>
                                <dl class="finding-facts">
                                    <div><dt>Severity</dt><dd><?= $this->e(ucfirst($issue['severity'])) ?><?= $this->e($provider === 'aikido' && $issue['score'] > 0 ? ' · '.$issue['score'].' out of 100' : '') ?></dd></div>
                                    <?php if ($provider === 'hackly'): ?>
                                        <div><dt>In Hackly</dt><dd><?= $this->e($hacklyStatus[$issue['status']] ?? $issue['status']) ?><?= $this->e(($issue['origin'] ?? '') === 'target' ? ' · on a linked domain' : '') ?></dd></div>
                                        <div><dt>Id</dt><dd><code><?= $this->e($issue['id']) ?></code></dd></div>
                                        <?php if (($issue['reachability'] ?? null) !== null): ?>
                                            <div><dt>Reachability</dt><dd><?= $this->e(ucfirst((string) $issue['reachability'])) ?></dd></div>
                                        <?php endif ?>
                                    <?php endif ?>
                                    <div><dt>Kind</dt><dd><?= $this->e($issue['type_label']) ?></dd></div>
                                    <?php if ($issue['where'] !== []): ?>
                                        <div><dt>Where</dt><dd><?= $this->e(implode(', ', $issue['where'])) ?></dd></div>
                                    <?php endif ?>
                                    <?php if ($issue['cves'] !== []): ?>
                                        <div>
                                            <dt>CVE</dt>
                                            <dd>
                                                <?php foreach ($this->loop($issue['cves']) as $loop => $cve): ?>
                                                    <?php if (preg_match('/^CVE-\d{4}-\d+$/', $cve) === 1): ?>
                                                        <a href="https://www.cve.org/CVERecord?id=<?= $this->e($cve) ?>" target="_blank" rel="noopener noreferrer"><?= $this->e($cve) ?></a><?= $this->e($loop->last ? '' : ', ') ?>
                                                    <?php else: ?>
                                                        <?= $this->e($cve) ?><?= $this->e($loop->last ? '' : ', ') ?>
                                                    <?php endif ?>
                                                <?php endforeach ?>
                                            </dd>
                                        </div>
                                    <?php endif ?>
                                    <div><dt>First seen</dt><dd><?= $this->e($day($issue['first_detected_at'])) ?></dd></div>
                                    <?php if ($issue['minutes_to_fix'] > 0): ?>
                                        <div><dt>Time to fix</dt><dd>About <?= $this->e($issue['minutes_to_fix'] >= 120 ? round($issue['minutes_to_fix'] / 60, 1).' hours' : $issue['minutes_to_fix'].' minutes') ?>, by Aikido's estimate</dd></div>
                                    <?php endif ?>
                                </dl>
                            </div>
                        </details>
                    <?php endforeach ?>
                    <p class="none" id="finding-none" hidden>No finding matches.</p>
                </section>

                <?php if ($findings['truncated']): ?>
                    <p class="hint" style="margin: 0">Only the first <?= $this->e(number_format(count($issues))) ?> findings are shown. <?= $this->e($scanner) ?> holds the rest.</p>
                <?php endif ?>
            <?php endif ?>

            <?php if ($findings['closed'] !== []): ?>
                <section class="card panel">
                    <h3 style="margin: 0 0 4px; font-size: 1rem">No longer open in <?= $this->e($scanner) ?></h3>
                    <p class="hint" style="margin: 0 0 10px">Findings that were decided about here and that <?= $this->e($scanner) ?> reports as open no more: fixed, or waived here and <?= $this->e($provider === 'hackly' ? 'closed' : 'ignored') ?> there.</p>
                    <ul class="closed-list">
                        <?php foreach ($findings['closed'] as $closed): ?>
                            <li>
                                <strong><?= $this->e($provider === 'aikido' ? '#'.$closed['id'].' ' : '') ?><?= $this->e($closed['title'] ?? $closed['id']) ?></strong>
                                <small><?= $this->e(in_array($closed['state'] ?? '', ['waived', 'false_positive'], true) ? str_replace('_', ' ', $closed['state']).': '.($closed['reason'] ?? '—') : 'fixed by '.($closed['spec'] ?? '—')) ?></small>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <?php if ($findings['unsent'] !== []): ?>
                <p class="hint" style="margin: 0"><?= $this->e(count($findings['unsent']) === 1 ? 'One decision was' : count($findings['unsent']).' decisions were') ?> not told to <?= $this->e($scanner) ?> yet. Tell it with <code><?= $this->e($cli) ?>push</code>; <?= $this->e($provider === 'hackly' ? 'the token needs the write ability' : 'the credentials need the issues:write scope') ?>.</p>
            <?php endif ?>

            <p class="footer-note" style="margin: 0; text-align: left">
                Decisions are kept in <code><?= $this->e($findings['ledger']) ?></code><?= $this->e($findings['push_decisions'] ? ($provider === 'hackly' ? ' and told to Hackly: a spec or a waiver acknowledges the finding there, a false positive is marked so with its reason' : ' and told to Aikido: a waiver ignores the finding there, with its reason') : '') ?>. Turn findings into work with <code>/mate-partitura-security</code>; ask for a new scan with <code><?= $this->e($cli) ?>scan</code>.
            </p>
        <?php endif ?>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    (() => {
        const filter = document.getElementById('finding-filter');
        const toggles = [...document.querySelectorAll('.toggle[data-state]')];
        const findings = [...document.querySelectorAll('.finding')];
        const none = document.getElementById('finding-none');

        if (findings.length === 0) {
            return;
        }

        let state = '';

        const apply = () => {
            const words = (filter ? filter.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;

            findings.forEach((finding) => {
                const text = finding.dataset.find || '';
                const ok = (state === '' || finding.dataset.state === state) && words.every((word) => text.includes(word));

                finding.hidden = !ok;

                if (ok) {
                    shown += 1;
                }
            });

            if (none) {
                none.hidden = shown > 0;
            }
        };

        toggles.forEach((toggle) => {
            toggle.addEventListener('click', () => {
                state = toggle.dataset.state || '';
                toggles.forEach((other) => other.setAttribute('aria-pressed', other === toggle ? 'true' : 'false'));
                apply();
            });
        });

        filter?.addEventListener('input', apply);
    })();
</script>
<?php $this->endPush() ?>
