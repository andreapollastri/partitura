<?php

namespace App\Repository;

use App\Entity\ClassSession;
use App\Entity\Studio;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ClassSession>
 */
class ClassSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ClassSession::class);
    }

    /**
     * @return list<ClassSession>
     */
    public function week(Studio $studio, \DateTimeImmutable $monday): array
    {
        return $this->createQueryBuilder('s')
            ->join('s.classType', 't')
            ->where('t.studio = :studio', 's.startsAt >= :monday', 's.startsAt < :next', 's.cancelled = false')
            ->setParameter('studio', $studio)
            ->setParameter('monday', $monday)
            ->setParameter('next', $monday->modify('+7 days'))
            ->orderBy('s.startsAt')
            ->getQuery()
            ->getResult();
    }

    public function countStartingBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(s)')
            ->where('s.startsAt >= :from', 's.startsAt < :to', 's.cancelled = false')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
