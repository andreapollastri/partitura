<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\ClassSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    public function countConfirmed(ClassSession $session): int
    {
        return $this->count(['classSession' => $session, 'status' => 'confirmed']);
    }

    public function spotsLeft(ClassSession $session): int
    {
        return max(0, $session->capacity - $this->countConfirmed($session));
    }
}
