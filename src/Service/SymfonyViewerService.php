<?php

declare(strict_types=1);

namespace Partitura\Service;

use Carbon\Carbon;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\Persistence\ConnectionRegistry;
use Partitura\DependencyInjection\MessageRoutingPass;
use Partitura\Service\Symfony\DumpRecorder;
use Partitura\Service\Symfony\MailRecorder;
use Partitura\Support\App;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Process\Messenger\RunProcessMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Scheduler\Trigger\CallbackMessageProvider;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;
use Symfony\Component\Scheduler\Trigger\JitterTrigger;
use Symfony\Component\Scheduler\Trigger\StaticMessageProvider;
use Symfony\Contracts\Service\ResetInterface;

/**
 * How Symfony is set up in this application and what it is doing: the
 * adapters and transports in use, what is compiled, the tasks of the
 * Scheduler, the messages that wait and the ones that failed, the outgoing
 * mail and the dumps.
 *
 * Read by the Symfony page of the dashboard. Nothing here changes the
 * application: a cache is not cleared, a message is not retried.
 */
class SymfonyViewerService implements ResetInterface
{
    /** How many messages, and how many failed ones, one page lists. */
    public const LISTED = 50;

    /** How many files of a cache folder are counted before the page says "more than". */
    protected const COUNTED = 5000;

    /** @var array<string, string|null> */
    protected array $links = [];

    protected ?bool $browsable = null;

    public function __construct(
        protected ConfigService $config,
        protected DiagnosticsService $diagnostics,
        protected FileManagerService $project,
        protected MailRecorder $mail,
        protected DumpRecorder $dumps,
    ) {
    }

    /**
     * A worker serves many requests with one kernel: what one of them
     * found out about the files is not what the next one sees.
     */
    public function reset(): void
    {
        $this->links = [];
        $this->browsable = null;
    }

    /**
     * What each part of the framework runs on: the connection, adapter, or
     * transport in use, its driver, and what says where it points — never a
     * password or a key.
     *
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    public function drivers(): array
    {
        $rows = [];

        foreach ([
            'Database' => $this->databaseDrivers(...),
            'Cache' => $this->cacheDrivers(...),
            'Session' => $this->sessionDrivers(...),
            'Messenger' => $this->messengerDrivers(...),
            'Mailer' => $this->mailerDrivers(...),
            'Notifier' => $this->notifierDrivers(...),
            'Storage' => $this->storageDrivers(...),
            'Mercure' => $this->mercureDrivers(...),
            'Lock' => $this->lockDrivers(...),
            'Logging' => $this->loggingDrivers(...),
            'Hashing' => $this->hashingDrivers(...),
            'Worker' => $this->workerDrivers(...),
        ] as $service => $read) {
            try {
                array_push($rows, ...$read($service));
            } catch (\Throwable $e) {
                // A variable that is not set, an extension that is missing:
                // it costs this row, and the row says which.
                $rows[] = $this->driver($service, '', [], [], []);
                $rows[array_key_last($rows)]['note'] = $this->reason($e);
            }
        }

        return $rows;
    }

    /**
     * What Symfony keeps ready so it does not work it out again: the
     * variables, the container, the routes, the templates, the assets — and
     * the cache of the application itself.
     *
     * @return list<array{key: string, label: string, cached: bool, state: string, detail: string, warning: string|null, build: string|null, clear: string}>
     */
    public function caches(): array
    {
        $developing = App::onDeveloperMachine();
        $stale = !App::debug();
        $clear = 'bin/console cache:clear';
        $rows = [];

        $dumped = App::path('.env.local.php');
        $rows[] = $this->compiled('variables', 'Variables', is_file($dumped), $dumped,
            'Read from the .env files at every request.',
            $developing ? 'A change to a .env file is not read while .env.local.php is there.' : null,
            'composer dump-env '.App::environment(), 'rm .env.local.php');

        $container = $this->container();
        $rows[] = $this->compiled('container', 'Container', $container !== null, (string) $container,
            'Built again at every request.',
            $developing && $stale ? 'Debug is off: a change to config/, or a new service, is not seen until the cache is cleared.' : null,
            'bin/console cache:warmup', $clear);

        $routes = App::cachePath('url_matching_routes.php');
        $rows[] = $this->compiled('routes', 'Routes', is_file($routes), $routes,
            'Compiled at the first request.',
            $developing && $stale ? 'Debug is off: a new or changed route is not seen until the cache is cleared.' : null,
            'bin/console cache:warmup', $clear);

        if (App::runtime()->optional('twig') !== null) {
            $folder = App::cachePath('twig');
            $views = $this->folder($folder, '.php', true);

            $rows[] = [
                'key' => 'views',
                'label' => 'Templates',
                'cached' => $views['files'] > 0,
                'state' => $views['files'] > 0 ? $this->count($views, 'compiled', 'compiled') : 'None compiled',
                'detail' => $views['files'] > 0
                    ? $this->project->formatBytes($views['bytes']).' in '.$this->relative($folder).$this->since($views['modified'], ', the last one ')
                    : 'A template is compiled the first time it is shown.',
                'warning' => $developing && $stale ? 'Debug is off: a change to a template is not seen until the cache is cleared.' : null,
                'build' => 'bin/console cache:warmup',
                'clear' => $clear,
            ];
        }

        if (is_file(App::path('importmap.php'))) {
            $manifest = App::path('public/assets/manifest.json');
            $rows[] = $this->compiled('assets', 'Assets', is_file($manifest), $manifest,
                'Served from assets/ by AssetMapper.',
                $developing ? 'A change to assets/ is not seen while the compiled ones are in public/assets/.' : null,
                'bin/console asset-map:compile', 'rm -r public/assets');
        }

        $rows[] = $this->applicationCache();

        return $rows;
    }

    /**
     * The tasks the Scheduler knows, the next one due first — what
     * `debug:scheduler` prints.
     *
     * @return array{installed: bool, error: string|null, timezone: string, schedules: list<array{name: string, tasks: int, stateful: bool, locked: bool, last_missed: bool}>, tasks: list<array<string, mixed>>}
     */
    public function schedule(): array
    {
        $result = [
            'installed' => interface_exists(ScheduleProviderInterface::class),
            'error' => null,
            'timezone' => date_default_timezone_get(),
            'schedules' => [],
            'tasks' => [],
        ];
        $providers = App::runtime()->schedules;

        if (!$result['installed'] || $providers === null) {
            return $result;
        }

        foreach ($this->names($providers) as $name) {
            try {
                $provider = $providers->get($name);
                $schedule = $provider instanceof ScheduleProviderInterface ? $provider->getSchedule() : new Schedule();
            } catch (\Throwable $e) {
                // One schedule that cannot be read does not hide the others.
                $result['error'] = $name.': '.$this->reason($e);

                continue;
            }

            $messages = $schedule->getRecurringMessages();
            $result['schedules'][] = [
                'name' => $name,
                'tasks' => count($messages),
                'stateful' => $schedule->getState() !== null,
                'locked' => $schedule->getLock() !== null,
                'last_missed' => method_exists($schedule, 'shouldProcessOnlyLastMissedRun') && $schedule->shouldProcessOnlyLastMissedRun(),
            ];

            foreach ($messages as $message) {
                try {
                    $result['tasks'][] = $this->task($name, $message);
                } catch (\Throwable) {
                    // Nor does one task that cannot be described.
                }
            }
        }

        // Two due at the same moment keep the order the schedule adds them in.
        $order = array_keys($result['tasks']);
        usort($order, static fn (int $a, int $b): int => [$result['tasks'][$a]['next_at'] ?? PHP_INT_MAX, $a] <=> [$result['tasks'][$b]['next_at'] ?? PHP_INT_MAX, $b]);
        $result['tasks'] = array_map(static fn (int $key): array => $result['tasks'][$key], $order);

        return $result;
    }

    /**
     * The transports of Messenger, what waits on one of them — the first
     * that holds messages, unless another is asked for by name — what is
     * routed to it, and what failed.
     *
     * @return array{installed: bool, transports: list<array{name: string, driver: string, failure: bool, current: bool}>, transport: array<string, mixed>, failed: array<string, mixed>}
     */
    public function messenger(?string $transport = null): array
    {
        $settings = $this->configured('messenger');
        $transports = $this->transports($settings);
        $failures = $this->failureTransports($settings);
        $waiting = array_diff_key($transports, array_flip($failures));
        $holding = array_filter($waiting, fn (array $of): bool => $this->holds($of['driver']));
        $current = is_string($transport) && isset($transports[$transport])
            ? $transport
            : (string) (array_key_first($holding) ?? array_key_first($waiting) ?? array_key_first($transports));

        return [
            'installed' => App::runtime()->optional('messenger.receivers') !== null,
            'transports' => array_values(array_map(static fn (string $name, array $of): array => [
                'name' => $name,
                'driver' => $of['driver'],
                'failure' => in_array($name, $failures, true),
                'current' => $name === $current,
            ], array_keys($transports), $transports)),
            'transport' => $this->transport($current, $transports[$current] ?? ['driver' => '', 'dsn' => '', 'options' => []]) + [
                'messages_routed' => $this->routed($settings, $current),
            ],
            'failed' => $this->failed($failures),
        ];
    }

    /**
     * The outgoing mail that was kept, the newest first.
     *
     * @return array{recording: bool, records: list<array<string, mixed>>, keep: int, directory: string, mailer: string, transport: string}
     */
    public function mail(): array
    {
        try {
            $mailers = $this->mailers();
        } catch (\Throwable) {
            $mailers = [];
        }

        return [
            'recording' => $this->mail->recording(),
            'records' => $this->mail->store()->all(),
            'keep' => $this->mail->store()->keep(),
            'directory' => $this->mail->store()->directoryLabel(),
            'mailer' => (string) array_key_first($mailers),
            'transport' => $this->scheme((string) reset($mailers)),
        ];
    }

    /**
     * One mail, with its bodies.
     *
     * @return array<string, mixed>|null
     */
    public function message(string $id): ?array
    {
        $record = $this->mail->store()->find($id);

        if ($record === null) {
            return null;
        }

        return $record + [
            'html_body' => $this->mail->store()->part($id, 'html'),
            'text_body' => $this->mail->store()->part($id, 'txt'),
        ];
    }

    public function clearMail(): int
    {
        return $this->mail->store()->clear();
    }

    /**
     * What `dump()` and `dd()` printed, the newest first, each with the
     * file manager page of the file that dumped it.
     *
     * @return array{recording: bool, taken_by: string|null, records: list<array<string, mixed>>, keep: int, directory: string}
     */
    public function dumps(): array
    {
        $records = array_map(fn (array $record): array => $record + [
            'link' => is_string($record['file'] ?? null) ? $this->link($record['file']) : null,
        ], $this->dumps->store()->all());

        return [
            'recording' => $this->dumps->recording(),
            'taken_by' => DumpRecorder::takenBy(),
            'records' => $records,
            'keep' => $this->dumps->store()->keep(),
            'directory' => $this->dumps->store()->directoryLabel(),
        ];
    }

    public function clearDumps(): int
    {
        return $this->dumps->store()->clear();
    }

    /**
     * How many mails and dumps are kept, for the overview.
     *
     * @return array{mail: int, mail_recording: bool, dumps: int, dumps_recording: bool}
     */
    public function recorded(): array
    {
        return [
            'mail' => $this->mail->store()->count(),
            'mail_recording' => $this->mail->recording(),
            'dumps' => $this->dumps->store()->count(),
            'dumps_recording' => $this->dumps->recording(),
        ];
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function databaseDrivers(string $service): array
    {
        $doctrine = App::runtime()->optional('doctrine');

        if (!$doctrine instanceof ConnectionRegistry) {
            return [];
        }

        $names = array_keys($doctrine->getConnectionNames());
        $default = $doctrine->getDefaultConnectionName();
        $connection = $doctrine->getConnection($default);
        $params = $connection instanceof Connection ? $connection->getParams() : [];

        return [$this->driver($service, $default, ['driver' => $params['driver'] ?? ''], array_filter([
            $this->fact('database', isset($params['path']) ? $this->relative((string) $params['path']) : ($params['dbname'] ?? null)),
            $this->host($params),
            count($names) > 1 ? $this->fact('connections', implode(', ', $names)) : null,
        ]))];
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function cacheDrivers(string $service): array
    {
        $settings = $this->configured('cache');
        $adapter = $this->adapter($settings);
        $pools = array_keys((array) ($settings['pools'] ?? []));

        return [$this->driver($service, 'cache.app', ['driver' => $adapter], array_filter([
            $adapter === 'filesystem' ? $this->fact('path', $this->relative($this->poolsFolder($settings))) : null,
            $adapter === 'redis' || $adapter === 'redis_tag_aware' ? $this->address($settings['default_redis_provider'] ?? 'redis://localhost') : null,
            $adapter === 'memcached' ? $this->address($settings['default_memcached_provider'] ?? 'memcached://localhost') : null,
            $this->fact('prefix', $settings['prefix_seed'] ?? null),
            $pools !== [] ? $this->fact('pools', implode(', ', $pools)) : null,
        ]), [
            'array' => 'Kept in memory: lost at the end of each request.',
            'null' => 'Nothing is kept: every read misses.',
        ])];
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function sessionDrivers(string $service): array
    {
        $settings = $this->configured('session');

        if (($settings['value'] ?? $settings['enabled'] ?? $settings !== []) === false) {
            return [];
        }

        $handler = $settings['handler_id'] ?? null;
        $scheme = is_string($handler) ? $this->scheme($handler) : '';
        $mock = str_contains((string) ($settings['storage_factory_id'] ?? ''), 'mock');

        return [$this->driver($service, match (true) {
            $mock => 'mock',
            $scheme !== '' => $scheme,
            is_string($handler) && $handler !== '' => $handler,
            default => 'native',
        }, [], array_filter([
            $scheme !== '' ? $this->address((string) $handler) : null,
            $handler === null && !$mock ? $this->fact('path', $this->relative((string) ($settings['save_path'] ?? session_save_path()))) : null,
            $this->fact('lifetime', ($settings['gc_maxlifetime'] ?? ini_get('session.gc_maxlifetime')).' s'),
        ]))];
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function messengerDrivers(string $service): array
    {
        $rows = [];

        foreach ($this->transports($this->configured('messenger')) as $name => $transport) {
            $rows[] = $this->driver($service, $name, $transport, array_filter([
                in_array($transport['driver'], ['doctrine', 'sync', 'in-memory'], true) ? null : $this->address($transport['dsn']),
                $transport['driver'] === 'doctrine' ? $this->fact('queue', $this->doctrineQueue($transport)['queue']) : null,
            ]), [
                'sync' => 'A message is handled inside the request that dispatches it: nothing waits, no worker is needed.',
                'in-memory' => 'A message is kept in memory and handled by nobody: for the tests.',
            ]);
        }

        return $rows;
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function mailerDrivers(string $service): array
    {
        $rows = [];

        foreach ($this->mailers() as $name => $dsn) {
            $driver = $this->scheme($dsn);
            $rows[] = $this->driver($service, $name, ['driver' => $driver], array_filter([
                in_array($driver, ['null', 'native', 'sendmail'], true) ? null : $this->address($dsn),
                $this->fact('from', $this->configured('mailer')['envelope']['sender'] ?? null),
            ]), [
                'null' => 'A mail reaches nobody.',
            ]);
        }

        return $rows;
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function notifierDrivers(string $service): array
    {
        $settings = $this->configured('notifier');
        $rows = [];

        foreach (['chatter_transports' => 'chat', 'texter_transports' => 'text'] as $key => $kind) {
            foreach ((array) ($settings[$key] ?? []) as $name => $dsn) {
                $rows[] = $this->driver($service, (string) $name, ['driver' => $this->scheme((string) $dsn)], [$kind], [
                    'null' => 'A notification reaches nobody.',
                ]);
            }
        }

        return $rows;
    }

    /**
     * The storages of Flysystem.
     *
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function storageDrivers(string $service): array
    {
        $rows = [];

        foreach ($this->configured('flysystem') as $name => $storage) {
            $storage = (array) $storage;
            $options = (array) ($storage['options'] ?? []);
            // The adapter is a key of its own (`local: {…}`) in version 4.
            $adapter = is_string($storage['adapter'] ?? null) ? $storage['adapter'] : (string) (array_key_first(array_diff_key($storage, array_flip(['options', 'visibility', 'directory_visibility', 'public_url', 'read_only']))) ?? '');
            $options = $options !== [] ? $options : (array) ($storage[$adapter] ?? []);

            $rows[] = $this->driver($service, (string) $name, ['driver' => $adapter], array_filter([
                $this->fact('folder', isset($options['directory']) ? $this->relative((string) $options['directory']) : null),
                $this->fact('bucket', $options['bucket'] ?? null),
            ]), [
                'memory' => 'Kept in memory: lost at the end of each request.',
            ]);
        }

        return $rows;
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function mercureDrivers(string $service): array
    {
        $rows = [];

        foreach ($this->configured('mercure') as $name => $hub) {
            $url = (string) (((array) $hub)['url'] ?? '');
            $rows[] = $this->driver($service, (string) $name, [], array_filter([$url !== '' ? $this->address($url) : null]));
        }

        return $rows;
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function lockDrivers(string $service): array
    {
        $settings = $this->configured('lock');
        $resources = $settings['resources'] ?? (isset($settings['value']) ? ['default' => $settings['value']] : $settings);
        $rows = [];

        foreach ((array) $resources as $name => $stores) {
            if ($name === 'enabled') {
                continue;
            }

            $first = (string) (((array) $stores)[0] ?? '');
            $rows[] = $this->driver($service, is_string($name) ? $name : 'default', ['driver' => $this->scheme($first) ?: $first], array_filter([
                str_contains($first, '://') ? $this->address($first) : null,
            ]));
        }

        return $rows;
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function loggingDrivers(string $service): array
    {
        $handlers = $this->configured('monolog');

        if ($handlers === []) {
            // Without Monolog the framework writes to the error log of PHP.
            return [$this->driver($service, 'framework', [], array_filter([$this->fact('path', ini_get('error_log') ?: null)]))];
        }

        $rows = [];

        foreach ($handlers as $name => $handler) {
            $handler = (array) $handler;
            $type = (string) ($handler['type'] ?? '');

            // What prints in the console is not where a log is kept.
            if (in_array($type, ['console', 'firephp', 'chromephp', 'null'], true) || ($handler['enabled'] ?? true) === false) {
                continue;
            }

            $rows[] = $this->driver($service, (string) $name, ['driver' => $type], array_filter([
                $this->fact('path', isset($handler['path']) && $type !== 'syslog' ? $this->relative((string) $handler['path']) : null),
                $this->fact('level', $handler['level'] ?? $handler['action_level'] ?? null),
                $this->fact('to', $handler['handler'] ?? (is_array($handler['members'] ?? null) ? implode(', ', $handler['members']) : null)),
            ]));
        }

        return $rows;
    }

    /**
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function hashingDrivers(string $service): array
    {
        $rows = [];

        foreach ($this->configured('hashers') as $class => $hasher) {
            $algorithm = is_array($hasher) ? ($hasher['algorithm'] ?? $hasher['id'] ?? '') : $hasher;
            $algorithm = is_scalar($algorithm) ? (string) $algorithm : '';
            $row = $this->driver($service, $algorithm, [], [basename(str_replace('\\', '/', (string) $class))]);
            $rows[] = ['note' => $algorithm === 'plaintext' ? 'A password is stored as it is typed.' : null] + $row;
        }

        return $rows;
    }

    /**
     * One kernel that serves many requests keeps what it holds in memory.
     *
     * @return list<array{service: string, name: string, driver: string, facts: list<string>, note: string|null}>
     */
    protected function workerDrivers(string $service): array
    {
        $worker = match (true) {
            isset($_SERVER['FRANKENPHP_WORKER']) => 'FrankenPHP',
            isset($_SERVER['RR_MODE']) => 'RoadRunner',
            extension_loaded('swoole') && isset($_SERVER['SWOOLE_HTTP']) => 'Swoole',
            default => null,
        };

        return $worker === null ? [] : [$this->driver($service, $worker, [], ['one kernel serves many requests'])];
    }

    /**
     * What the application wrote for one part of its configuration.
     *
     * @return array<array-key, mixed>
     */
    protected function configured(string $part): array
    {
        return App::runtime()->configured($part);
    }

    /**
     * The adapter of `cache.app`, without the prefix every one of them has.
     *
     * @param array<array-key, mixed> $settings
     */
    protected function adapter(array $settings): string
    {
        $adapter = is_string($settings['app'] ?? null) ? $settings['app'] : 'cache.adapter.filesystem';

        return str_starts_with($adapter, 'cache.adapter.') ? substr($adapter, 14) : $adapter;
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    protected function poolsFolder(array $settings): string
    {
        if (is_string($settings['directory'] ?? null)) {
            return $settings['directory'];
        }

        // Symfony 7.4 keeps the pools where the servers of a cluster share them.
        $shared = $_SERVER['APP_SHARE_DIR'] ?? null;

        return is_string($shared) && $shared !== '' ? $shared.'/'.App::environment().'/pools/app' : App::cachePath('pools/app');
    }

    /**
     * @return array<string, string> name => DSN
     */
    protected function mailers(): array
    {
        $settings = $this->configured('mailer');
        $dsns = is_array($settings['transports'] ?? null) && $settings['transports'] !== []
            ? $settings['transports']
            : (isset($settings['dsn']) ? ['main' => $settings['dsn']] : []);

        return array_map(strval(...), array_filter($dsns, is_scalar(...)));
    }

    protected function scheme(string $dsn): string
    {
        return preg_match('#^([a-z][a-z0-9+.-]*(?:\([a-z][a-z0-9+.-]*)?)(?::|\()#i', $dsn, $match) === 1 ? strtolower($match[1]) : '';
    }

    /**
     * Where a DSN points: the host and the port, and never what stands
     * before the `@` — a user, a password, a key.
     */
    protected function address(string $dsn): ?string
    {
        if (preg_match('~^[a-z][a-z0-9+.()-]*://(?:[^@/]*@)?([^/?#]+)~i', $dsn, $match) !== 1) {
            return null;
        }

        return in_array($match[1], ['default', 'null'], true) ? null : $match[1];
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    protected function host(array $settings): ?string
    {
        $host = $settings['host'] ?? null;

        if (!is_string($host) || $host === '' || isset($settings['path'])) {
            return null;
        }

        $port = $settings['port'] ?? null;

        return $host.(is_scalar($port) && (string) $port !== '' ? ':'.$port : '');
    }

    /**
     * The file the container was compiled to: it is named after the kernel.
     */
    protected function container(): ?string
    {
        foreach (glob(App::cachePath('*Container.php')) ?: [] as $file) {
            return $file;
        }

        return null;
    }

    /**
     * @return array{key: string, label: string, cached: bool, state: string, detail: string, warning: string|null, build: string|null, clear: string}
     */
    protected function compiled(string $key, string $label, bool $compiled, string $path, string $otherwise, ?string $warning, string $build, string $clear): array
    {
        clearstatcache(true, $path);
        $modified = $compiled && is_file($path) ? (int) filemtime($path) : null;

        return [
            'key' => $key,
            'label' => $label,
            'cached' => $compiled,
            'state' => $compiled ? 'Compiled' : 'Not compiled',
            'detail' => $compiled ? $this->relative($path).$this->since($modified, ', written ') : $otherwise,
            'warning' => $compiled ? $warning : null,
            'build' => $build,
            'clear' => $clear,
        ];
    }

    /**
     * The cache the application reads and writes through `cache.app`:
     * whether it answers, and how much it holds where that can be counted
     * without reading every key of a server.
     *
     * @return array{key: string, label: string, cached: bool, state: string, detail: string, warning: string|null, build: string|null, clear: string}
     */
    protected function applicationCache(): array
    {
        $row = [
            'key' => 'application',
            'label' => 'Application cache',
            'cached' => true,
            'state' => 'Answers',
            'detail' => '',
            'warning' => null,
            'build' => null,
            'clear' => 'bin/console cache:pool:clear cache.app',
        ];

        try {
            $settings = $this->configured('cache');
            $adapter = $this->adapter($settings);
            $row['state'] = $adapter;

            // A read of a key nothing writes: it only tells whether the
            // pool answers.
            App::cache()->hasItem('partitura.symfony-viewer.probe');
        } catch (\Throwable $e) {
            return ['cached' => false, 'state' => 'Does not answer', 'detail' => $this->reason($e)] + $row;
        }

        $path = $adapter === 'filesystem' ? $this->poolsFolder($settings) : '';
        $folder = $path !== '' && is_dir($path) ? $this->folder($path, '', true) : null;

        $row['detail'] = match (true) {
            $folder !== null => $this->count($folder, 'entry', 'entries').', '.$this->project->formatBytes($folder['bytes']).' in '.$this->relative($path),
            $adapter === 'array' => 'Kept in memory: lost at the end of each request.',
            $adapter === 'null' => 'Nothing is kept: every read misses.',
            default => 'The pool answers; what it holds is not counted.',
        };

        return $row;
    }

    /**
     * The names a locator holds.
     *
     * @return list<string>
     */
    protected function names(ContainerInterface $locator): array
    {
        return method_exists($locator, 'getProvidedServices') ? array_map(strval(...), array_keys($locator->getProvidedServices())) : [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function task(string $schedule, RecurringMessage $recurring): array
    {
        $trigger = $recurring->getTrigger();
        $now = new \DateTimeImmutable();
        $next = $trigger->getNextRunDate($now);
        $provider = $recurring->getProvider();

        // The messages of a callback are made when it runs: asking for them
        // here would run it.
        $message = null;

        if ($provider instanceof StaticMessageProvider) {
            foreach ($provider->getMessages(new MessageContext($schedule, $recurring->getId(), $trigger, $now, $next)) as $message) {
                break;
            }
        }

        $described = $message !== null ? $this->describe($message) : [
            'command' => $provider instanceof CallbackMessageProvider ? 'Callback' : ($provider instanceof \Stringable ? (string) $provider : $provider->getId()),
            'kind' => 'callback',
            'class' => null,
            'via' => [],
        ];
        $inner = method_exists($trigger, 'inner') ? $trigger->inner() : $trigger;
        $timezone = $inner instanceof CronExpressionTrigger && method_exists($inner, 'getTimezone') ? $inner->getTimezone() : null;
        $where = $described['class'] !== null ? $this->source($described['class']) : null;
        $label = $next !== null ? Carbon::instance($next)->setTimezone(date_default_timezone_get()) : null;

        return [
            'schedule' => $schedule,
            'command' => $described['command'],
            'kind' => $described['kind'],
            'via' => $described['via'],
            'where' => $where,
            'where_link' => $where !== null ? $this->link($where) : null,
            'expression' => (string) $trigger,
            'jitter' => $trigger instanceof JitterTrigger,
            'timezone' => is_string($timezone) && $timezone !== '' ? $timezone : null,
            'next_at' => $label?->getTimestamp(),
            'next_label' => $label?->format('D j M, H:i'),
            'next_human' => $label?->diffForHumans(),
        ];
    }

    /**
     * What a scheduled message does: the command it runs, the method it
     * calls, or the class a handler takes.
     *
     * @return array{command: string, kind: string, class: string|null, via: list<string>}
     */
    protected function describe(object $message): array
    {
        $via = [];

        if ($message instanceof Envelope) {
            $message = $message->getMessage();
        }

        if ($message instanceof RedispatchMessage) {
            $via = array_values(array_map(strval(...), (array) $message->transportNames));
            $message = $message->envelope instanceof Envelope ? $message->envelope->getMessage() : $message->envelope;
        }

        [$command, $kind, $class] = match (true) {
            $message instanceof RunCommandMessage => ['bin/console '.$message->input, 'console', null],
            $message instanceof RunProcessMessage => [(string) $message, 'process', null],
            $message instanceof ServiceCallMessage => [
                $message->getServiceId().($message->getMethod() === '__invoke' ? '' : '::'.$message->getMethod()).'()',
                'service',
                $message->getServiceId(),
            ],
            default => [$message::class, 'message', $message::class],
        };

        return ['command' => $this->diagnostics->redact($command), 'kind' => $kind, 'class' => $class, 'via' => $via];
    }

    /**
     * The file of a class of the project, as a path from its root.
     */
    protected function source(string $class): ?string
    {
        try {
            $file = class_exists($class) ? (new \ReflectionClass($class))->getFileName() : false;
        } catch (\Throwable) {
            return null;
        }

        $file = is_string($file) ? $this->relative($file) : '';

        return $file !== '' && !str_starts_with($file, '/') && !str_starts_with($file, 'vendor/') ? $file : null;
    }

    /**
     * @param array<array-key, mixed> $settings
     *
     * @return array<string, array{driver: string, dsn: string, options: array<array-key, mixed>}>
     */
    protected function transports(array $settings): array
    {
        $transports = [];

        foreach ((array) ($settings['transports'] ?? []) as $name => $transport) {
            $transport = is_array($transport) ? $transport : ['dsn' => $transport];
            $dsn = (string) ($transport['dsn'] ?? '');

            $transports[(string) $name] = [
                'driver' => $this->scheme($dsn),
                'dsn' => $dsn,
                'options' => (array) ($transport['options'] ?? []),
            ];
        }

        return $transports;
    }

    /**
     * Where a message goes when it has failed for the last time: one
     * transport for all, one for each, or none.
     *
     * @param array<array-key, mixed> $settings
     *
     * @return list<string>
     */
    protected function failureTransports(array $settings): array
    {
        $names = [$settings['failure_transport'] ?? $settings['failure-transport'] ?? null];

        foreach ((array) ($settings['transports'] ?? []) as $transport) {
            $names[] = is_array($transport) ? ($transport['failure_transport'] ?? null) : null;
        }

        return array_values(array_unique(array_filter($names, is_string(...))));
    }

    /**
     * The messages the application sends to one transport.
     *
     * @param array<array-key, mixed> $settings
     *
     * @return list<string>
     */
    protected function routed(array $settings, string $transport): array
    {
        $routed = [];

        foreach ((array) ($settings['routing'] ?? []) as $message => $senders) {
            if (is_int($message) && is_array($senders)) {
                $message = $senders['message-class'] ?? $senders['message_class'] ?? '';
            }

            $senders = is_array($senders) ? ($senders['senders'] ?? $senders['sender'] ?? $senders) : $senders;

            if (in_array($transport, array_map(static fn (mixed $sender): string => is_scalar($sender) ? (string) $sender : '', (array) $senders), true)) {
                $routed[] = (string) $message;
            }
        }

        // `#[AsMessage]` holds where the configuration says nothing of the message.
        foreach ((array) ($settings[MessageRoutingPass::KEY] ?? []) as $message => $transports) {
            if (in_array($transport, (array) $transports, true) && !$this->routedByConfiguration($settings, (string) $message)) {
                $routed[] = (string) $message;
            }
        }

        sort($routed);

        return $routed;
    }

    /**
     * Whether `routing` names a message: itself, a parent, an interface, its
     * namespace, or every message there is.
     *
     * @param array<array-key, mixed> $settings
     */
    protected function routedByConfiguration(array $settings, string $message): bool
    {
        $types = [$message, '*'];

        if (class_exists($message)) {
            array_push($types, ...array_values(class_parents($message) ?: []), ...array_values(class_implements($message) ?: []));
        }

        for ($namespace = $message; ($end = strrpos($namespace, '\\')) !== false;) {
            $namespace = substr($namespace, 0, $end);
            $types[] = $namespace.'\\*';
        }

        return array_intersect($types, array_map('strval', array_keys((array) ($settings['routing'] ?? [])))) !== [];
    }

    /**
     * Whether a transport of this kind keeps a message for a worker.
     */
    protected function holds(string $driver): bool
    {
        return !in_array($driver, ['sync', 'in-memory', ''], true);
    }

    protected function receiver(string $name): ?object
    {
        $receivers = App::runtime()->optional('messenger.receivers');

        return $receivers instanceof ContainerInterface && $receivers->has($name) ? $receivers->get($name) : null;
    }

    /**
     * What waits on one transport.
     *
     * @param array{driver: string, dsn: string, options: array<array-key, mixed>} $settings
     *
     * @return array<string, mixed>
     */
    protected function transport(string $name, array $settings): array
    {
        $driver = $settings['driver'];
        $result = [
            'name' => $name,
            'driver' => $driver,
            'error' => null,
            'note' => match ($driver) {
                'sync' => 'A message is handled inside the request that dispatches it, so nothing ever waits here and no worker is needed.',
                'in-memory' => 'A message sent here stays in the memory of the process that sent it: nothing waits, and no worker takes it.',
                default => null,
            },
            'messages' => [],
            'listed' => false,
            'counted' => true,
            'totals' => ['waiting' => 0, 'delayed' => null, 'running' => null],
        ];

        if ($name === '' || !$this->holds($driver)) {
            return $result;
        }

        try {
            $connection = $driver === 'doctrine' ? $this->doctrineConnection($settings) : null;

            if ($connection !== null) {
                return $this->doctrineTransport($connection, $settings) + $result;
            }

            return $this->otherTransport($this->receiver($name)) + $result;
        } catch (\Throwable $e) {
            if (!$this->missesTable($e)) {
                return ['error' => $this->reason($e)] + $result;
            }

            return ['listed' => true, 'note' => 'The table '.$this->doctrineQueue($settings)['table'].' is not there yet: Messenger creates it with the first message.'] + $result;
        }
    }

    /**
     * Whether what went wrong is a table that is not there. Messenger wraps
     * the exception of Doctrine in one of its own.
     */
    protected function missesTable(\Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof TableNotFoundException) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{driver: string, dsn: string, options: array<array-key, mixed>} $settings
     *
     * @return array{table: string, queue: string, timeout: int}
     */
    protected function doctrineQueue(array $settings): array
    {
        parse_str((string) parse_url($settings['dsn'], PHP_URL_QUERY), $query);
        $options = $query + $settings['options'];

        return [
            'table' => (string) ($options['table_name'] ?? 'messenger_messages'),
            'queue' => (string) ($options['queue_name'] ?? 'default'),
            'timeout' => (int) ($options['redeliver_timeout'] ?? 3600),
        ];
    }

    /**
     * @param array{driver: string, dsn: string, options: array<array-key, mixed>} $settings
     */
    protected function doctrineConnection(array $settings): ?Connection
    {
        $doctrine = App::runtime()->optional('doctrine');
        $name = (string) (parse_url($settings['dsn'], PHP_URL_HOST) ?: 'default');
        $connection = $doctrine instanceof ConnectionRegistry ? $doctrine->getConnection($name === 'default' ? null : $name) : null;

        return $connection instanceof Connection ? $connection : null;
    }

    /**
     * The table of the Doctrine transport: what waits, what is delayed, and
     * what a worker holds, with the first messages in the order a worker
     * takes them. The body is not unserialized: the class is read in it.
     *
     * @param array{driver: string, dsn: string, options: array<array-key, mixed>} $settings
     *
     * @return array<string, mixed>
     */
    protected function doctrineTransport(Connection $connection, array $settings): array
    {
        ['table' => $table, 'queue' => $queue, 'timeout' => $timeout] = $this->doctrineQueue($settings);
        $table = $connection->getDatabasePlatform()->quoteSingleIdentifier($table);
        // Messenger writes these columns in UTC, whatever the application's timezone.
        $now = Carbon::now('UTC');
        $of = ['queue' => $queue, 'now' => $now->format('Y-m-d H:i:s'), 'limit' => $now->copy()->subSeconds($timeout)->format('Y-m-d H:i:s')];
        $free = '(delivered_at IS NULL OR delivered_at < :limit)';

        $count = static fn (string $where, array $with): int => (int) $connection->fetchOne("SELECT COUNT(*) FROM {$table} WHERE queue_name = :queue AND {$where}", array_intersect_key($of, array_flip(['queue', ...$with])));

        $rows = $connection->fetchAllAssociative($connection->getDatabasePlatform()->modifyLimitQuery(
            "SELECT id, headers, body, created_at, available_at, delivered_at FROM {$table} WHERE queue_name = :queue ORDER BY available_at, id",
            self::LISTED,
        ), ['queue' => $queue]);
        $messages = [];

        foreach ($rows as $row) {
            $row = array_change_key_case($row);
            $time = static fn (mixed $value): ?int => is_string($value) && $value !== '' ? Carbon::parse($value, 'UTC')->getTimestamp() : null;
            $available = $time($row['available_at']);
            $delivered = $time($row['delivered_at']);

            $messages[] = [
                'id' => (string) $row['id'],
                'message' => $this->messageClass((string) $row['headers'], (string) $row['body']),
                'state' => match (true) {
                    $delivered !== null && $delivered >= $now->getTimestamp() - $timeout => 'running',
                    $available !== null && $available > $now->getTimestamp() => 'delayed',
                    default => 'waiting',
                },
                'due' => $available,
                'created' => $time($row['created_at']),
            ];
        }

        return [
            'messages' => $messages,
            'listed' => true,
            'totals' => [
                'waiting' => $count("{$free} AND available_at <= :now", ['now', 'limit']),
                'delayed' => $count("{$free} AND available_at > :now", ['now', 'limit']),
                'running' => $count('delivered_at >= :limit', ['limit']),
            ],
        ];
    }

    /**
     * The class of a message, from what the serializer of Messenger wrote:
     * the `type` header of the JSON one, or the envelope of the PHP one.
     */
    protected function messageClass(string $headers, string $body): string
    {
        $type = json_decode($headers, true)['type'] ?? null;

        if (is_string($type) && $type !== '') {
            return $type;
        }

        if (!str_contains($body, '{')) {
            $body = (string) base64_decode($body, true);
        }

        return preg_match('/Envelope\x00message";O:\d+:"([^"]+)"/', stripslashes($body), $match) === 1 ? $match[1] : 'Unknown message';
    }

    /**
     * Any other transport — Redis, AMQP, SQS, one a package adds: how many
     * messages it says wait, and which ones when it can tell.
     *
     * @return array<string, mixed>
     */
    protected function otherTransport(?object $receiver): array
    {
        $result = ['counted' => $receiver instanceof MessageCountAwareInterface];

        if ($receiver instanceof MessageCountAwareInterface) {
            $result['totals'] = ['waiting' => $receiver->getMessageCount(), 'delayed' => null, 'running' => null];
        }

        if ($receiver instanceof ListableReceiverInterface) {
            $result['listed'] = true;
            $result['messages'] = array_map(fn (Envelope $envelope): array => [
                'id' => $this->messageId($envelope),
                'message' => $envelope->getMessage()::class,
                'state' => 'waiting',
                'due' => null,
                'created' => null,
            ], $this->envelopes($receiver));
        }

        return $result;
    }

    /**
     * @return list<Envelope>
     */
    protected function envelopes(ListableReceiverInterface $receiver): array
    {
        $envelopes = [];

        foreach ($receiver->all(self::LISTED) as $envelope) {
            $envelopes[] = $envelope;
        }

        return $envelopes;
    }

    protected function messageId(Envelope $envelope): string
    {
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();

        return is_scalar($id) || $id instanceof \Stringable ? (string) $id : '';
    }

    /**
     * The messages that failed for the last time — what `messenger:failed:show`
     * prints: what, where, when, and the exception with its secrets redacted.
     *
     * @param list<string> $transports
     *
     * @return array{transports: list<string>, stored: bool, count: int|null, messages: list<array<string, mixed>>, error: string|null}
     */
    protected function failed(array $transports): array
    {
        $result = ['transports' => $transports, 'stored' => $transports !== [], 'count' => null, 'messages' => [], 'error' => null];

        foreach ($transports as $name) {
            try {
                $receiver = $this->receiver($name);

                if ($receiver instanceof MessageCountAwareInterface) {
                    $result['count'] = (int) $result['count'] + $receiver->getMessageCount();
                }

                foreach ($receiver instanceof ListableReceiverInterface ? $this->envelopes($receiver) : [] as $envelope) {
                    $error = $envelope->last(ErrorDetailsStamp::class);
                    $message = $envelope->getMessage();

                    $result['messages'][] = [
                        'id' => $this->messageId($envelope),
                        'message' => $message::class,
                        'transport' => $name,
                        'from' => (string) $envelope->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName(),
                        'failed_at' => $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt()->getTimestamp(),
                        'exception' => $error !== null ? mb_substr($this->diagnostics->redact($error->getExceptionClass().': '.strtok($error->getExceptionMessage(), "\n")), 0, 400) : null,
                    ];
                }
            } catch (\Throwable $e) {
                if ($this->missesTable($e)) {
                    $result['count'] = (int) $result['count'];
                } else {
                    $result['error'] = $this->reason($e);
                }
            }
        }

        // The last one first.
        usort($result['messages'], static fn (array $a, array $b): int => ($b['failed_at'] ?? 0) <=> ($a['failed_at'] ?? 0));
        $result['messages'] = array_slice($result['messages'], 0, self::LISTED);

        return $result;
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<int, string> $facts
     * @param array<string, string> $notes by driver
     *
     * @return array{service: string, name: string, driver: string, facts: list<string>, note: string|null}
     */
    protected function driver(string $service, string $name, array $settings, array $facts, array $notes = []): array
    {
        $driver = is_string($settings['driver'] ?? null) ? $settings['driver'] : '';

        return [
            'service' => $service,
            'name' => $name,
            'driver' => $driver,
            'facts' => array_values($facts),
            'note' => $notes[$driver] ?? null,
        ];
    }

    protected function fact(string $label, mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? $label.' '.$value : null;
    }

    /**
     * What a folder holds, counted up to a ceiling so a cache of a million
     * files does not hold the page.
     *
     * @return array{files: int, bytes: int, modified: int|null, more: bool}
     */
    protected function folder(string $path, string $suffix = '', bool $deep = false): array
    {
        $result = ['files' => 0, 'bytes' => 0, 'modified' => null, 'more' => false];
        $pending = [rtrim($path, '/\\')];

        while ($pending !== []) {
            $directory = array_pop($pending);

            foreach (is_dir($directory) ? (@scandir($directory) ?: []) : [] as $name) {
                if ($name === '.' || $name === '..' || $name === '.gitignore') {
                    continue;
                }

                $item = $directory.DIRECTORY_SEPARATOR.$name;

                if (is_dir($item)) {
                    if ($deep && !is_link($item)) {
                        $pending[] = $item;
                    }

                    continue;
                }

                if ($suffix !== '' && !str_ends_with($name, $suffix)) {
                    continue;
                }

                if ($result['files'] >= self::COUNTED) {
                    $result['more'] = true;

                    return $result;
                }

                ++$result['files'];
                $result['bytes'] += (int) @filesize($item);
                $result['modified'] = max((int) $result['modified'], (int) @filemtime($item));
            }
        }

        return $result;
    }

    /**
     * @param array{files: int, more: bool} $folder
     */
    protected function count(array $folder, string $one = 'view', string $many = 'views'): string
    {
        return ($folder['more'] ? 'more than ' : '').number_format($folder['files']).' '.($folder['files'] === 1 ? $one : $many);
    }

    protected function since(?int $time, string $lead): string
    {
        return $time !== null && $time > 0 ? $lead.Carbon::createFromTimestamp($time)->diffForHumans() : '';
    }

    /**
     * Where the file manager shows a file of the project, when it may.
     */
    protected function link(string $file): ?string
    {
        if ($file === '') {
            return null;
        }

        if (array_key_exists($file, $this->links)) {
            return $this->links[$file];
        }

        try {
            $this->browsable ??= $this->config->fileManagerBrowsable();

            return $this->links[$file] = $this->browsable && $this->project->file(FileManagerService::PROJECT, $file) !== null
                ? $this->project->url(FileManagerService::PROJECT, $file)
                : null;
        } catch (\Throwable) {
            return $this->links[$file] = null;
        }
    }

    /**
     * Why something could not be read, in one line and without a secret.
     */
    protected function reason(\Throwable $e): string
    {
        $message = trim((string) strtok($e->getMessage(), "\n"));

        return mb_substr($this->diagnostics->redact($message !== '' ? $message : $e::class), 0, 400);
    }

    /**
     * A path as the page names it: from the root of the project when it is
     * inside it.
     */
    protected function relative(string $path): string
    {
        if ($path === '') {
            return '';
        }

        $normal = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', App::path()), '/').'/';

        return str_starts_with($normal, $base) ? substr($normal, strlen($base)) : $path;
    }
}
