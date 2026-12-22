<?php

namespace App\Tests\Service;

use App\Exception\ClassFullException;
use App\Service\BookClass;
use App\Tests\StudioTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('US-005')]
final class BookClassTest extends KernelTestCase
{
    use StudioTrait;

    protected function setUp(): void
    {
        $this->freshDatabase();
    }

    public function testAc1BooksAMemberIntoAClassWithSpotsLeft(): void
    {
        $booking = self::getContainer()->get(BookClass::class)->book($this->session(capacity: 2), $this->member());

        self::assertSame('confirmed', $booking->status);
    }

    public function testAc2RefusesAFullClass(): void
    {
        $session = $this->session(capacity: 1);
        $this->booking($session);

        $this->expectException(ClassFullException::class);
        self::getContainer()->get(BookClass::class)->book($session, $this->member('Lily Parker'));
    }
}
