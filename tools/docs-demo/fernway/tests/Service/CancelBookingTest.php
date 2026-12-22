<?php

namespace App\Tests\Service;

use App\Entity\WaitlistEntry;
use App\Service\CancelBooking;
use App\Tests\StudioTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('US-006')]
final class CancelBookingTest extends KernelTestCase
{
    use StudioTrait;

    protected function setUp(): void
    {
        $this->freshDatabase();
    }

    public function testAc2PromotesTheFirstMemberOfTheWaitlist(): void
    {
        $booking = $this->booking($this->session(capacity: 1));
        $this->save(new WaitlistEntry($booking->classSession, $this->member('Lily Parker'), 1, new \DateTimeImmutable()));

        self::getContainer()->get(CancelBooking::class)->cancel($booking);

        $transport = self::getContainer()->get('messenger.transport.waitlist');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertCount(1, $transport->getSent());
    }

    public function testALateCancellationFreesTheSpotToo(): void
    {
        $booking = $this->booking($this->session(starts: '+45 minutes'));

        self::getContainer()->get(CancelBooking::class)->cancel($booking);

        self::assertSame('cancelled', $booking->status);
    }
}
