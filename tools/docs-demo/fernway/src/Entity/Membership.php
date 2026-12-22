<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Membership
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public private(set) MembershipPlan $plan,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public private(set) User $user,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $startsOn,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $endsOn,
        #[ORM\Column(nullable: true)]
        public ?int $creditsLeft = null,
    ) {
    }
}
