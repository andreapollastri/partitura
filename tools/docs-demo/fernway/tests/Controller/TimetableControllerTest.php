<?php

namespace App\Tests\Controller;

use App\Tests\StudioTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('US-004')]
final class TimetableControllerTest extends WebTestCase
{
    use StudioTrait;

    public function testAc1ShowsTheWeekOfTheStudio(): void
    {
        $client = self::createClient();
        $this->freshDatabase();
        $this->session(starts: 'monday this week 18:30');

        $client->request('GET', '/studios/tidal-yoga/timetable');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'This week at Tidal Yoga');
        self::assertSelectorTextContains('li', '20 left');
    }
}
