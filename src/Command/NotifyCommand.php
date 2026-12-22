<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\NotifyService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:notify', description: 'Fan-out a Partitura notification to enabled Slack/Discord/Telegram channels')]
class NotifyCommand extends PartituraCommand
{
    public function __construct(
        private readonly NotifyService $notify,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('event', null, InputOption::VALUE_OPTIONAL, 'Event name (task_done, spec_done, pr_opened, …)', 'custom')
            ->addOption('title', null, InputOption::VALUE_OPTIONAL, 'Short title (required)')
            ->addOption('body', null, InputOption::VALUE_OPTIONAL, 'Optional body text')
            ->addOption('url', null, InputOption::VALUE_OPTIONAL, 'Optional link (PR URL, dashboard, …)')
        ;
    }

    protected function handle(): int
    {
        $title = trim((string) $this->option('title'));

        if ($title === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide --title.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        try {
            $result = $this->notify->send([
                'event' => $this->option('event'),
                'title' => $title,
                'body' => $this->option('body'),
                'url' => $this->option('url'),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        return $this->success('notify_result', $result);
    }
}
