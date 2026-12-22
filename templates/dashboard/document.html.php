<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', $title) ?>

<?php $this->push('styles') ?>
<style>
    .document-page { display: grid; gap: 16px; max-width: 60rem; }
    .document-page .markdown, .document-text { padding: 24px 28px; }
    .document-text { margin: 0; white-space: pre-wrap; font-family: var(--font-mono); font-size: 0.8125rem; line-height: 1.6; }
    .document-page mark { padding: 0 1px; border-radius: 3px; background: color-mix(in srgb, var(--warn-fill) 35%, transparent); color: inherit; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <div class="document-page">
        <header class="page-head">
            <div>
                <h2><?= $this->e($title) ?></h2>
                <p class="sub"><code><?= $this->e($path) ?></code> · updated <?= $this->e($updated_at) ?> · read-only: the skills write it.</p>
            </div>
            <?php if ($query !== ''): ?>
                <a class="btn outline" href="<?= $this->e($this->url('partitura.dashboard.search', ['q' => $query])) ?>"><?= $this->icon('back') ?>Back to the results</a>
            <?php endif ?>
        </header>

        <?php if ($html !== null): ?>
            <article class="card markdown" data-document><?= $html ?></article>
        <?php else: ?>
            <pre class="card document-text" data-document><?= $this->e($text) ?></pre>
        <?php endif ?>
    </div>
<?php $this->stop() ?>

<?php if ($query !== ''): ?>
    <?php $this->push('scripts') ?>
    <script>
        (function () {
            // Mark the words of the search in the document, and go to the first.
            var root = document.querySelector('[data-document]');
            var words = <?= $this->json(array_values(array_filter(preg_split('/\s+/', mb_strtolower($query)) ?: [], fn (string $word): bool => mb_strlen($word) > 1))) ?>;

            if (!root || !words.length) {
                return;
            }

            var pattern = new RegExp('(' + words.map(function (word) { return word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|') + ')', 'gi');
            var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
            var nodes = [];

            while (walker.nextNode()) {
                if (pattern.test(walker.currentNode.nodeValue)) {
                    nodes.push(walker.currentNode);
                }

                pattern.lastIndex = 0;
            }

            nodes.forEach(function (node) {
                var fragment = document.createDocumentFragment();

                node.nodeValue.split(pattern).forEach(function (piece, index) {
                    if (index % 2 === 1) {
                        var mark = document.createElement('mark');
                        mark.textContent = piece;
                        fragment.appendChild(mark);
                    } else if (piece !== '') {
                        fragment.appendChild(document.createTextNode(piece));
                    }
                });

                node.parentNode.replaceChild(fragment, node);
            });

            var first = root.querySelector('mark');

            if (first) {
                first.scrollIntoView({ block: 'center' });
            }
        })();
    </script>
    <?php $this->endPush() ?>
<?php endif ?>
