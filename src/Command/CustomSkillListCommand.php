<?php

declare(strict_types=1);

namespace Partitura\Command;

use Partitura\Service\CustomSkillService;
use Partitura\Support\PartituraCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'partitura:custom-skill-list', description: 'List the skills of the project under .partitura/skills/ and give them to the agents')]
class CustomSkillListCommand extends PartituraCommand
{
    public function __construct(
        private readonly CustomSkillService $customSkills,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $registered = $this->customSkills->registerAll();
        $skills = $this->customSkills->list();

        return $this->success('custom_skill_list', [
            'skills' => $skills,
            'count' => count($skills),
            'directory' => $this->customSkills->directory(),
            'registered' => $registered,
        ]);
    }
}
