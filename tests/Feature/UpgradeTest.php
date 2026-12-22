<?php

declare(strict_types=1);

use Partitura\Service\ProjectStackService;
use Partitura\Service\Stack\PackageConfig;
use Partitura\Service\Stack\VersionPins;
use Partitura\Service\Upgrade\PackagistClient;
use Partitura\Support\Cvss;
use Partitura\Support\SupportPolicy;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\FakeHttp;
use Partitura\Tests\Support\ScratchProject;

/**
 * A project on Symfony 6.4 with an admin bundle and a paginator that stop
 * there, an abandoned package, and one that stops at PHP 8.3.
 *
 * @param array<string, mixed> $extraRequire
 */
function upgradeProject(array $extraRequire = []): void
{
    ScratchProject::write('composer.json', json_encode([
        'name' => 'acme/shop',
        'description' => 'The shop.',
        'require' => array_merge([
            'php' => '>=8.1',
            'symfony/framework-bundle' => '6.4.*',
            'symfony/console' => '6.4.*',
            'easycorp/easyadmin-bundle' => '^4.10',
            'knplabs/knp-paginator-bundle' => '^6.2',
            'old/abandoned-pkg' => '^1.0',
            'legacy/php-locked' => '^1.0',
        ], $extraRequire),
        'require-dev' => [
            'symfony/web-profiler-bundle' => '6.4.*',
        ],
        'extra' => ['symfony' => ['allow-contrib' => false, 'require' => '6.4.*']],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

    ScratchProject::write('composer.lock', (string) json_encode([
        'content-hash' => 'fixture',
        'packages' => [
            lockedPackage('symfony/framework-bundle', 'v6.4.20', ['php' => '>=8.1', 'symfony/http-kernel' => '^6.4']),
            lockedPackage('symfony/http-kernel', 'v6.4.20', ['php' => '>=8.1']),
            lockedPackage('symfony/console', 'v6.4.20', ['php' => '>=8.1']),
            lockedPackage('easycorp/easyadmin-bundle', 'v4.10.0', ['php' => '>=8.1', 'easycorp/admin-support' => 'self.version']),
            lockedPackage('easycorp/admin-support', 'v4.10.0', ['php' => '>=8.1', 'symfony/http-kernel' => '^5.4|^6.0']),
            lockedPackage('knplabs/knp-paginator-bundle', 'v6.2.0', ['php' => '^8.0', 'symfony/http-kernel' => '^6.0']),
            lockedPackage('old/abandoned-pkg', '1.0.0', ['php' => '>=8.0', 'symfony/console' => '^5.4|^6.0'], ['abandoned' => 'new/pkg']),
            lockedPackage('legacy/php-locked', '1.0.0', ['php' => '>=7.4 <8.4', 'acme/menu' => '^1.0']),
            lockedPackage('acme/menu', '1.0.0', ['php' => '>=7.4', 'symfony/http-kernel' => '^6.0']),
            lockedPackage('guzzlehttp/psr7', '2.4.0', ['php' => '^7.2.5 || ^8.0']),
        ],
        'packages-dev' => [
            lockedPackage('symfony/web-profiler-bundle', 'v6.4.20', ['php' => '>=8.1', 'symfony/http-kernel' => '^6.4']),
        ],
        'platform' => ['php' => '>=8.1'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

/**
 * @param array<string, string> $require
 * @param array<string, mixed> $extra
 *
 * @return array<string, mixed>
 */
function lockedPackage(string $name, string $version, array $require, array $extra = []): array
{
    return array_merge([
        'name' => $name,
        'version' => $version,
        'version_normalized' => ltrim($version, 'v').'.0',
        'type' => 'library',
        'license' => ['MIT'],
        'require' => $require,
        'description' => $name,
    ], $extra);
}

/**
 * Packagist answers in the minified format of Composer 2: each version
 * after the first lists only what changed, and `__unset` removes a key.
 */
function fakePackagist(): void
{
    $p2 = static fn (string $name, array $versions): array => ['minified' => 'composer/2.0', 'packages' => [$name => $versions]];

    FakeHttp::fake([
        'repo.packagist.org/p2/easycorp/easyadmin-bundle.json' => FakeHttp::response($p2('easycorp/easyadmin-bundle', [
            ['name' => 'easycorp/easyadmin-bundle', 'version' => 'v5.0.0', 'version_normalized' => '5.0.0.0', 'require' => ['php' => '>=8.2', 'easycorp/admin-support' => 'self.version']],
            ['version' => 'v5.0.0-beta1', 'version_normalized' => '5.0.0.0-beta1'],
            ['version' => 'v4.10.0', 'version_normalized' => '4.10.0.0', 'require' => ['php' => '>=8.1', 'easycorp/admin-support' => 'self.version']],
        ])),
        'repo.packagist.org/p2/easycorp/admin-support.json' => FakeHttp::response($p2('easycorp/admin-support', [
            ['name' => 'easycorp/admin-support', 'version' => 'v5.0.0', 'version_normalized' => '5.0.0.0', 'require' => ['php' => '>=8.2', 'symfony/http-kernel' => '^6.4|^7.0']],
            ['version' => 'v4.10.0', 'version_normalized' => '4.10.0.0', 'require' => ['php' => '>=8.1', 'symfony/http-kernel' => '^5.4|^6.0']],
        ])),
        'repo.packagist.org/p2/knplabs/knp-paginator-bundle.json' => FakeHttp::response($p2('knplabs/knp-paginator-bundle', [
            ['name' => 'knplabs/knp-paginator-bundle', 'version' => 'v6.8.0', 'version_normalized' => '6.8.0.0', 'require' => ['php' => '^8.2', 'symfony/http-kernel' => '^6.4 || ^7.0'], 'funding' => [['type' => 'github']]],
            ['version' => 'v6.2.0', 'version_normalized' => '6.2.0.0', 'require' => ['php' => '^8.0', 'symfony/http-kernel' => '^6.0'], 'funding' => '__unset'],
        ])),
        'repo.packagist.org/*' => FakeHttp::response('', 404),
    ]);
}

/**
 * @param array<string, mixed> $parameters
 *
 * @return array<string, mixed>
 */
function upgradeCheck(array $parameters): array
{
    expect(Console::call('partitura:upgrade-check', $parameters))->toBeIn([0, 1]);

    $envelope = json_decode(Console::output(), true);

    expect($envelope['kind'] ?? null)->toBe('upgrade_check', (string) Console::output());

    return $envelope['data'];
}

it('knows where each version stands in its support window', function (): void {
    expect(SupportPolicy::status('symfony', '7.4.3', '2026-10-01'))
        ->toMatchArray(['cycle' => '7.4', 'state' => 'active', 'security_until' => '2029-11-30', 'lts' => true, 'latest' => '8.2', 'is_latest' => false])
        // A standard minor has one date for bugs and security, eight months away at most.
        ->and(SupportPolicy::status('symfony', '8.1.2', '2026-10-01'))->toMatchArray(['state' => 'active', 'ending' => false])
        ->and(SupportPolicy::status('symfony', '8.1.2', '2026-12-10'))->toMatchArray(['state' => 'active', 'ending' => true])
        ->and(SupportPolicy::status('symfony', '6.4.30', '2026-12-10'))->toMatchArray(['state' => 'security', 'lts' => true])
        ->and(SupportPolicy::status('symfony', '7.2', '2026-10-01')['state'])->toBe('eol')
        ->and(SupportPolicy::status('php', '8.1.30', '2026-10-01')['state'])->toBe('eol')
        ->and(SupportPolicy::status('php', '8.4', '2026-10-01')['state'])->toBe('active')
        ->and(SupportPolicy::status('mysql', '8.0.36', '2026-10-01')['state'])->toBe('eol')
        ->and(SupportPolicy::status('mysql', '8.4.2', '2026-10-01')['state'])->toBe('active')
        ->and(SupportPolicy::status('postgres', '17.2', '2026-10-01'))->toMatchArray(['product' => 'pgsql', 'cycle' => '17', 'state' => 'active'])
        // A version newer than the table is unknown, never end of life.
        ->and(SupportPolicy::status('symfony', '9.4', '2026-10-01')['state'])->toBe('unknown')
        ->and(SupportPolicy::cycle('mariadb', '10.11.6'))->toBe('10.11')
        ->and(SupportPolicy::symfonyPhpRange('8.0'))->toBe(['8.4', null])
        ->and(SupportPolicy::latestOfBranch('7'))->toBe('7.4')
        ->and(SupportPolicy::currentLts())->toBe('7.4')
        ->and(SupportPolicy::status('php', '8.6', '2026-11-19')['state'])->toBe('active');
});

it('reads the engine behind a server version string', function (): void {
    expect(ProjectStackService::parseServerVersion('mysql', '5.5.5-10.11.6-MariaDB-1:10.11.6+maria~ubu2204'))->toBe(['mariadb', '10.11.6'])
        ->and(ProjectStackService::parseServerVersion('mysql', '8.4.2'))->toBe(['mysql', '8.4.2'])
        ->and(ProjectStackService::parseServerVersion('pgsql', '17.2 (Debian 17.2-1.pgdg120+1)'))->toBe(['pgsql', '17.2']);
});

it('scores a CVSS 3 vector as FIRST specifies it', function (): void {
    expect(Cvss::score('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:L/A:N'))->toBe(5.3)
        ->and(Cvss::score('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H'))->toBe(9.8)
        ->and(Cvss::score('CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N'))->toBe(6.1)
        ->and(Cvss::score('CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N'))->toBeNull()
        ->and(Cvss::severity(9.8))->toBe('critical')
        ->and(Cvss::severity(5.3))->toBe('medium');
});

it('expands the minified metadata of Packagist the way Composer does', function (): void {
    $expanded = PackagistClient::expand([
        ['name' => 'a/b', 'version' => '2.0.0', 'require' => ['php' => '^8.2'], 'funding' => ['x']],
        ['version' => '1.0.0', 'funding' => '__unset'],
    ]);

    expect($expanded[1])->toBe(['name' => 'a/b', 'version' => '1.0.0', 'require' => ['php' => '^8.2']]);
});

it('tells what the project runs on, from the lock and the files around it', function (): void {
    // The probe must see a database that is there: the file, made by hand.
    @mkdir(project_path('var'), 0755, true);
    new PDO('sqlite:'.project_path('var/database.sqlite'));

    $this->console('partitura:install')->assertSuccessful();
    upgradeProject();
    ScratchProject::write('Dockerfile', "FROM php:8.2-fpm-alpine\nRUN docker-php-ext-install pdo_mysql\n");
    ScratchProject::write('config/packages/messenger.yaml', "framework:\n    messenger:\n        transports:\n            async: 'doctrine://default?queue_name=high'\nwhen@prod:\n    framework:\n        messenger:\n            transports:\n                async: 'amqp://user:hidden@mq:5672/%2f'\n");

    expect(Console::call('partitura:stack'))->toBe(0);
    $output = Console::output();
    $data = json_decode($output, true)['data'];

    expect($data['symfony'])->toMatchArray(['version' => '6.4.20', 'constraint' => '6.4.*', 'require' => '6.4.*', 'major' => '6', 'minor' => '6.4'])
        ->and($data['symfony']['support'])->toMatchArray(['cycle' => '6.4', 'lts' => true])
        ->and($data['symfony']['bundles'][0]['name'])->toBe('PartituraBundle')
        ->and($data['php']['constraint'])->toBe('>=8.1')
        ->and($data['project']['package'])->toBe('acme/shop')
        ->and(array_column($data['packages'], 'name'))->toContain('easycorp/easyadmin-bundle', 'symfony/web-profiler-bundle')
        ->and($data['database']['reachable'])->toBeTrue()
        ->and($data['database']['engine'])->toBe('sqlite')
        ->and($data['drivers']['queue'])->toBe('doctrine')
        ->and($output)->not->toContain('hidden')
        ->and($data['pins'])->toContain(['file' => 'Dockerfile', 'line' => 1, 'kind' => 'php', 'value' => '8.2', 'text' => 'FROM php:8.2-fpm-alpine']);

    // Alerts name the tracked packages only.
    expect(collect($data['alerts'])->pluck('message')->implode(' '))->not->toContain('old/abandoned-pkg');

    expect(Console::call('partitura:stack', ['--only' => 'php,symfony', '--no-db' => true]))->toBe(0);
    $only = json_decode(Console::output(), true)['data'];

    expect(array_keys($only))->toBe(['php', 'symfony', 'support_table', 'alerts']);

    expect(Console::call('partitura:stack', ['--only' => 'php,nothing']))->toBe(2)
        ->and(Console::output())->toContain('Unknown section: nothing');
});

it('asks for the database without making one', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $database = service(ProjectStackService::class)->facts(['database'])['database'];

    expect($database['reachable'])->toBeFalse()
        ->and(project_path('var/database.sqlite'))->not->toBeFile();
});

it('reads the configuration of an environment, and the scheme of a DSN alone', function (): void {
    ScratchProject::write('config/packages/mailer.yaml', "framework:\n    mailer: { dsn: '%env(SHOP_MAILER_DSN)%' }\nwhen@prod:\n    framework:\n        mailer: { dsn: 'ses+smtp://KEY:SECRET@default' }\n");
    // Symfony 8.2 writes these at the root.
    ScratchProject::write('config/packages/prod/cache.yaml', "cache:\n    app: cache.adapter.redis\n");

    $settings = new PackageConfig();

    expect($settings->scheme($settings->get(project_path(), 'prod', 'framework.mailer.dsn')))->toBe('ses+smtp')
        ->and($settings->scheme($settings->get(project_path(), 'dev', 'framework.mailer.dsn')))->toBe('env(SHOP_MAILER_DSN)')
        ->and($settings->get(project_path(), 'prod', 'framework.cache.app'))->toBe('cache.adapter.redis')
        ->and($settings->get(project_path(), 'dev', 'framework.cache.app'))->toBeNull()
        ->and($settings->where(project_path(), 'prod', 'framework.mailer.dsn')[1])->toMatchArray(['file' => 'config/packages/mailer.yaml', 'environment' => 'prod']);
});

it('checks a Symfony upgrade against what Packagist publishes', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    upgradeProject();
    fakePackagist();
    ScratchProject::write('src/Command/OldCommand.php', "<?php\n\nnamespace App\\Command;\n\nuse Symfony\\Component\\Console\\Command\\Command;\n\nclass OldCommand extends Command\n{\n    protected static \$defaultName = 'app:old';\n}\n");

    $check = upgradeCheck(['--symfony' => '7', '--report' => true]);
    $dependencies = collect($check['symfony']['dependencies'])->keyBy('name');

    // A bare major is the newest minor of it.
    expect($check['symfony'])->toMatchArray(['from' => '6.4.20', 'to' => '7.4', 'php_range' => ['8.2', null]])
        ->and($check['symfony']['steps'])->toHaveCount(1)
        ->and($check['symfony']['steps'][0])->toMatchArray(['from' => '6.4', 'to' => '7.4', 'kind' => 'major', 'guide' => 'https://symfony.com/doc/7.4/setup/upgrade_major.html'])
        ->and($check['symfony']['steps'][0]['guides'][0])->toBe('https://github.com/symfony/symfony/blob/7.0/UPGRADE-7.0.md')
        // The admin leaves Symfony to a package of its own: the check follows it.
        ->and($dependencies['easycorp/easyadmin-bundle'])->toMatchArray(['verdict' => 'bump', 'candidate' => '5.0.0'])
        // Searched on PHP 8.2, the floor Symfony 7.4 needs, not on the project's 8.1.
        ->and($dependencies['knplabs/knp-paginator-bundle'])->toMatchArray(['verdict' => 'update', 'candidate' => '6.8.0'])
        ->and($dependencies['old/abandoned-pkg']['verdict'])->toBe('abandoned')
        ->and($dependencies['old/abandoned-pkg']['action'])->toContain('new/pkg')
        // Not tied to Symfony: counted, not listed. The components move together.
        ->and($dependencies->has('legacy/php-locked'))->toBeFalse()
        ->and($dependencies->has('symfony/console'))->toBeFalse()
        // Nobody named it, and it refuses Symfony 7 all the same.
        ->and($dependencies['acme/menu'])->toMatchArray(['direct' => false, 'required_by' => ['legacy/php-locked'], 'installed' => '1.0.0'])
        ->and($check['symfony']['agnostic'])->toBe(1)
        ->and($check['symfony']['components'])->toMatchArray(['count' => 3, 'require' => '6.4.*', 'require_allows' => false])
        ->and(array_column($check['symfony']['code']['findings'], 'id'))->toHaveCount(1)
        ->and($check['symfony']['commands'][1])->toBe('composer config extra.symfony.require "7.4.*"');

    $php = collect($check['criticalities'])->firstWhere('area', 'php');

    expect($php['message'])->toContain('Symfony 7.4 needs PHP 8.2')
        ->and($php['level'])->toBeIn(['high', 'blocker'])
        ->and($check['verdict'])->toBeIn(['attention', 'blocked'])
        ->and($check['report'])->toStartWith('.partitura/docs/upgrades/')
        ->and(project_path($check['report']))->toBeFile()
        ->and((string) file_get_contents(project_path($check['report'])))->toContain('# Upgrade readiness — Symfony 6.4.20 → 7.4', 'easycorp/easyadmin-bundle', 'composer why-not symfony/framework-bundle 7.4.0');

    // The answers are cached on disk: a second check asks Packagist nothing.
    $asked = count(FakeHttp::recorded());

    expect(upgradeCheck(['--symfony' => '7.4'])['warnings'])->toBe([])
        ->and(count(FakeHttp::recorded()))->toBe($asked);
});

it('goes through the last minor of each branch on the way to a later major', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    upgradeProject();

    $steps = upgradeCheck(['--symfony' => '8.0', '--offline' => true])['symfony']['steps'];

    expect(array_map(static fn (array $step): string => $step['from'].' '.$step['to'], $steps))->toBe(['6.4 7.4', '7.4 8.0'])
        ->and($steps[1]['php'])->toBe(['8.4', null]);
});

it('reads the lock only when offline, and refuses what it cannot check', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    upgradeProject();

    $check = upgradeCheck(['--symfony' => '7.4', '--offline' => true]);

    expect(collect($check['symfony']['dependencies'])->firstWhere('name', 'knplabs/knp-paginator-bundle')['verdict'])->toBe('unknown');

    expect(Console::call('partitura:upgrade-check', ['--symfony' => '6.4']))->toBe(2)
        ->and(Console::output())->toContain('name a version newer than 6.4');

    expect(Console::call('partitura:upgrade-check', ['--symfony' => '7.5']))->toBe(2)
        ->and(Console::output())->toContain('There is no Symfony 7.5');

    expect(Console::call('partitura:upgrade-check', ['--symfony' => 'latest']))->toBe(2);
    expect(Console::call('partitura:upgrade-check'))->toBe(2)
        ->and(Console::output())->toContain('Name a target');
    expect(Console::call('partitura:upgrade-check', ['--db' => 'oracle:19']))->toBe(2);
});

it('checks a PHP upgrade: packages, pins, code, and extensions', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    upgradeProject(['ext-imap' => '*', 'php' => '>=8.2']);
    fakePackagist();

    ScratchProject::write('Dockerfile', "FROM php:8.2-fpm\n");
    ScratchProject::write('.github/workflows/upgrade-fixture.yml', "jobs:\n  tests:\n    steps:\n      - uses: shivammathur/setup-php@v2\n        with:\n          php-version: '8.2'\n");
    ScratchProject::write('src/Legacy.php', "<?php\n\nclass Legacy\n{\n    public function handle(Request \$request = null, ?Foo \$ok = null)\n    {\n        return \"Hello \${name}\";\n    }\n}\n");

    $check = upgradeCheck(['--php' => '8.4']);
    $messages = collect($check['criticalities'])->pluck('message')->implode("\n");

    expect($check['current']['php'])->toMatchArray(['project' => '8.2', 'source' => 'constraint'])
        ->and($check['php']['from'])->toBe('8.2')
        ->and(collect($check['php']['packages'])->firstWhere('name', 'legacy/php-locked'))->toMatchArray(['requires_php' => '>=7.4 <8.4', 'verdict' => 'private'])
        ->and(array_column($check['php']['pins_behind'], 'file'))->toContain('Dockerfile', '.github/workflows/upgrade-fixture.yml')
        ->and(array_column($check['php']['code']['findings'], 'id'))->toContain('php84-implicit-nullable')
        // Already on 8.2: its deprecations are not news.
        ->and(array_column($check['php']['code']['findings'], 'id'))->not->toContain('php82-dollar-brace')
        ->and($check['php']['extensions_removed'])->toBe(['imap'])
        ->and($messages)->toContain('ext-imap left PHP core in 8.4')
        ->and($check['php']['guides'])->toBe([
            'https://www.php.net/manual/en/migration83.php',
            'https://www.php.net/manual/en/migration84.php',
        ]);

    // The implicitly nullable parameter is found; the explicit one is not.
    $nullable = collect($check['php']['code']['findings'])->firstWhere('id', 'php84-implicit-nullable');

    expect($nullable['count'])->toBe(1)
        ->and($nullable['occurrences'][0])->toMatchArray(['file' => 'src/Legacy.php', 'line' => 5]);
});

it('checks a database switch and a MySQL upgrade against the code', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    upgradeProject();
    ScratchProject::write('src/Report.php', "<?php\n\n\$rows = DB::select(\"SELECT GROUP_CONCAT(name) FROM `users` WHERE IFNULL(active, 0) = 1\");\n\$users = User::where('name', 'like', \"%{\$q}%\")->get();\n");
    ScratchProject::write('compose.yaml', "services:\n  mysql:\n    image: 'mysql/mysql-server:8.0'\n    command: --default-authentication-plugin=mysql_native_password\n");

    $switch = upgradeCheck(['--db' => 'pgsql:17', '--db-from' => 'mysql:8.0']);
    $ids = array_column($switch['database']['scan']['findings'], 'id');

    expect($switch['database']['kind'])->toBe('switch')
        ->and($switch['database']['from'])->toMatchArray(['engine' => 'mysql', 'version' => '8.0'])
        ->and($ids)->toContain('mysql-functions', 'mysql-backticks', 'like-case')
        ->and(collect($switch['database']['scan']['checklist'])->pluck('title'))->toContain('Reset the sequences after the copy')
        ->and(collect($switch['criticalities'])->pluck('message'))->toContain('Reset the sequences after the copy.')
        // The MySQL image of the compose file must move with the engine.
        ->and(collect($switch['criticalities'])->where('area', 'pin')->pluck('message')->implode(' '))->toContain('compose.yaml:3');

    $upgrade = upgradeCheck(['--db' => 'mysql:8.4', '--db-from' => 'mysql:8.0']);

    expect($upgrade['database']['kind'])->toBe('upgrade')
        ->and(array_column($upgrade['database']['scan']['findings'], 'id'))->toContain('mysql84-native-password')
        ->and($upgrade['verdict'])->toBe('blocked')
        ->and($upgrade['counts']['blocker'])->toBe(1);

    // The version `partitura:stack` reports, patch included, is taken back.
    expect(upgradeCheck(['--db' => 'mysql:8.4', '--db-from' => 'mysql:8.0.36'])['database']['from'])->toMatchArray(['engine' => 'mysql', 'version' => '8.0.36']);

    // `mysql:8` would read as 8.0, the cycle past its end of life.
    expect(Console::call('partitura:upgrade-check', ['--db' => 'mysql:8']))->toBe(2)
        ->and(Console::output())->toContain('versioned by minor');
});

it('reads the edges the real world has: dotted names, matrices, floors, and files of SQL', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    upgradeProject(['mtdowling/jmespath.php' => '^2.7', 'agnostic/tool' => '^1.0', 'missing/from-lock' => '^1.0']);

    // Two packages the lock must know about for this check.
    $lock = json_decode((string) file_get_contents(project_path('composer.lock')), true);
    $lock['packages'][] = ['name' => 'mtdowling/jmespath.php', 'version' => '2.7.0', 'version_normalized' => '2.7.0.0', 'type' => 'library', 'license' => ['MIT'], 'require' => ['php' => '^7.2.5 || ^8.0', 'symfony/http-kernel' => '^6.4'], 'description' => 'jmespath'];
    $lock['packages'][] = ['name' => 'agnostic/tool', 'version' => '1.0.0', 'version_normalized' => '1.0.0.0', 'type' => 'library', 'license' => ['MIT'], 'require' => ['php' => '^8.1', 'symfony/http-kernel' => '^6.4'], 'description' => 'tool'];
    file_put_contents(project_path('composer.lock'), json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $p2 = static fn (string $name, array $versions): array => ['minified' => 'composer/2.0', 'packages' => [$name => $versions]];

    FakeHttp::fake([
        // A name with a dot in it is not a path into the answer.
        'repo.packagist.org/p2/mtdowling/jmespath.php.json' => FakeHttp::response($p2('mtdowling/jmespath.php', [
            ['name' => 'mtdowling/jmespath.php', 'version' => '2.8.0', 'version_normalized' => '2.8.0.0', 'require' => ['php' => '^8.1', 'symfony/http-kernel' => '^6.4|^7.0']],
        ])),
        // A new major that dropped its Symfony dependency cannot refuse Symfony.
        'repo.packagist.org/p2/agnostic/tool.json' => FakeHttp::response($p2('agnostic/tool', [
            ['name' => 'agnostic/tool', 'version' => '2.0.0', 'version_normalized' => '2.0.0.0', 'require' => ['php' => '^8.2']],
            ['version' => '1.0.0', 'version_normalized' => '1.0.0.0', 'require' => ['php' => '^8.1', 'symfony/http-kernel' => '^6.4']],
        ])),
        'repo.packagist.org/*' => FakeHttp::response('', 404),
    ]);

    $dependencies = collect(upgradeCheck(['--symfony' => '7.4'])['symfony']['dependencies'])->keyBy('name');

    expect($dependencies['mtdowling/jmespath.php'])->toMatchArray(['verdict' => 'update', 'candidate' => '2.8.0'])
        ->and($dependencies['agnostic/tool'])->toMatchArray(['verdict' => 'bump', 'candidate' => '2.0.0'])
        // Asked for but not installed: a row, not a silence.
        ->and($dependencies['missing/from-lock'])->toMatchArray(['verdict' => 'unknown', 'installed' => null]);

    // A CI matrix that lists the target is not behind it; one that does not, is.
    ScratchProject::write('.github/workflows/matrix-fixture.yml', "jobs:\n  tests:\n    strategy:\n      matrix:\n        php: [8.2, 8.3, 8.4]\n        node-version: [18, 20]\n");
    ScratchProject::write('.github/workflows/old-fixture.yml', "jobs:\n  tests:\n    strategy:\n      matrix:\n        php: ['8.2', '8.3']\n");

    $pins = (new VersionPins())->scan(project_path(), ['php', 'node']);
    $behind = array_column(VersionPins::behind($pins, 'php', '8.4'), 'file');

    expect(array_column(array_filter($pins, static fn (array $pin): bool => $pin['file'] === '.github/workflows/matrix-fixture.yml' && $pin['kind'] === 'php'), 'value'))->toBe(['8.2', '8.3', '8.4'])
        ->and($behind)->toContain('.github/workflows/old-fixture.yml')
        ->and($behind)->not->toContain('.github/workflows/matrix-fixture.yml');

    // `engines.node` is a floor: no Node support verdict, no false end-of-life alert.
    ScratchProject::write('package.json', (string) json_encode(['name' => 'shop', 'engines' => ['node' => '>=18'], 'devDependencies' => ['vite' => '^6.0']]));

    expect(service(ProjectStackService::class)->facts(['frontend'], false)['frontend'])->toMatchArray(['node' => '>=18', 'node_support' => null]);

    // A `.sql` file is raw SQL on every line.
    ScratchProject::write('src/DataFixtures/legacy.sql', "SELECT GROUP_CONCAT(name) FROM `users`;\n");

    $switch = upgradeCheck(['--db' => 'pgsql:17', '--db-from' => 'mysql:8.0']);
    $files = [];

    foreach ($switch['database']['scan']['findings'] as $finding) {
        foreach ($finding['occurrences'] as $occurrence) {
            $files[] = $occurrence['file'];
        }
    }

    expect($files)->toContain('src/DataFixtures/legacy.sql');
});
