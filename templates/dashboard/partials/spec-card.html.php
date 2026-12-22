<?php
/*
 * The card itself is not a link. A merge-request anchor nested inside the
 * card anchor makes the browser close the outer link early and paint a
 * blank card beside the story.
 */
?>
<?php
    $cardCode = (string) ($spec['code'] ?? '');
    $cardTitle = trim((string) ($spec['title'] ?? ''));
    $cardLabel = trim($cardCode.' '.($cardTitle !== '' ? $cardTitle : 'Untitled'));
    $cardPriority = strtoupper(trim((string) ($spec['priority'] ?? '')));
    $cardEpicCode = (string) ($spec['epic']['code'] ?? '');
    $cardSearch = strtolower(trim(implode(' ', array_filter([
        $cardCode,
        $cardTitle,
        $cardPriority,
        $cardEpicCode,
        (string) ($spec['epic']['title'] ?? ''),
        (string) ($spec['merge_commit']['short_sha'] ?? ''),
        (string) ($spec['merge_commit']['subject'] ?? ''),
    ], fn (string $value): bool => $value !== ''))));
?>
<article
    class="spec-card"
    data-search="<?= $this->e($cardSearch) ?>"
    data-priority="<?= $this->e($cardPriority) ?>"
    data-epic="<?= $this->e($cardEpicCode) ?>"
    data-status="<?= $this->e((string) ($spec['status'] ?? '')) ?>"
    data-points="<?= $this->e(max(0, (int) ($spec['points'] ?? 0))) ?>"
>
    <a class="spec-card-hit" href="<?= $this->e($this->url('partitura.dashboard.spec', $spec['code'])) ?>" aria-label="<?= $this->e($cardLabel) ?>"></a>
    <div class="spec-meta">
        <strong><?= $this->e($spec['code']) ?></strong>
        <div class="spec-badges">
            <?php if (! empty($spec['points'])): ?>
                <span class="points"><?= $this->e($spec['points']) ?> SP</span>
            <?php endif ?>
            <?php if (! empty($spec['priority'])): ?>
                <?php
                    $priorityClass = match (strtoupper((string) $spec['priority'])) {
                        'CRITICAL' => 'priority-critical',
                        'HIGH' => 'priority-high',
                        'MEDIUM' => 'priority-medium',
                        'LOW' => 'priority-low',
                        default => 'priority-medium',
                    };
?>
                <span class="priority <?= $this->e($priorityClass) ?>"><?= $this->e($spec['priority']) ?></span>
            <?php endif ?>
        </div>
    </div>
    <h3><?= $this->e($spec['title'] ?? 'Untitled') ?></h3>
    <?php if (! empty($spec['release']) || ! empty($spec['sprint'])): ?>
        <div class="spec-plan">
            <?php if (! empty($spec['release'])): ?>
                <span class="spec-tag" title="Targets version <?= $this->e($spec['release']) ?>">v<?= $this->e($spec['release']) ?></span>
            <?php endif ?>
            <?php if (! empty($spec['sprint'])): ?>
                <span class="<?= $this->classes(['spec-tag', 'is-proposed' => ! empty($spec['sprint_proposed'])]) ?>" title="<?= $this->e(! empty($spec['sprint_proposed']) ? 'Proposed from the backlog — nothing was decided yet' : 'Planned for this sprint') ?>">Sprint <?= $this->e($spec['sprint']) ?><?= $this->e(! empty($spec['sprint_proposed']) ? ' · proposed' : '') ?></span>
            <?php endif ?>
        </div>
    <?php endif ?>
    <?php if (! empty($spec['mockups']['available'])): ?>
        <div class="mockup-indicator">Mockup</div>
    <?php endif ?>
    <?php if (! empty($spec['waiting_on'])): ?>
        <div class="spec-waiting" title="Starts once <?= $this->e(implode(', ', $spec['waiting_on'])) ?> <?= $this->e(count($spec['waiting_on']) === 1 ? 'is' : 'are') ?> implemented">Waits for <?= $this->e(implode(', ', $spec['waiting_on'])) ?></div>
    <?php endif ?>
    <?php if (! empty($spec['epic']['title'])): ?>
        <p><?= $this->e($spec['epic']['title']) ?></p>
    <?php endif ?>
    <?php
        $taskTotal = (int) ($spec['tasks']['total'] ?? 0);
        $taskDone = (int) ($spec['tasks']['done'] ?? 0);
        $taskPercent = $taskTotal > 0 ? round($taskDone / $taskTotal * 100) : 0;
?>
    <?php if ($taskTotal > 0): ?>
        <div class="task-progress" title="<?= $this->e($taskDone) ?> of <?= $this->e($taskTotal) ?> subtasks done">
            <div class="task-progress-track" aria-hidden="true">
                <div class="task-progress-fill" style="width: <?= $this->e($taskPercent) ?>%"></div>
            </div>
            <span class="task-progress-label"><?= $this->e($taskDone) ?>/<?= $this->e($taskTotal) ?></span>
        </div>
    <?php endif ?>
    <?php if (! empty($spec['merge_commit']['short_sha']) || ! empty($spec['merge_commit']['sha'])): ?>
        <div class="merge-commit" title="<?= $this->e($spec['merge_commit']['subject'] ?? 'Merge commit') ?>">
            <?php if (! empty($spec['merge_commit']['url'])): ?>
                <a class="merge-commit-link" href="<?= $this->e($spec['merge_commit']['url']) ?>" target="_blank" rel="noopener noreferrer">MR <?= $this->e($spec['merge_commit']['short_sha'] ?? substr((string) $spec['merge_commit']['sha'], 0, 7)) ?></a>
            <?php else: ?>
                MR <?= $this->e($spec['merge_commit']['short_sha'] ?? substr((string) $spec['merge_commit']['sha'], 0, 7)) ?>
            <?php endif ?>
        </div>
    <?php endif ?>
</article>
