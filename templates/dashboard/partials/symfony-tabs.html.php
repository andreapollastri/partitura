<?php // The Symfony page: one tab for each thing it reads. ?>
<?php
    $current = $current ?? 'overview';
    $tabs = [
        'overview' => ['Overview', 'partitura.dashboard.symfony'],
        'schedule' => ['Scheduler', 'partitura.dashboard.symfony.schedule'],
        'messenger' => ['Messenger', 'partitura.dashboard.symfony.messenger'],
        'mail' => ['Mail', 'partitura.dashboard.symfony.mail'],
        'dumps' => ['Dumps', 'partitura.dashboard.symfony.dumps'],
    ];
?>
<nav class="sf-tabs" aria-label="Symfony">
    <?php foreach ($tabs as $key => [$label, $route]): ?>
        <a href="<?= $this->e($this->url($route)) ?>" class="<?= $this->classes(['is-current' => $current === $key]) ?>" <?php if ($current === $key): ?> aria-current="page" <?php endif ?>><?= $this->e($label) ?></a>
    <?php endforeach ?>
</nav>
