<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Payment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column]
    public private(set) string $status = 'pending';

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $paidAt = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public private(set) Membership $membership,
        #[ORM\Column(unique: true)]
        public private(set) string $providerReference,
        #[ORM\Column]
        public private(set) int $amountPence,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $createdAt,
        #[ORM\Column(length: 3)]
        public private(set) string $currency = 'GBP',
        #[ORM\Column]
        public private(set) string $provider = 'stripe',
    ) {
    }

    public function succeed(\DateTimeImmutable $at): void
    {
        $this->status = 'succeeded';
        $this->paidAt ??= $at;
    }
}
