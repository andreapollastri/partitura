<?php

namespace App\Entity;

use App\Repository\BookingRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\UniqueConstraint(fields: ['classSession', 'user'])]
class Booking
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column]
    public private(set) string $status = 'confirmed';

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $checkedInAt = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $cancelledAt = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) ClassSession $classSession,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public private(set) User $user,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
    }

    public function confirm(): void
    {
        $this->status = 'confirmed';
        $this->cancelledAt = null;
    }

    public function cancel(\DateTimeImmutable $at): void
    {
        $this->status = 'cancelled';
        $this->cancelledAt = $at;
    }
}
