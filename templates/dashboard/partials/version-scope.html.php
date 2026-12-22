<?php

use Partitura\Service\VersionService;

?>
<?php
/*
 * The version scope: one chip per version of the ledger and one for the
 * stories no version claims. A click adds or removes that version; the
 * scope stays with the person on the Board, the Plan, the Forecast, and
 * the Versions page until "All versions" clears it.
 * 
 * $scope: ['versions' => rows of VersionService, 'selected' => list<string>]
 * $scopeRoute: the route the chips link to
 * $scopeParams: the other query parameters the page keeps (group, …)
 */
?>
<?php
    $scopeSelected = $scope['selected'] ?? [];
    $scopeParams = $scopeParams ?? [];
    $scopeLink = function (array $selection) use ($scopeRoute, $scopeParams): string {
        return $this->url($scopeRoute, $scopeParams + ['version' => $selection === [] ? 'all' : implode(',', $selection)]);
    };
    $scopeToggle = function (string $value) use ($scopeSelected): array {
        return in_array($value, $scopeSelected, true)
            ? array_values(array_diff($scopeSelected, [$value]))
            : [...$scopeSelected, $value];
    };
    $scopeStateLabel = ['shipped' => 'Shipped', 'in_progress' => 'In progress', 'planned' => 'Planned'];
?>
<?php if ($this->once('version-scope')): ?>
    <style>
        .version-scope { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 0 0 16px; }
        .version-scope-label { font-size: 0.75rem; font-weight: 650;color: var(--muted-foreground); }
        .version-scope .chips { gap: 6px; }
        .version-scope a.chip { text-decoration: none; }
        .version-scope a.chip:hover { border-color: var(--input); color: var(--foreground); }
        .version-scope a.chip.current:hover { color: var(--accent-foreground); }
        .version-scope .dot { width: 7px; height: 7px; border-radius: 999px; background: var(--input); flex-shrink: 0; }
        .version-scope .dot.shipped { background: var(--ok-fill); }
        .version-scope .dot.in_progress { background: var(--primary); }
        .version-scope .dot.none { background: transparent; border: 1px dashed var(--muted-foreground); }
        .version-scope .pct { font-variant-numeric: tabular-nums; opacity: 0.8; font-size: 0.72rem; }
        .version-scope-open { font-size: 0.8rem; }
    </style>
<?php endif ?>
<nav class="version-scope" aria-label="Version scope">
    <span class="version-scope-label">Versions</span>
    <div class="chips">
        <a href="<?= $this->e($scopeLink([])) ?>" class="<?= $this->classes(['chip', 'current' => $scopeSelected === []]) ?>" <?php if ($scopeSelected === []): ?> aria-current="true" <?php endif ?>>All versions</a>
        <?php foreach ($scope['versions'] ?? [] as $scopeRow): ?>
            <?php $scopeOn = in_array($scopeRow['version'], $scopeSelected, true); ?>
            <a href="<?= $this->e($scopeLink($scopeToggle($scopeRow['version']))) ?>"
               class="<?= $this->classes(['chip', 'current' => $scopeOn]) ?>"
               <?php if ($scopeOn): ?> aria-current="true" <?php endif ?>
               title="<?= $this->e(trim(($scopeRow['title'] !== '' ? $scopeRow['title'].' — ' : '').($scopeStateLabel[$scopeRow['status']] ?? $scopeRow['status']).', '.$scopeRow['progress'].'% delivered')) ?>">
                <span class="<?= $this->classes(['dot', $scopeRow['status']]) ?>" aria-hidden="true"></span>v<?= $this->e($scopeRow['version']) ?>
                <span class="pct"><?= $this->e($scopeRow['progress']) ?>%</span>
            </a>
        <?php endforeach ?>
        <?php $scopeNone = in_array(VersionService::NONE, $scopeSelected, true); ?>
        <a href="<?= $this->e($scopeLink($scopeToggle(VersionService::NONE))) ?>" class="<?= $this->classes(['chip', 'current' => $scopeNone]) ?>" <?php if ($scopeNone): ?> aria-current="true" <?php endif ?> title="Stories no version claims">
            <span class="dot none" aria-hidden="true"></span>No version
        </a>
    </div>
    <?php if (count($scopeSelected) === 1 && $scopeSelected[0] !== VersionService::NONE): ?>
        <a class="version-scope-open" href="<?= $this->e($this->url('partitura.dashboard.versions.show', ['version' => $scopeSelected[0]])) ?>">Open v<?= $this->e($scopeSelected[0]) ?> →</a>
    <?php endif ?>
</nav>
