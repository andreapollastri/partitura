<?php

namespace App\Tests\Controller;

use App\Entity\Membership;
use App\Entity\MembershipPlan;
use App\Entity\Payment;
use App\Tests\StudioTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('US-010')]
final class StripeWebhookControllerTest extends WebTestCase
{
    use StudioTrait;

    public function testAc2MarksThePaymentPaidWhenTheCheckoutCompletes(): void
    {
        $client = self::createClient();
        $this->freshDatabase();
        $now = new \DateTimeImmutable();
        $plan = $this->save(new MembershipPlan($this->session()->classType->studio, '10-class pack', 'pack', 10, 90, 9500));
        $membership = $this->save(new Membership($plan, $this->member(), $now, $now->modify('+90 days'), 10));
        $payment = $this->save(new Payment($membership, 'cs_test_1', 9500, $now));

        $client->jsonRequest('POST', '/stripe/webhook', [
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_1']],
        ]);

        self::assertResponseIsSuccessful();
        $this->entityManager->refresh($payment);
        self::assertSame('succeeded', $payment->status);
    }
}
