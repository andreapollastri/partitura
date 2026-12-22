<?php

declare(strict_types=1);

namespace FernwayDemo;

use Partitura\Service\DashboardAuthService;
use Partitura\Support\Totp;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * The team's week on the staging dashboard: who turned the authenticator on and when each person
 * last signed in — what a week of real sign-ins would have left in .partitura/auth.yaml.
 * Maya, the admin the screenshots sign in as, keeps hers off so the sign-in needs no code.
 */
#[AsCommand('fernway:demo-team')]
final readonly class TeamCommand
{
    public function __construct(private DashboardAuthService $auth)
    {
    }

    public function __invoke(): int
    {
        $shift = (int) (getenv('DEMO_SHIFT_DAYS') ?: 0);
        $at = static fn (string $time) => StoryRuntime::freeze(new \DateTimeImmutable($time, new \DateTimeZone('UTC'))->modify("{$shift} days"));

        foreach (['luca' => '2026-10-05 11:48', 'priya' => '2026-10-05 14:02'] as $user => $time) {
            $at($time);
            $this->auth->enableTotp($user, Totp::generateSecret());
        }
        foreach (['priya' => '2026-10-09 17:12', 'luca' => '2026-10-09 10:31', 'sam' => '2026-10-08 16:05', 'erin' => '2026-10-07 19:40'] as $user => $time) {
            $at($time);
            $this->auth->touchLogin($user);
        }
        // Maya's passkeys: Touch ID on her MacBook and her iPhone, both in iCloud Keychain. The keys are
        // demo values (the Account page lists them; no ceremony is ever run with them).
        foreach ([['2026-10-05 11:21', 'MacBook Pro — Touch ID', ['internal', 'hybrid']], ['2026-10-06 08:02', 'iPhone 16', ['hybrid', 'internal']]] as $n => [$time, $name, $transports]) {
            $at($time);
            $this->auth->addPasskey('maya', [
                'id' => rtrim(strtr(base64_encode(hash('sha256', "fernway-maya-passkey-{$n}", true)), '+/', '-_'), '='),
                'public_key' => base64_encode(hash('sha512', "fernway-maya-public-key-{$n}", true)),
                'algorithm' => -7,
                'sign_count' => 0,
                'aaguid' => 'fbfc3007-154e-4ecc-8c0b-6e020557d7bd',
                'backed_up' => true,
            ], $name, $transports);
        }
        $at('2026-10-09 08:47');
        if (\is_string($first = $this->auth->passkeys('maya')[0]['id'] ?? null)) {
            $this->auth->touchPasskey('maya', $first, 0, true);
        }

        return 0;
    }
}
