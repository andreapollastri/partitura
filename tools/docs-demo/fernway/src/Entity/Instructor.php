<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Instructor
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public Studio $studio,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public User $user,
        #[ORM\Column]
        public string $displayName,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $invitedAt,
        #[ORM\Column]
        public string $role = 'instructor',
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public ?string $bio = null,
        #[ORM\Column(nullable: true)]
        public ?\DateTimeImmutable $acceptedAt = null,
    ) {
    }
}
