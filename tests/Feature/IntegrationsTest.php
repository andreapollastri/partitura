<?php

declare(strict_types=1);

use Partitura\Service\AzureDevopsService;
use Partitura\Service\BitbucketService;
use Partitura\Service\ConfigService;
use Partitura\Service\GithubService;
use Partitura\Service\GitlabService;
use Partitura\Service\NotifyService;
use Partitura\Tests\Support\FakeHttp;

it('no-ops notify when notifications master switch is off', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:notify', [
        '--event' => 'custom',
        '--title' => 'Hello',
    ])->assertSuccessful();

    $result = service(NotifyService::class)->send([
        'event' => 'custom',
        'title' => 'Hello',
    ]);

    expect($result['skipped'])->toBeTrue()
        ->and($result['sent'])->toBeFalse()
        ->and($result['channels'])->toBe([]);
});

it('fans out to enabled channels and skips missing credentials', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:settings-set', [
        '--notifications' => 'YES',
        '--notify-slack' => 'YES',
        '--notify-discord' => 'YES',
        '--notify-telegram' => 'YES',
    ])->assertSuccessful();

    option('integrations.slack_webhook_url', 'https://hooks.example.test/slack');
    option('integrations.discord_webhook_url', '');
    option('integrations.telegram_bot_token', 'token');
    option('integrations.telegram_chat_id', '42');

    FakeHttp::fake([
        'hooks.example.test/*' => FakeHttp::response('ok', 200),
        'api.telegram.org/*' => FakeHttp::response(['ok' => true], 200),
    ]);

    $result = service(NotifyService::class)->send([
        'event' => 'task_done',
        'title' => 'US-001 TASK-01 done',
        'body' => 'commit abc1234',
        'url' => 'https://github.com/acme/app/commit/abc',
    ]);

    expect($result['sent'])->toBeTrue()
        ->and($result['skipped'])->toBeFalse()
        ->and($result['channels']['slack']['ok'])->toBeTrue()
        ->and($result['channels']['discord']['skipped'] ?? false)->toBeTrue()
        ->and($result['channels']['telegram']['ok'])->toBeTrue();

    FakeHttp::assertSentCount(2);
});

it('rejects invalid notify events', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:notify', [
        '--event' => 'not_a_real_event',
        '--title' => 'x',
    ])->assertExitCode(2)
        ->expectsOutputToContain('E_INVALID_INPUT');
});

it('returns github gitlab bitbucket and azure status envelopes', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->console('partitura:github-status')->assertSuccessful();
    $this->console('partitura:gitlab-status')->assertSuccessful();
    $this->console('partitura:bitbucket-status')->assertSuccessful();
    $this->console('partitura:azure-status')->assertSuccessful();

    expect(service(GithubService::class)->status()['enabled'])->toBeFalse()
        ->and(service(GitlabService::class)->status()['enabled'])->toBeFalse()
        ->and(service(BitbucketService::class)->status()['enabled'])->toBeFalse()
        ->and(service(AzureDevopsService::class)->status()['enabled'])->toBeFalse()
        ->and(service(GitlabService::class)->status())->toHaveKeys([
            'glab_installed',
            'authenticated',
            'is_gitlab_remote',
            'ready',
            'hints',
        ])
        ->and(service(BitbucketService::class)->status())->toHaveKeys([
            'authenticated',
            'auth_method',
            'is_bitbucket_remote',
            'ready',
            'hints',
        ])
        ->and(service(AzureDevopsService::class)->status())->toHaveKeys([
            'az_installed',
            'devops_extension',
            'authenticated',
            'auth_method',
            'is_azure_remote',
            'ready',
            'hints',
        ]);

    $this->console('partitura:settings-set', [
        '--github' => 'YES',
        '--gitlab' => 'YES',
        '--bitbucket' => 'YES',
        '--azure' => 'YES',
    ])->assertSuccessful();

    expect(service(ConfigService::class)->githubEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->gitlabEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->bitbucketEnabled())->toBeTrue()
        ->and(service(ConfigService::class)->azureEnabled())->toBeTrue();
});

it('hooks task-done notification without failing when notifications are off', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();

    $calls = [];
    $fake = new class($calls, service(ConfigService::class)) extends NotifyService {
        /** @param list<array<string, mixed>> $calls */
        public function __construct(
            public array &$calls,
            ConfigService $config,
        ) {
            parent::__construct($config);
        }

        public function send(array $payload): array
        {
            $this->calls[] = $payload;

            return parent::send($payload);
        }
    };

    $this->swap(NotifyService::class, $fake);

    $this->console('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01'])
        ->assertSuccessful();

    expect($calls)->toHaveCount(1)
        ->and($calls[0]['event'])->toBe('task_done')
        ->and($calls[0]['title'])->toContain('US-001');
});
