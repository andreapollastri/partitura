<?php

namespace App\Entity;

use App\Repository\WaitlistEntryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WaitlistEntryRepository::class)]
#[ORM\UniqueConstraint(fields: ['classSession', 'user'])]
class WaitlistEntry
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $promotedAt = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) ClassSession $classSession,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public private(set) User $user,
        #[ORM\Column]
        public private(set) int $position,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
    }
}
