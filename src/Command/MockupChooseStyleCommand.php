<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\ConfigService;
use Partitura\Service\DecisionService;
use Partitura\Service\MockupService;
use Partitura\Support\PartituraCommand;
use Partitura\Support\SpecCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:mockup-choose-style', description: 'Record which mockup style version to implement for a spec')]
class MockupChooseStyleCommand extends PartituraCommand
{
    public function __construct(
        private readonly MockupService $mockups,
        private readonly DecisionService $decisions,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('spec', InputArgument::REQUIRED, 'Spec code (e.g. US-001)')
            ->addOption('style', null, InputOption::VALUE_OPTIONAL, 'Style folder slug under mockups/{spec')
            ->addOption('no-decision-log', null, InputOption::VALUE_NONE, 'Skip decision-log even when the journal is on')
        ;
    }

    protected function handle(): int
    {
        $code = strtoupper(trim($this->argument('spec') ?? ''));

        if (!SpecCode::isValid($code)) {
            return $this->failure(
                'E_INVALID_INPUT',
                'Invalid spec code.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $style = strtolower(trim((string) $this->option('style')));

        if ($style === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Provide --style= with the folder slug under mockups/'.$code.'/styles/.',
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        try {
            $manifest = $this->mockups->chooseStyle($code, $style);
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        $label = $style;

        foreach ($manifest['styles'] as $row) {
            if (($row['id'] ?? '') === $style) {
                $label = (string) ($row['label'] ?? $style);
                break;
            }
        }

        $decision = null;

        if (!(bool) $this->option('no-decision-log') && $this->config->decisionLogEnabled()) {
            $decision = $this->decisions->log([
                'topic' => 'mockup style',
                'value' => $style,
                'label' => 'Mockup style for '.$code,
                'rationale' => $label,
                'source' => 'askquestion',
                'skill' => 'mate-partitura-design',
                'spec' => $code,
            ]);
        }

        return $this->success('mockup_style_chosen', [
            'spec' => $code,
            'style' => $style,
            'label' => $label,
            'manifest' => $manifest,
            'decision' => $decision,
        ]);
    }
}
