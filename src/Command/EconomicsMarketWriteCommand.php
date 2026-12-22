<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\EconomicsMarketService;
use Partitura\Service\EconomicsService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

#[AsCommand(name: 'partitura:economics-market-write', description: 'Persist the researched market: competitors, price trend, demand scenarios, packaging tiers')]
class EconomicsMarketWriteCommand extends PartituraCommand
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly EconomicsService $economics,
        private readonly EconomicsMarketService $market,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Path to the market research YAML file')
            ->addOption('content', null, InputOption::VALUE_OPTIONAL, 'Market research YAML content')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->accountEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Account mode is NONE (settings.account = NONE).',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --account=FREELANCE  or  --account=COMPANY'
            );
        }

        $content = $this->option('content');

        if ($file = $this->option('file')) {
            if (!is_file($file)) {
                return $this->failure('E_NOT_FOUND', "Market research file not found: {$file}", $this->exitForCode('E_NOT_FOUND'));
            }

            $content = file_get_contents($file) ?: '';
        }

        if ($content === null || $content === '') {
            $content = stream_get_contents(STDIN) ?: '';
        }

        if (trim((string) $content) === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Market research content is empty.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Pass --file, --content, or pipe YAML via stdin.'
            );
        }

        try {
            $parsed = Yaml::parse((string) $content);
        } catch (ParseException $exception) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Market research is not valid YAML: '.$exception->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        if (!is_array($parsed) || array_is_list($parsed)) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Market research must be a YAML mapping with sector, competitors, demand, and tiers.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        try {
            $result = $this->market->write($parsed, $this->economics->inputsFingerprint());
        } catch (\InvalidArgumentException $exception) {
            return $this->failure('E_INVALID_INPUT', $exception->getMessage(), $this->exitForCode('E_INVALID_INPUT'));
        }

        $this->economics->snapshot();

        return $this->success('economics_market', $result + [
            'hint' => 'Open /partitura/economics — competitors, packaging, and the three business-plan lines now read from this file.',
        ]);
    }
}
