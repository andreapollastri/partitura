<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: '`user`')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public string $name,
        #[ORM\Column(length: 180, unique: true)]
        public string $email,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $createdAt,
        #[ORM\Column(nullable: true)]
        public ?string $phone = null,
        #[ORM\Column]
        public string $password = '',
        #[ORM\Column(nullable: true)]
        public ?\DateTimeImmutable $verifiedAt = null,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->email ?: throw new \LogicException('A user has an email.');
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getPassword(): string
    {
        return $this->password;
    }
}
