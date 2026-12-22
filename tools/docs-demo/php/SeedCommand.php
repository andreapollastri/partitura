<?php

declare(strict_types=1);

namespace FernwayDemo;

use Doctrine\DBAL\Connection;
use Faker\Factory as Faker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * The database of Fernway on a developer's machine at the end of the story: the migrations on the days
 * they ran, four beta studios, three weeks of classes, members, packs, payments, bookings, and
 * waitlists. Dates are those of the story, moved by DEMO_SHIFT_DAYS like every other date.
 *
 * Members are fictional (Faker en_GB, fixed seed); every address ends in .example.
 */
#[AsCommand('fernway:demo-seed', 'Migrate day by day and write the rows of the Fernway demo')]
final class SeedCommand extends Command
{
    private int $shift = 0;

    public function __construct(private readonly Connection $db)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->shift = (int) (getenv('DEMO_SHIFT_DAYS') ?: 0);
        $this->migrate();
        $sessions = $this->db->transactional(fn (): int => $this->rows());

        $count = fn (string $table): int => (int) $this->db->fetchOne("SELECT COUNT(*) FROM {$table}");
        $output->writeln(\sprintf('%d users, %d sessions, %d bookings, %d waitlist entries.', $count('"user"'), $sessions, $count('booking'), $count('waitlist_entry')));

        return self::SUCCESS;
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'))->modify("{$this->shift} days");
    }

    /** @param array<string, mixed> $row */
    private function insert(string $table, array $row): int
    {
        $this->db->insert($table, array_map(static fn (mixed $value): mixed => match (true) {
            $value instanceof \DateTimeImmutable => $value->format('Y-m-d H:i:s'),
            \is_bool($value) => (int) $value,
            default => $value,
        }, $row));

        return (int) $this->db->lastInsertId();
    }

    private function migrate(): void
    {
        // Written => ran. Doctrine stamps a migration with PHP's own clock: the day is put back.
        foreach ([
            '2026-09-08 10:40' => '2026-09-08 13:20',
            '2026-09-09 09:35' => '2026-09-09 10:30',
            '2026-09-14 13:45' => '2026-09-14 14:20',
            '2026-09-15 09:30' => '2026-09-15 09:50',
            '2026-09-22 09:30' => '2026-09-22 10:00',
            '2026-09-28 09:45' => '2026-09-28 10:10',
            '2026-09-30 09:30' => '2026-09-30 09:55',
        ] as $written => $ran) {
            $version = 'App\\Migrations\\Version'.$this->at($written)->format('YmdHis');
            $input = new ArrayInput(['command' => 'doctrine:migrations:migrate', 'version' => $version]);
            $input->setInteractive(false);
            $this->getApplication()->doRun($input, new NullOutput());
            $this->db->executeStatement('UPDATE doctrine_migration_versions SET executed_at = ? WHERE version = ?', [$this->at($ran)->format('Y-m-d H:i:s'), $version]);
        }
    }

    private function rows(): int
    {
        $faker = Faker::create('en_GB');
        $faker->seed(20260907);
        $password = password_hash('not-a-real-password', \PASSWORD_BCRYPT, ['cost' => 4]);
        $slugger = new AsciiSlugger();
        $address = static fn (string $name, string $host): string => $slugger->slug($name, '.')->lower().'@'.$host.'.example';

        $people = [];
        $user = function (string $name, string $email, string $phone, string $created) use (&$people, $password): int {
            return $people[$name] = $this->insert('"user"', [
                'name' => $name, 'email' => $email, 'phone' => $phone, 'verified_at' => $this->at($created),
                'password' => $password, 'created_at' => $this->at($created),
            ]);
        };

        $studios = [
            ['Tidal Yoga', 'tidal-yoga', 'Brighton', '#2f6b55', 'Erin Walsh', 120],
            ['Oak & Iron Strength', 'oak-and-iron', 'Bristol', '#7a4b2a', 'Nadia Brooks', 90],
            ['Northside Pilates', 'northside-pilates', 'Leeds', '#4b5e9a', 'Joanna Pike', 180],
            ['Harbour Boxing Club', 'harbour-boxing', 'Cardiff', '#9a3b3b', 'Rhys Morgan', 60],
        ];
        $instructors = [
            'tidal-yoga' => [['Tom Barker', 'lead'], ['Nia Osei', 'instructor'], ['Grace Holloway', 'instructor']],
            'oak-and-iron' => [['Wendy Davis', 'lead'], ['Tom Barker', 'instructor']],
            'northside-pilates' => [['Hana Ito', 'lead'], ['Chris Doyle', 'instructor']],
            'harbour-boxing' => [['Marcus Reid', 'lead']],
        ];
        $types = [
            'tidal-yoga' => [['Vinyasa Flow', 'all levels', 60, 20], ['Sunrise Hatha', 'gentle', 60, 18], ['Yin & Breath', 'gentle', 75, 16], ['Power Yoga', 'strong', 60, 20]],
            'oak-and-iron' => [['Strength Foundations', 'all levels', 60, 12], ['Mobility Flow', 'gentle', 45, 16], ['HIIT', 'strong', 45, 16], ['Barbell Club', 'strong', 75, 10]],
            'northside-pilates' => [['Reformer Basics', 'all levels', 50, 10], ['Mat Pilates', 'all levels', 55, 18], ['Reformer Flow', 'strong', 50, 10]],
            'harbour-boxing' => [['Boxing Fundamentals', 'all levels', 60, 18], ['Bag Work', 'strong', 45, 14]],
        ];
        $rooms = ['tidal-yoga' => ['Studio A', 'The Loft'], 'oak-and-iron' => ['Studio A', 'Rig Room'], 'northside-pilates' => ['Reformer Room', 'Mat Studio', 'Studio 3'], 'harbour-boxing' => ['Ring Hall']];
        $plans = [['5-class pack', 'pack', 5, 60, 5200], ['10-class pack', 'pack', 10, 90, 9500], ['Unlimited monthly', 'unlimited', null, 30, 11900]];

        $instructorIds = $typeIds = $planIds = [];
        foreach ($studios as $i => [$name, $slug, $city, $colour, $owner, $late]) {
            $created = \sprintf('2026-09-%02d 1%d:%02d', 10 + $i, 1 + $i, 12 + 7 * $i);
            $studioId = $this->insert('studio', [
                'owner_id' => $user($owner, $address($owner, $slug), $faker->numerify('07700 9#####'), $created),
                'name' => $name, 'slug' => $slug, 'city' => $city, 'timezone' => 'Europe/London',
                'late_cancel_minutes' => $late, 'brand_color' => $colour, 'created_at' => $this->at($created),
            ]);
            foreach ($instructors[$slug] as $j => [$person, $role]) {
                $uid = $people[$person] ?? $user($person, $address($person, 'coaches'), $faker->numerify('07700 9#####'), $created);
                $invited = $this->at($created)->modify('+'.(2 + $j).' hours');
                $instructorIds[$slug][] = $this->insert('instructor', [
                    'studio_id' => $studioId, 'user_id' => $uid, 'display_name' => $person, 'role' => $role,
                    'bio' => $faker->sentence(14), 'invited_at' => $invited, 'accepted_at' => $invited->modify('+'.(5 + 3 * $j).' hours'),
                ]);
            }
            foreach ($types[$slug] as [$type, $intensity, $minutes, $capacity]) {
                $typeIds[$slug][] = [$this->insert('class_type', [
                    'studio_id' => $studioId, 'name' => $type, 'intensity' => $intensity, 'duration_minutes' => $minutes, 'default_capacity' => $capacity,
                ]), $minutes, $capacity];
            }
            foreach ($plans as [$plan, $kind, $credits, $days, $price]) {
                $planIds[$slug][] = [$this->insert('membership_plan', [
                    'studio_id' => $studioId, 'name' => $plan, 'kind' => $kind, 'credits' => $credits, 'valid_days' => $days, 'price_pence' => $price + 300 * $i,
                ]), $credits, $days, $price + 300 * $i];
            }
        }

        // Members: four named in the docs and the mockups, the rest fictional from Faker.
        $members = [];
        foreach (['Lily Parker', 'Aisha Khan', 'Owen Hughes', 'Priti Shah'] as $n => $name) {
            $members[] = $user($name, $address($name, 'members'), $faker->numerify('07700 9#####'), '2026-09-1'.(6 + $n).' 19:2'.$n);
        }
        for ($n = 0; $n < 56; ++$n) {
            $name = $faker->firstName().' '.$faker->lastName();
            $members[] = $user($name, $address($name.' '.$n, 'members'), $faker->numerify('07700 9#####'), $faker->dateTimeBetween('2026-09-16', '2026-10-05')->format('Y-m-d H:i'));
        }

        // Packs and memberships, paid through Stripe Checkout from 1 October (US-010).
        $slugs = array_keys($instructors);
        foreach ($members as $k => $memberId) {
            [$planId, $credits, $days, $price] = $planIds[$slugs[$k % 4]][$k % 3];
            $bought = $this->at('2026-10-01 08:00')->modify('+'.(97 * $k).' minutes');
            $failed = 5 === $k % 17;
            $this->insert('payment', [
                'membership_id' => $this->insert('membership', [
                    'plan_id' => $planId, 'user_id' => $memberId, 'credits_left' => null === $credits ? null : max(0, $credits - ($k % 4)),
                    'starts_on' => $bought->format('Y-m-d'), 'ends_on' => $bought->modify("+{$days} days")->format('Y-m-d'),
                ]),
                'provider' => 'stripe', 'provider_reference' => 'cs_test_'.substr(hash('sha256', 'fernway'.$k), 0, 24),
                'amount_pence' => $price, 'currency' => 'GBP', 'status' => $failed ? 'failed' : 'succeeded',
                'paid_at' => $failed ? null : $bought->modify('+2 minutes'), 'created_at' => $bought,
            ]);
        }

        // Three weeks of classes, from Monday 28 September to Sunday 18 October.
        $slots = [['07:00', 0], ['12:15', 1], ['18:30', 0], ['19:00', 2]];
        $now = $this->at('2026-10-11 20:30');
        $sessions = 0;
        for ($day = 0; $day < 21; ++$day) {
            $date = $this->at('2026-09-28')->modify("+{$day} days");
            $weekday = (int) $date->format('N');
            foreach (7 === $weekday ? [] : $slugs as $s => $slug) {
                foreach ($slots as $t => [$time, $roomIndex]) {
                    if (6 === $weekday && 1 !== $t || 4 === ($t + $day + $s) % 5) {
                        continue;
                    }
                    [$typeId, $minutes, $capacity] = $typeIds[$slug][($day + $t + $s) % \count($typeIds[$slug])];
                    $starts = $date->modify($time);
                    $sessionId = $this->insert('class_session', [
                        'class_type_id' => $typeId, 'instructor_id' => $instructorIds[$slug][($day + $t) % \count($instructorIds[$slug])],
                        'room' => $rooms[$slug][$roomIndex % \count($rooms[$slug])], 'starts_at' => $starts, 'ends_at' => $starts->modify("+{$minutes} minutes"),
                        'capacity' => $capacity, 'cancelled' => 9 === $day && 3 === $t && 1 === $s,
                    ]);
                    ++$sessions;
                    // How full: evenings fill up, the first week fills less (the beta was starting), and the
                    // classes at the end of next week are asked for beyond their places: the waitlists.
                    $past = $starts < $now;
                    $hours = max(0, $starts->getTimestamp() - $now->getTimestamp()) / 3600;
                    $fill = min(1.0, ('18:30' === $time ? 0.95 : 0.5) + ($day >= 7 ? 0.08 : -0.05) + (($day * 7 + $t * 3 + $s) % 9) / 40);
                    $count = (int) floor($capacity * $fill * (1 + $hours / 200));
                    $pool = $members;
                    usort($pool, static fn (int $a, int $b): int => (($a * 31 + $sessionId) % 97) <=> (($b * 31 + $sessionId) % 97));
                    foreach (\array_slice($pool, 0, min($count, $capacity)) as $b => $memberId) {
                        $created = $starts->modify('-'.(6 + ($memberId * 13 + $b) % 90).' hours');
                        if ($created > $now) {
                            $created = $now->modify('-'.(30 + (($memberId * 7 + $b) % 70) * 37).' minutes');
                        }
                        $cancelled = 0 === ($memberId + $sessionId) % 23;
                        $this->insert('booking', [
                            'class_session_id' => $sessionId, 'user_id' => $memberId, 'status' => $cancelled ? 'cancelled' : 'confirmed',
                            'checked_in_at' => !$cancelled && $past && 0 !== ($memberId + $b) % 9 ? $starts->modify('-'.(2 + $memberId % 12).' minutes') : null,
                            'cancelled_at' => $cancelled ? $created->modify('+3 hours') : null, 'created_at' => $created,
                        ]);
                    }
                    if (!$past && $count >= $capacity) {
                        foreach (\array_slice($pool, $capacity, 1 + $sessionId % 3) as $position => $memberId) {
                            $this->insert('waitlist_entry', [
                                'class_session_id' => $sessionId, 'user_id' => $memberId, 'position' => $position + 1, 'promoted_at' => null,
                                'created_at' => $starts->modify('-'.(20 - $position).' hours'),
                            ]);
                        }
                    }
                }
            }
        }

        return $sessions;
    }
}
