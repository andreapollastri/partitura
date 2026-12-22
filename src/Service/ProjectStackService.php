<?php

declare(strict_types=1);

namespace Partitura\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Partitura\PartituraBundle;
use Partitura\Service\Stack\ImportMap;
use Partitura\Service\Stack\LocalEnvironment;
use Partitura\Service\Stack\PackageConfig;
use Partitura\Service\Stack\VersionPins;
use Partitura\Support\App;
use Partitura\Support\ComposerFiles;
use Partitura\Support\SupportPolicy;

/**
 * What the project runs on: PHP, Symfony, the database, the drivers, the
 * packages that shape an upgrade (admin panels, frontend stacks, the bundles
 * most projects lean on), the frontend, the tooling, and the files that pin a version.
 * Each version comes with where it stands in its upstream support window.
 *
 * Read by `partitura:stack`, the About page of the dashboard, and the
 * upgrade checks. Nothing here changes the project.
 */
class ProjectStackService
{
    public const SECTIONS = ['project', 'php', 'symfony', 'database', 'drivers', 'packages', 'frontend', 'tooling', 'pins'];

    /**
     * Packages worth naming on their own, with what they are to the project.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const KNOWN_PACKAGES = [
        'easycorp/easyadmin-bundle' => ['EasyAdmin', 'Admin panel'],
        'sonata-project/admin-bundle' => ['Sonata Admin', 'Admin panel'],
        'sylius/sylius' => ['Sylius', 'Commerce'],
        'shopware/core' => ['Shopware', 'Commerce'],
        'sulu/sulu' => ['Sulu', 'CMS'],
        'contao/core-bundle' => ['Contao', 'CMS'],
        'bolt/core' => ['Bolt', 'CMS'],
        'pimcore/pimcore' => ['Pimcore', 'CMS'],
        'ibexa/core' => ['Ibexa', 'CMS'],
        'api-platform/symfony' => ['API Platform', 'API'],
        'api-platform/core' => ['API Platform', 'API'],
        'nelmio/api-doc-bundle' => ['NelmioApiDoc', 'API'],
        'nelmio/cors-bundle' => ['NelmioCors', 'API'],
        'friendsofsymfony/rest-bundle' => ['FOSRest', 'API'],
        'overblog/graphql-bundle' => ['Overblog GraphQL', 'API'],
        'thecodingmachine/graphqlite-bundle' => ['GraphQLite', 'API'],
        'symfony/ux-live-component' => ['Live Components', 'Frontend'],
        'symfony/ux-twig-component' => ['Twig Components', 'Frontend'],
        'symfony/ux-turbo' => ['UX Turbo', 'Frontend'],
        'symfony/ux-react' => ['UX React', 'Frontend'],
        'symfony/ux-vue' => ['UX Vue', 'Frontend'],
        'symfony/stimulus-bundle' => ['Stimulus', 'Frontend'],
        'symfony/asset-mapper' => ['AssetMapper', 'Frontend'],
        'symfony/webpack-encore-bundle' => ['Webpack Encore', 'Frontend'],
        'pentatrion/vite-bundle' => ['Vite', 'Frontend'],
        'symfonycasts/tailwind-bundle' => ['Tailwind', 'Frontend'],
        'symfonycasts/sass-bundle' => ['Sass', 'Frontend'],
        'symfony/messenger' => ['Messenger', 'Queues'],
        'zenstruck/messenger-monitor-bundle' => ['Messenger Monitor', 'Queues'],
        'symfony/scheduler' => ['Scheduler', 'Scheduling'],
        'runtime/frankenphp-symfony' => ['FrankenPHP runtime', 'Server'],
        'baldinof/roadrunner-bundle' => ['RoadRunner', 'Server'],
        'runtime/swoole' => ['Swoole runtime', 'Server'],
        'symfony/mercure-bundle' => ['Mercure', 'Realtime'],
        'liip/monitor-bundle' => ['LiipMonitor', 'Monitoring'],
        'artprima/prometheus-metrics-bundle' => ['Prometheus metrics', 'Monitoring'],
        'open-telemetry/opentelemetry-auto-symfony' => ['OpenTelemetry', 'Monitoring'],
        'symfony/web-profiler-bundle' => ['Web Profiler', 'Debugging'],
        'symfony/debug-bundle' => ['Debug', 'Debugging'],
        'symfony/security-bundle' => ['Security', 'Auth'],
        'lexik/jwt-authentication-bundle' => ['Lexik JWT', 'Auth'],
        'gesdinet/jwt-refresh-token-bundle' => ['JWT refresh tokens', 'Auth'],
        'league/oauth2-server-bundle' => ['OAuth2 server', 'Auth'],
        'knpuniversity/oauth2-client-bundle' => ['OAuth2 client', 'Auth'],
        'hwi/oauth-bundle' => ['HWIOAuth', 'Auth'],
        'scheb/2fa-bundle' => ['Scheb 2FA', 'Auth'],
        'web-auth/webauthn-symfony-bundle' => ['WebAuthn', 'Auth'],
        'nbgrp/onelogin-saml-bundle' => ['SAML', 'Auth'],
        'symfonycasts/reset-password-bundle' => ['Reset Password', 'Auth'],
        'symfonycasts/verify-email-bundle' => ['Verify Email', 'Auth'],
        'friendsofsymfony/user-bundle' => ['FOSUser', 'Auth'],
        'stripe/stripe-php' => ['Stripe', 'Billing'],
        'payum/payum-bundle' => ['Payum', 'Billing'],
        'friendsofsymfony/elastica-bundle' => ['FOSElastica', 'Search'],
        'meilisearch/search-bundle' => ['Meilisearch', 'Search'],
        'algolia/search-bundle' => ['Algolia', 'Search'],
        'flagception/flagception-bundle' => ['Flagception', 'Feature flags'],
        'novaway/feature-flag-bundle' => ['Feature flags', 'Feature flags'],
        'unleash/symfony-client-bundle' => ['Unleash', 'Feature flags'],
        'hakam/multi-tenancy-bundle' => ['Multi-tenancy', 'Tenancy'],
        'doctrine/doctrine-bundle' => ['DoctrineBundle', 'Database'],
        'doctrine/orm' => ['Doctrine ORM', 'Database'],
        'doctrine/dbal' => ['Doctrine DBAL', 'Database'],
        'doctrine/doctrine-migrations-bundle' => ['Doctrine Migrations', 'Database'],
        'doctrine/mongodb-odm-bundle' => ['Doctrine MongoDB', 'Database'],
        'stof/doctrine-extensions-bundle' => ['Doctrine Extensions', 'Database'],
        'damienharper/auditor-bundle' => ['Auditor', 'Operations'],
        'symfony/monolog-bundle' => ['Monolog', 'Operations'],
        'vich/uploader-bundle' => ['VichUploader', 'Media'],
        'liip/imagine-bundle' => ['LiipImagine', 'Media'],
        'league/flysystem-bundle' => ['Flysystem', 'Media'],
        'oneup/flysystem-bundle' => ['Flysystem (OneUp)', 'Media'],
        'phpoffice/phpspreadsheet' => ['PhpSpreadsheet', 'Data'],
        'nesbot/carbon' => ['Carbon', 'Dates'],
        'symfony/ai-bundle' => ['Symfony AI', 'AI'],
        'symfony/mcp-bundle' => ['MCP', 'AI'],
        'symfony/ai-mate' => ['AI Mate', 'AI'],
        'sentry/sentry-symfony' => ['Sentry', 'Errors'],
        'bugsnag/bugsnag-symfony' => ['Bugsnag', 'Errors'],
        'rollbar/rollbar-php-symfony-bundle' => ['Rollbar', 'Errors'],
        'bref/symfony-bridge' => ['Bref', 'Deploy'],
        'deployer/deployer' => ['Deployer', 'Deploy'],
        'symfony/flex' => ['Flex', 'Tooling'],
        'symfony/maker-bundle' => ['Maker', 'Tooling'],
        'sensio/framework-extra-bundle' => ['FrameworkExtra', 'Tooling'],
        'phpunit/phpunit' => ['PHPUnit', 'Tests'],
        'pestphp/pest' => ['Pest', 'Tests'],
        'behat/behat' => ['Behat', 'Tests'],
        'symfony/panther' => ['Panther', 'Tests'],
        'symfony/phpunit-bridge' => ['PHPUnit Bridge', 'Tests'],
        'zenstruck/foundry' => ['Foundry', 'Tests'],
        'dama/doctrine-test-bundle' => ['Doctrine Test', 'Tests'],
        'friendsofphp/php-cs-fixer' => ['PHP-CS-Fixer', 'Quality'],
        'phpstan/phpstan' => ['PHPStan', 'Quality'],
        'phpstan/phpstan-symfony' => ['PHPStan Symfony', 'Quality'],
        'phpstan/phpstan-doctrine' => ['PHPStan Doctrine', 'Quality'],
        'rector/rector' => ['Rector', 'Quality'],
        'vimeo/psalm' => ['Psalm', 'Security'],
        'psalm/plugin-symfony' => ['Psalm Symfony', 'Security'],
        'nelmio/security-bundle' => ['NelmioSecurity', 'Security'],
        'andreapollastri/partitura' => ['Partitura', 'Workflow'],
    ];

    /**
     * What a frontend is made of, by the name of its npm package.
     *
     * @var array<string, string>
     */
    public const FRONTEND = [
        'vue' => 'Vue', 'react' => 'React', 'svelte' => 'Svelte', 'alpinejs' => 'Alpine.js',
        '@hotwired/stimulus' => 'Stimulus', '@hotwired/turbo' => 'Turbo', 'tailwindcss' => 'Tailwind CSS', 'bootstrap' => 'Bootstrap',
        'typescript' => 'TypeScript', '@symfony/webpack-encore' => 'Webpack Encore', 'vite' => 'Vite',
    ];

    /**
     * PHP extensions an upgrade or a new server most often trips on.
     *
     * @var list<string>
     */
    public const EXTENSIONS = ['pdo_mysql', 'pdo_pgsql', 'pdo_sqlite', 'ctype', 'iconv', 'mbstring', 'intl', 'bcmath', 'gd', 'imagick', 'redis', 'amqp', 'apcu', 'zip', 'curl', 'openssl', 'sodium', 'opcache', 'pcntl', 'xml', 'fileinfo'];

    public function __construct(
        protected ConfigService $config,
        protected GitService $git,
        protected VersionPins $pins,
        protected PackageConfig $settings,
        protected DatabaseConnections $connections,
    ) {
    }

    /**
     * @param list<string>|null $only
     *
     * @return array<string, mixed>
     */
    public function facts(?array $only = null, bool $probeDatabase = true): array
    {
        $only = $only === null || $only === [] ? self::SECTIONS : array_values(array_intersect(self::SECTIONS, $only));
        $composer = $this->composer();
        $facts = [];

        foreach ($only as $section) {
            $facts[$section] = match ($section) {
                'project' => $this->project($composer),
                'php' => $this->php($composer),
                'symfony' => $this->symfony($composer),
                'database' => $this->database($probeDatabase),
                'drivers' => $this->drivers($composer),
                'packages' => $this->packages($composer),
                'frontend' => $this->frontend(),
                'tooling' => $this->tooling(),
                'pins' => $this->pins->scan($this->root()),
            };
        }

        $facts['support_table'] = SupportPolicy::CHECKED;
        $facts['alerts'] = $this->alerts($facts);

        return $facts;
    }

    public function root(): string
    {
        return rtrim($this->config->projectRoot(), '/');
    }

    public function composer(): ComposerFiles
    {
        return new ComposerFiles($this->root());
    }

    /**
     * @return array<string, mixed>
     */
    protected function project(ComposerFiles $composer): array
    {
        return [
            'name' => App::name('Symfony'),
            'package' => $composer->name(),
            'description' => $composer->description(),
            'environment' => App::environment(),
            'debug' => App::debug(),
            'url' => App::address(),
            'timezone' => date_default_timezone_get(),
            'locale' => $this->locale(),
            'partitura' => PartituraBundle::VERSION,
            'composer_lock' => $composer->hasLock(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function php(ComposerFiles $composer): array
    {
        $running = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION;
        $extensions = [];

        foreach (self::EXTENSIONS as $extension) {
            $extensions[$extension] = extension_loaded($extension === 'opcache' ? 'Zend OPcache' : $extension);
        }

        return [
            'running' => $running,
            'sapi' => PHP_SAPI,
            'constraint' => $composer->phpConstraint(),
            'platform' => $composer->platformPhp(),
            'lock_platform' => $composer->lockPlatformPhp(),
            'support' => SupportPolicy::status('php', $running),
            'extensions' => $extensions,
            'ini' => [
                'memory_limit' => (string) ini_get('memory_limit'),
                'max_execution_time' => (string) ini_get('max_execution_time'),
                'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                'post_max_size' => (string) ini_get('post_max_size'),
                'opcache' => function_exists('opcache_get_status') && (bool) ini_get('opcache.enable'),
            ],
        ];
    }

    protected function locale(): string
    {
        $locale = $this->setting('framework.default_locale');

        return is_string($locale) && preg_match('/^[A-Za-z]{2,3}([_-]\w+)*$/', $locale) === 1 ? $locale : 'en';
    }

    /**
     * @return array<string, mixed>
     */
    protected function symfony(ComposerFiles $composer): array
    {
        $running = $this->runningSymfony();
        $version = $composer->symfonyVersion() ?? $running;
        $minor = SupportPolicy::cycle('symfony', $version);
        $range = $minor !== null ? SupportPolicy::symfonyPhpRange($minor) : null;

        return [
            'version' => $version,
            'running' => $running,
            'constraint' => $composer->symfonyConstraint(),
            // What Flex holds every symfony/* package to.
            'require' => $composer->symfonyRequire(),
            'major' => $minor !== null ? explode('.', $minor)[0] : null,
            'minor' => $minor,
            'support' => SupportPolicy::status('symfony', $version),
            'php_range' => $range,
            'php_supported' => $range === null ? null : version_compare(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, $range[0], '>='),
            'bundles' => $this->bundles(),
        ];
    }

    protected function runningSymfony(): string
    {
        return ltrim(App::symfonyVersion(), 'v');
    }

    /**
     * The bundles of `config/bundles.php`, and the environments each one is
     * on in. The file is one the kernel reads at every boot.
     *
     * @return list<array{name: string, class: string, environments: list<string>}>
     */
    protected function bundles(): array
    {
        $path = $this->root().'/config/bundles.php';

        if (!is_file($path)) {
            return [];
        }

        try {
            $registered = (static fn (string $file): mixed => require $file)($path);
        } catch (\Throwable) {
            return [];
        }

        $bundles = [];

        foreach (is_array($registered) ? $registered : [] as $class => $environments) {
            if (!is_string($class) || !is_array($environments)) {
                continue;
            }

            $on = array_map('strval', array_keys(array_filter($environments)));
            $bundles[] = ['name' => basename(str_replace('\\', '/', $class)), 'class' => $class, 'environments' => $on];
        }

        return $bundles;
    }

    /**
     * The default connection, the others by driver, and the version of the
     * server when it answers. The probe opens its own short-lived connection,
     * with a three-second timeout, and never fails the caller.
     *
     * @return array<string, mixed>
     */
    public function database(bool $probe = true): array
    {
        $default = (string) $this->connections->default();
        $configured = [];
        $connection = null;

        foreach ($this->connections->names() as $name) {
            try {
                $opened = $this->connections->connection($name);
                $configured[$name] = $opened !== null ? $this->connections->configuredEngine($opened) : '';

                if ($name === $default) {
                    $connection = $opened;
                }
            } catch (\Throwable) {
                // A connection whose address does not parse has no name to give.
                $configured[$name] = '';
            }
        }

        $settings = $connection !== null ? $this->connections->parameters($connection) : [];
        $driver = $configured[$default] ?? '';
        $engine = $driver === '' ? null : $driver;

        $data = [
            'default' => $default,
            'driver' => $driver,
            'database' => $this->databaseName($driver, $settings),
            'host' => $driver === 'sqlite' || !is_string($settings['host'] ?? null) ? null : $settings['host'],
            'port' => $driver === 'sqlite' ? null : ($settings['port'] ?? null),
            'charset' => $settings['charset'] ?? null,
            'collation' => $settings['defaultTableOptions']['collation'] ?? $settings['defaultTableOptions']['collate'] ?? null,
            'connections' => $configured,
            'reachable' => null,
            'server' => null,
            'engine' => $engine,
            'version' => null,
            'support' => null,
            'error' => null,
        ];

        if ($probe && $connection !== null) {
            $data = array_merge($data, $this->probe($default, $driver, $connection));
        }

        if ($data['engine'] !== null && $data['engine'] !== 'sqlite' && $data['version'] !== null) {
            $data['support'] = SupportPolicy::status($data['engine'], $data['version']);
        }

        return $data;
    }

    /**
     * @return array{reachable: bool, server: string|null, engine: string|null, version: string|null, error: string|null}
     */
    protected function probe(string $name, string $driver, Connection $connection): array
    {
        $probe = null;
        $failed = fn (string $message): array => [
            'reachable' => false, 'server' => null, 'engine' => $driver === '' ? null : $driver, 'version' => null, 'error' => $this->safeError($message, $name),
        ];

        try {
            $settings = $connection->getParams();
            $file = $settings['path'] ?? null;

            // Opening a SQLite file that is not there creates it.
            if ($driver === 'sqlite' && ($settings['memory'] ?? false) !== true && is_string($file) && $file !== ':memory:' && !is_file($file)) {
                return $failed('The file of the database is not there: php bin/console doctrine:database:create');
            }

            // The class a project wraps its connection in may do anything when
            // it opens: this one only says hello.
            unset($settings['wrapperClass']);

            // The seconds PDO waits for the server.
            if (in_array($settings['driver'] ?? '', ['pdo_mysql', 'pdo_pgsql', 'pdo_sqlsrv'], true)) {
                $settings['driverOptions'] = [\PDO::ATTR_TIMEOUT => 3] + (is_array($settings['driverOptions'] ?? null) ? $settings['driverOptions'] : []);
            }

            $probe = DriverManager::getConnection($settings, $connection->getConfiguration());
            $server = $this->serverVersion($probe);
            [$engine, $version] = self::parseServerVersion($driver, $server);

            return ['reachable' => true, 'server' => $server, 'engine' => $engine, 'version' => $version, 'error' => null];
        } catch (\Throwable $e) {
            return $failed($e->getMessage());
        } finally {
            $probe?->close();
        }
    }

    /**
     * What the server says it is, whichever extension speaks to it. The DBAL
     * has a method for it that is private in version 3.
     */
    protected function serverVersion(Connection $connection): string
    {
        $native = $connection->getNativeConnection();

        return match (true) {
            $native instanceof \PDO => (string) $native->getAttribute(\PDO::ATTR_SERVER_VERSION),
            $native instanceof \mysqli => (string) $native->server_info,
            $native instanceof \SQLite3 => (string) (\SQLite3::version()['versionString'] ?? ''),
            $native instanceof \PgSql\Connection => (string) (pg_version($native)['server'] ?? ''),
            default => (string) $connection->fetchOne('SELECT VERSION()'),
        };
    }

    /**
     * The engine and the version a server reports: MariaDB says it is
     * MariaDB in the version string, sometimes behind a `5.5.5-` prefix.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function parseServerVersion(string $driver, string $server): array
    {
        if (stripos($server, 'mariadb') !== false) {
            $clean = (string) preg_replace('/^5\.5\.5-/', '', $server);

            return ['mariadb', preg_match('/(\d+\.\d+(?:\.\d+)?)/', $clean, $m) === 1 ? $m[1] : null];
        }

        $version = preg_match('/(\d+\.\d+(?:\.\d+)?)/', $server, $m) === 1 ? $m[1] : (preg_match('/(\d+)/', $server, $n) === 1 ? $n[1] : null);

        return match ($driver) {
            'mysql' => ['mysql', $version],
            'mariadb' => ['mariadb', $version],
            'pgsql' => ['pgsql', $version],
            'sqlite' => ['sqlite', $version],
            'sqlsrv' => ['sqlsrv', $version],
            default => [$driver !== '' ? $driver : null, $version],
        };
    }

    /**
     * @param array<string, mixed> $settings
     */
    protected function databaseName(string $driver, array $settings): ?string
    {
        // A SQLite file is named by its file, never by the path on this machine.
        if ($driver === 'sqlite') {
            $path = $settings['path'] ?? null;

            return is_string($path) && $path !== '' && $path !== ':memory:' ? basename($path) : ':memory:';
        }

        $database = $settings['dbname'] ?? null;

        return is_string($database) && $database !== '' ? $database : null;
    }

    /**
     * A connection error without the password or the DSN it may carry.
     */
    protected function safeError(string $message, string $connection): string
    {
        $secrets = $this->connections->secrets($connection);
        $message = $secrets === [] ? $message : str_replace($secrets, '***', $message);
        $message = (string) preg_replace('/(password|pwd)=[^;\s)]*/i', '$1=***', $message);
        $message = (string) preg_replace('#://[^/\s]*@#', '://***@', $message);
        $message = (string) preg_replace('/\s+/', ' ', $message);

        return mb_substr(trim($message), 0, 240);
    }

    /**
     * What each part of the application is plugged into, by the scheme of
     * its DSN. Null is what the project does not configure.
     *
     * @return array<string, string|null>
     */
    protected function drivers(ComposerFiles $composer): array
    {
        return [
            'cache' => $this->cacheDriver(),
            'queue' => $this->queueDriver(),
            'session' => $this->sessionDriver(),
            'mail' => $this->mailDriver(),
            'filesystem' => $this->filesystemDriver(),
            'broadcast' => is_array($this->setting('mercure.hubs')) ? 'mercure' : null,
            'log' => $this->logDriver(),
            'lock' => $this->names(is_array($lock = $this->setting('framework.lock')) ? $lock : [$lock]),
            'search' => $this->searchDriver(),
            'server' => $this->serverDriver($composer),
        ];
    }

    protected function setting(string $path): mixed
    {
        return $this->settings->get($this->root(), App::environment(), $path);
    }

    /**
     * The schemes of a list of DSNs, each once.
     *
     * @param array<array-key, mixed> $dsns
     */
    protected function names(array $dsns): ?string
    {
        $names = [];

        foreach ($dsns as $dsn) {
            $dsn = is_array($dsn) ? ($dsn['dsn'] ?? $dsn[0] ?? null) : $dsn;
            $name = $this->settings->scheme($dsn);

            if ($name !== null) {
                $names[$name] = true;
            }
        }

        return $names === [] ? null : implode(', ', array_keys($names));
    }

    protected function cacheDriver(): string
    {
        $pool = $this->setting('framework.cache.app');

        // What FrameworkBundle uses when nobody says.
        if (!is_string($pool) || $pool === '') {
            return 'filesystem';
        }

        return str_starts_with($pool, 'cache.adapter.') ? substr($pool, 14) : $pool;
    }

    protected function queueDriver(): ?string
    {
        $transports = $this->setting('framework.messenger.transports');

        return is_array($transports) ? $this->names($transports) : null;
    }

    protected function sessionDriver(): ?string
    {
        $session = $this->setting('framework.session');

        if ($session === null || $session === false || (is_array($session) && ($session['enabled'] ?? true) === false)) {
            return null;
        }

        $handler = is_array($session) ? ($session['handler_id'] ?? null) : null;

        return match (true) {
            is_array($session) && ($session['storage_factory_id'] ?? '') === 'session.storage.factory.mock_file' => 'mock',
            !is_string($handler) || str_starts_with($handler, 'session.handler.native') => 'files',
            // A service of the project: its class says what it is.
            str_contains($handler, '\\') => basename(str_replace('\\', '/', $handler)),
            default => $this->settings->scheme($handler) ?? $handler,
        };
    }

    protected function mailDriver(): ?string
    {
        $mailer = $this->setting('framework.mailer');
        $mailer = is_array($mailer) ? $mailer : [];

        return $this->names(is_array($mailer['transports'] ?? null) ? $mailer['transports'] : [$mailer['dsn'] ?? null]);
    }

    protected function filesystemDriver(): ?string
    {
        $storages = $this->setting('flysystem.storages') ?? $this->setting('oneup_flysystem.adapters');
        $adapters = [];

        foreach (is_array($storages) ? $storages : [] as $storage) {
            if (!is_array($storage)) {
                continue;
            }

            // `adapter: aws` in one bundle, the adapter as a key in the others.
            $adapter = $storage['adapter'] ?? array_key_first($storage);

            if (is_string($adapter) && preg_match('/^[\w.-]+$/', $adapter) === 1) {
                $adapters[$adapter] = true;
            }
        }

        return $adapters === [] ? null : implode(', ', array_keys($adapters));
    }

    /**
     * Where the log ends up: the handlers that write, not those that hold
     * the lines back for them.
     */
    protected function logDriver(): ?string
    {
        $types = [];
        $handlers = $this->setting('monolog.handlers');

        foreach (is_array($handlers) ? $handlers : [] as $handler) {
            $type = is_array($handler) ? ($handler['type'] ?? null) : null;

            if (is_string($type) && !in_array($type, ['console', 'fingers_crossed', 'buffer', 'filter', 'group', 'whatfailuregroup', 'fallbackgroup', 'deduplication', 'sampling', 'null'], true)) {
                $types[$type] = true;
            }
        }

        return $types === [] ? null : implode(', ', array_keys($types));
    }

    protected function searchDriver(): ?string
    {
        foreach (['fos_elastica' => 'elasticsearch', 'meilisearch' => 'meilisearch', 'algolia_search' => 'algolia'] as $root => $engine) {
            if ($this->setting($root) !== null) {
                return $engine;
            }
        }

        return null;
    }

    /**
     * What keeps the kernel in memory between two requests, when something
     * does: a leak or a static property lives longer there.
     */
    protected function serverDriver(ComposerFiles $composer): ?string
    {
        return match (true) {
            PHP_SAPI === 'frankenphp', $composer->package('runtime/frankenphp-symfony') !== null, is_file($this->root().'/frankenphp/Caddyfile') => 'frankenphp',
            $composer->package('baldinof/roadrunner-bundle') !== null, is_file($this->root().'/.rr.yaml') => 'roadrunner',
            $composer->package('runtime/swoole') !== null => 'swoole',
            default => null,
        };
    }

    /**
     * The packages of {@see self::KNOWN_PACKAGES} the project installed.
     *
     * @return list<array{name: string, label: string, role: string, version: string, constraint: string|null, dev: bool, direct: bool, abandoned: bool|string}>
     */
    protected function packages(ComposerFiles $composer): array
    {
        $direct = $composer->direct();
        $packages = [];

        foreach (self::KNOWN_PACKAGES as $name => [$label, $role]) {
            $installed = $composer->package($name);

            if ($installed === null) {
                continue;
            }

            $packages[] = [
                'name' => $name,
                'label' => $label,
                'role' => $role,
                'version' => (string) $installed['version'],
                'constraint' => $direct[$name]['constraint'] ?? null,
                'dev' => (bool) $installed['dev'],
                'direct' => isset($direct[$name]),
                'abandoned' => $installed['abandoned'],
            ];
        }

        return $packages;
    }

    /**
     * The frontend inside this repository, and the external one when the
     * companion links it.
     *
     * @return array<string, mixed>
     */
    protected function frontend(): array
    {
        $root = $this->root();
        $package = $this->decodeJson($root.'/package.json');
        $dependencies = array_merge(
            is_array($package['dependencies'] ?? null) ? $package['dependencies'] : [],
            is_array($package['devDependencies'] ?? null) ? $package['devDependencies'] : []
        );

        $node = null;

        foreach (['.nvmrc', '.node-version'] as $file) {
            if (is_file($root.'/'.$file)) {
                $node = trim((string) file_get_contents($root.'/'.$file));
                break;
            }
        }

        $node ??= is_string($package['engines']['node'] ?? null) ? $package['engines']['node'] : null;
        $node ??= is_string($package['volta']['node'] ?? null) ? $package['volta']['node'] : null;

        $frameworks = [];

        foreach (self::FRONTEND as $name => $label) {
            if (isset($dependencies[$name])) {
                $frameworks[] = ['name' => $name, 'label' => $label, 'constraint' => (string) $dependencies[$name]];
            }
        }

        // Without a package.json: AssetMapper keeps its packages in importmap.php.
        $mapped = ImportMap::packages($root);

        foreach ($mapped as $name => $version) {
            if (isset(self::FRONTEND[$name]) && !isset($dependencies[$name])) {
                $frameworks[] = ['name' => $name, 'label' => self::FRONTEND[$name], 'constraint' => $version];
            }
        }

        $companion = $this->config->frontend();

        return [
            'package_json' => $package !== null,
            'package_manager' => $this->packageManager($root, $package),
            'node' => $node,
            'node_running' => null,
            // `engines.node` is usually a floor or a range (`>=18`, `^20 || ^22`):
            // only an exact pin names the version the project runs on.
            'node_support' => $node !== null && preg_match('/^v?\d+(\.\d+)*$|^lts\//i', $node) === 1 ? SupportPolicy::status('node', $node) : null,
            'stack' => $frameworks,
            'dependencies' => count($dependencies),
            'importmap' => is_file($root.'/importmap.php') ? count($mapped) : null,
            'companion' => [
                'configured' => (bool) $companion['configured'],
                'stack' => $companion['stack'],
                'mode' => $companion['mode'],
                'projects' => $companion['projects'],
                // The folder name only: the path on this machine stays out.
                'repository' => is_string($companion['repo_path']) && $companion['repo_path'] !== '' ? basename(rtrim($companion['repo_path'], '/')) : null,
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $package
     */
    public function packageManager(string $root, ?array $package = null): ?string
    {
        $declared = is_string($package['packageManager'] ?? null) ? $package['packageManager'] : '';

        if ($declared !== '' && preg_match('/^(npm|pnpm|yarn|bun)@/', $declared, $m) === 1) {
            return $m[1];
        }

        return match (true) {
            is_file($root.'/pnpm-lock.yaml') => 'pnpm',
            is_file($root.'/yarn.lock') => 'yarn',
            is_file($root.'/bun.lock'), is_file($root.'/bun.lockb') => 'bun',
            is_file($root.'/package-lock.json') => 'npm',
            $package !== null => 'npm',
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function tooling(): array
    {
        $root = $this->root();
        $git = $this->git->isRepository();
        $commit = $git ? $this->git->read('log', '-1', '--format=%h%x09%s%x09%cI') : null;
        $parts = is_string($commit) && $commit !== '' ? explode("\t", trim($commit), 3) : [];

        $ci = [];

        foreach ([
            '.github/workflows' => 'GitHub Actions',
            '.gitlab-ci.yml' => 'GitLab CI',
            'bitbucket-pipelines.yml' => 'Bitbucket Pipelines',
            'azure-pipelines.yml' => 'Azure Pipelines',
            '.circleci' => 'CircleCI',
        ] as $path => $label) {
            if (file_exists($root.'/'.$path)) {
                $ci[] = $label;
            }
        }

        $deploy = [];

        foreach ([
            '.upsun/config.yaml' => 'Upsun',
            '.platform.app.yaml' => 'Platform.sh',
            '.symfony.cloud.yaml' => 'Symfony Cloud',
            'Dockerfile' => 'Docker',
            'fly.toml' => 'Fly.io',
            'nixpacks.toml' => 'Nixpacks',
            'render.yaml' => 'Render',
            'Procfile' => 'Procfile (Heroku-style)',
            'deploy.php' => 'Deployer',
            'config/prod/deploy.php' => 'EasyDeploy',
        ] as $file => $label) {
            if (is_file($root.'/'.$file)) {
                $deploy[] = $label;
            }
        }

        foreach (['serverless.yml', 'serverless.yaml'] as $file) {
            if (is_file($root.'/'.$file) && str_contains((string) file_get_contents($root.'/'.$file), 'bref')) {
                $deploy[] = 'Bref';
            }
        }

        foreach (['clevercloud' => 'Clever Cloud', 'k8s' => 'Kubernetes', 'helm' => 'Kubernetes'] as $folder => $label) {
            if (is_dir($root.'/'.$folder)) {
                $deploy[] = $label;
            }
        }

        // What developers run it on counts as well: the Symfony CLI, DDEV, Yerd …
        foreach ((new LocalEnvironment())->configured($root) as $key) {
            $deploy[] = LocalEnvironment::NAMES[$key];
        }

        foreach (['docker-compose.yml', 'docker-compose.yaml', 'compose.yml', 'compose.yaml'] as $file) {
            if (is_file($root.'/'.$file)) {
                $deploy[] = 'Docker Compose';
                break;
            }
        }

        return [
            'git' => [
                'repository' => $git,
                'branch' => $git ? $this->git->currentBranch() : null,
                'commit' => $parts[0] ?? null,
                'subject' => $parts[1] ?? null,
                'committed_at' => $parts[2] ?? null,
                'remote' => $git ? $this->remote() : null,
            ],
            'ci' => $ci,
            'deploy' => array_values(array_unique($deploy)),
        ];
    }

    protected function remote(): ?string
    {
        $url = $this->git->originUrl();

        return is_string($url) && $url !== '' ? ComposerFiles::cleanUrl($url) : null;
    }

    /**
     * What deserves a word on top: a version past its end, one whose end is
     * near, a PHP older than the Symfony it runs asks for.
     *
     * @param array<string, mixed> $facts
     *
     * @return list<array{level: string, area: string, message: string}>
     */
    protected function alerts(array $facts): array
    {
        $alerts = [];

        foreach ([
            'symfony' => $facts['symfony']['support'] ?? null,
            'php' => $facts['php']['support'] ?? null,
            'database' => $facts['database']['support'] ?? null,
            'node' => $facts['frontend']['node_support'] ?? null,
        ] as $area => $support) {
            if (!is_array($support) || $support['cycle'] === null) {
                continue;
            }

            $name = $support['label'].' '.$support['cycle'];

            if ($support['state'] === 'eol') {
                $alerts[] = ['level' => 'critical', 'area' => $area, 'message' => $name.' is past its end of life ('.$support['security_until'].'): no security fixes. Upgrade to '.$support['label'].' '.$support['latest'].'.'];
            } elseif ($support['ending']) {
                $alerts[] = ['level' => 'warning', 'area' => $area, 'message' => $name.' receives security fixes until '.$support['security_until'].' ('.$support['days_left'].' days). Plan the upgrade.'];
            } elseif ($support['state'] === 'security') {
                $alerts[] = ['level' => 'info', 'area' => $area, 'message' => $name.' receives security fixes only, until '.$support['security_until'].'.'];
            }
        }

        if (($facts['symfony']['php_supported'] ?? null) === false) {
            $alerts[] = ['level' => 'warning', 'area' => 'php', 'message' => 'Symfony '.$facts['symfony']['minor'].' asks for PHP '.$facts['symfony']['php_range'][0].' or newer; this runs PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'];
        }

        foreach ($facts['packages'] ?? [] as $package) {
            if ($package['abandoned'] !== false) {
                $alerts[] = ['level' => 'warning', 'area' => 'packages', 'message' => $package['name'].' is abandoned'.(is_string($package['abandoned']) ? ': use '.$package['abandoned'].' instead' : '').'.'];
            }
        }

        if (($facts['database']['reachable'] ?? null) === false) {
            $alerts[] = ['level' => 'info', 'area' => 'database', 'message' => 'The database did not answer, so its version is unknown.'];
        }

        return $alerts;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function decodeJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }
}
