<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', 'Roadmap') ?>

<?php $this->push('styles') ?>
<style>
    .roadmap-lanes { display: grid; gap: 22px; }
    .roadmap-lane-head { margin-bottom: 10px; }
    .roadmap-lane-head h3 { margin: 0; font-size: 1.05rem; }
    .roadmap-lane-head .hint { margin: 2px 0 0; }
    .roadmap-empty { margin: 0; color: var(--muted-foreground); font-size: 0.88rem; }
    .roadmap-version { padding: 16px 18px; margin-bottom: 12px; }
    .roadmap-version-head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px 16px; margin-bottom: 10px; }
    .roadmap-label { margin: 0; color: var(--primary); font-size: 0.75rem; font-weight: 650;}
    .roadmap-version h4 { margin: 2px 0 4px; font-size: 1.05rem; }
    .roadmap-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .roadmap-group { margin: 12px 0 4px; font-size: 0.82rem; color: var(--foreground); }
    .roadmap-items { margin: 0; padding: 0; list-style: none; }
    .roadmap-items li { padding: 8px 0; border-top: 1px solid var(--border); }
    .roadmap-items li .hint { display: block; margin: 2px 0 0; }
    .roadmap-aside { margin-top: 22px; }
    .roadmap-link { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; }
    .roadmap-link input { flex: 1 1 220px; min-width: 0; font-family: var(--font-mono); font-size: 0.82rem; }
    .roadmap-left { margin: 8px 0 0; padding-left: 1.1em; color: var(--foreground); }
    .roadmap-left li { margin: 2px 0; }
</style>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <header class="page-head">
        <div>
            <h2>Roadmap</h2>
            <p class="sub">What <?= $this->e($product) ?> ships, in the words a customer can read. Updated <?= $this->e($updated_at) ?>.</p>
        </div>
    </header>

    <?php if ($empty): ?>
        <section class="card empty">
            <p>No release in the ledger yet. With release mode on, <code>php bin/console partitura:release-add</code> is what fills this page.</p>
        </section>
    <?php else: ?>
        <?= $this->include('roadmap/lanes', ['lanes' => $lanes, 'team' => true], get_defined_vars()) ?>
    <?php endif ?>

    <div class="roadmap-aside">
        <section class="card" style="padding: 18px">
            <h3>Public link</h3>
            <?php if ($public['enabled'] && $public['url']): ?>
                <p class="hint">Anyone with this address sees the roadmap above. It carries no codes, people, hours, or git. The address itself is the key: treat it as a secret.</p>
                <div class="roadmap-link">
                    <input class="control" type="text" value="<?= $this->e($public['url']) ?>" readonly aria-label="Public roadmap link" onfocus="this.select()" id="roadmap-public-url">
                    <button type="button" class="btn" data-copy-target="#roadmap-public-url"><?= $this->icon('copy') ?>Copy</button>
                    <a class="btn ghost" href="<?= $this->e($public['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $this->icon('external') ?>Open</a>
                    <form method="post" action="<?= $this->e($this->url('partitura.dashboard.roadmap.regenerate')) ?>" onsubmit="return confirm('Make a new public link? The one shared so far stops working at once.')">
                        <?= $this->csrf() ?>
                        <button type="submit" class="btn ghost">New link</button>
                    </form>
                </div>
                <p class="hint" style="margin-top: 10px">Wording lives in <code><?= $this->e($public['path']) ?></code>, edited with <code>php bin/console partitura:roadmap-set</code>. Turn the link off with <code>php bin/console partitura:settings-set --public-roadmap=NO</code>.</p>
            <?php else: ?>
                <p class="hint">The public link is off. The roadmap stays on this dashboard. Turn it on with <code>php bin/console partitura:settings-set --public-roadmap=YES</code>, then reload: the address appears here.</p>
            <?php endif ?>
        </section>

        <section class="card" style="padding: 18px; margin-top: 16px">
            <h3>Left off the public page</h3>
            <p class="hint">The public page is the same lanes, without any of this.</p>
            <ul class="roadmap-left">
                <?php foreach ($public['left_out'] as $item): ?>
                    <li><?= $this->e($item) ?></li>
                <?php endforeach ?>
            </ul>
        </section>
    </div>
<?php $this->stop() ?>

<?php $this->push('scripts') ?>
<script>
    document.querySelectorAll('[data-copy-target]').forEach(function (button) {
        button.addEventListener('click', function () {
            var field = document.querySelector(button.getAttribute('data-copy-target'));

            if (! field) {
                return;
            }

            var label = button.innerHTML;
            var done = function () {
                button.textContent = 'Copied';
                setTimeout(function () { button.innerHTML = label; }, 1500);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(field.value).then(done, function () { field.select(); document.execCommand('copy'); done(); });
            } else {
                field.select();
                document.execCommand('copy');
                done();
            }
        });
    });
</script>
<?php $this->endPush() ?>
