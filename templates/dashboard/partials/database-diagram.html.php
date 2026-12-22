<?php // The database drawn: a box for each table, a line for each foreign key. The places come from DatabaseDiagramService. ?>
<?php $this->push('styles') ?>
<style>
    .db-erd-card { overflow: hidden; }

    .db-erd-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 10px 14px;
        border-bottom: 1px solid var(--border);
    }

    .db-erd-modes { display: inline-flex; gap: 2px; padding: 3px; border-radius: 999px; background: var(--accent); }

    .db-erd-modes a {
        padding: 4px 12px;
        border-radius: 999px;
        color: var(--foreground);
        font-size: 0.8rem;
        font-weight: 550;
        text-decoration: none;
    }

    .db-erd-modes a:hover { color: var(--foreground); }
    .db-erd-modes a[aria-current] { background: var(--card); color: var(--accent-foreground); box-shadow: var(--shadow-xs); }

    .db-erd-actions { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
    .db-erd-zoom { display: inline-flex; align-items: center; gap: 6px; }
    .db-erd-zoom .btn { min-width: 32px; padding: 0 9px; font-variant-numeric: tabular-nums; }
    .db-erd-actions > .btn .icon { width: 14px; height: 14px; }

    .db-erd-wrap {
        overflow: auto;
        max-height: 76vh;
        background: var(--muted);
        cursor: grab;
    }

    .db-erd-wrap.is-dragging { cursor: grabbing; }

    .db-erd {
        display: block;
        max-width: none;
        margin: 0 auto;
        user-select: none;
        -webkit-user-select: none;
    }

    .db-erd text { fill: var(--foreground); font-family: var(--font-mono); font-size: 12px; }
    .db-erd-box { fill: var(--card); stroke: var(--input); }
    .db-erd-head { fill: var(--accent); stroke: var(--input); }
    .db-erd .db-erd-title { fill: var(--foreground); font-weight: 700; }
    .db-erd a:hover .db-erd-title, .db-erd a:focus-visible .db-erd-title { fill: var(--primary); text-decoration: underline; }
    .db-erd .db-erd-kind, .db-erd .db-erd-type, .db-erd .db-erd-more, .db-erd .db-erd-label { fill: var(--muted-foreground); }
    .db-erd .db-erd-kind, .db-erd .db-erd-mark { font-size: 9.5px; font-weight: 700; letter-spacing: 0.04em; }
    .db-erd .db-erd-mark { fill: var(--muted-foreground); }
    .db-erd .is-pk { fill: var(--foreground); font-weight: 700; }
    .db-erd .is-fk, .db-erd .db-erd-mark.is-fk { fill: var(--primary); }
    .db-erd .db-erd-label { font-family: var(--font-sans); font-size: 11px; font-weight: 650;}
    .db-erd .is-view .db-erd-box, .db-erd .is-view .db-erd-head { stroke-dasharray: 5 4; }

    .db-erd-node { cursor: pointer; }
    .db-erd-node, .db-erd-edge, .db-erd-dot { transition: opacity 0.12s; }
    .db-erd-edge { fill: none; stroke: var(--muted-foreground); stroke-width: 1.4; }
    .db-erd-dot { fill: var(--card); stroke: var(--muted-foreground); stroke-width: 1.4; }
    .db-erd-arrow { fill: var(--muted-foreground); }
    .db-erd-arrow.is-on { fill: var(--primary); }

    /* One table picked: it, its lines, and the tables at their other end stay lit. */
    .db-erd.is-focus .db-erd-node:not(.is-on) { opacity: 0.3; }
    .db-erd.is-focus .db-erd-edge:not(.is-on), .db-erd.is-focus .db-erd-dot:not(.is-on) { opacity: 0.12; }
    .db-erd-edge.is-on { stroke: var(--primary); stroke-width: 2; marker-end: url(#db-erd-arrow-on); }
    .db-erd-dot.is-on { stroke: var(--primary); }
    .db-erd-node.is-on .db-erd-box, .db-erd-node.is-on .db-erd-head { stroke: var(--primary); }

    .db-erd-foot { display: flex; flex-wrap: wrap; gap: 4px 16px; }
    .db-erd-foot b { color: var(--foreground); font-family: var(--font-mono); font-size: 0.72rem; }

    @media print {
        .db-erd-wrap { max-height: none; overflow: visible; }
    }
</style>
<?php $this->endPush() ?>

<?php if ($diagram === null): ?>
    <section class="card" aria-label="Diagram">
        <div class="empty">
            <p>The diagram is drawn for a database of up to <?= $this->e(number_format($limit)) ?> tables and views; this one has <?= $this->e(number_format(count($objects))) ?>.</p>
        </div>
    </section>
<?php else: ?>
    <?php
        $relations = count($diagram['edges']);
        $modes = ['' => 'All columns', 'keys' => 'Keys only'];
?>
    <section class="card db-erd-card" aria-label="Diagram" data-db-erd>
        <div class="db-erd-bar">
            <nav class="db-erd-modes" aria-label="Columns shown">
                <?php foreach ($modes as $mode => $label): ?>
                    <a href="<?= $this->e($this->url('partitura.dashboard.database', array_filter(['view' => 'diagram', 'columns' => $mode]))) ?>" <?php if (($mode === 'keys') === $keys_only): ?> aria-current="true" <?php endif ?>><?= $this->e($label) ?></a>
                <?php endforeach ?>
            </nav>
            <div class="db-erd-actions">
                <div class="db-erd-zoom" data-db-erd-tools hidden>
                    <button type="button" class="btn ghost small" data-db-erd-zoom="out" aria-label="Zoom out">−</button>
                    <button type="button" class="btn ghost small" data-db-erd-zoom="reset" title="Back to 100%"><span data-db-erd-level>100%</span></button>
                    <button type="button" class="btn ghost small" data-db-erd-zoom="in" aria-label="Zoom in">+</button>
                    <button type="button" class="btn ghost small" data-db-erd-zoom="fit">Fit</button>
                </div>
                <a class="btn ghost small" href="<?= $this->e($this->url('partitura.dashboard.database.diagram', array_filter(['columns' => $keys_only ? 'keys' : null]))) ?>" title="The diagram as it is shown here, on one page."><?= $this->icon('download') ?>Download PDF</a>
            </div>
        </div>

        <div class="db-erd-wrap" data-db-erd-wrap tabindex="0">
            <svg class="db-erd" xmlns="http://www.w3.org/2000/svg" width="<?= $this->e($diagram['width']) ?>" height="<?= $this->e($diagram['height']) ?>" viewBox="0 0 <?= $this->e($diagram['width']) ?> <?= $this->e($diagram['height']) ?>" role="img" aria-label="Diagram of the database: <?= $this->e(count($diagram['nodes'])) ?> tables and views, <?= $this->e($relations) ?> foreign keys" data-db-erd-svg>
                <defs>
                    <marker id="db-erd-arrow" class="db-erd-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0 1 9 5 0 9z"/></marker>
                    <marker id="db-erd-arrow-on" class="db-erd-arrow is-on" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M0 1 9 5 0 9z"/></marker>
                </defs>

                <?php foreach ($diagram['edges'] as $edge): ?>
                    <path class="db-erd-edge" d="<?= $this->e($edge['path']) ?>" marker-end="url(#db-erd-arrow)" data-from="<?= $this->e($edge['from']) ?>" data-to="<?= $this->e($edge['to']) ?>"><title><?= $this->e($edge['label']) ?></title></path>
                <?php endforeach ?>

                <?php foreach ($diagram['labels'] as $label): ?>
                    <text class="db-erd-label" x="<?= $this->e($label['x']) ?>" y="<?= $this->e($label['y']) ?>"><?= $this->e($label['text']) ?></text>
                <?php endforeach ?>

                <?php foreach ($diagram['nodes'] as $node): ?>
                    <?php
                        [$x, $y, $w, $head] = [$node['x'], $node['y'], $node['w'], $node['head']];
                        $right = $x + $w;
?>
                    <g class="db-erd-node <?php if ($node['kind'] === 'view'): ?> is-view <?php endif ?>" data-table="<?= $this->e($node['key']) ?>">
                        <rect class="db-erd-box" x="<?= $this->e($x) ?>" y="<?= $this->e($y) ?>" width="<?= $this->e($w) ?>" height="<?= $this->e($node['h']) ?>" rx="8"/>
                        <path class="db-erd-head" d="M<?= $this->e($x) ?> <?= $this->e($y + $head) ?>V<?= $this->e($y + 8) ?>Q<?= $this->e($x) ?> <?= $this->e($y) ?> <?= $this->e($x + 8) ?> <?= $this->e($y) ?>H<?= $this->e($right - 8) ?>Q<?= $this->e($right) ?> <?= $this->e($y) ?> <?= $this->e($right) ?> <?= $this->e($y + 8) ?>V<?= $this->e($y + $head) ?>Z"/>
                        <a href="<?= $this->e($this->url('partitura.dashboard.database.table', ['table' => $node['key']])) ?>">
                            <title><?= $this->e($node['key']) ?></title>
                            <text class="db-erd-title" x="<?= $this->e($x + 12) ?>" y="<?= $this->e($y + $head / 2 + 4) ?>"><?= $this->e($node['label']) ?></text>
                        </a>
                        <?php if ($node['kind'] === 'view'): ?>
                            <text class="db-erd-kind" x="<?= $this->e($right - 12) ?>" y="<?= $this->e($y + $head / 2 + 3.5) ?>" text-anchor="end">VIEW</text>
                        <?php endif ?>
                        <?php foreach ($node['rows'] as $row): ?>
                            <?php if ($row['name'] === ''): ?>
                                <text class="db-erd-more" x="<?= $this->e($x + 12) ?>" y="<?= $this->e($row['y'] + 4) ?>"><?= $this->e($row['label']) ?></text>
                            <?php else: ?>
                                <g>
                                    <title><?= $this->e($row['title']) ?></title>
                                    <?php if ($row['mark'] !== ''): ?>
                                        <text class="db-erd-mark <?php if ($row['foreign']): ?> is-fk <?php endif ?>" x="<?= $this->e($x + 12) ?>" y="<?= $this->e($row['y'] + 3.5) ?>"><?= $this->e($row['mark']) ?></text>
                                    <?php endif ?>
                                    <text class="<?php if ($row['mark'] === 'PK'): ?> is-pk <?php endif ?> <?php if ($row['foreign']): ?> is-fk <?php endif ?>" x="<?= $this->e($x + 38) ?>" y="<?= $this->e($row['y'] + 4) ?>"><?= $this->e($row['label']) ?></text>
                                    <text class="db-erd-type" x="<?= $this->e($right - 12) ?>" y="<?= $this->e($row['y'] + 4) ?>" text-anchor="end"><?= $this->e($row['type']) ?></text>
                                </g>
                            <?php endif ?>
                        <?php endforeach ?>
                    </g>
                <?php endforeach ?>

                <?php // Above the boxes, so the end of a line is never under one. ?>
                <?php foreach ($diagram['edges'] as $edge): ?>
                    <circle class="db-erd-dot" cx="<?= $this->e($edge['x']) ?>" cy="<?= $this->e($edge['y']) ?>" r="3" data-from="<?= $this->e($edge['from']) ?>" data-to="<?= $this->e($edge['to']) ?>"/>
                <?php endforeach ?>
            </svg>
        </div>

        <div class="db-list-foot db-erd-foot">
            <span><?= $this->e(number_format($tables)) ?> <?= $this->e($tables === 1 ? 'table' : 'tables') ?><?php if ($views > 0): ?> · <?= $this->e(number_format($views)) ?> <?= $this->e($views === 1 ? 'view' : 'views') ?><?php endif ?> · <?= $this->e(number_format($relations)) ?> <?= $this->e($relations === 1 ? 'foreign key' : 'foreign keys') ?></span>
            <span><b>PK</b> primary key</span>
            <span><b>FK</b> foreign key — its line ends with an arrow on the table it points at</span>
            <span>Click a table to keep only its relations lit; its name opens it.</span>
        </div>
    </section>

    <?php $this->push('scripts') ?>
    <script>
        (() => {
            // The page reads without scripts — the diagram scrolls. With them: zoom, drag, and one table's relations lit.
            document.querySelectorAll('[data-db-erd]').forEach((root) => {
                const wrap = root.querySelector('[data-db-erd-wrap]');
                const svg = root.querySelector('[data-db-erd-svg]');
                const tools = root.querySelector('[data-db-erd-tools]');
                const level = root.querySelector('[data-db-erd-level]');

                if (!wrap || !svg || !tools || !level) {
                    return;
                }

                const width = svg.viewBox.baseVal.width;
                const height = svg.viewBox.baseVal.height;
                let zoom = 1;

                // Zoom about a point of the screen — the middle of the frame when none is given.
                const set = (next, clientX, clientY) => {
                    const frame = wrap.getBoundingClientRect();
                    const px = clientX === undefined ? wrap.clientWidth / 2 : clientX - frame.left;
                    const py = clientY === undefined ? wrap.clientHeight / 2 : clientY - frame.top;
                    const ux = (wrap.scrollLeft + px) / zoom;
                    const uy = (wrap.scrollTop + py) / zoom;

                    zoom = Math.min(2, Math.max(0.2, next));
                    svg.style.width = (width * zoom) + 'px';
                    svg.style.height = (height * zoom) + 'px';
                    wrap.scrollLeft = ux * zoom - px;
                    wrap.scrollTop = uy * zoom - py;
                    level.textContent = Math.round(zoom * 100) + '%';
                };

                const fit = () => Math.min(1, wrap.clientWidth / width, (parseFloat(getComputedStyle(wrap).maxHeight) || window.innerHeight) / height);

                tools.hidden = false;
                tools.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-db-erd-zoom]');

                    if (!button) {
                        return;
                    }

                    const action = button.dataset.dbErdZoom;
                    set(action === 'in' ? zoom * 1.25 : action === 'out' ? zoom / 1.25 : action === 'fit' ? fit() : 1);
                });

                // Ctrl or ⌘ with the wheel — and a pinch on a trackpad — zooms; the wheel alone scrolls.
                wrap.addEventListener('wheel', (event) => {
                    if (!event.ctrlKey && !event.metaKey) {
                        return;
                    }

                    event.preventDefault();
                    set(zoom * Math.exp(-event.deltaY * 0.01), event.clientX, event.clientY);
                }, { passive: false });

                let drag = null;
                let moved = false;

                wrap.addEventListener('pointerdown', (event) => {
                    if (event.pointerType !== 'mouse' || event.button !== 0) {
                        return;
                    }

                    drag = { x: event.clientX, y: event.clientY, left: wrap.scrollLeft, top: wrap.scrollTop };
                    moved = false;
                });

                window.addEventListener('pointermove', (event) => {
                    if (!drag) {
                        return;
                    }

                    const dx = event.clientX - drag.x;
                    const dy = event.clientY - drag.y;

                    if (!moved && Math.abs(dx) + Math.abs(dy) < 4) {
                        return;
                    }

                    moved = true;
                    wrap.classList.add('is-dragging');
                    wrap.scrollLeft = drag.left - dx;
                    wrap.scrollTop = drag.top - dy;
                });

                window.addEventListener('pointerup', () => {
                    drag = null;
                    wrap.classList.remove('is-dragging');
                });

                wrap.addEventListener('dragstart', (event) => event.preventDefault());

                // The click that ends a drag opens nothing and picks nothing.
                wrap.addEventListener('click', (event) => {
                    if (moved) {
                        moved = false;
                        event.preventDefault();
                        event.stopPropagation();
                    }
                }, true);

                const nodes = svg.querySelectorAll('[data-table]');
                const lines = svg.querySelectorAll('[data-from]');
                let pinned = null;

                const light = (key) => {
                    const lit = new Set(key === null ? [] : [key]);

                    lines.forEach((line) => {
                        const on = key !== null && (line.dataset.from === key || line.dataset.to === key);

                        line.classList.toggle('is-on', on);

                        if (on) {
                            lit.add(line.dataset.from);
                            lit.add(line.dataset.to);
                        }
                    });

                    nodes.forEach((node) => node.classList.toggle('is-on', lit.has(node.dataset.table)));
                    svg.classList.toggle('is-focus', key !== null);
                };

                nodes.forEach((node) => {
                    node.addEventListener('mouseenter', () => pinned === null && light(node.dataset.table));
                    node.addEventListener('mouseleave', () => pinned === null && light(null));
                });

                wrap.addEventListener('click', (event) => {
                    if (event.target.closest('a')) {
                        return;
                    }

                    const node = event.target.closest('[data-table]');
                    const key = node ? node.dataset.table : null;

                    pinned = key === pinned ? null : key;
                    light(pinned);
                });

                // A diagram wider than the frame opens small enough to be seen whole, never too small to read.
                set(Math.max(0.6, Math.min(1, wrap.clientWidth / width)));
                wrap.scrollLeft = 0;
                wrap.scrollTop = 0;
            });
        })();
    </script>
    <?php $this->endPush() ?>
<?php endif ?>
