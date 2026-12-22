<?php

use Partitura\Service\ConfigService;
use Partitura\Support\App;

?>
<?php // The scanners under Security: one tab each. ?>
<?php
    $current = $current ?? 'scanner';
    $current = $current === 'aikido' ? 'scanner' : $current;
    $scanner = $scanner ?? (App::get(ConfigService::class)->securityProvider() === 'hackly' ? 'Hackly' : (App::get(ConfigService::class)->securityProvider() === 'aikido' ? 'Aikido' : 'Scanner'));
?>
<nav class="security-tabs" aria-label="Security scanners">
    <a href="<?= $this->e($this->url('partitura.dashboard.security')) ?>" class="<?= $this->classes(['is-current' => $current === 'scanner']) ?>" <?php if ($current === 'scanner'): ?> aria-current="page" <?php endif ?>><?= $this->e($scanner) ?></a>
    <a href="<?= $this->e($this->url('partitura.dashboard.security.checkpoint')) ?>" class="<?= $this->classes(['is-current' => $current === 'checkpoint']) ?>" <?php if ($current === 'checkpoint'): ?> aria-current="page" <?php endif ?>>Static scan</a>
    <a href="<?= $this->e($this->url('partitura.dashboard.sbom')) ?>">Dependencies (SBOM)</a>
</nav>
<style>
    .security-tabs { display: flex; gap: 2px; max-width: 100%; padding: 4px; overflow-x: auto; scrollbar-width: none; border: 1px solid var(--border); border-radius: 999px; background: var(--muted); align-self: flex-start; }
    .security-tabs::-webkit-scrollbar { display: none; }
    .security-tabs a { display: inline-flex; flex: none; align-items: center; min-height: 34px; padding: 0 12px; border-radius: 999px; color: var(--foreground); font-size: 0.84rem; font-weight: 600; white-space: nowrap; text-decoration: none; }
    .security-tabs a:hover { background: var(--accent); color: var(--foreground); text-decoration: none; }
    .security-tabs a.is-current { background: var(--card); color: var(--accent-foreground); box-shadow: var(--shadow-xs); }
</style>
