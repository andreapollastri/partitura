<?php

use Partitura\Service\SkillLibraryService;

?>
<?php
    /** @var array<string, mixed> $skill */
    $origin = $skill['origin'];
    $library = SkillLibraryService::class;

    // A skill of the project or of Partitura is the one its name leads to.
    // Any other says where it comes from, so the right one is read.
    $address = ['name' => $skill['folder']];

    if (! in_array($origin, [$library::CUSTOM, $library::PACKAGED], true)) {
        $address['from'] = $skill['id'];
    }

    [$chip, $tone] = match (true) {
        $origin === $library::CUSTOM && $skill['registered'] => ['Registered', 'registered'],
        $origin === $library::CUSTOM => ['Not registered', 'pending'],
        $origin === $library::PACKAGED => ['Packaged', ''],
        $origin === $library::PACKAGE => ['Package', 'package'],
        $origin === $library::SYMFONY => ['Symfony', 'symfony'],
        $origin === $library::PROJECT => ['Project', 'registered'],
        default => ['Agent only', 'pending'],
    };

    $where = match ($origin) {
        $library::PACKAGED => rtrim(rtrim(number_format($skill['bytes'] / 1024, 1, '.', ','), '0'), '.').' KB',
        $library::PACKAGE, $library::SYMFONY => $skill['source'],
        default => $skill['relative_path'],
    };

    $readers = array_values(array_unique(array_column($skill['installed'], 'agent')));
    $differs = in_array('differs', array_column($skill['installed'], 'state'), true);
    $shown = ($showAgents ?? false) === true;
?>
<a class="card skill-card" href="<?= $this->e($this->url('partitura.dashboard.skill', $address)) ?>" data-find="<?= $this->e(strtolower($skill['name'].' '.($skill['title'] ?? '').' '.($skill['description'] ?? '').' '.$skill['source'])) ?>">
    <div class="skill-card-head">
        <div>
            <h3><?= $this->e($skill['title'] ?? $skill['name']) ?></h3>
            <code class="trigger"><?= $this->e($skill['trigger']) ?></code>
        </div>
        <span class="skill-chip <?= $this->e($tone) ?>"><?= $this->e($chip) ?></span>
    </div>
    <p class="about"><?= $this->e($skill['description'] ?? 'No description in the front matter of the skill.') ?></p>
    <?php if ($shown): ?>
        <p class="agents-line">
            <?php if ($readers === []): ?>
                <span class="dot off"></span><?= $this->e($skill['disabled'] ? 'Turned off in this project' : 'No agent has it') ?>
            <?php else: ?>
                <span class="dot <?= $this->e($differs ? 'warn' : 'on') ?>"></span><?= $this->e(implode(' · ', $readers)) ?><?= $this->e($differs ? ' — not the same text' : '') ?>
            <?php endif ?>
        </p>
    <?php endif ?>
    <div class="meta">
        <span class="path"><?= $this->e($where) ?></span>
        <span class="read">Read <?= $this->icon('chevron') ?></span>
    </div>
</a>
