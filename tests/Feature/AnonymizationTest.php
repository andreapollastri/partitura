<?php

declare(strict_types=1);

use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\DatabaseAnonymizer;
use Partitura\Service\DatabaseConnections;
use Partitura\Support\App;

/**
 * The same small database the viewer tests use, so a row can be recognized
 * when it should be there and missed when it should have been replaced.
 */
function anonymizerDatabase(): void
{
    $connection = service(DatabaseConnections::class)->connection();

    $connection->executeStatement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, email VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, remember_token VARCHAR(100) DEFAULT NULL, bio CLOB DEFAULT NULL, settings CLOB DEFAULT NULL, avatar BLOB DEFAULT NULL)');
    $connection->executeStatement('CREATE UNIQUE INDEX UNIQ_1483A5E9E7927C74 ON users (email)');

    foreach ([
        ['name' => 'Ada Lovelace', 'email' => 'ada@example.test', 'password' => 'hash-of-ada-s3cret', 'remember_token' => 'remember-ada-token', 'bio' => 'Machines', 'settings' => '{"theme":"dark","beta":true}'],
        ['name' => 'Grace Hopper', 'email' => 'grace@example.test', 'password' => 'hash-of-grace-s3cret'],
        ['name' => 'Alan Turing', 'email' => 'alan@example.test', 'password' => 'hash-of-alan-s3cret'],
    ] as $row) {
        $connection->insert('users', $row);
    }
}

/**
 * @return array<string, string>
 */
function anonymizedZip(string $bytes): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'lp-anon-');
    file_put_contents($file, $bytes);
    $zip = new ZipArchive();
    $files = [];

    try {
        expect($zip->open($file, ZipArchive::CHECKCONS))->toBeTrue();

        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $name = $zip->getNameIndex($index);
            $files[(string) $name] = (string) $zip->getFromIndex($index);
        }
    } finally {
        $zip->close();
        @unlink($file);
    }

    return $files;
}

it('replaces a personal value with the same fake every time and leaves structure alone', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $anonymizer = service(DatabaseAnonymizer::class);

    expect($anonymizer->active())->toBeFalse()
        ->and($anonymizer->required())->toBeFalse()
        ->and($anonymizer->apply('users', 'email', 'ada@example.test', false, false, false)['value'])->toBe('ada@example.test');

    $anonymizer->engage(true);

    $once = $anonymizer->apply('users', 'email', 'ada@example.test', false, false, false, 'varchar(255)');
    $twice = $anonymizer->apply('users', 'email', 'ada@example.test', false, false, false, 'varchar(255)');
    $other = $anonymizer->apply('users', 'email', 'grace@example.test', false, false, false, 'varchar(255)');

    expect($once['masked'])->toBeFalse()
        ->and($once['value'])->toBe($twice['value'])
        ->and($once['value'])->not->toBe('ada@example.test')
        ->and($once['value'])->toMatch('/^[a-z0-9._-]+\.[0-9a-f]{8}@example\.(com|net|org)$/')
        ->and($other['value'])->not->toBe($once['value'])
        ->and($anonymizer->apply('users', 'id', 1, false, true, false, 'integer')['value'])->toBe(1)
        ->and($anonymizer->apply('users', 'user_id', 4, false, false, false, 'integer')['value'])->toBe(4)
        ->and($anonymizer->apply('users', 'created_at', '2026-01-02 03:04:05', false, false, false, 'datetime')['value'])->toBe('2026-01-02 03:04:05')
        ->and($anonymizer->apply('users', 'status', 'active', false, false, false, 'varchar(20)')['value'])->toBe('active')
        ->and($anonymizer->apply('studios', 'brand_color', '#1f6f5c', false, false, false, 'varchar')['value'])->toBe('#1f6f5c')
        ->and($anonymizer->apply('users', 'timezone', 'Europe/Rome', false, false, false, 'varchar')['value'])->toBe('Europe/Rome')
        ->and($anonymizer->apply('users', 'password', 'hash-of-ada-s3cret', true, false, false)['masked'])->toBeTrue()
        ->and($anonymizer->apply('users', 'avatar', "\x89PNG", false, false, true, 'blob')['masked'])->toBeTrue();

    $settings = $anonymizer->apply('users', 'settings', '{"theme":"dark","beta":true,"owner":"ada@example.test"}', false, false, false, 'json')['value'];

    expect($settings)->toBeString()
        ->and($settings)->not->toContain('"dark"')
        ->and($settings)->not->toContain('ada@example.test')
        ->and($settings)->toContain('"beta":true')
        ->and(json_decode((string) $settings, true))->toHaveKeys(['theme', 'beta', 'owner']);
});

it('writes nothing a dictionary could link back to the person, and keys it to the application', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $anonymizer = service(DatabaseAnonymizer::class);
    $anonymizer->engage(true);
    $email = 'ada@example.test';
    $made = (string) $anonymizer->apply('users', 'email', $email, false, false, false, 'varchar(255)')['value'];

    // No plain hash of the value — of any common shape — is in the replacement.
    foreach ([$email, 'users|email|'.$email, "users\0email\0".$email] as $input) {
        foreach (['sha256', 'sha1', 'md5'] as $algo) {
            expect($made)->not->toContain(substr(hash($algo, $input), 0, 8));
        }
    }

    // Another install — another APP_SECRET — gives another replacement.
    $elsewhere = new class(service(ConfigService::class), service(DashboardSession::class)) extends DatabaseAnonymizer {
        public function key(): string
        {
            $here = parent::key();

            return str_replace(App::secret(), str_repeat('b', 32), $here);
        }
    };
    $elsewhere->engage(true);

    expect($elsewhere->key())->toEndWith(str_repeat('b', 32));

    expect($elsewhere->apply('users', 'email', $email, false, false, false, 'varchar(255)')['value'])->not->toBe($made);
});

it('writes a value the column can take back: dates for dates, digits for numbers, never longer than the column', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $anonymizer = service(DatabaseAnonymizer::class);
    $anonymizer->engage(true);

    $birth = (string) $anonymizer->apply('people', 'date_of_birth', '1984-06-21', false, false, false, 'date')['value'];
    $year = (int) substr($birth, 0, 4);

    expect($birth)->toMatch('/^\d{4}-\d{2}-\d{2}$/')->not->toBe('1984-06-21')
        ->and($year)->toBeGreaterThanOrEqual((int) date('Y') - 91)->toBeLessThanOrEqual((int) date('Y') - 17)
        ->and($anonymizer->apply('people', 'phone', '+39 333 123 4567', false, false, false, 'varchar(32)')['value'])->toBeString()
        ->and($anonymizer->apply('people', 'mobile_number', 3331234567, false, true, false, 'bigint')['value'])->toMatch('/^[1-9]\d{9}$/')
        ->and($anonymizer->apply('people', 'tax_code', 'RSSMRA80A01H501U', false, false, false, 'char(16)')['value'])->toMatch('/^[A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]$/')
        ->and($anonymizer->apply('people', 'role', 'admin', false, false, false, "enum('admin','member')")['value'])->toBe('admin')
        ->and($anonymizer->apply('people', 'is_vip', 1, false, true, false, 'tinyint(1)')['value'])->toBe(1);

    $short = (string) $anonymizer->apply('people', 'name', 'Ada Lovelace', false, false, false, 'varchar(6)')['value'];
    $bio = (string) $anonymizer->apply('people', 'bio', str_repeat('Engines and numbers. ', 10), false, false, false, 'text')['value'];

    expect(mb_strlen($short))->toBeLessThanOrEqual(6)
        ->and($short)->not->toBe('Ada Lo')
        ->and($bio)->not->toContain('Engines and numbers')
        ->and(mb_strlen($bio))->toBeGreaterThan(60);
});

it('keeps the tables of the framework working and hides what queues and sessions carry', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $anonymizer = service(DatabaseAnonymizer::class);
    $anonymizer->engage(true);

    expect($anonymizer->apply('doctrine_migration_versions', 'version', 'App\\Migrations\\Version20260101000000', false, false, false, 'varchar(191)')['value'])->toBe('App\\Migrations\\Version20260101000000')
        ->and($anonymizer->apply('messenger_messages', 'body', '{"user":"ada@example.test"}', false, false, false, 'longtext')['masked'])->toBeTrue()
        ->and($anonymizer->apply('messenger_messages', 'headers', '{"type":"App\\\\Message\\\\Welcome"}', false, false, false, 'longtext')['masked'])->toBeTrue()
        ->and($anonymizer->apply('messenger_messages', 'queue_name', 'failed', false, false, false, 'varchar(190)')['value'])->toBe('failed')
        ->and($anonymizer->apply('sessions', 'sess_data', 'serialized', false, false, false, 'longtext')['masked'])->toBeTrue()
        ->and($anonymizer->apply('reset_password_request', 'hashed_token', 'abc', false, false, false, 'varchar(100)')['masked'])->toBeTrue()
        ->and($anonymizer->apply('rememberme_token', 'username', 'ada@example.test', false, false, false, 'varchar(200)')['value'])->not->toBe('ada@example.test');
});

it('reads a name as Doctrine may write it, and keeps the keys it keeps in bytes', function (): void {
    $anonymizer = service(DatabaseAnonymizer::class);

    expect($anonymizer->suggestion('people', 'firstName', 'varchar(80)'))->toBe('firstName')
        ->and($anonymizer->suggestion('people', 'postCode', 'varchar(10)'))->toBe('postcode')
        ->and($anonymizer->suggestion('people', 'createdAt', 'varchar(30)'))->toBe('keep')
        ->and($anonymizer->suggestion('people', 'customerId', 'varchar(36)'))->toBe('keep')
        ->and($anonymizer->suggestion('people', 'tax_id', 'varchar(20)'))->toBe('shape')
        ->and($anonymizer->suggestion('people', 'dtype', 'varchar(255)'))->toBe('keep')
        ->and($anonymizer->suggestion('people', 'roles', 'json'))->toBe('keep')
        // A UUID in sixteen bytes: hidden, no row would find its parent.
        ->and($anonymizer->suggestion('people', 'id', 'binary(16)'))->toBe('keep')
        ->and($anonymizer->suggestion('people', 'customer_id', 'blob'))->toBe('keep')
        ->and($anonymizer->suggestion('people', 'photo', 'blob'))->toBe('mask')
        // Types of PostgreSQL that take no invented text.
        ->and($anonymizer->suggestion('people', 'address', 'inet'))->toBe('ipv4')
        ->and($anonymizer->suggestion('people', 'tags', 'text[]'))->toBe('mask')
        ->and($anonymizer->suggestion('people', 'mood', 'enum mood'))->toBe('keep');
});

it('goes by the map as it is saved now, in a worker that answers one request after another', function (): void {
    $anonymizer = service(DatabaseAnonymizer::class);
    $anonymizer->engage(true);

    expect($anonymizer->apply('users', 'nickname', 'ada', false, false, false, 'varchar(40)')['masked'])->toBeFalse();

    // Another worker saves the map.
    is_dir(dirname($anonymizer->path())) || mkdir(dirname($anonymizer->path()), 0755, true);
    file_put_contents($anonymizer->path(), "locale: en_US\ntables:\n  users:\n    nickname: mask\n");
    $anonymizer->reset();

    expect($anonymizer->active())->toBeFalse();
    $anonymizer->engage(true);

    expect($anonymizer->apply('users', 'nickname', 'ada', false, false, false, 'varchar(40)')['masked'])->toBeTrue();
});

it('writes the replacements in the locale the admin picks, with that locale\'s own formatters', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    anonymizerDatabase();

    $anonymizer = service(DatabaseAnonymizer::class);

    expect($anonymizer->locale())->toBe('en_US')
        ->and($anonymizer->locales())->toHaveKeys(['it_IT', 'en_US', 'fr_FR', 'de_DE'])
        ->and($anonymizer->localFormatters('it_IT'))->toHaveKeys(['taxId', 'vatId'])
        ->and($anonymizer->localFormatters('fr_FR'))->toHaveKey('nir')
        ->and($anonymizer->localFormatters('en_US'))->not->toHaveKey('taxId');

    $this->get('/partitura/anonymization')->assertOk()
        ->assertSee('Language of the replacements', false)
        ->assertSee('<optgroup label="Person">', false)
        ->assertSee('<optgroup label="Internet">', false)
        ->assertSee('value="it_IT"', false)
        ->assertDontSee('Only in it_IT', false);

    dashboardPost('/partitura/anonymization/locale', ['locale' => 'xx_XX'])->assertSessionHas('partitura_error');
    dashboardPost('/partitura/anonymization/locale', ['locale' => 'it_IT'])->assertSessionHas('partitura_success');

    $this->get('/partitura/anonymization')->assertOk()
        ->assertSee('<optgroup label="Only in it_IT">', false)
        ->assertSee('value="taxId"', false);

    dashboardPost('/partitura/anonymization', ['table' => 'users', 'columns' => ['bio' => 'taxId']])->assertSessionHas('partitura_success');

    $map = (string) file_get_contents(service(DatabaseAnonymizer::class)->path());
    expect($map)->toContain('locale: it_IT')->toContain('bio: taxId');

    test()->refresh();
    $italian = service(DatabaseAnonymizer::class);
    $italian->engage(true);

    expect($italian->apply('users', 'bio', 'Machines', false, false, false, 'text')['value'])->toMatch('/^[A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]$/');

    // Back to a locale without that formatter: the line is dropped, the default applies again.
    dashboardPost('/partitura/anonymization/locale', ['locale' => 'en_US'])->assertSessionHas('partitura_success');
    expect((string) file_get_contents(service(DatabaseAnonymizer::class)->path()))->toContain('locale: en_US')->not->toContain('taxId');
});

it('offers only keep or hide for an enumeration or a flag', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    anonymizerDatabase();
    service(DatabaseConnections::class)->connection()->executeStatement('CREATE TABLE memberships (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, active BOOLEAN DEFAULT 1 NOT NULL, "plan" VARCHAR(255) NOT NULL)');

    dashboardPost('/partitura/anonymization', ['table' => 'memberships', 'columns' => ['active' => 'word']])
        ->assertSessionHas('partitura_error');
    dashboardPost('/partitura/anonymization', ['table' => 'memberships', 'columns' => ['active' => 'mask', 'plan' => 'keep']])
        ->assertSessionHas('partitura_success');

    expect((string) file_get_contents(service(DatabaseAnonymizer::class)->path()))->toContain('active: mask')->toContain('plan: keep');
});

it('saves one table of the map and refuses a formatter it does not know', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    anonymizerDatabase();

    $this->get('/partitura/anonymization')->assertOk()
        ->assertSee('Anonymization')
        ->assertSee('>Anonymization</a>', false)
        ->assertSee('users')
        ->assertSee('Always hidden')
        ->assertSee('Default — Email', false)
        ->assertSee('.partitura/anonymization.yaml', false);

    dashboardPost('/partitura/anonymization', [
        'table' => 'users',
        'columns' => ['name' => 'keep', 'email' => '', 'no-such-column' => 'word'],
    ])->assertSessionHas('partitura_success');

    $path = service(DatabaseAnonymizer::class)->path();
    $yaml = (string) file_get_contents($path);

    expect($yaml)->toContain('name: keep')->not->toContain('email:')->not->toContain('no-such-column')
        ->and(array_column(service(AuthAuditService::class)->entries(), 'event'))->toContain('anonymization.saved');

    dashboardPost('/partitura/anonymization', [
        'table' => 'users',
        'columns' => ['email' => 'system'],
    ])->assertSessionHas('partitura_error');

    expect((string) file_get_contents($path))->toContain('name: keep')->not->toContain('system');

    dashboardPost('/partitura/anonymization', [
        'table' => 'not_a_table',
        'columns' => ['name' => 'keep'],
    ])->assertSessionHas('partitura_error');

    dashboardUser('dev', 'correct-horse-battery', 'dev');
    sharedHost();
    signInDashboard('dev')->assertRedirect('/partitura');
    $this->get('/partitura/anonymization')->assertForbidden();
    dashboardPost('/partitura/anonymization', [
        'table' => 'users',
        'columns' => ['email' => 'keep'],
    ])->assertForbidden();

    expect((string) file_get_contents($path))->toContain('name: keep')->not->toContain('email:');
});

it('anonymizes the rows a developer sees in production and a download asked to anonymize', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    anonymizerDatabase();

    $this->get('/partitura/database/users')->assertOk()
        ->assertSee('ada@example.test')
        ->assertSee('Ada Lovelace')
        ->assertSee('Preview the anonymized rows', false)
        ->assertDontSee('hash-of-ada-s3cret')
        ->assertDontSee('remember-ada-token');

    $this->get('/partitura/database/users?anonymize=1')->assertOk()
        ->assertSee('These rows are anonymized', false)
        ->assertSee('3 rows', false)
        ->assertDontSee('rows found', false)
        ->assertDontSee('ada@example.test')
        ->assertDontSee('Ada Lovelace')
        ->assertDontSee('Machines')
        ->assertDontSee('{"theme":"dark"', false)
        ->assertDontSee('hash-of-ada-s3cret');

    // The next page of a preview is a preview too.
    option('database_viewer.per_page', 2);
    $this->get('/partitura/database/users?anonymize=1')->assertOk()
        ->assertSee('/partitura/database/users?anonymize=1&amp;page=2', false);
    option('database_viewer.per_page', 50);

    $this->get('/partitura/database/users?anonymize=1&q=Ada')->assertOk()
        ->assertSee('3 rows', false)
        ->assertDontSee('ada@example.test');

    $this->get('/partitura/database/users?anonymize=1&where=email&is=ada@example.test')->assertOk()
        ->assertSee('3 rows', false)
        ->assertDontSee('1 row', false);

    $sql = $this->get('/partitura/database-export/sql?anonymize=1')->assertOk()->streamedContent();

    expect($sql)->not->toContain('ada@example.test')
        ->not->toContain('Ada Lovelace')
        ->not->toContain('hash-of-ada-s3cret')
        ->not->toContain('remember-ada-token')
        ->toContain('anonymized');

    expect($this->get('/partitura/database-export/sql')->streamedContent())
        ->toContain('ada@example.test')
        ->not->toContain('Rows:        anonymized');

    $seeders = implode("\n", anonymizedZip($this->get('/partitura/database-export/seeders?anonymize=1')->assertOk()->streamedContent()));

    expect($seeders)->not->toContain('ada@example.test')
        ->not->toContain('Ada Lovelace')
        ->not->toContain('hash-of-ada-s3cret')
        ->toContain('anonymized');

    $migrations = anonymizedZip($this->get('/partitura/database-export/migrations?anonymize=1')->assertOk()->streamedContent());

    expect($migrations)->toHaveKey('migrations/ANONYMIZATION.txt')
        ->and(implode("\n", $migrations))->not->toContain('ada@example.test');

    expect(anonymizedZip($this->get('/partitura/database-export/migrations')->assertOk()->streamedContent()))
        ->not->toHaveKey('migrations/ANONYMIZATION.txt');

    dashboardPost('/partitura/anonymization', [
        'table' => 'users',
        'columns' => ['name' => 'keep'],
    ])->assertSessionHas('partitura_success');

    $this->get('/partitura/database/users?anonymize=1')->assertOk()
        ->assertSee('Ada Lovelace')
        ->assertDontSee('ada@example.test');

    dashboardUser('dev', 'correct-horse-battery', 'dev');
    dashboardUser('root', 'correct-horse-battery', 'admin');
    forcedProduction();

    signInDashboard('dev')->assertRedirect('/partitura/two-factor/setup');
    $this->get('/partitura/two-factor/setup')->assertOk();
    dashboardPost('/partitura/two-factor/setup', ['code' => totpCode(totpSetupSecret())])->assertRedirect('/partitura');

    $this->get('/partitura/database')->assertOk()->assertSee('These rows are anonymized', false);
    $this->get('/partitura/database/users')->assertOk()
        ->assertSee('Ada Lovelace')
        ->assertDontSee('ada@example.test')
        ->assertDontSee('Preview the anonymized rows', false);
    $this->get('/partitura/database/users?q=ada@example.test')->assertOk()
        ->assertSee('3 rows', false)
        ->assertDontSee('ada@example.test');
    $this->get('/partitura/anonymization')->assertForbidden();

    expect($this->get('/partitura/database-export/sql')->streamedContent())->not->toContain('ada@example.test');

    dashboardPost('/partitura/logout');

    signInDashboard('root')->assertRedirect('/partitura/two-factor/setup');
    $this->get('/partitura/two-factor/setup')->assertOk();
    dashboardPost('/partitura/two-factor/setup', ['code' => totpCode(totpSetupSecret())])->assertRedirect('/partitura');

    $this->get('/partitura/database/users')->assertOk()
        ->assertSee('ada@example.test')
        ->assertSee('Ada Lovelace');
    $this->get('/partitura/anonymization')->assertOk();
});
