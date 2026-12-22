<?php

use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Support\App;

?>
<?php // Where the work stands, as partitura:next says it to an agent: one line, the skill that goes on, and what waits for a person. ?>
<?php
    $stepAccess = App::get(DashboardSession::class);
    $stepStory = $step['story']['code'] ?? null;
    $stepSkill = isset($step['skill']) ? '/'.$step['skill'].($stepStory !== null ? ' '.$stepStory : '') : null;
    // The skill is for who builds: a client who follows the board reads the line alone.
    $stepBuilds = $stepAccess->allows('skills');
    $stepAgent = $stepSkill !== null
        && App::get(ConfigService::class)->agentBrowsable()
        && App::hasRoute('partitura.dashboard.agent')
        && $stepAccess->allows('agent');
    $stepPerson = ($step['person'] ?? false) === true || in_array($step['state'], ['answer', 'blocked'], true);
?>

<?php if ($this->once('next-step')): ?>
    <?php $this->push('styles') ?>
    <style>
        .next-step {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px 16px;
            margin-bottom: 14px;
            padding: 14px 16px;
        }

        .next-step-mark {
            display: grid;
            flex: none;
            place-items: center;
            width: 32px;
            height: 32px;
            border-radius: 999px;
            background: color-mix(in oklab, var(--primary) 12%, transparent);
            color: var(--primary);
        }

        .next-step-mark .icon { width: 16px; height: 16px; }
        .next-step-text { flex: 1 1 320px; min-width: 0; }
        .next-step-text p { margin: 0; line-height: 1.45; overflow-wrap: anywhere; }
        .next-step-text .next-step-label { color: var(--muted-foreground); font-size: 0.78rem; font-weight: 550; }
        .next-step-notes { display: flex; flex-wrap: wrap; gap: 2px 14px; margin-top: 4px; color: var(--muted-foreground); font-size: 0.82rem; }
        .next-step-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .next-step-skill { max-width: 100%; font-family: var(--font-mono); }
        .next-step-skill span { overflow: hidden; text-overflow: ellipsis; }

        @media (max-width: 640px) {
            .next-step-mark { display: none; }
            .next-step-actions, .next-step-actions .btn { width: 100%; }
        }
    </style>
    <?php $this->endPush() ?>
<?php endif ?>

<section class="card next-step" aria-label="Next step">
    <span class="next-step-mark"><?= $this->icon($stepPerson ? 'user' : 'arrow-right') ?></span>
    <div class="next-step-text">
        <p class="next-step-label"><?= $this->e($stepPerson ? 'Waits for a person' : 'Next step') ?></p>
        <p>
            <?php if ($stepStory !== null && str_starts_with($step['say'], $stepStory.' ')): ?>
                <a href="<?= $this->e($this->url('partitura.dashboard.spec', $stepStory)) ?>"><?= $this->e($stepStory) ?></a><?= $this->e(substr($step['say'], strlen($stepStory))) ?>
            <?php else: ?>
                <?= $this->e($step['say']) ?>
            <?php endif ?>
        </p>
        <?php if (($step['attention'] ?? []) !== []): ?>
            <div class="next-step-notes">
                <?php foreach ($step['attention'] as $row): ?>
                    <?php if (count($row['specs']) === 1): ?>
                        <a href="<?= $this->e($this->url('partitura.dashboard.spec', $row['specs'][0])) ?>"><?= $this->e($row['say']) ?></a>
                    <?php else: ?>
                        <span title="<?= $this->e(implode(', ', $row['specs'])) ?>"><?= $this->e($row['say']) ?></span>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
        <?php endif ?>
    </div>
    <?php if ($stepSkill !== null && $stepBuilds): ?>
        <div class="next-step-actions">
            <button type="button" class="btn outline small next-step-skill" data-copy-skill="<?= $this->e($stepSkill) ?>" title="Copy, then paste it to your agent"><?= $this->icon('copy') ?><span><?= $this->e($stepSkill) ?></span></button>
            <?php if ($stepAgent): ?>
                <a class="btn small" href="<?= $this->e($this->url('partitura.dashboard.agent', ['prompt' => $stepSkill])) ?>"><?= $this->icon('agent') ?>Open in Agent</a>
            <?php endif ?>
        </div>
    <?php endif ?>
</section>

<?php if ($this->once('next-step-2')): ?>
    <?php $this->push('scripts') ?>
    <script>
        document.querySelectorAll('[data-copy-skill]').forEach(function (button) {
            var label = button.querySelector('span');

            button.addEventListener('click', function () {
                var text = button.dataset.copySkill;
                var done = function () {
                    label.textContent = 'Copied';
                    setTimeout(function () { label.textContent = text; }, 1400);
                };
                // Over plain http on a name of its own the clipboard API is not there: the old way still copies.
                var legacy = function () {
                    var box = document.createElement('textarea');
                    box.value = text;
                    box.style.position = 'fixed';
                    box.style.opacity = '0';
                    document.body.appendChild(box);
                    box.select();
                    document.execCommand('copy');
                    box.remove();
                };

                (navigator.clipboard ? navigator.clipboard.writeText(text).catch(legacy) : Promise.resolve(legacy())).then(done);
            });
        });
    </script>
    <?php $this->endPush() ?>
<?php endif ?>
