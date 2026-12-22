<?php

use Carbon\Carbon;
use Partitura\Service\FileManagerService;
use Partitura\Support\App;

?>
<?php $this->extend('dashboard/layout') ?>

<?php $this->block('title', (($message['subject'] ?? '') !== '' ? $message['subject'] : 'Mail').' · Symfony') ?>

<?php $this->push('styles') ?>
<?= $this->include('dashboard/partials/symfony-styles', scope: get_defined_vars()), "\n" ?>
<?php $this->endPush() ?>

<?php $this->start('content') ?>
    <?php
        $people = fn (array $addresses): string => implode(', ', array_map(
            fn (array $address): string => ($address['name'] ?? '') !== '' ? $address['name'].' <'.$address['address'].'>' : (string) ($address['address'] ?? ''),
            $addresses,
        ));
        $sent = Carbon::parse($message['at'] ?? 'now');
        $html = $message['html_body'];
        $text = $message['text_body'];

        // A link opens in a tab of its own: inside the frame the page it
        // leads to would run with no script and no session.
        if ($html !== null) {
            $base = '<base target="_blank">';
            $framed = preg_replace('/<head\b[^>]*>/i', '$0'.$base, $html, 1, $placed);
            $html = is_string($framed) && $placed === 1 ? $framed : $base.$html;
        }

        $formatBytes = fn (int $bytes): string => App::get(FileManagerService::class)->formatBytes($bytes);
?>

    <header class="page-head">
        <div>
            <h2><?= $this->e(($message['subject'] ?? '') !== '' ? $message['subject'] : '(no subject)') ?></h2>
            <p class="sub">Sent <?= $this->e($sent->diffForHumans()) ?> — <?= $this->e($sent->format('D j M Y, H:i:s')) ?>.</p>
        </div>
        <div class="page-actions">
            <a class="btn ghost" href="<?= $this->e($this->url('partitura.dashboard.symfony.mail')) ?>"><?= $this->icon('back') ?>All mail</a>
        </div>
    </header>

    <?= $this->include('dashboard/partials/symfony-tabs', ['current' => 'mail'], get_defined_vars()) ?>

    <section class="card panel" aria-label="Headers">
        <dl class="sf-mail-facts">
            <div><dt>From</dt><dd><?= $this->e($people($message['from'] ?? []) ?: '—') ?></dd></div>
            <div><dt>To</dt><dd><?= $this->e($people($message['to'] ?? []) ?: '—') ?></dd></div>
            <?php foreach (['cc' => 'Cc', 'bcc' => 'Bcc', 'reply_to' => 'Reply to'] as $key => $label): ?>
                <?php if (($message[$key] ?? []) !== []): ?>
                    <div><dt><?= $this->e($label) ?></dt><dd><?= $this->e($people($message[$key])) ?></dd></div>
                <?php endif ?>
            <?php endforeach ?>
            <?php if (($message['message_id'] ?? '') !== ''): ?>
                <div><dt>Message ID</dt><dd><code><?= $this->e($message['message_id']) ?></code><?= $this->e(($message['queued'] ?? false) ? ' · sent by a worker' : '') ?></dd></div>
            <?php endif ?>
            <?php if (($message['source'] ?? null) !== null): ?>
                <div><dt>Built by</dt><dd><code><?= $this->e($message['source']) ?></code></dd></div>
            <?php endif ?>
            <?php if (($message['context'] ?? '') !== ''): ?>
                <div><dt>Sent during</dt><dd><code><?= $this->e($message['context']) ?></code></dd></div>
            <?php endif ?>
            <?php if (($message['attachments'] ?? []) !== []): ?>
                <div><dt>Attachments</dt><dd>
                    <?php foreach ($message['attachments'] as $attachment): ?>
                        <span class="sf-tag" title="<?= $this->e($attachment['type'] ?? '') ?>"><?= $this->e($attachment['name'] ?? 'attachment') ?> · <?= $this->e($formatBytes((int) ($attachment['size'] ?? 0))) ?></span>
                    <?php endforeach ?>
                    <span class="hint" style="display: block; margin-top: 6px">The names are kept, not the files.</span>
                </dd></div>
            <?php endif ?>
        </dl>
    </section>

    <?php if ($message['cut'] ?? false): ?>
        <div class="flash flash--warn" role="status" style="margin-top: 14px"><strong>The message was longer than what is kept: its end is missing.</strong></div>
    <?php endif ?>

    <?php if ($html !== null): ?>
        <section class="card sf-panel" aria-labelledby="sf-mail-html" style="margin-top: 14px">
            <div class="sf-panel-head">
                <h3 id="sf-mail-html">Message</h3>
                <p class="hint">Shown with scripts off; a link opens in a new tab.</p>
            </div>
            <iframe class="sf-mail-frame" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="The message as HTML" srcdoc="<?= $this->e($html) ?>"></iframe>
        </section>
    <?php endif ?>

    <?php if ($text !== null): ?>
        <section class="card sf-panel" aria-labelledby="sf-mail-text" style="margin-top: 14px">
            <div class="sf-panel-head">
                <h3 id="sf-mail-text"><?= $this->e($html !== null ? 'Plain text' : 'Message') ?></h3>
                <?php if ($html !== null): ?>
                    <p class="hint">What a client that shows no HTML reads.</p>
                <?php endif ?>
            </div>
            <pre class="sf-mail-text"><?= $this->e($text) ?></pre>
        </section>
    <?php endif ?>

    <?php if ($html === null && $text === null): ?>
        <section class="card" style="margin-top: 14px">
            <div class="empty"><p>The mail had no body.</p></div>
        </section>
    <?php endif ?>
<?php $this->stop() ?>
