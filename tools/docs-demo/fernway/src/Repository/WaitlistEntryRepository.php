<?php

namespace App\Repository;

use App\Entity\ClassSession;
use App\Entity\WaitlistEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WaitlistEntry>
 */
class WaitlistEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WaitlistEntry::class);
    }

    public function next(ClassSession $session): ?WaitlistEntry
    {
        return $this->findOneBy(['classSession' => $session, 'promotedAt' => null], ['position' => 'ASC']);
    }

    public function lastPosition(ClassSession $session): int
    {
        return $this->findOneBy(['classSession' => $session], ['position' => 'DESC'])->position ?? 0;
    }
}
