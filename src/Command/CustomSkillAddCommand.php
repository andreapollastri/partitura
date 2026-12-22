<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CustomSkillService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'partitura:custom-skill-add', description: 'Keep a skill of the project under .partitura/skills/ and give it to the agents')]
class CustomSkillAddCommand extends PartituraCommand
{
    public function __construct(
        private readonly CustomSkillService $customSkills,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('name', null, InputOption::VALUE_OPTIONAL, 'Kebab-case skill name (folder + slash command)')
            ->addOption('file', null, InputOption::VALUE_OPTIONAL, 'Path to SKILL.md')
            ->addOption('content', null, InputOption::VALUE_OPTIONAL, 'SKILL.md markdown content')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite an existing skill with the same name')
        ;
    }

    protected function handle(): int
    {
        $content = $this->option('content');

        $file = $this->option('file');

        if (is_string($file) && $file !== '') {
            if (!is_file($file)) {
                return $this->failure('E_NOT_FOUND', "Skill file not found: {$file}", $this->exitForCode('E_NOT_FOUND'));
            }

            $content = file_get_contents($file) ?: '';
        }

        if ($content === null || $content === '') {
            $content = stream_get_contents(STDIN) ?: '';
        }

        if (trim((string) $content) === '') {
            return $this->failure(
                'E_INVALID_INPUT',
                'Skill content is empty.',
                $this->exitForCode('E_INVALID_INPUT'),
                'Pass --file, --content, or pipe SKILL.md via stdin.'
            );
        }

        try {
            $saved = $this->customSkills->write(
                (string) ($this->option('name') ?? ''),
                (string) $content,
                (bool) $this->option('force')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->failure(
                'E_INVALID_INPUT',
                $e->getMessage(),
                $this->exitForCode('E_INVALID_INPUT')
            );
        }

        return $this->success('custom_skill', ['skill' => $saved]);
    }
}
