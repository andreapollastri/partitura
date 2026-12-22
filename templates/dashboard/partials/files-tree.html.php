<?php // One level of the folder tree. Includes itself for the levels below. ?>
<ul class="tree-list">
    <?php foreach ($nodes as $node): ?>
        <li>
            <?php if ($node['children'] !== []): ?>
                <details <?php if ($node['open']): ?> open <?php endif ?>>
                    <summary class="<?= $this->classes(['tree-row', 'is-active' => $node['active']]) ?>">
                        <span class="tree-caret"><?= $this->icon('chevron') ?></span>
                        <a href="<?= $this->e($browse($node['path'])) ?>" <?php if ($node['active']): ?> aria-current="page" <?php endif ?>><?= $this->e($node['name']) ?></a>
                    </summary>
                    <?= $this->include('dashboard/partials/files-tree', ['nodes' => $node['children'], 'browse' => $browse], get_defined_vars()) ?>
                </details>
            <?php else: ?>
                <div class="<?= $this->classes(['tree-row', 'is-leaf', 'is-active' => $node['active']]) ?>">
                    <span class="tree-caret" aria-hidden="true"></span>
                    <a href="<?= $this->e($browse($node['path'])) ?>" <?php if ($node['active']): ?> aria-current="page" <?php endif ?>><?= $this->e($node['name']) ?></a>
                </div>
            <?php endif ?>
        </li>
    <?php endforeach ?>
</ul>
