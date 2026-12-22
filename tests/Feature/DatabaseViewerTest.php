<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Partitura\Service\DatabaseAnonymizer;
use Partitura\Service\DatabaseConnections;
use Partitura\Service\DatabaseDiagramPdfWriter;
use Partitura\Service\DatabaseDiagramService;
use Partitura\Service\DatabaseDumpService;
use Partitura\Service\DatabaseMigrationExportService;
use Partitura\Service\DatabaseMigrationService;
use Partitura\Service\DatabaseSchemaReader;
use Partitura\Service\DatabaseSeederExportService;
use Partitura\Service\DatabaseViewerService;
use Partitura\Support\ZipStream;
use Partitura\Tests\Support\ScratchProject;

/**
 * The connection of the application, as it is now.
 */
function viewerConnection(): Connection
{
    $connection = service(DatabaseConnections::class)->connection();
    assert($connection !== null);

    return $connection;
}

/**
 * A database with the shape of a small application, as Doctrine makes it:
 * users with credentials, posts that point at them, and a view.
 */
function viewerDatabase(): Connection
{
    $connection = viewerConnection();

    foreach ([
        'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, email VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, remember_token VARCHAR(100) DEFAULT NULL, bio CLOB DEFAULT NULL, settings CLOB DEFAULT NULL, avatar BLOB DEFAULT NULL)',
        'CREATE UNIQUE INDEX users_email_unique ON users (email)',
        'CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, user_id INTEGER NOT NULL, title VARCHAR(255) NOT NULL, published BOOLEAN DEFAULT 0 NOT NULL, CONSTRAINT FK_885DBAFAA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        'CREATE INDEX IDX_885DBAFAA76ED395 ON posts (user_id)',
        'CREATE VIEW published_posts as select id, title from posts where published = 1',
    ] as $statement) {
        $connection->executeStatement($statement);
    }

    foreach ([
        ['name' => 'Ada Lovelace', 'email' => 'ada@example.test', 'password' => 'hash-of-ada-s3cret', 'remember_token' => 'remember-ada-token', 'settings' => '{"theme":"dark","beta":true}', 'avatar' => "\x89PNG\r\n\x1a\n\x00\x00"],
        ['name' => 'Grace Hopper', 'email' => 'grace@example.test', 'password' => 'hash-of-grace-s3cret', 'bio' => str_repeat('Compilers. ', 40)],
        ['name' => 'Alan Turing', 'email' => 'alan@example.test', 'password' => 'hash-of-alan-s3cret', 'bio' => 'Machines'],
    ] as $row) {
        $connection->insert('users', $row, ['avatar' => ParameterType::LARGE_OBJECT]);
    }

    $connection->insert('posts', ['user_id' => 1, 'title' => 'Notes on the Analytical Engine', 'published' => 1]);
    $connection->insert('posts', ['user_id' => 2, 'title' => 'The first bug', 'published' => 0]);

    return $connection;
}

/**
 * The application on a PostgreSQL that does not answer.
 */
function unreachableDatabase(string $password = 'secret'): void
{
    test()->variable('DATABASE_URL', 'postgresql://shop:'.$password.'@127.0.0.1:1/shop?serverVersion=16');
}

/**
 * What a zip holds, by path — read with the extension, which the writer
 * of the package does without.
 *
 * @return array<string, string>
 */
function unzipped(string $bytes): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'lp-zip-');
    file_put_contents($file, $bytes);

    $zip = new ZipArchive();
    $files = [];

    try {
        expect($zip->open($file, ZipArchive::CHECKCONS))->toBeTrue();

        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $files[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
        }

        $zip->close();
    } finally {
        unlink($file);
    }

    return $files;
}

/**
 * An empty database beside the one the viewer reads: where the migrations
 * and the fixtures of a download run.
 */
function emptyDatabase(): Connection
{
    return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
}

/**
 * Run the migrations of a download, up to the last or back to none.
 *
 * @param array<string, string> $files
 */
function runMigrations(Connection $connection, array $files, bool $up = true): void
{
    static $folders = [];

    // A class is declared once for the process: each download gets a namespace of its own.
    $namespace = 'Downloaded'.substr(md5(serialize($files)), 0, 8);
    $folder = $folders[$namespace] ??= ScratchProject::cache().'/'.$namespace;

    if (!is_dir($folder)) {
        mkdir($folder);

        foreach ($files as $path => $contents) {
            file_put_contents($folder.'/'.basename($path), str_replace('namespace DoctrineMigrations;', 'namespace '.$namespace.';', $contents));
        }
    }

    $doctrine = DependencyFactory::fromConnection(new ConfigurationArray(['migrations_paths' => [$namespace => $folder]]), new ExistingConnection($connection));
    $doctrine->getMetadataStorage()->ensureInitialized();
    $plan = $doctrine->getMigrationPlanCalculator()->getPlanUntilVersion($doctrine->getVersionAliasResolver()->resolveVersionAlias($up ? 'latest' : 'first'));
    $doctrine->getMigrator()->migrate($plan, new MigratorConfiguration());
}

/**
 * The columns, the indexes, and the foreign keys of some tables.
 *
 * @param list<string> $tables
 *
 * @return array<string, array<int, mixed>>
 */
function describedTables(Connection $connection, array $tables): array
{
    $reader = service(DatabaseSchemaReader::class);
    $described = [];

    foreach ($tables as $table) {
        $object = ['raw' => $table, 'schema' => null];
        $indexes = $reader->indexes($connection, $object);
        usort($indexes, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        $described[$table] = [$reader->columns($connection, $object), $indexes, $reader->foreignKeys($connection, $object)];
    }

    return $described;
}

/**
 * The lines a migration gets for columns as an engine describes them.
 *
 * @param list<array<string, mixed>> $columns
 *
 * @return list<string>
 */
function columnLines(string $engine, array $columns): array
{
    $export = new class(service(DatabaseViewerService::class), service(DatabaseDumpService::class), service(DatabaseMigrationService::class), service(DatabaseConnections::class), service(DatabaseSchemaReader::class)) extends DatabaseMigrationExportService {
        public function lines(string $engine, array $column): array
        {
            $platform = match ($engine) {
                'pgsql' => new PostgreSQLPlatform(),
                'sqlsrv' => new SQLServerPlatform(),
                default => new MySQLPlatform(),
            };

            return $this->column($column, $engine, $platform, null, null);
        }
    };

    return array_merge(...array_map(static fn (array $column): array => $export->lines($engine, $column + [
        'nullable' => false,
        'default' => null,
        'expression' => false,
        'auto_increment' => false,
        'comment' => null,
        'generation' => null,
        'identity' => null,
        'on_update' => null,
        'collation' => null,
    ]), $columns));
}

it('lists the tables and views of the connection in .env', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    viewerDatabase();

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('Database', false)
        ->assertSee('SQLite', false)
        ->assertSee('Connection <code>default</code>', false)
        ->assertSee('/partitura/database/users', false)
        ->assertSee('/partitura/database/posts', false)
        ->assertSee('/partitura/database/published_posts', false)
        ->assertSee('2 tables', false)
        ->assertSee('1 view', false);

    $html = $this->get('/partitura')->assertOk()->getContent();

    expect($html)->toContain('>Database</a>')
        ->and(strpos($html, '>File manager</a>'))->toBeLessThan(strpos($html, '>Database</a>'))
        ->and(strpos($html, '>Database</a>'))->toBeLessThan(strpos($html, '>Git</a>'));
});

it('shows the rows of a table with the credentials hidden', function (): void {
    viewerDatabase();

    $this->get('/partitura/database/users')
        ->assertOk()
        ->assertSee('Ada Lovelace', false)
        ->assertSee('grace@example.test', false)
        ->assertSee('3 rows', false)
        ->assertSee('Rows 1–3 of 3', false)
        ->assertSee(DatabaseViewerService::MASK, false)
        ->assertSee('NULL', false)
        // binary as hex, a long value cut in the grid
        ->assertSee('0x89504E470D0A1A0A0000', false)
        ->assertSee('Compilers. Compilers.', false)
        ->assertDontSee('hash-of-ada-s3cret', false)
        ->assertDontSee('remember-ada-token', false);
});

it('pages, sorts, searches, and filters the rows', function (): void {
    viewerDatabase();
    option('database_viewer.per_page', 2);

    $this->get('/partitura/database/users')
        ->assertOk()
        ->assertSee('Rows 1–2 of 3', false)
        ->assertSee('Page 1 of 2', false)
        ->assertDontSee('Alan Turing', false);

    $this->get('/partitura/database/users?page=2')
        ->assertOk()
        ->assertSee('Rows 3–3 of 3', false)
        ->assertSee('Alan Turing', false);

    // A page past the end shows the last one.
    $this->get('/partitura/database/users?page=99')->assertOk()->assertSee('Alan Turing', false);

    $html = $this->get('/partitura/database/users?sort=name&dir=desc')->assertOk()->getContent();
    expect(strpos($html, 'Grace Hopper'))->toBeLessThan(strpos($html, 'Alan Turing'))
        ->and($html)->not->toContain('Ada Lovelace');

    $this->get('/partitura/database/users?q=hopper')
        ->assertOk()
        ->assertSee('Grace Hopper', false)
        ->assertDontSee('Ada Lovelace', false)
        ->assertSee('1 row found', false);

    $this->get('/partitura/database/posts?where=user_id&is=2')
        ->assertOk()
        ->assertSee('The first bug', false)
        ->assertDontSee('Notes on the Analytical Engine', false)
        ->assertSee('user_id = 2', false);
});

it('never searches, sorts, or filters on a hidden column', function (): void {
    viewerDatabase();

    // Probing a password by search finds nothing.
    $this->get('/partitura/database/users?q=s3cret')
        ->assertOk()
        ->assertSee('No row matches.', false);

    // A filter on it is ignored: every row comes back.
    $this->get('/partitura/database/users?where=password&is=hash-of-ada-s3cret')
        ->assertOk()
        ->assertSee('3 rows', false)
        ->assertDontSee('password = ', false);

    // A sort on it is ignored: the primary key order stays.
    $html = $this->get('/partitura/database/users?sort=password&dir=desc')->assertOk()->getContent();
    expect(strpos($html, 'Ada Lovelace'))->toBeLessThan(strpos($html, 'Alan Turing'));
});

it('links a foreign key to the row it points at', function (): void {
    viewerDatabase();

    $this->get('/partitura/database/posts')
        ->assertOk()
        ->assertSee('/partitura/database/users?where=id&amp;is=1', false);

    $this->get('/partitura/database/users?where=id&is=1')
        ->assertOk()
        ->assertSee('Ada Lovelace', false)
        ->assertDontSee('Grace Hopper', false);
});

it('describes the structure of a table', function (): void {
    viewerDatabase();

    $this->get('/partitura/database/posts?tab=structure')
        ->assertOk()
        ->assertSee('Columns', false)
        ->assertSee('user_id', false)
        ->assertSee('Primary', false)
        ->assertSee('Foreign keys', false)
        ->assertSee('→ users.id', false)
        ->assertSee('/partitura/database/users', false);

    $this->get('/partitura/database/users?tab=structure')
        ->assertOk()
        ->assertSee('users_email_unique', false)
        ->assertSee('Values hidden', false);
});

it('draws the database as a diagram, a line for each foreign key', function (): void {
    viewerDatabase();

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('/partitura/database?view=diagram', false)
        ->assertDontSee('data-db-erd-svg', false);

    $html = $this->get('/partitura/database?view=diagram')
        ->assertOk()
        ->assertSee('data-db-erd-svg', false)
        ->assertSee('data-table="users"', false)
        ->assertSee('data-table="posts"', false)
        ->assertSee('data-table="published_posts"', false)
        ->assertSee('data-from="posts" data-to="users"', false)
        ->assertSee('posts.user_id → users.id', false)
        ->assertSee('/partitura/database/posts', false)
        ->assertSee('remember_token', false)
        ->assertSee('1 foreign key', false)
        // the structure, never a row
        ->assertDontSee('Ada Lovelace', false)
        ->assertDontSee('hash-of-ada-s3cret', false)
        ->getContent();

    expect(substr_count($html, 'class="db-erd-edge"'))->toBe(1);

    // Keys only: the columns no key touches are counted, not drawn.
    $this->get('/partitura/database?view=diagram&columns=keys')
        ->assertOk()
        ->assertSee('user_id', false)
        ->assertSee('+ 7 columns', false)
        ->assertDontSee('remember_token', false);
});

it('stands a table to the right of the ones it points at', function (): void {
    $table = static fn (string $key, array $columns, array $points = []): array => [
        'key' => $key,
        'name' => $key,
        'kind' => 'table',
        'columns' => array_map(static fn (string $column): array => [
            'name' => $column,
            'type' => 'integer',
            'primary' => $column === 'id',
            'foreign' => isset($points[$column]),
        ], $columns),
        'foreign_keys' => array_map(static fn (string $column, string $to): array => [
            'columns' => [$column],
            'key' => $to,
            'foreign_columns' => ['id'],
        ], array_keys($points), array_values($points)),
    ];

    $diagram = service(DatabaseDiagramService::class)->layout([
        $table('comments', ['id', 'post_id', 'user_id', 'body'], ['post_id' => 'posts', 'user_id' => 'users']),
        $table('posts', ['id', 'user_id', 'title'], ['user_id' => 'users']),
        $table('users', ['id', 'name', 'team_id'], ['team_id' => 'teams']),
        // a circle, and a table that points at itself: neither goes round for ever
        $table('teams', ['id', 'owner_id', 'parent_id'], ['owner_id' => 'users', 'parent_id' => 'teams']),
        $table('cache', ['key', 'value']),
        $table('orphans', ['id', 'gone_id'], ['gone_id' => 'not_in_the_database']),
    ]);

    $nodes = array_column($diagram['nodes'], null, 'key');

    expect($nodes['posts']['x'])->toBeGreaterThan($nodes['users']['x'] + $nodes['users']['w'])
        ->and($nodes['comments']['x'])->toBeGreaterThan($nodes['posts']['x'] + $nodes['posts']['w'])
        ->and($diagram['edges'])->toHaveCount(6)
        ->and($diagram['related'])->toBe(4)
        // no foreign key reaches them: under the rest, with their own heading
        ->and($nodes['cache']['y'])->toBeGreaterThan($nodes['comments']['y'] + $nodes['comments']['h'])
        ->and($nodes['orphans']['y'])->toBe($nodes['cache']['y'])
        ->and($diagram['labels'][0]['text'])->toBe('No foreign key');

    // Every box is inside the drawing and none lies over another.
    foreach ($nodes as $a) {
        expect($a['x'] + $a['w'])->toBeLessThanOrEqual($diagram['width'])
            ->and($a['y'] + $a['h'])->toBeLessThanOrEqual($diagram['height']);

        foreach ($nodes as $b) {
            if ($a['key'] !== $b['key']) {
                $apart = $b['x'] >= $a['x'] + $a['w'] || $a['x'] >= $b['x'] + $b['w'] || $b['y'] >= $a['y'] + $a['h'] || $a['y'] >= $b['y'] + $b['h'];

                expect($apart)->toBeTrue($a['key'].' lies over '.$b['key']);
            }
        }
    }

    // A line leaves the foreign key's own row and ends on the row it references.
    $edge = collect($diagram['edges'])->firstWhere('label', 'posts.user_id → users.id');
    $row = collect($nodes['posts']['rows'])->firstWhere('name', 'user_id');
    $target = collect($nodes['users']['rows'])->firstWhere('name', 'id');

    expect($edge['y'])->toBe($row['y'])
        ->and($edge['x'])->toBe($nodes['posts']['x'])
        ->and($edge['path'])->toEndWith(($nodes['users']['x'] + $nodes['users']['w']).' '.$target['y']);
});

it('does not draw a database of too many tables', function (): void {
    viewerDatabase();

    $viewer = new class(service(DatabaseConnections::class), service(DatabaseAnonymizer::class), service(DatabaseSchemaReader::class)) extends DatabaseViewerService {
        public function overview(): array
        {
            return ['objects' => array_fill(0, DatabaseDiagramService::LIMIT + 1, ['key' => 't', 'name' => 't', 'kind' => 'table'])] + parent::overview();
        }

        public function schema(): array
        {
            throw new LogicException('Too many tables to read.');
        }
    };

    expect((new DatabaseDiagramService($viewer))->diagram()['diagram'])->toBeNull();
});

/**
 * What a PDF of the diagram draws, after checking the file holds together:
 * every object where the table at its end says it is.
 */
function diagramDrawing(string $pdf): string
{
    expect($pdf)->toStartWith('%PDF-1.4')->toEndWith("%%EOF\n")
        ->and(preg_match('/startxref\n(\d+)\n%%EOF/', $pdf, $start))->toBe(1)
        ->and(substr($pdf, (int) $start[1], 4))->toBe('xref')
        ->and(preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $entries))->toBe(7);

    foreach ($entries[1] as $index => $offset) {
        expect(substr($pdf, (int) $offset, strlen(($index + 1).' 0 obj')))->toBe(($index + 1).' 0 obj');
    }

    expect(preg_match('/\/Length (\d+) \/Filter \/FlateDecode >>\nstream\n(.*)\nendstream/s', $pdf, $stream))->toBe(1)
        ->and(strlen($stream[2]))->toBe((int) $stream[1]);

    return (string) gzuncompress($stream[2]);
}

it('downloads the diagram as a PDF of one page', function (): void {
    viewerDatabase();

    $this->get('/partitura/database?view=diagram')
        ->assertOk()
        ->assertSee('/partitura/database-diagram.pdf"', false)
        ->assertSee('Download PDF', false);

    $this->get('/partitura/database?view=diagram&columns=keys')
        ->assertOk()
        ->assertSee('/partitura/database-diagram.pdf?columns=keys', false);

    $response = $this->get('/partitura/database-diagram.pdf')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('-diagram-')->toContain('.pdf');

    $pdf = (string) $response->getContent();
    $drawing = diagramDrawing($pdf);

    expect($pdf)->toContain('/Count 1')->toContain('/BaseFont /Courier')
        ->and($drawing)->toContain('(users) Tj')
        ->toContain('(posts) Tj')
        ->toContain('(user_id) Tj')
        ->toContain('(remember_token) Tj')
        ->toContain('(published_posts) Tj')
        ->toContain('(VIEW) Tj')
        ->toContain('2 tables')
        ->toContain('1 foreign key')
        // one line, with its arrow and the dot where it leaves the column
        ->and(substr_count($drawing, ' c S'))->toBe(1)
        // the structure, never a row
        ->and($drawing)->not->toContain('Ada')->not->toContain('s3cret');

    $drawing = diagramDrawing((string) $this->get('/partitura/database-diagram.pdf?columns=keys')->assertOk()->getContent());

    expect($drawing)->toContain('(user_id) Tj')
        ->toContain('(+ 7 columns) Tj')
        ->not->toContain('remember_token');
});

it('writes into the PDF only what its fonts can say, on a page a reader can open', function (): void {
    $node = [
        'key' => 'a', 'label' => 'a(b)\\c è 日本', 'kind' => 'table', 'x' => 24, 'y' => 24, 'w' => 200, 'h' => 58, 'head' => 30,
        'rows' => [['name' => 'id', 'label' => 'id', 'type' => 'integer', 'mark' => 'PK', 'foreign' => false, 'y' => 68]],
    ];

    $pdf = service(DatabaseDiagramPdfWriter::class)->write(['width' => 40000, 'height' => 900, 'nodes' => [$node], 'edges' => [], 'labels' => []], 'shop (live)');
    $drawing = diagramDrawing($pdf);

    expect($drawing)->toContain('(a\\(b\\)\\\\c '."\xE8".' ??) Tj')
        ->and($pdf)->toContain('/Title (shop \\(live\\))')
        // a page is at most 200 inches a side
        ->and(preg_match('/\/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $box))->toBe(1)
        ->and((float) $box[1])->toBeLessThanOrEqual(14400.0)
        ->and((float) $box[2])->toBeGreaterThan(0.0);
});

it('offers no PDF when there is nothing to draw or the page is off', function (): void {
    $this->get('/partitura/database-diagram.pdf')
        ->assertRedirect('/partitura/database')
        ->assertSessionHas('partitura_error');

    option('database_viewer.enabled', false);

    $this->get('/partitura/database-diagram.pdf')->assertNotFound();
});

it('lists the migrations that ran and the ones still to run', function (): void {
    $connection = viewerDatabase();

    foreach (['20240110090000' => 'Create the orders', '20240220090000' => '', '20240330090000' => 'Create the invoices'] as $version => $about) {
        ScratchProject::write('migrations/Version'.$version.'.php', "<?php\n\nnamespace DoctrineMigrations;\n\nfinal class Version{$version} extends \\Doctrine\\Migrations\\AbstractMigration\n{\n    public function getDescription(): string\n    {\n        return '{$about}';\n    }\n}\n");
    }

    // Before the first `migrate`: no table, so every file is still to run.
    $this->get('/partitura/database')->assertOk()->assertSee('/partitura/database?view=migrations', false);

    $this->get('/partitura/database?view=migrations')
        ->assertOk()
        ->assertSee('Create the orders', false)
        ->assertSee('Version20240110090000', false)
        ->assertSee('is not there yet', false)
        ->assertDontSee('badge-done">Ran<', false);

    $status = service(DatabaseMigrationService::class)->status();

    expect($status['installed'])->toBeFalse()
        ->and($status['table'])->toBe('doctrine_migration_versions')
        ->and($status['ran'])->toBe(0)
        ->and($status['last'])->toBeNull()
        ->and($status['pending'])->toBe(3);

    $connection->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) NOT NULL, executed_at DATETIME DEFAULT NULL, execution_time INTEGER DEFAULT NULL, PRIMARY KEY(version))');

    foreach (['20240110090000' => '2024-01-11 08:00:00', '20240220090000' => '2024-02-21 08:00:00', '20231201090000' => '2023-12-02 08:00:00'] as $version => $moment) {
        $connection->insert('doctrine_migration_versions', ['version' => 'DoctrineMigrations\Version'.$version, 'executed_at' => $moment, 'execution_time' => 12]);
    }

    // The next request, also in a worker that keeps its services.
    service(DatabaseViewerService::class)->reset();
    $status = service(DatabaseMigrationService::class)->status();
    $byName = array_column($status['migrations'], null, 'name');

    expect($status['installed'])->toBeTrue()
        ->and($status['error'])->toBeNull()
        ->and($status['ran'])->toBe(2)
        ->and($status['missing'])->toBe(1)
        ->and($status['last'])->toStartWith('2024-02-21 08:00')
        ->and($byName['DoctrineMigrations\Version20240110090000'])->toMatchArray(['state' => 'ran', 'date' => '2024-01-10', 'title' => 'Create the orders', 'execution_time' => 12, 'path' => 'migrations/Version20240110090000.php'])
        ->and($byName['DoctrineMigrations\Version20240330090000'])->toMatchArray(['state' => 'pending', 'executed_at' => null])
        ->and($byName['DoctrineMigrations\Version20231201090000'])->toMatchArray(['state' => 'missing', 'path' => null])
        // what is still to run comes first
        ->and(array_column($status['migrations'], 'state'))->toBe(['pending', 'ran', 'ran', 'missing']);

    $html = $this->get('/partitura/database?view=migrations')
        ->assertOk()
        ->assertSee('badge-done">Ran<', false)
        ->assertSee('badge-in-progress">Pending<', false)
        ->assertSee('Ran · file gone', false)
        ->assertSee('2 ran', false)
        ->assertDontSee('is not there yet', false)
        ->getContent();

    expect(strpos($html, 'Version20240330090000'))->toBeLessThan(strpos($html, 'Version20240220090000'))
        ->and(strpos($html, 'Version20240220090000'))->toBeLessThan(strpos($html, 'Version20240110090000'));

    // Nothing was migrated by looking.
    expect($connection->fetchOne('select count(*) from doctrine_migration_versions'))->toEqual(3);
});

it('reads the folder and the table of the migrations from the configuration of the project', function (): void {
    ScratchProject::write('config/packages/doctrine_migrations.yaml', "doctrine_migrations:\n    migrations_paths:\n        'Shop\\Migrations': '%kernel.project_dir%/database/versions'\n    storage:\n        table_storage:\n            table_name: 'shop_versions'\n");
    ScratchProject::write('database/versions/Version20240110090000.php', "<?php\n\nnamespace Shop\\Migrations;\n\nfinal class Version20240110090000 extends \\Doctrine\\Migrations\\AbstractMigration {}\n");

    $status = service(DatabaseMigrationService::class)->status();

    expect($status['table'])->toBe('shop_versions')
        ->and(array_column($status['migrations'], 'name'))->toBe(['Shop\Migrations\Version20240110090000'])
        ->and(service(DatabaseMigrationExportService::class)->target())->toBe(['folder' => 'database/versions', 'namespace' => 'Shop\Migrations']);
});

it('offers the migrations of a database with no table yet, and no diagram', function (): void {
    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('The database has no tables yet', false)
        ->assertSee('/partitura/database?view=migrations', false)
        ->assertDontSee('/partitura/database?view=diagram', false);

    $this->get('/partitura/database?view=diagram')
        ->assertOk()
        ->assertSee('The database has no tables yet', false);

    $this->get('/partitura/database?view=migrations')->assertOk();
});

it('reads a view like a table', function (): void {
    viewerDatabase();

    $this->get('/partitura/database/published_posts')
        ->assertOk()
        ->assertSee('View', false)
        ->assertSee('Notes on the Analytical Engine', false)
        ->assertDontSee('The first bug', false);
});

it('answers 404 for a table the connection does not hold', function (): void {
    viewerDatabase();

    $this->get('/partitura/database/missing')->assertNotFound();
    $this->get('/partitura/database/users;drop table users')->assertNotFound();
    $this->get('/partitura/database/sqlite_master')->assertNotFound();

    expect(viewerConnection()->fetchOne('select count(*) from users'))->toEqual(3);
});

it('reads the connection it is told to, and says so when there is none of that name', function (): void {
    $this->application(['doctrine' => ['dbal' => ['default_connection' => 'default', 'connections' => ['reports' => ['url' => 'sqlite:///%kernel.project_dir%/var/reports.sqlite']]]]]);
    viewerDatabase();
    service(DatabaseConnections::class)->connection('reports')->executeStatement('CREATE TABLE totals (id INTEGER PRIMARY KEY NOT NULL, amount INTEGER NOT NULL)');

    option('database_viewer.connection', 'reports');

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('Connection <code>reports</code>', false)
        ->assertSee('/partitura/database/totals', false)
        ->assertDontSee('/partitura/database/users', false);

    option('database_viewer.connection', 'archive');

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('archive', false)
        ->assertDontSee('/partitura/database/users', false)
        ->assertDontSee('Download SQL', false);
});

it('says why when the database cannot be read, without its password', function (): void {
    unreachableDatabase('hunter2-do-not-show');

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('The database cannot be read', false)
        ->assertSee('PostgreSQL', false)
        ->assertSee('127.0.0.1:1', false)
        ->assertDontSee('hunter2-do-not-show', false);

    $this->get('/partitura/database/users')
        ->assertOk()
        ->assertSee('The database cannot be read', false);
});

it('shows a UUID kept in sixteen bytes as the text it stands for, and finds the row by it', function (): void {
    $connection = viewerConnection();
    $customer = '018f2b6e-7c11-7a3e-9d2f-3b5a8c0d1e2f';
    $bytes = (string) hex2bin(str_replace('-', '', $customer));

    $connection->executeStatement('CREATE TABLE customer (id BLOB NOT NULL, nick VARCHAR(40) NOT NULL, PRIMARY KEY(id))');
    $connection->executeStatement('CREATE TABLE invoice (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, customer_id BLOB NOT NULL, FOREIGN KEY (customer_id) REFERENCES customer (id))');
    $connection->executeStatement("INSERT INTO customer (id, nick) VALUES (X'".bin2hex($bytes)."', 'ada'), (X'018f2b6e7c117a3e9d2f3b5a8c0d1e30', 'grace')");
    $connection->executeStatement("INSERT INTO invoice (customer_id) VALUES (X'".bin2hex($bytes)."')");

    $this->get('/partitura/database/invoice')
        ->assertOk()
        ->assertSee($customer, false)
        ->assertSee('/partitura/database/customer?where=id&amp;is='.$customer, false);

    $this->get('/partitura/database/customer?where=id&is='.$customer)
        ->assertOk()
        ->assertSee('ada', false)
        ->assertDontSee('grace', false);
});

it('hides a credential whatever way its column is spelled', function (): void {
    $viewer = service(DatabaseViewerService::class);

    foreach (['password', 'rememberToken', 'remember_token', 'plainPassword', 'apiToken'] as $column) {
        expect($viewer->masked($column))->toBeTrue($column);
    }

    foreach (['name', 'email', 'passenger', 'published'] as $column) {
        expect($viewer->masked($column))->toBeFalse($column);
    }
});

it('shows a cell the way its value reads', function (): void {
    $viewer = service(DatabaseViewerService::class);

    expect($viewer->cell(null))->toMatchArray(['kind' => 'null'])
        ->and($viewer->cell('secret', masked: true))->toMatchArray(['kind' => 'masked', 'text' => DatabaseViewerService::MASK])
        ->and($viewer->cell(true))->toMatchArray(['kind' => 'bool', 'text' => 'true'])
        ->and($viewer->cell(42))->toMatchArray(['kind' => 'number', 'text' => '42'])
        ->and($viewer->cell('12.50', numeric: true))->toMatchArray(['kind' => 'number'])
        ->and($viewer->cell("\xff\xfe\x00"))->toMatchArray(['kind' => 'binary', 'text' => '0xFFFE00'])
        ->and($viewer->cell("two\nlines")['text'])->toBe('two lines')
        ->and($viewer->cell('{"a":1}')['full'])->toBe("{\n    \"a\": 1\n}")
        ->and(mb_strlen($viewer->cell(str_repeat('x', 500))['text']))->toBe(121);

    $stream = fopen('php://memory', 'r+');
    fwrite($stream, 'from a stream');
    rewind($stream);

    expect($viewer->cell($stream)['text'])->toBe('from a stream')
        ->and($viewer->formatBytes(512))->toBe('512 B')
        ->and($viewer->formatBytes(20480))->toBe('20 KB')
        ->and($viewer->formatBytes(1536))->toBe('1.5 KB')
        ->and($viewer->formatBytes(104857600))->toBe('100 MB');
});

it('stays behind the dashboard sign-in on a shared environment, for admins and developers', function (): void {
    viewerDatabase();
    $this->console('partitura:install')->assertSuccessful();

    sharedHost();

    $this->get('/partitura/database')->assertStatus(503);
    $this->get('/partitura/database/users')->assertStatus(503);

    dashboardUser('andrea');
    dashboardUser('pm', 'correct-horse-battery', 'pm');

    $this->get('/partitura/database/users')->assertRedirect('/partitura/login');

    signInDashboard('pm')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertDontSee('>Database</a>', false);
    $this->get('/partitura/database/users')->assertForbidden();
    $this->get('/partitura/database-export/sql')->assertForbidden();
    dashboardPost('/partitura/logout');

    signInDashboard('andrea')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertSee('>Database</a>', false);
    $this->get('/partitura/database/users')->assertOk()->assertSee('Ada Lovelace', false);
});

it('hides the database viewer in production and when it is switched off', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    viewerDatabase();

    option('database_viewer.enabled', false);

    $this->get('/partitura/database')->assertNotFound();
    $this->get('/partitura/database/users')->assertNotFound();
    $this->get('/partitura')->assertOk()->assertDontSee('>Database</a>', false);

    option('database_viewer.enabled', true);
    $this->environment('prod');

    $this->get('/partitura/database')->assertNotFound();
    $this->get('/partitura/database/users')->assertNotFound();
});

it('downloads the database as SQL that builds it again', function (): void {
    viewerDatabase();
    viewerConnection()->executeStatement('delete from posts');
    viewerConnection()->insert('posts', ['id' => 7, 'user_id' => 1, 'title' => "It's \"quoted\"; with a \\ backslash", 'published' => 1]);

    $response = $this->get('/partitura/database.sql')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('.sql')
        ->and($response->headers->get('Content-Type'))->toContain('application/sql');

    $sql = $response->streamedContent();

    expect($sql)->toContain('-- Partitura database dump')
        ->toContain('Driver:      SQLite')
        ->toContain('Credentials: left out')
        ->toContain('users.password')
        ->toContain('users.remember_token')
        ->toContain('CREATE TABLE users')
        ->toContain('INSERT INTO "users"')
        ->toContain('Ada Lovelace')
        ->toContain("X'89504E470D0A1A0A0000'")
        ->toContain('-- Dump complete.')
        ->not->toContain('hash-of-ada-s3cret')
        ->not->toContain('remember-ada-token');

    // Run the file into an empty database: the same tables, rows, and view come back.
    $copy = new PDO('sqlite::memory:');
    $copy->exec($sql);

    expect((int) $copy->query('select count(*) from users')->fetchColumn())->toBe(3)
        ->and($copy->query('select name from users where id = 2')->fetchColumn())->toBe('Grace Hopper')
        ->and($copy->query('select password from users where id = 1')->fetchColumn())->toBe('')
        ->and($copy->query('select remember_token from users where id = 1')->fetchColumn())->toBeNull()
        ->and($copy->query('select avatar from users where id = 1')->fetchColumn())->toBe("\x89PNG\r\n\x1a\n\x00\x00")
        ->and($copy->query('select title from posts where id = 7')->fetchColumn())->toBe("It's \"quoted\"; with a \\ backslash")
        ->and($copy->query('select title from published_posts')->fetchColumn())->toBe("It's \"quoted\"; with a \\ backslash")
        ->and($copy->query("select seq from sqlite_sequence where name = 'posts'")->fetchColumn())->toEqual(7)
        ->and($copy->query("select count(*) from sqlite_master where name = 'users_email_unique'")->fetchColumn())->toEqual(1)
        ->and($copy->query('select "table" from pragma_foreign_key_list(\'posts\')')->fetchColumn())->toBe('users');

    // A second run replaces what the first one made.
    $copy->exec($sql);

    expect((int) $copy->query('select count(*) from users')->fetchColumn())->toBe(3);
});

it('puts the credentials in the dump only when asked, and only on a developer machine', function (): void {
    viewerDatabase();

    $sql = $this->get('/partitura/database.sql?credentials=1')->assertOk()->streamedContent();

    expect($sql)->toContain('hash-of-ada-s3cret')
        ->toContain('remember-ada-token')
        ->toContain('Credentials: included');

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('Download SQL', false)
        ->assertSee('Include passwords and tokens', false);

    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    sharedHost();
    signInDashboard('andrea')->assertRedirect();

    $sql = $this->get('/partitura/database.sql?credentials=1')->assertOk()->streamedContent();

    expect($sql)->not->toContain('hash-of-ada-s3cret')
        ->toContain('Credentials: left out');

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('Download SQL', false)
        ->assertDontSee('Include passwords and tokens', false)
        ->assertSee('Passwords and tokens are left out on a shared host.', false);

    // `development` asks for a sign-in like any shared host, and keeps them out too.
    sharedHost('development');
    signInDashboard('andrea')->assertRedirect();

    expect($this->get('/partitura/database.sql?credentials=1')->assertOk()->streamedContent())
        ->not->toContain('hash-of-ada-s3cret')
        ->toContain('Credentials: left out');
});

it('keeps a dump restorable when a hidden column is unique', function (): void {
    viewerDatabase();

    // A table of API tokens: the token is hidden, required, and unique.
    $connection = viewerConnection();
    $connection->executeStatement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, token VARCHAR(64) NOT NULL)');
    $connection->executeStatement('CREATE UNIQUE INDEX UNIQ_TOKEN ON personal_access_tokens (token)');

    foreach (['ci' => 'a', 'mobile' => 'b', 'cli' => 'c'] as $name => $letter) {
        $connection->insert('personal_access_tokens', ['name' => $name, 'token' => str_repeat($letter, 64)]);
    }

    $sql = $this->get('/partitura/database.sql')->assertOk()->streamedContent();

    expect($sql)->toContain('personal_access_tokens.token')
        ->not->toContain(str_repeat('a', 64));

    $copy = new PDO('sqlite::memory:');
    $copy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $copy->exec($sql);

    $tokens = $copy->query('select token from personal_access_tokens order by id')->fetchAll(PDO::FETCH_COLUMN);

    expect($tokens)->toHaveCount(3)
        ->and(array_unique($tokens))->toHaveCount(3)
        ->and(implode('', $tokens))->not->toContain('aaaa');
});

it('writes for a hidden value what its column takes when null is not allowed', function (): void {
    $dumps = new class(service(DatabaseViewerService::class), service(DatabaseAnonymizer::class), service(DatabaseConnections::class), service(DatabaseSchemaReader::class)) extends DatabaseDumpService {
        public function empty(string $type): bool|int|string
        {
            return $this->nothing(['type' => $type, 'type_name' => (string) strtok($type, '(')]);
        }
    };

    expect($dumps->empty('varchar(255)'))->toBe('')
        ->and($dumps->empty("enum('it''s','open')"))->toBe("it's")
        ->and($dumps->empty('json'))->toBe('{}')
        ->and($dumps->empty('boolean'))->toBeFalse()
        ->and($dumps->empty('int(11)'))->toBe(0)
        ->and($dumps->empty('uuid'))->toBe('00000000-0000-0000-0000-000000000000')
        ->and($dumps->empty('date'))->toBe('2000-01-01')
        ->and($dumps->empty('text[]'))->toBe('{}');
});

it('dumps every row of a table with no primary key, once each', function (): void {
    viewerDatabase();

    // A join table with only a unique index, and a log with nothing at all.
    $connection = viewerConnection();
    $connection->executeStatement('CREATE TABLE role_user (role_id INTEGER NOT NULL, user_id INTEGER NOT NULL)');
    $connection->executeStatement('CREATE UNIQUE INDEX UNIQ_ROLE_USER ON role_user (role_id, user_id)');
    $connection->executeStatement('CREATE TABLE events_log (event VARCHAR(255) NOT NULL, payload CLOB DEFAULT NULL)');
    $connection->executeStatement('WITH RECURSIVE numbers (i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM numbers WHERE i < 2500) INSERT INTO role_user (role_id, user_id) SELECT i % 7, i FROM numbers');

    foreach (['a' => '50% off_season', 'b' => null] as $event => $payload) {
        $connection->insert('events_log', ['event' => $event, 'payload' => $payload]);
    }

    $connection->insert('events_log', ['event' => 'a', 'payload' => '50% off_season']);

    $sql = $this->get('/partitura/database.sql')->assertOk()->streamedContent();

    $copy = new PDO('sqlite::memory:');
    $copy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $copy->exec($sql);

    expect((int) $copy->query('select count(*) from role_user')->fetchColumn())->toBe(2500)
        ->and((int) $copy->query('select count(distinct user_id) from role_user')->fetchColumn())->toBe(2500)
        ->and((int) $copy->query('select count(*) from events_log')->fetchColumn())->toBe(3)
        ->and($sql)->toContain('-- Dump complete.');
});

it('searches for a wildcard character as the character it is', function (): void {
    viewerDatabase();

    foreach (['50% off', 'a_b', '500 items', 'axb'] as $title) {
        viewerConnection()->insert('posts', ['user_id' => 1, 'title' => $title, 'published' => 1]);
    }

    $this->get('/partitura/database/posts?q=50%25')->assertOk()->assertSee('50% off')->assertDontSee('500 items');
    $this->get('/partitura/database/posts?q=a_b')->assertOk()->assertSee('a_b')->assertDontSee('axb');
});

it('offers no dump when the database cannot be read or the page is off', function (): void {
    unreachableDatabase();

    $this->get('/partitura/database')->assertOk()->assertDontSee('Download SQL', false);
    $this->get('/partitura/database.sql')
        ->assertRedirect('/partitura/database')
        ->assertSessionHas('partitura_error');

    option('database_viewer.enabled', false);

    $this->get('/partitura/database.sql')->assertNotFound();
});

it('shows the statement that creates a table, with its indexes, and the one of a view', function (): void {
    viewerDatabase();

    $this->get('/partitura/database/users?tab=structure')
        ->assertOk()
        ->assertSee('Create statement', false)
        ->assertSee('Copy SQL', false)
        ->assertSee('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL', false)
        ->assertSee('CREATE UNIQUE INDEX users_email_unique ON users (email);', false)
        // What builds it, not what empties it or fills it.
        ->assertDontSee('DROP TABLE', false)
        ->assertDontSee('sqlite_sequence', false);

    $this->get('/partitura/database/published_posts?tab=structure')
        ->assertOk()
        ->assertSee('Create statement', false)
        ->assertSee('CREATE VIEW published_posts as select id, title from posts where published = 1;', false);

    // The rows tab does not ask the database for it.
    $this->get('/partitura/database/users')->assertOk()->assertDontSee('Create statement', false);

    $dumps = service(DatabaseDumpService::class);

    expect($dumps->definition('posts'))->toHaveCount(2)
        ->and($dumps->definition('posts')[0])->toStartWith('CREATE TABLE posts')->not->toEndWith(';')
        ->and($dumps->definition('posts')[1])->toStartWith('CREATE INDEX IDX_885DBAFAA76ED395')
        ->and($dumps->definition('no_such_table'))->toBe([]);
});

it('offers each row as an INSERT statement, without what the page hides', function (): void {
    viewerDatabase();
    viewerConnection()->update('posts', ['title' => "It's \"quoted\"; with a \\ backslash"], ['id' => 1]);

    $html = $this->get('/partitura/database/users')
        ->assertOk()
        ->assertSee('Copy as JSON', false)
        ->assertSee('data-db-insert>Copy as SQL INSERT</button>', false)
        ->assertDontSee('hash-of-ada-s3cret', false)
        ->assertDontSee('remember-ada-token', false)
        ->getContent();

    preg_match('#<script type="application/json" id="db-rows">(.*?)</script>#s', $html, $match);
    $statements = json_decode($match[1], true)['sql'];

    expect($statements)->toHaveCount(3)
        ->and($statements[0])->toContain('-- Left out, as the page hides them: password, remember_token')
        ->toContain('INSERT INTO "users" ("id", "name", "email", "password", "remember_token", "bio", "settings", "avatar") VALUES')
        ->toContain("(1, 'Ada Lovelace', 'ada@example.test', '', NULL, NULL, '{\"theme\":\"dark\",\"beta\":true}', X'89504E470D0A1A0A0000');");

    preg_match('#<script type="application/json" id="db-rows">(.*?)</script>#s', $this->get('/partitura/database/posts')->assertOk()->getContent(), $match);
    $posts = json_decode($match[1], true)['sql'];

    // Into a database with the same tables and no rows: each statement puts its row back.
    $copy = new PDO('sqlite::memory:');
    $copy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $copy->exec($this->get('/partitura/database-export/sql?only=structure')->assertOk()->streamedContent());

    foreach ([...$statements, ...$posts] as $statement) {
        $copy->exec($statement);
    }

    expect((int) $copy->query('select count(*) from users')->fetchColumn())->toBe(3)
        ->and($copy->query('select avatar from users where id = 1')->fetchColumn())->toBe("\x89PNG\r\n\x1a\n\x00\x00")
        ->and($copy->query('select password from users where id = 1')->fetchColumn())->toBe('')
        ->and($copy->query('select title from posts where id = 1')->fetchColumn())->toBe("It's \"quoted\"; with a \\ backslash");

    // The second page counts its rows from where it starts, and a view takes no INSERT.
    option('database_viewer.per_page', 2);

    preg_match('#<script type="application/json" id="db-rows">(.*?)</script>#s', $this->get('/partitura/database/users?page=2')->assertOk()->getContent(), $match);

    expect(json_decode($match[1], true)['sql'])->toHaveCount(1)
        ->and(json_decode($match[1], true)['sql'][0])->toContain("(3, 'Alan Turing'");

    $this->get('/partitura/database/published_posts')->assertOk()->assertSee('Copy as JSON', false)->assertDontSee('data-db-insert>', false);

    expect(service(DatabaseDumpService::class)->inserts(service(DatabaseViewerService::class)->objects()['users'], [['id' => 9, 'name' => str_repeat('x', 300000)]]))->toBe([null]);
});

it('downloads the structure alone, with no rows', function (): void {
    viewerDatabase();

    $this->get('/partitura/database')
        ->assertOk()
        ->assertSee('action="http://localhost/partitura/database-export/sql"', false)
        ->assertSee('Other formats', false)
        ->assertSee('SQL, structure only', false)
        ->assertSee('name="only" value="structure"', false)
        ->assertSee('formaction="http://localhost/partitura/database-export/migrations"', false)
        ->assertSee('formaction="http://localhost/partitura/database-export/seeders"', false);

    $response = $this->get('/partitura/database-export/sql?only=structure')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('-structure-')->toContain('.sql');

    $sql = $response->streamedContent();

    expect($sql)->toContain('no rows — the structure alone')
        ->toContain('CREATE TABLE users')
        ->toContain('CREATE UNIQUE INDEX users_email_unique')
        ->toContain('CREATE VIEW published_posts')
        ->toContain('-- After the tables')
        ->toContain('-- Dump complete.')
        ->not->toContain('INSERT INTO')
        ->not->toContain('Credentials:')
        ->not->toContain('Ada Lovelace')
        ->not->toContain('sqlite_sequence');

    $copy = new PDO('sqlite::memory:');
    $copy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $copy->exec($sql);

    expect((int) $copy->query('select count(*) from users')->fetchColumn())->toBe(0)
        ->and((int) $copy->query('select count(*) from published_posts')->fetchColumn())->toBe(0)
        ->and($copy->query('select "table" from pragma_foreign_key_list(\'posts\')')->fetchColumn())->toBe('users');

    // The address the dump had before still answers, for both.
    expect($this->get('/partitura/database.sql?only=structure')->assertOk()->streamedContent())->not->toContain('INSERT INTO')
        ->and($this->get('/partitura/database-export/sql')->assertOk()->streamedContent())->toContain('INSERT INTO "users"')->toContain('every row');
});

it('takes the next AUTO_INCREMENT number out of a structure, and nothing else', function (): void {
    $dumps = new class(service(DatabaseViewerService::class), service(DatabaseAnonymizer::class), service(DatabaseConnections::class), service(DatabaseSchemaReader::class)) extends DatabaseDumpService {
        public function bare(string $driver, string $statement): string
        {
            $this->driver = $driver;

            return $this->withoutCounter($statement);
        }
    };

    $statement = "CREATE TABLE `users` (\n  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n  `note` varchar(255) DEFAULT 'AUTO_INCREMENT=5',\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4";

    expect($dumps->bare('mysql', $statement))
        ->toContain(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')
        ->toContain('NOT NULL AUTO_INCREMENT,')
        ->toContain("DEFAULT 'AUTO_INCREMENT=5'")
        ->and($dumps->bare('pgsql', $statement))->toBe($statement);
});

it('writes a zip a reader opens, compressed or stored, a piece at a time', function (bool $deflate): void {
    $bytes = '';
    $zip = new ZipStream(static function (string $chunk) use (&$bytes): void {
        $bytes .= $chunk;
    }, $deflate);

    $zip->add('migrations/a.php', "<?php\n\necho 'ciao';\n");
    $zip->begin('src/DataFixtures/Ünï.php');

    for ($i = 0; $i < 2000; ++$i) {
        $zip->append('row '.$i."\n");
    }

    $zip->add('empty.txt', '');
    $zip->finish();

    $files = unzipped($bytes);

    expect(array_keys($files))->toBe(['migrations/a.php', 'src/DataFixtures/Ünï.php', 'empty.txt'])
        ->and($files['migrations/a.php'])->toBe("<?php\n\necho 'ciao';\n")
        ->and(substr_count($files['src/DataFixtures/Ünï.php'], "\n"))->toBe(2000)
        ->and($files['src/DataFixtures/Ünï.php'])->toEndWith("row 1999\n")
        ->and($files['empty.txt'])->toBe('')
        ->and(strlen($bytes) < strlen($files['src/DataFixtures/Ünï.php']))->toBe($deflate);
})->with([true, false]);

it('writes the structure as migrations that build it again', function (): void {
    $source = viewerDatabase();

    // The table of Doctrine itself is not for a migration to make.
    $source->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) NOT NULL, executed_at DATETIME DEFAULT NULL, execution_time INTEGER DEFAULT NULL, PRIMARY KEY(version))');
    $source->executeStatement('CREATE TABLE role_user (role_id INTEGER NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY(role_id, user_id), CONSTRAINT FK_ROLE_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE)');
    $source->executeStatement('CREATE INDEX by_user ON role_user (user_id)');

    $response = $this->get('/partitura/database-export/migrations')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('-migrations-')->toContain('.zip')
        ->and($response->headers->get('Content-Type'))->toBe('application/zip');

    $files = unzipped($response->streamedContent());

    // A table after the ones it points at, the views last.
    expect(array_keys($files))->toHaveCount(4)
        ->each->toMatch('#^migrations/Version\d{14}\.php$#');

    [$users, $posts, $pivot, $views] = array_values($files);

    expect($users)->toContain('namespace DoctrineMigrations;')
        ->toContain('extends AbstractMigration')
        ->toContain("\$table = \$schema->createTable('users');")
        ->toContain("\$table->addColumn('id', 'integer', ['autoincrement' => true]);")
        ->toContain("\$table->addColumn('name', 'string', ['length' => 255]);")
        ->toContain("\$table->addColumn('bio', 'text', ['notnull' => false]);")
        ->toContain("\$table->addColumn('avatar', 'blob', ['notnull' => false]);")
        ->toContain("\$table->addUniqueIndex(['email'], 'users_email_unique');")
        ->toContain("\$schema->dropTable('users');")
        ->and($posts)->toContain("\$table->addColumn('published', 'boolean', ['default' => false]);")
        ->toContain("\$table->addForeignKeyConstraint('users', ['user_id'], ['id'], [], 'FK_885DBAFAA76ED395');")
        ->and($pivot)->toContain("\$table->setPrimaryKey(['role_id', 'user_id']);")
        ->toContain("\$table->addIndex(['user_id'], 'by_user');")
        ->toContain("\$table->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_ROLE_USER');")
        ->and($views)->toContain("\$this->addSql('CREATE VIEW published_posts as select id, title from posts where published = 1');")
        ->toContain('DROP VIEW IF EXISTS "published_posts"')
        ->and(implode("\n", $files))->not->toContain('doctrine_migration_versions');

    $copy = emptyDatabase();
    runMigrations($copy, $files);

    // The same columns, indexes, and foreign keys, and the view reads.
    $tables = ['users', 'posts', 'role_user'];

    expect(describedTables($copy, $tables))->toBe(describedTables($source, $tables))
        ->and($copy->fetchOne('select count(*) from published_posts'))->toEqual(0);

    runMigrations($copy, $files, up: false);

    expect($copy->fetchFirstColumn("select name from sqlite_master where name in ('users', 'posts', 'role_user', 'published_posts')"))->toBe([]);
});

it('makes a table before the ones that point at it, also when two point at each other', function (): void {
    $source = viewerDatabase();

    // SQLite takes a key to a table that is not there yet.
    $source->executeStatement('CREATE TABLE teams (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, owner_id INTEGER DEFAULT NULL, FOREIGN KEY (owner_id) REFERENCES members (id))');
    $source->executeStatement('CREATE TABLE members (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, team_id INTEGER NOT NULL, boss_id INTEGER DEFAULT NULL, FOREIGN KEY (team_id) REFERENCES teams (id), FOREIGN KEY (boss_id) REFERENCES members (id) ON DELETE SET NULL)');

    $files = service(DatabaseMigrationExportService::class)->files();
    preg_match_all("/createTable\\('(\\w+)'\\)/", implode("\n", $files), $made);

    expect($made[1])->toBe(['users', 'posts', 'members', 'teams']);

    $copy = emptyDatabase();
    runMigrations($copy, $files);

    $keys = static fn (Connection $connection): array => array_map(
        static fn (string $table): array => array_map(static fn (array $row): array => [$row['from'], $row['table'], $row['to'], $row['on_delete']], $connection->fetchAllAssociative("select * from pragma_foreign_key_list('{$table}') order by \"from\"")),
        ['teams', 'members']
    );

    expect($keys($copy))->toBe($keys($source))
        ->and($keys($copy)[1])->toBe([['boss_id', 'members', 'id', 'SET NULL'], ['team_id', 'teams', 'id', 'NO ACTION']]);
});

it('writes a column of another database with the type Doctrine has for it', function (): void {
    // As MariaDB describes them.
    expect(columnLines('mariadb', [
        ['name' => 'id', 'type_name' => 'bigint', 'type' => 'bigint(20) unsigned', 'auto_increment' => true],
        ['name' => 'role', 'type_name' => 'enum', 'type' => "enum('admin','editor')", 'default' => "'editor'"],
        ['name' => 'balance', 'type_name' => 'decimal', 'type' => 'decimal(10,2)', 'default' => '0.00'],
        ['name' => 'active', 'type_name' => 'tinyint', 'type' => 'tinyint(1)', 'default' => '1'],
        ['name' => 'level', 'type_name' => 'smallint', 'type' => 'smallint(5) unsigned', 'default' => '1'],
        ['name' => 'nick', 'type_name' => 'varchar', 'type' => 'varchar(40)', 'nullable' => true, 'comment' => "It's short"],
        ['name' => 'status', 'type_name' => 'varchar', 'type' => 'varchar(255)', 'default' => "'draft'"],
        ['name' => 'hash', 'type_name' => 'binary', 'type' => 'binary(16)'],
        ['name' => 'body', 'type_name' => 'mediumtext', 'type' => 'mediumtext'],
        ['name' => 'created_at', 'type_name' => 'datetime', 'type' => 'datetime', 'default' => 'current_timestamp()', 'expression' => true],
    ]))->toBe([
        "\$table->addColumn('id', 'bigint', ['unsigned' => true, 'autoincrement' => true]);",
        "// Written in the SQL of the database: Doctrine has no words for `enum('admin','editor')`.",
        "\$table->addColumn('role', 'string', ['columnDefinition' => 'enum(\\'admin\\',\\'editor\\') DEFAULT \\'editor\\' NOT NULL']);",
        "\$table->addColumn('balance', 'decimal', ['precision' => 10, 'scale' => 2, 'default' => '0.00']);",
        "\$table->addColumn('active', 'boolean', ['default' => true]);",
        "\$table->addColumn('level', 'smallint', ['unsigned' => true, 'default' => 1]);",
        "\$table->addColumn('nick', 'string', ['length' => 40, 'notnull' => false, 'comment' => 'It\\'s short']);",
        "\$table->addColumn('status', 'string', ['length' => 255, 'default' => 'draft']);",
        "\$table->addColumn('hash', 'binary', ['length' => 16, 'fixed' => true]);",
        "\$table->addColumn('body', 'text', ['length' => 16777215]);",
        "\$table->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP']);",
    ]);

    // As PostgreSQL describes them.
    expect(columnLines('pgsql', [
        ['name' => 'id', 'type_name' => 'int8', 'type' => 'bigint', 'default' => "nextval('users_id_seq'::regclass)", 'expression' => true, 'auto_increment' => true],
        ['name' => 'role', 'type_name' => 'varchar', 'type' => 'character varying(255)', 'default' => "'editor'::character varying"],
        ['name' => 'points', 'type_name' => 'int4', 'type' => 'integer', 'default' => "'-5'::integer"],
        ['name' => 'country', 'type_name' => 'bpchar', 'type' => 'character(2)', 'default' => "'IT'::bpchar"],
        ['name' => 'meta', 'type_name' => 'jsonb', 'type' => 'jsonb', 'default' => "'{}'::jsonb"],
        ['name' => 'public_id', 'type_name' => 'uuid', 'type' => 'uuid', 'default' => 'gen_random_uuid()', 'expression' => true],
        ['name' => 'opens_at', 'type_name' => 'timestamptz', 'type' => 'timestamp(0) with time zone', 'nullable' => true],
        ['name' => 'search', 'type_name' => 'tsvector', 'type' => 'tsvector', 'nullable' => true],
    ]))->toBe([
        "\$table->addColumn('id', 'bigint', ['autoincrement' => true]);",
        "\$table->addColumn('role', 'string', ['length' => 255, 'default' => 'editor']);",
        "\$table->addColumn('points', 'integer', ['default' => -5]);",
        "\$table->addColumn('country', 'string', ['length' => 2, 'fixed' => true, 'default' => 'IT']);",
        "\$table->addColumn('meta', 'json', ['platformOptions' => ['jsonb' => true], 'default' => '{}']);",
        '// Written in the SQL of the database: Doctrine has no words for `uuid` with an expression for a default.',
        "\$table->addColumn('public_id', 'guid', ['columnDefinition' => 'uuid DEFAULT gen_random_uuid() NOT NULL']);",
        "\$table->addColumn('opens_at', 'datetimetz', ['notnull' => false]);",
        '// Written in the SQL of the database: Doctrine has no words for `tsvector`.',
        "\$table->addColumn('search', 'string', ['columnDefinition' => 'tsvector']);",
    ]);

    // As SQL Server describes them.
    expect(columnLines('sqlsrv', [
        ['name' => 'id', 'type_name' => 'int', 'type' => 'int', 'auto_increment' => true],
        ['name' => 'code', 'type_name' => 'nvarchar', 'type' => 'nvarchar(40)', 'default' => "N'it''s'"],
        ['name' => 'active', 'type_name' => 'bit', 'type' => 'bit', 'default' => '1'],
        ['name' => 'made_at', 'type_name' => 'datetime2', 'type' => 'datetime2(6)', 'default' => 'getdate()', 'expression' => true],
    ]))->toBe([
        "\$table->addColumn('id', 'integer', ['autoincrement' => true]);",
        "\$table->addColumn('code', 'string', ['length' => 40, 'default' => 'it\\'s']);",
        "\$table->addColumn('active', 'boolean', ['default' => true]);",
        "\$table->addColumn('made_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP']);",
    ]);
});

it('writes the rows as fixtures that fill it again', function (): void {
    $source = viewerDatabase();
    $source->executeStatement('delete from posts');
    $source->insert('posts', ['id' => 7, 'user_id' => 1, 'title' => "It's \"quoted\"; a \\ backslash, a \$dollar\r\nand a second line", 'published' => 1]);
    $source->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) NOT NULL, executed_at DATETIME DEFAULT NULL, execution_time INTEGER DEFAULT NULL, PRIMARY KEY(version))');
    $source->insert('doctrine_migration_versions', ['version' => 'DoctrineMigrations\Version20240110090000']);
    $source->executeStatement('CREATE TABLE empty_things (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL)');

    // Without the credentials, as the dump: nothing of a password is in the archive.
    $response = $this->get('/partitura/database-export/seeders')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('-fixtures-')->toContain('.zip');

    $hidden = unzipped($response->streamedContent());

    expect(implode("\n", $hidden))->not->toContain('hash-of-ada-s3cret')->not->toContain('remember-ada-token')
        ->and($hidden['src/DataFixtures/DatabaseFixtures.php'])->toContain('Passwords, tokens, and secrets were left out')->toContain('users.password')
        ->and($hidden['src/DataFixtures/Database/UsersRows.php'])->toContain("'password' => '', 'remember_token' => null");

    $files = unzipped($this->get('/partitura/database-export/seeders?credentials=1')->assertOk()->streamedContent());

    // A table after the ones it points at; none for an empty table, none for Doctrine's own.
    expect(array_keys($files))->toBe([
        'src/DataFixtures/Database/UsersRows.php',
        'src/DataFixtures/Database/PostsRows.php',
        'src/DataFixtures/Database/TableRows.php',
        'src/DataFixtures/DatabaseFixtures.php',
    ]);

    $entry = $files['src/DataFixtures/DatabaseFixtures.php'];

    expect($entry)->toContain('namespace App\DataFixtures;')
        ->toContain('php bin/console doctrine:fixtures:load --group=database --append')
        ->toContain('Passwords, tokens, and secrets are in these files.')
        ->and(strpos($entry, 'Database\UsersRows::class'))->toBeLessThan(strpos($entry, 'Database\PostsRows::class'))
        ->and($files['src/DataFixtures/Database/UsersRows.php'])->toContain("'password' => 'hash-of-ada-s3cret'")
        // A carriage return is written out, so no editor changes it.
        ->and($files['src/DataFixtures/Database/PostsRows.php'])->toContain('"It\'s \"quoted\"; a \\\\ backslash, a \$dollar\r\nand a second line"');

    $copy = emptyDatabase();
    runMigrations($copy, service(DatabaseMigrationExportService::class)->files());

    // The entry needs the fixtures bundle, which the suite does without: the rows load by themselves.
    $folder = ScratchProject::cache().'/fixtures';
    is_dir($folder) || mkdir($folder);

    foreach (['TableRows', 'UsersRows', 'PostsRows'] as $class) {
        file_put_contents($folder.'/'.$class.'.php', $files['src/DataFixtures/Database/'.$class.'.php']);
        require_once $folder.'/'.$class.'.php';
    }

    foreach (['UsersRows', 'PostsRows'] as $class) {
        (new ('App\DataFixtures\Database\\'.$class))->load($copy);
    }

    $rows = static fn (Connection $connection): array => [
        $connection->fetchAllAssociative('select * from users order by id'),
        $connection->fetchAllAssociative('select * from posts order by id'),
    ];

    expect($rows($copy))->toBe($rows($source))
        ->and($copy->fetchOne('select typeof(avatar) from users where id = 1'))->toBe('blob')
        // The next row gets a number of its own.
        ->and($copy->insert('posts', ['user_id' => 2, 'title' => 'After the load']))->toBe(1)
        ->and((int) $copy->lastInsertId())->toBe(8);
});

it('names a class of the fixtures for each table, whatever the table is called', function (): void {
    $connection = viewerConnection();

    foreach (['order', 'Order Lines', '2024_sales', 'table'] as $table) {
        $connection->executeStatement('CREATE TABLE "'.$table.'" (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL)');
        $connection->executeStatement('INSERT INTO "'.$table.'" (id) VALUES (1)');
    }

    $bytes = '';
    $zip = new ZipStream(static function (string $chunk) use (&$bytes): void {
        $bytes .= $chunk;
    });
    $summary = service(DatabaseSeederExportService::class)->write($zip);
    $zip->finish();

    $classes = [];

    foreach (unzipped($bytes) as $path => $contents) {
        expect(preg_match('/^(?:abstract |final )?class (\w+)/m', $contents, $class))->toBe(1)
            ->and($class[1].'.php')->toBe(basename($path))
            ->and(token_get_all($contents, TOKEN_PARSE))->not->toBeEmpty();

        $classes[] = $class[1];
    }

    expect($summary)->toMatchArray(['tables' => 4, 'rows' => 4, 'error' => null])
        ->and(array_unique($classes))->toHaveCount(6);
});

it('keeps the credentials out of the fixtures on a shared host, whatever is asked', function (): void {
    viewerDatabase();

    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    sharedHost();

    $this->get('/partitura/database-export/seeders?credentials=1')->assertRedirect('/partitura/login');
    $this->get('/partitura/database-export/migrations')->assertRedirect('/partitura/login');
    $this->get('/partitura/database-export/sql?only=structure')->assertRedirect('/partitura/login');

    signInDashboard('andrea')->assertRedirect();

    $files = unzipped($this->get('/partitura/database-export/seeders?credentials=1')->assertOk()->streamedContent());

    expect(implode("\n", $files))->not->toContain('hash-of-ada-s3cret')
        ->toContain('Passwords, tokens, and secrets were left out');
});

it('offers no migrations and no fixtures when the database cannot be read or the page is off', function (): void {
    // Nothing to write a migration for.
    $this->get('/partitura/database-export/migrations')
        ->assertRedirect('/partitura/database')
        ->assertSessionHas('partitura_error', 'The database has no table to write a migration for.');

    unreachableDatabase();

    foreach (['sql', 'migrations', 'seeders'] as $export) {
        $this->get('/partitura/database-export/'.$export)
            ->assertRedirect('/partitura/database')
            ->assertSessionHas('partitura_error');
    }

    option('database_viewer.enabled', false);

    foreach (['sql', 'migrations', 'seeders'] as $export) {
        $this->get('/partitura/database-export/'.$export)->assertNotFound();
    }
});
