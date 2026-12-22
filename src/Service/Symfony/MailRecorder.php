<?php

declare(strict_types=1);

namespace Partitura\Service\Symfony;

use Carbon\Carbon;
use Partitura\Service\ConfigService;
use Partitura\Support\ForgetsBetweenRequests;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Keeps the mail the application sends, to be read on the Symfony page:
 * who it went to, the subject, the HTML and the text, and the names of the
 * attachments. It listens to what the Mailer says it sent, so it works with
 * every transport — `null://null` included — and changes nothing of the
 * mail or of where it goes.
 */
class MailRecorder implements ResetInterface
{
    use ForgetsBetweenRequests;

    /** The most that is kept of a body, in bytes. */
    protected const BODY = 2097152;

    protected RecordStore $store;

    /** The template of the mail that is being sent. */
    protected ?string $template = null;

    public function __construct(protected ConfigService $config)
    {
        $this->store = new RecordStore('mail');
    }

    public function store(): RecordStore
    {
        return $this->store;
    }

    public function recording(): bool
    {
        return $this->config->symfonyViewerRecords('mail');
    }

    /**
     * Which template a mail is made from is known only until it is
     * rendered: this comes before that, and the sending right after.
     */
    #[AsEventListener('Symfony\Component\Mailer\Event\MessageEvent', priority: 512)]
    public function prepare(MessageEvent $event): void
    {
        $message = $event->getMessage();

        if (!$event->isQueued()) {
            $this->template = $message instanceof TemplatedEmail ? ($message->getHtmlTemplate() ?? $message->getTextTemplate()) : null;
        }
    }

    /**
     * Never throws: a mail that cannot be kept is still a mail that was
     * sent.
     */
    #[AsEventListener('Symfony\Component\Mailer\Event\SentMessageEvent')]
    public function handle(SentMessageEvent $event): void
    {
        try {
            if ($this->recording()) {
                $this->record($event);
            }
        } catch (\Throwable) {
        }
    }

    protected function record(SentMessageEvent $event): void
    {
        $message = $event->getMessage()->getOriginalMessage();

        if (!$message instanceof Email) {
            return;
        }

        $html = $this->body($message->getHtmlBody());
        $text = $this->body($message->getTextBody());
        $parts = [];

        if ($html !== null) {
            $parts['html'] = substr($html, 0, self::BODY);
        }

        if ($text !== null) {
            $parts['txt'] = substr($text, 0, self::BODY);
        }

        $this->store->put([
            'at' => Carbon::now()->toAtomString(),
            'subject' => (string) $message->getSubject(),
            'from' => $this->addresses($message->getFrom()),
            'to' => $this->addresses($message->getTo()),
            'cc' => $this->addresses($message->getCc()),
            'bcc' => $this->addresses($message->getBcc()),
            'reply_to' => $this->addresses($message->getReplyTo()),
            'message_id' => $event->getMessage()->getMessageId(),
            'source' => $this->source($message),
            // Sent by a worker: Messenger took it from a transport.
            'queued' => str_contains(RunContext::describe(), 'messenger:consume'),
            'html' => $html !== null,
            'text' => $text !== null,
            'size' => strlen($html ?? '') + strlen($text ?? ''),
            'cut' => strlen($html ?? '') > self::BODY || strlen($text ?? '') > self::BODY,
            'attachments' => $this->attachments($message),
            'context' => RunContext::describe(),
        ], $parts);
    }

    /**
     * @param resource|string|null $body
     */
    protected function body(mixed $body): ?string
    {
        if (is_resource($body)) {
            $body = @stream_get_contents($body, self::BODY + 1, 0);
        }

        return is_string($body) && $body !== '' ? $body : null;
    }

    /**
     * @param array<int, Address> $addresses
     *
     * @return list<array{address: string, name: string}>
     */
    protected function addresses(array $addresses): array
    {
        return array_values(array_map(static fn (Address $address): array => [
            'address' => $address->getAddress(),
            'name' => $address->getName(),
        ], $addresses));
    }

    /**
     * What the mail was built from: its Twig template, or its class when
     * the application wrote one of its own.
     */
    protected function source(Email $message): ?string
    {
        if ($this->template !== null) {
            return $this->template;
        }

        return in_array($message::class, [Email::class, TemplatedEmail::class], true) ? null : $message::class;
    }

    /**
     * The names of the attachments, never what is in them.
     *
     * @return list<array{name: string, type: string, size: int}>
     */
    protected function attachments(Email $message): array
    {
        $attachments = [];

        foreach ($message->getAttachments() as $part) {
            $attachments[] = [
                'name' => (string) ($part->getFilename() ?? 'attachment'),
                'type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'size' => strlen($part->getBody()),
            ];
        }

        return $attachments;
    }
}
