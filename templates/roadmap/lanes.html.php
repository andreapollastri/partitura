<?php
/*
 * The product roadmap, as the outside may read it: versions and story
 * titles, nothing of how the team works. The dashboard page and the
 * public link both render this.
 */
?>
<div class="roadmap-lanes">
    <?php foreach ($lanes as $lane): ?>
        <section class="roadmap-lane" aria-labelledby="lane-<?= $this->e($lane['key']) ?>">
            <header class="roadmap-lane-head">
                <h3 id="lane-<?= $this->e($lane['key']) ?>"><?= $this->e($lane['label']) ?></h3>
                <p class="hint"><?= $this->e($lane['hint']) ?></p>
            </header>
            <?php if ($lane['versions'] === []): ?>
                <p class="roadmap-empty">Nothing here yet.</p>
            <?php else: ?>
                <?php foreach ($lane['versions'] as $version): ?>
                    <article class="card roadmap-version">
                        <header class="roadmap-version-head">
                            <div>
                                <p class="roadmap-label"><?= $this->e($version['label']) ?></p>
                                <?php if ($version['title'] !== ''): ?>
                                    <h4><?= $this->e($version['title']) ?></h4>
                                <?php endif ?>
                                <?php if ($version['summary']): ?>
                                    <p class="hint"><?= $this->e($version['summary']) ?></p>
                                <?php endif ?>
                            </div>
                            <div class="roadmap-meta">
                                <span class="chip <?= $this->e($version['status'] === 'shipped' ? 'live' : ($version['status'] === 'in_progress' ? 'current' : '')) ?>"><?= $this->e($version['status_label']) ?></span>
                                <?php if (is_array($version['target'] ?? null)): ?>
                                    <span class="hint"><?= $this->e($version['target']['kind'] === 'shipped' ? 'Shipped' : 'Target') ?> <?= $this->e($version['target']['text']) ?></span>
                                <?php endif ?>
                            </div>
                        </header>
                        <?php if ($version['groups'] === []): ?>
                            <p class="hint">No stories listed for this version.</p>
                        <?php else: ?>
                            <?php foreach ($version['groups'] as $group): ?>
                                <?php if ($group['title']): ?>
                                    <h5 class="roadmap-group"><?= $this->e($group['title']) ?></h5>
                                <?php endif ?>
                                <ul class="roadmap-items">
                                    <?php foreach ($group['items'] as $item): ?>
                                        <li>
                                            <strong><?= $this->e($item['title']) ?></strong>
                                            <?php if ($item['summary']): ?>
                                                <span class="hint"><?= $this->e($item['summary']) ?></span>
                                            <?php endif ?>
                                        </li>
                                    <?php endforeach ?>
                                </ul>
                            <?php endforeach ?>
                        <?php endif ?>
                        <?php if (! empty($team) && ($version['hidden'] ?? 0) > 0): ?>
                            <p class="hint"><?= $this->e($version['hidden']) ?> <?= $this->e($version['hidden'] === 1 ? 'story is' : 'stories are') ?> hidden from the public page.</p>
                        <?php endif ?>
                    </article>
                <?php endforeach ?>
            <?php endif ?>
        </section>
    <?php endforeach ?>
</div>
