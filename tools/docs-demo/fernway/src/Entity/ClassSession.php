<?php

namespace App\Entity;

use App\Repository\ClassSessionRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ClassSessionRepository::class)]
#[ORM\Index(fields: ['startsAt'])]
class ClassSession
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public ClassType $classType,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public Instructor $instructor,
        #[ORM\Column]
        public string $room,
        #[ORM\Column]
        public \DateTimeImmutable $startsAt,
        #[ORM\Column]
        public \DateTimeImmutable $endsAt,
        #[ORM\Column]
        public int $capacity,
        #[ORM\Column]
        public bool $cancelled = false,
    ) {
    }
}
