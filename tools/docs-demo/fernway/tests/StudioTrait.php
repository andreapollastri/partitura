<?php

namespace App\Tests;

use App\Entity\Booking;
use App\Entity\ClassSession;
use App\Entity\ClassType;
use App\Entity\Instructor;
use App\Entity\Studio;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/** An empty database for the test, and a studio with one class in it. */
trait StudioTrait
{
    private EntityManagerInterface $entityManager;

    private function freshDatabase(): void
    {
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $schema = new SchemaTool($this->entityManager);
        $schema->dropDatabase();
        $schema->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function member(string $name = 'Aisha Khan'): User
    {
        return $this->save(new User($name, strtolower(str_replace(' ', '.', $name)).'@members.example', new \DateTimeImmutable()));
    }

    private function session(int $capacity = 20, string $starts = '+1 day'): ClassSession
    {
        $owner = $this->member('Erin Walsh');
        $studio = $this->save(new Studio($owner, 'Tidal Yoga', 'tidal-yoga', 'Brighton', new \DateTimeImmutable()));
        $starts = new \DateTimeImmutable($starts);

        return $this->save(new ClassSession(
            $this->save(new ClassType($studio, 'Vinyasa Flow')),
            $this->save(new Instructor($studio, $owner, $owner->name, new \DateTimeImmutable())),
            'Studio A', $starts, $starts->modify('+1 hour'), $capacity,
        ));
    }

    private function booking(ClassSession $session, ?User $member = null): Booking
    {
        return $this->save(new Booking($session, $member ?? $this->member(), new \DateTimeImmutable()));
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function save(object $entity): object
    {
        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        return $entity;
    }
}
