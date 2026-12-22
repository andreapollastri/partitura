<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Studio
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public User $owner,
        #[ORM\Column]
        public string $name,
        #[ORM\Column(unique: true)]
        public string $slug,
        #[ORM\Column]
        public string $city,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $createdAt,
        #[ORM\Column]
        public string $timezone = 'Europe/London',
        #[ORM\Column]
        public int $lateCancelMinutes = 120,
        #[ORM\Column(length: 7)]
        public string $brandColor = '#2f6b55',
    ) {
    }
}
