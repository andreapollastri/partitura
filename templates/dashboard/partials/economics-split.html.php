<?php
/*
 * One amount cut into the parts it is made of, to scale. The receipt beside
 * it carries the names and the figures; the bar shows how large each part
 * is against the others.
 * 
 * $label     what the whole bar is, for a screen reader
 * $segments  list of [key, label, value, amount] — value a number, amount formatted
 */
?>
<?php
    $parts = array_values(array_filter($segments, fn (array $segment): bool => (float) $segment['value'] > 0));
    $whole = array_sum(array_map(fn (array $segment): float => (float) $segment['value'], $parts));
    $share = fn (array $segment): int => $whole > 0 ? (int) round((float) $segment['value'] / $whole * 100) : 0;
    $spoken = implode(', ', array_map(
        fn (array $segment): string => $segment['label'].' '.$segment['amount'].' ('.$share($segment).'%)',
        $parts
    ));
?>
<?php if ($parts !== []): ?>
    <div class="split" role="img" aria-label="<?= $this->e($label) ?>: <?= $this->e($spoken) ?>">
        <?php foreach ($parts as $segment): ?>
            <span
                class="split-part k-<?= $this->e($segment['key']) ?>"
                style="flex-grow: <?= $this->e(round((float) $segment['value'], 2)) ?>"
                title="<?= $this->e($segment['label']) ?> — <?= $this->e($segment['amount']) ?> · <?= $this->e($share($segment)) ?>%"
            ></span>
        <?php endforeach ?>
    </div>
    <ul class="split-key" aria-hidden="true">
        <?php foreach ($parts as $segment): ?>
            <li class="k-<?= $this->e($segment['key']) ?>"><span class="swatch"></span><?= $this->e($segment['label']) ?> <b><?= $this->e($share($segment)) ?>%</b></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
