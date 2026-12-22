<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\Aikido\AikidoException;
use Partitura\Service\AikidoService;
use Partitura\Service\ConfigService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:aikido-repos', description: 'List the repositories of the Aikido workspace, and say which one this project is when the git remote does not find it')]
class AikidoReposCommand extends PartituraCommand
{
    public function __construct(
        private readonly AikidoService $aikido,
        private readonly ConfigService $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('search', null, InputOption::VALUE_OPTIONAL, 'Only the repositories whose name holds these letters')
            ->addOption('use', null, InputOption::VALUE_OPTIONAL, 'Keep this repository as the one this project is, by its id or its exact name in Aikido')
            ->addOption('forget', null, InputOption::VALUE_NONE, 'Drop the choice: the repository is found from the git remote again')
        ;
    }

    protected function handle(): int
    {
        if (!$this->config->aikidoEnabled()) {
            return $this->failure(
                'E_PRECONDITION',
                'Aikido is off for this project.',
                $this->exitForCode('E_PRECONDITION'),
                'Enable with: php bin/console partitura:settings-set --aikido=YES'
            );
        }

        $use = trim((string) $this->option('use'));

        if ($use !== '' && (bool) $this->option('forget')) {
            return $this->failure('E_INVALID_INPUT', 'Say one thing: --use={id} or --forget.', $this->exitForCode('E_INVALID_INPUT'));
        }

        try {
            if ((bool) $this->option('forget')) {
                $this->aikido->forgetRepository();

                return $this->success('aikido_repository', ['repository' => $this->aikido->repository(), 'source' => $this->aikido->repositorySource()]);
            }

            if ($use !== '') {
                $repository = $this->aikido->useRepository($use);
                $source = $this->aikido->repositorySource();

                return $this->success('aikido_repository', [
                    'repository' => $repository,
                    'source' => $source,
                    'hint' => $source === 'env'
                        ? 'PARTITURA_AIKIDO_REPOSITORY is set in .env.local and wins on this machine: remove it to read the repository that was chosen.'
                        : 'The choice is in .partitura/aikido.yaml: commit it, so every machine reads the same repository.',
                ]);
            }

            return $this->success('aikido_repositories', $this->aikido->repositories((string) $this->option('search')));
        } catch (AikidoException $e) {
            return $this->failure('E_CONNECTOR', $e->getMessage(), $this->exitForCode('E_CONNECTOR'), $e->hint());
        } catch (\InvalidArgumentException $e) {
            $code = str_starts_with($e->getMessage(), 'Aikido holds no repository') ? 'E_NOT_FOUND' : 'E_INVALID_INPUT';

            return $this->failure($code, $e->getMessage(), $this->exitForCode($code));
        }
    }
}
