<?php

declare(strict_types=1);

use Partitura\Service\TestDatabaseService;
use Partitura\Service\VerifyService;
use Partitura\Tests\Support\Console;

/**
 * Write the files that say which database the tests use, for the length of
 * one test: `phpunit.dist.xml`, `.env.test`, and what `.env` puts in the
 * environment of the process, as Symfony does when it boots.
 *
 * @param array<string, string|null> $files file → content
 * @param array<string, string> $loaded the variables `.env` sets
 */
function withTestDatabase(array $files, array $loaded, Closure $callback): void
{
    $files += [
        '.env' => implode("\n", array_map(static fn (string $name, string $value): string => $name.'="'.$value.'"', array_keys($loaded), $loaded))."\n",
        'config/packages/doctrine.yaml' => DOCTRINE,
    ];
    $before = [];

    foreach ($files as $file => $content) {
        $path = project_path($file);
        $before[$path] = is_file($path) ? file_get_contents($path) : null;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, (string) $content);
    }

    $list = $_ENV['SYMFONY_DOTENV_VARS'] ?? null;
    $loaded['SYMFONY_DOTENV_VARS'] = implode(',', array_keys($loaded));
    $was = [];

    foreach ($loaded as $name => $value) {
        $was[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        $callback();
    } finally {
        foreach ($before as $path => $content) {
            $content === null ? @unlink($path) : file_put_contents($path, $content);
        }

        foreach ($was as $name => [$env, $server, $shell]) {
            putenv($shell === false ? $name : "{$name}={$shell}");

            if ($env === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $env;
            }

            if ($server === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $server;
            }
        }
    }
}

function phpunitXml(string $php = '', string $environment = '<server name="APP_ENV" value="test" force="true"/>'): string
{
    return '<?xml version="1.0"?><phpunit><php>'.$environment.$php.'</php></phpunit>';
}

const RESETTING_TEST = <<<'PHP'
<?php

use Zenstruck\Foundry\Test\ResetDatabase;

uses(ResetDatabase::class);

it('AC-1 opens the dashboard')->group('US-001');
PHP;

const DOCTRINE = "doctrine:\n    dbal:\n        url: '%env(resolve:DATABASE_URL)%'\n";

const SUFFIXED = DOCTRINE."\nwhen@test:\n    doctrine:\n        dbal:\n            dbname_suffix: '_test%env(default::TEST_TOKEN)%'\n";

const DEVELOPMENT = ['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root:hunter2@db:3306/shop?serverVersion=8.4.0'];

it('starts the tests of a story without the variables of .env', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    $script = project_path('.partitura/tmp-env.php');
    file_put_contents($script, '<?php echo json_encode(["env" => getenv("APP_ENV"), "database" => getenv("DATABASE_URL"), "job" => getenv("MAILER_DSN"), "path" => getenv("PATH") !== false]);');
    option('verify.command', escapeshellarg(PHP_BINARY).' '.escapeshellarg($script));

    withTestDatabase([], DEVELOPMENT, function (): void {
        // The shell, or the CI job, set this one: it is not what .env says.
        $this->variable('MAILER_DSN', 'null://from-the-job');

        $report = service(VerifyService::class)->verify('US-001');

        expect(json_decode($report['run']['output_tail'], true))->toBe([
            'env' => false,
            'database' => false,
            'job' => 'null://from-the-job',
            'path' => true,
        ]);
    });
});

it('starts a run hook without the variables of .env', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    enableHooks();
    addSpec();
    planSpec();
    $this->console('partitura:spec-start', ['code' => 'US-001'])->assertSuccessful();
    writeHooks(['task.done' => ['before' => [['run' => 'printf "%s|%s" "${DATABASE_URL:-none}" "$PARTITURA_HOOK_TASK" > .partitura/hook-env.txt']]]]);

    withTestDatabase([], DEVELOPMENT, function (): void {
        [$exit] = hookCall('partitura:task-done', ['code' => 'US-001', 'taskId' => 'TASK-01']);

        expect($exit)->toBe(0)
            ->and((string) file_get_contents(project_path('.partitura/hook-env.txt')))->toBe('none|TASK-01');
    });
});

it('refuses to verify a story when its tests would empty the development database', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();

    withTestDatabase(['phpunit.dist.xml' => phpunitXml('<!-- <env name="DATABASE_URL" value="sqlite:///:memory:"/> -->'), 'tests/Feature/LoginTest.php' => RESETTING_TEST], DEVELOPMENT, function (): void {
        expect(Console::call('partitura:verify', ['code' => 'US-001']))->toBe(4);

        $error = json_decode(Console::output(), true)['error'];

        expect($error['code'])->toBe('E_PRECONDITION')
            ->and($error['message'])->toContain('would empty the development database (shop)', 'tests/Feature/LoginTest.php', 'phpunit.dist.xml names none', 'no dbname_suffix')
            ->and($error['hint'])->toContain("dbname_suffix: '_test'", '--shared-database')
            ->and($error['details']['test_database']['resets'])->toBe(['tests/Feature/LoginTest.php'])
            ->and(service(VerifyService::class)->last('US-001'))->toBeNull();

        // A report made elsewhere is read: nothing is started here.
        $junit = junitReport(['it AC-1 opens the dashboard' => 'passed']);
        Console::call('partitura:verify', ['code' => 'US-001', '--junit' => $junit]);
        expect(Console::output())->not->toContain('would empty');

        Console::call('partitura:doctor');
        expect(json_decode(Console::output(), true)['data']['test_database'])->toMatchArray(['isolated' => false, 'database' => 'shop']);
        $this->console('partitura:doctor', ['--human' => true])->expectsOutputToContain('would empty the development database');
    });
});

it('knows a database of the tests from the one of development', function (array $files, array $loaded, bool $isolated, ?string $by): void {
    withTestDatabase($files + ['phpunit.dist.xml' => phpunitXml()], $loaded, function () use ($isolated, $by): void {
        expect(service(TestDatabaseService::class)->inspect())->toMatchArray(['isolated' => $isolated, 'by' => $by]);
    });
})->with([
    'the suffix of the recipe' => [['config/packages/doctrine.yaml' => SUFFIXED], DEVELOPMENT, true, 'dbname_suffix in config/packages/doctrine.yaml'],
    'a suffix in a file of test' => [['config/packages/test/doctrine.yaml' => "doctrine:\n    dbal:\n        dbname_suffix: _test\n"], DEVELOPMENT, true, 'dbname_suffix in config/packages/test/doctrine.yaml'],
    'a suffix, but a file of SQLite' => [['config/packages/doctrine.yaml' => SUFFIXED], ['DATABASE_URL' => 'sqlite:///%kernel.project_dir%/var/data.db'], false, null],
    'a file for each environment' => [['config/packages/doctrine.yaml' => SUFFIXED], ['DATABASE_URL' => 'sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db'], true, '.env'],
    'sqlite in memory' => [['phpunit.dist.xml' => phpunitXml('<env name="DATABASE_URL" value="sqlite:///:memory:"/>')], DEVELOPMENT, true, 'phpunit.dist.xml'],
    'another database' => [['phpunit.dist.xml' => phpunitXml('<server name="DATABASE_URL" value="mysql://root@db/shop_test"/>')], DEVELOPMENT, true, 'phpunit.dist.xml'],
    'the same database, spelled out' => [['phpunit.dist.xml' => phpunitXml('<env name="DATABASE_URL" value="mysql://tester:other@db/shop?charset=utf8mb4"/>')], DEVELOPMENT, false, null],
    '.env.test' => [['.env.test' => "DATABASE_URL=mysql://root@db/shop_test\n"], DEVELOPMENT, true, '.env.test'],
    'a copy of .env' => [['.env.test' => "DATABASE_URL=mysql://root@db/shop\n"], DEVELOPMENT, false, null],
    '.env.local, which the tests do not read' => [['.env' => "DATABASE_URL=mysql://root@db/app\n", '.env.local' => "DATABASE_URL=mysql://root@db/shop\n"], DEVELOPMENT, true, '.env'],
    'the tests run in dev' => [['phpunit.dist.xml' => phpunitXml('', ''), '.env.test' => "DATABASE_URL=mysql://root@db/shop_test\n"], DEVELOPMENT, false, null],
    'a connection written for test' => [['config/packages/doctrine.yaml' => DOCTRINE."\nwhen@test:\n    doctrine:\n        dbal:\n            url: 'mysql://root@db/other'\n"], DEVELOPMENT, true, 'config/packages/doctrine.yaml'],
    'connections with a name' => [['config/packages/doctrine.yaml' => "doctrine:\n    dbal:\n        default_connection: main\n        connections:\n            main: { url: '%env(DATABASE_URL)%', dbname_suffix: '%env(default::SUFFIX)%' }\n", '.env.test' => "SUFFIX=_test\n"], DEVELOPMENT, true, '.env.test'],
    'parameters in place of an address' => [['config/packages/doctrine.yaml' => "parameters:\n    database.name: shop\ndoctrine:\n    dbal: { driver: pdo_pgsql, host: localhost, dbname: '%database.name%' }\nwhen@test:\n    parameters:\n        database.name: shop_test\n"], DEVELOPMENT, true, 'the configuration of Doctrine'],
    'no database at all' => [[], [], true, null],
    'nothing at all' => [[], DEVELOPMENT, false, null],
]);

it('counts a variable of the shell for both, but for a job of CI', function (): void {
    withTestDatabase(['phpunit.dist.xml' => phpunitXml(), '.env.test' => "DATABASE_URL=mysql://root@db/shop_test\n", 'tests/Feature/LoginTest.php' => RESETTING_TEST], ['APP_ENV' => 'dev'], function (): void {
        $this->variable('CI', null);
        $this->variable('DATABASE_URL', 'mysql://root:hunter2@container/shop');
        $database = service(TestDatabaseService::class);

        expect($database->danger()['message'])->toContain('(shop)', 'The database the environment names')
            ->and($database->danger()['hint'])->toContain('force="true"');

        file_put_contents(project_path('phpunit.dist.xml'), phpunitXml('<env name="DATABASE_URL" value="mysql://root@container/shop_test" force="true"/>'));
        expect($database->inspect())->toMatchArray(['isolated' => true, 'by' => 'phpunit.dist.xml']);

        file_put_contents(project_path('phpunit.dist.xml'), phpunitXml());
        $this->variable('CI', 'true');
        expect($database->danger())->toBeNull();
    });
});

it('does not take a comment or an import alone for a test that resets', function (): void {
    withTestDatabase([
        'phpunit.dist.xml' => phpunitXml(),
        'tests/bootstrap.php' => "<?php\n\n// passthru('php bin/console doctrine:database:drop --force');\n",
        'tests/Feature/ImportOnlyTest.php' => "<?php\n\n/* ResetDatabase is not used. */\nuse Zenstruck\\Foundry\\Test\\{Factories, ResetDatabase};\n\nit('works');\n",
        'tests/Feature/FixturesTest.php' => "<?php\n\n\$tester->execute(['command' => 'doctrine:fixtures:load', '--append' => true]);\n",
    ], DEVELOPMENT, function (): void {
        $database = service(TestDatabaseService::class);

        expect($database->resetting())->toBe([])
            ->and($database->inspect()['isolated'])->toBeFalse()
            // Nothing empties it: the tests may run.
            ->and($database->danger())->toBeNull();
    });
});

it('finds what empties a database', function (string $code): void {
    withTestDatabase(['phpunit.dist.xml' => phpunitXml(), 'tests/Feature/ResetTest.php' => "<?php\n\nnamespace App\\Tests;\n\n".$code], DEVELOPMENT, function (): void {
        expect(service(TestDatabaseService::class)->resetting())->toBe(['tests/Feature/ResetTest.php']);
    });
})->with([
    'the trait of Foundry' => "use Zenstruck\\Foundry\\Test\\ResetDatabase;\n\nclass ResetTest\n{\n    use Factories, ResetDatabase;\n}\n",
    'its full name' => "class ResetTest\n{\n    use \\Zenstruck\\Foundry\\Test\\ResetDatabase;\n}\n",
    'the attribute' => "#[ResetDatabase]\nclass ResetTest {}\n",
    'the trait of Hautelook' => "class ResetTest\n{\n    use RefreshDatabaseTrait;\n}\n",
    'a command' => "passthru('php bin/console doctrine:schema:drop --force');\n",
    'the schema tool' => "\$tool->dropSchema(\$metadata);\n",
    'a purger' => "(new ORMPurger(\$manager))->purge();\n",
]);

it('knows that a transaction undoes a purge, not a reset', function (): void {
    $dama = '<?xml version="1.0"?><phpunit><php><server name="APP_ENV" value="test" force="true"/></php><extensions><bootstrap class="DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension"/></extensions></phpunit>';

    withTestDatabase(['phpunit.dist.xml' => $dama, 'tests/PurgeTest.php' => "<?php\n(new ORMPurger(\$manager))->purge();\n", 'tests/ResetTest.php' => RESETTING_TEST], DEVELOPMENT, function (): void {
        expect(service(TestDatabaseService::class)->resetting())->toBe(['tests/ResetTest.php']);
    });

    $foundry = '<?xml version="1.0"?><phpunit><extensions><bootstrap class="Zenstruck\Foundry\PHPUnit\FoundryExtension"><parameter name="enabled-auto-reset" value="true"/></bootstrap></extensions></phpunit>';

    withTestDatabase(['phpunit.dist.xml' => $foundry], DEVELOPMENT, function (): void {
        expect(service(TestDatabaseService::class)->resetting())->toBe(['phpunit.dist.xml']);
    });
});

it('never prints the address of the database', function (): void {
    $this->variable('CI', null);

    withTestDatabase(['phpunit.dist.xml' => phpunitXml(), 'tests/Feature/LoginTest.php' => RESETTING_TEST], ['DATABASE_URL' => 'mysql://root:hunter2'], function (): void {
        $danger = service(TestDatabaseService::class)->danger();

        expect($danger['database'])->toBe('the one of .env')
            ->and(json_encode($danger))->not->toContain('hunter2');
    });
});
