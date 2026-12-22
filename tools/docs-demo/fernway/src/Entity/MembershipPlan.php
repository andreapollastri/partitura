<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class MembershipPlan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public Studio $studio,
        #[ORM\Column]
        public string $name,
        /** pack | unlimited */
        #[ORM\Column]
        public string $kind,
        #[ORM\Column(nullable: true)]
        public ?int $credits,
        #[ORM\Column]
        public int $validDays,
        #[ORM\Column]
        public int $pricePence,
    ) {
    }
}
