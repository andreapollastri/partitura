<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\SecurityService;
use Partitura\Support\SecurityCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:security-status', description: 'Whether the security scanner of this project (Aikido or Hackly) can be read, and what is missing when it cannot')]
class SecurityStatusCommand extends SecurityCommand
{
    public function __construct(
        private readonly SecurityService $security,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        if ($this->security->provider() === '') {
            return $this->success('security_status', [
                'provider' => null,
                'enabled' => false,
                'ready' => false,
                'providers' => SecurityService::PROVIDERS,
                'hints' => ['No scanner is associated. Choose one: php bin/console partitura:settings-set --security-provider=aikido or --security-provider=hackly'],
            ]);
        }

        return $this->success('security_status', $this->security->status());
    }
}
