<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ClassType
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public Studio $studio,
        #[ORM\Column]
        public string $name,
        #[ORM\Column]
        public string $intensity = 'all levels',
        #[ORM\Column]
        public int $durationMinutes = 60,
        #[ORM\Column]
        public int $defaultCapacity = 20,
    ) {
    }
}
