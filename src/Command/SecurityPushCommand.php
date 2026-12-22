<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:security-push', description: 'Tell the scanner (Aikido or Hackly) every decision about an open finding it was not told yet')]
class SecurityPushCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        if (($off = $this->scannerOff($this->security)) !== null) {
            return $off;
        }

        try {
            return $this->success('security_push', $this->security->push());
        } catch (\Throwable $e) {
            return $this->failed($this->security, $e);
        }
    }
}
