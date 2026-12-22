<?php

declare(strict_types=1);

namespace Partitura\Service;

use Carbon\Carbon;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Partitura\Support\App;

/**
 * Writes the structure of the database as Doctrine migrations: a file for
 * each table, in an order where a table comes after the ones it points
 * at, one for the foreign keys that close a circle, one for what Doctrine
 * has no word for, and one for the views.
 *
 * A table is written with the Schema API, in the calls DBAL 3 and 4 both
 * have, so one code path serves every engine. A type of one engine only
 * is kept as it is, as the `columnDefinition` of its column, with a comment
 * on the line above that says so; an index on an expression and a CHECK go
 * in as SQL. The table of the migrations is left out: Doctrine makes it
 * itself.
 */
class DatabaseMigrationExportService
{
    /** The actions a foreign key takes when nothing is written. */
    protected const NO_ACTION = ['', 'no action'];

    /** The length Doctrine tells the texts and the blobs of MySQL apart by; the longest has none. */
    protected const MYSQL_LENGTHS = ['tiny' => 255, '' => 65535, 'medium' => 16777215, 'long' => null];

    public function __construct(
        protected DatabaseViewerService $viewer,
        protected DatabaseDumpService $dumps,
        protected DatabaseMigrationService $migrations,
        protected DatabaseConnections $databases,
        protected DatabaseSchemaReader $reader,
    ) {
    }

    public function filename(): string
    {
        return $this->viewer->fileName().'-migrations-'.Carbon::now()->format('Y-m-d-His').'.zip';
    }

    /**
     * Where the migrations of the project go, from its root, and the
     * namespace of their classes: the first folder of its configuration
     * that is its own.
     *
     * @return array{folder: string, namespace: string}
     */
    public function target(): array
    {
        $base = rtrim(str_replace('\\', '/', App::path()), '/').'/';

        foreach ($this->migrations->settings()['folders'] as $namespace => $folder) {
            $folder = rtrim(str_replace('\\', '/', $folder), '/').'/';

            if (str_starts_with($folder, $base) && !str_starts_with($folder, $base.'vendor/')) {
                return ['folder' => rtrim(substr($folder, strlen($base)), '/'), 'namespace' => (string) $namespace];
            }
        }

        return ['folder' => 'migrations', 'namespace' => 'DoctrineMigrations'];
    }

    /**
     * The migration files, by the path they have in a Symfony project.
     *
     * @return array<string, string>
     */
    public function files(): array
    {
        $tables = $this->tables();
        $connection = $this->viewer->connection();
        $engine = $this->databases->engine($connection);
        $platform = $connection->getDatabasePlatform();
        $day = Carbon::now()->format('Y-m-d');
        $target = $this->target();
        $unknown = $this->unknown($tables, $platform);
        $moment = Carbon::now();
        $files = [];

        $add = function (string $about, array $up, array $down) use (&$files, &$moment, $target, $unknown): void {
            $class = 'Version'.$moment->format('YmdHis');
            $moment = $moment->copy()->addSecond();
            // SQL alone does not make Doctrine read the database.
            $lines = static fn (array $lines): array => str_contains(implode("\n", $lines), '$schema->') ? [...$unknown, ...$lines] : $lines;
            $files[$target['folder'].'/'.$class.'.php'] = $this->migration($target['namespace'], $class, $about, $lines($up), $lines($down));
        };

        ['up' => $up, 'down' => $down] = $this->before($engine);

        if ($up !== []) {
            $add('What the tables need first: the sequences, the types, and the extensions of the database.', $up, $down);
        }

        $options = in_array($engine, ['mysql', 'mariadb'], true) ? $this->reader->mysqlOptions($connection) : [];
        $deferred = [];
        $raw = ['up' => [], 'down' => []];

        foreach ($tables as $table) {
            $name = $this->name($table['name'], $platform, $engine);
            $lines = ['$table = $schema->createTable('.$this->php($name).');'];
            $settings = $options[$table['object']['raw']] ?? null;
            $extra = in_array($engine, ['mysql', 'mariadb'], true) ? $this->reader->mysqlLines($connection, $table['object']) : ['columns' => [], 'indexes' => []];

            foreach ($table['columns'] as $column) {
                array_push($lines, ...$this->column($column, $engine, $platform, $settings['collation'] ?? null, $extra['columns'][$column['name']] ?? null));
            }

            foreach ($table['indexes'] as $index) {
                if ($index['plain'] || $index['primary']) {
                    $lines[] = $this->index($index, $platform, $engine);

                    continue;
                }

                $sql = $index['definition'] ?? (isset($extra['indexes'][$index['name']]) ? 'ALTER TABLE '.$this->reader->quoteTable($engine, $table['object']).' ADD '.$extra['indexes'][$index['name']] : null);

                if ($sql === null) {
                    $lines[] = '// The index '.$this->code($index['name']).' is not on plain columns: it is left to be written by hand.';
                } else {
                    $raw['up'][] = '$this->addSql('.$this->php($sql).');';
                    array_unshift($raw['down'], '$this->addSql('.$this->php('DROP INDEX '.(match ($engine) {
                        'pgsql' => $this->reader->quoteTable($engine, ['raw' => $index['name']] + $table['object']),
                        'sqlite' => $this->reader->quote($engine, $index['name']),
                        default => $this->reader->quote($engine, $index['name']).' ON '.$this->reader->quoteTable($engine, $table['object']),
                    })).');');
                }
            }

            foreach ($this->attempt(fn (): array => $this->reader->checks($connection, $table['object'])) as $check => $definition) {
                $alter = 'ALTER TABLE '.$this->reader->quoteTable($engine, $table['object']);
                $raw['up'][] = '$this->addSql('.$this->php($alter.' ADD CONSTRAINT '.$this->reader->quote($engine, (string) $check).' '.$definition).');';
                array_unshift($raw['down'], '$this->addSql('.$this->php($alter.' DROP CONSTRAINT '.$this->reader->quote($engine, (string) $check)).');');
            }

            foreach ($table['foreign'] as $foreign) {
                // SQLite takes a key to a table that is not there yet, and no key once the table is made.
                if ($foreign['inline'] || $engine === 'sqlite') {
                    array_push($lines, ...$this->indexed($foreign, $table));
                    $lines[] = '$table'.$this->foreign($foreign, $platform, $engine).';';
                } else {
                    $deferred[$name][] = $foreign + ['notes' => $this->indexed($foreign, $table)];
                }
            }

            $comment = $table['object']['comment'] ?? null;

            if (is_string($comment) && $comment !== '') {
                $lines[] = '$table->setComment('.$this->php($comment).');';
            }

            if ($settings !== null) {
                array_push(
                    $lines,
                    '$table->addOption(\'charset\', '.$this->php((string) strtok($settings['collation'], '_')).');',
                    '$table->addOption(\'collation\', '.$this->php($settings['collation']).');',
                    ...(strtolower($settings['engine']) === 'innodb' ? [] : ['$table->addOption(\'engine\', '.$this->php($settings['engine']).');'])
                );
            }

            // MySQL and SQLite tell a name without its quotes, and Doctrine drops it as it was told.
            $drop = preg_match('/^[\w.]+$/', $table['name']) === 1
                ? '$schema->dropTable('.$this->php($name).');'
                : '$this->addSql('.$this->php('DROP TABLE '.$this->reader->quoteTable($engine, $table['object'])).');';

            $add('The table '.$table['name'].', as it was in the database on '.$day, $lines, [$drop]);
        }

        if ($deferred !== []) {
            $up = [];
            $down = [];

            foreach ($deferred as $name => $keys) {
                foreach ($keys as $foreign) {
                    array_push($up, ...$foreign['notes']);
                    $up[] = '$schema->getTable('.$this->php($name).')'.$this->foreign($foreign, $platform, $engine).';';
                    $down[] = '$schema->getTable('.$this->php($name).')->removeForeignKey('.$this->php((string) $foreign['name']).');';
                }
            }

            $add('The foreign keys that could not be made with their table: they point at a table that comes after it', $up, $down);
        }

        // A migration runs its own SQL before what its schema changes: this has to be another one.
        if ($raw['up'] !== []) {
            $add('The indexes and the checks Doctrine has no word for, in the SQL of '.$this->viewer->describe()['driver_label'], $raw['up'], $raw['down']);
        }

        $views = $this->views($engine);

        if ($views !== []) {
            $up = [];
            $down = [];

            foreach ($views as $view) {
                $up[] = '$this->addSql('.$this->php($view['sql']).');';
                array_unshift($down, '$this->addSql('.$this->php('DROP VIEW IF EXISTS '.$view['name']).');');
            }

            $add('The views, in the SQL of '.$this->viewer->describe()['driver_label'], $up, $down);
        }

        return $files;
    }

    /**
     * The tables with what the catalogs say of each, in an order where a
     * table comes after the ones its foreign keys point at. A key is
     * `inline` when its table can be made with it: the table it points at
     * is the same one, or comes before.
     *
     * @return list<array{key: string, name: string, object: array<string, mixed>, columns: list<array<string, mixed>>, indexes: list<array<string, mixed>>, foreign: list<array{name: string|null, columns: list<string>, target: string|null, on: string, references: list<string>, on_delete: string, on_update: string, inline: bool}>}>
     */
    public function tables(): array
    {
        $current = $this->currentSchema();
        $repository = $this->migrations->object()['key'] ?? null;

        $tables = [];
        $byRaw = [];

        foreach ($this->dumps->tables() as $object) {
            $key = (string) $object['key'];

            if ($key === $repository) {
                continue;
            }

            $byRaw[$object['schema'].'.'.$object['raw']] = $key;
            $byRaw['.'.$object['raw']] ??= $key;
            $structure = $this->viewer->structure($object);

            $tables[$key] = [
                'key' => $key,
                'name' => $object['schema'] === null || $object['schema'] === $current ? (string) $object['name'] : $key,
                'object' => $object,
                'columns' => $structure['columns'],
                'indexes' => $structure['indexes'],
                'foreign' => $structure['foreign_keys'],
            ];
        }

        foreach ($tables as $key => $table) {
            $tables[$key]['foreign'] = array_map(static function (array $foreign) use ($byRaw, $tables): array {
                $target = $byRaw[$foreign['foreign_schema'].'.'.$foreign['foreign_table']] ?? $byRaw['.'.$foreign['foreign_table']] ?? null;

                return [
                    'name' => $foreign['name'],
                    'columns' => $foreign['columns'],
                    'target' => $target,
                    'on' => $target !== null ? $tables[$target]['name'] : $foreign['foreign_table'],
                    'references' => $foreign['foreign_columns'],
                    'on_delete' => (string) $foreign['on_delete'],
                    'on_update' => (string) $foreign['on_update'],
                    'inline' => false,
                ];
            }, $table['foreign']);
        }

        $ordered = [];
        $remaining = array_keys($tables);

        while ($remaining !== []) {
            $next = null;

            foreach ($remaining as $key) {
                $waits = array_filter(
                    array_column($tables[$key]['foreign'], 'target'),
                    static fn (?string $target): bool => $target !== null && $target !== $key && !isset($ordered[$target])
                );

                if ($waits === []) {
                    $next = $key;
                    break;
                }
            }

            // A circle: one of its tables goes first, and its keys wait.
            $next ??= $remaining[0];

            foreach ($tables[$next]['foreign'] as $index => $foreign) {
                $tables[$next]['foreign'][$index]['inline'] = $foreign['target'] === $next || isset($ordered[(string) $foreign['target']]);
            }

            $ordered[$next] = $tables[$next];
            $remaining = array_values(array_diff($remaining, [$next]));
        }

        return array_values($ordered);
    }

    /**
     * What has to be there before the tables of PostgreSQL.
     *
     * @return array{up: list<string>, down: list<string>}
     */
    protected function before(string $engine): array
    {
        $up = [];
        $down = [];

        if ($engine !== 'pgsql') {
            return ['up' => $up, 'down' => $down];
        }

        $connection = $this->viewer->connection();
        $quote = fn (string ...$parts): string => $this->reader->quote($engine, ...$parts);
        $schema = fn (string $name): array => in_array($name, ['public', 'pg_catalog'], true) ? [] : ['$this->addSql('.$this->php('CREATE SCHEMA IF NOT EXISTS '.$quote($name)).');'];

        foreach ($this->reader->extensions($connection) as $extension => $owner) {
            array_push($up, ...$schema($owner), ...['$this->addSql('.$this->php('CREATE EXTENSION IF NOT EXISTS '.$quote($extension).($owner === 'pg_catalog' ? '' : ' WITH SCHEMA '.$quote($owner))).');']);
        }

        foreach ($this->reader->enums($connection) as $enum) {
            $type = $quote($enum['schema'], $enum['name']);
            array_push($up, ...$schema($enum['schema']), ...['$this->addSql('.$this->php('CREATE TYPE '.$type.' AS ENUM ('.$enum['labels'].')').');']);
            array_unshift($down, '$this->addSql('.$this->php('DROP TYPE '.$type).');');
        }

        foreach ($this->reader->sequences($connection) as $sequence) {
            $name = $quote($sequence['schema'], $sequence['name']);
            array_push($up, ...$schema($sequence['schema']), ...['$this->addSql('.$this->php('CREATE SEQUENCE '.$name.' INCREMENT BY '.$sequence['step']).');']);
            array_unshift($down, '$this->addSql('.$this->php('DROP SEQUENCE '.$name).');');
        }

        return ['up' => array_values(array_unique($up)), 'down' => $down];
    }

    /**
     * The types of the database Doctrine stops at when it reads a table
     * that has one — the ones it does not know, and a number without a
     * precision: each migration tells it to take them as text first.
     *
     * @param list<array<string, mixed>> $tables
     *
     * @return list<string>
     */
    protected function unknown(array $tables, AbstractPlatform $platform): array
    {
        $lines = [];

        foreach ($tables as $table) {
            foreach ($table['columns'] as $column) {
                $type = strtolower((string) $column['type_name']);

                // DBAL 3 does not know the enum of MySQL.
                if ($type !== '' && ($type === 'enum' || !$platform->hasDoctrineTypeMappingFor($type)
                    || (!str_contains((string) $column['type'], '(') && $platform->getDoctrineTypeMapping($type) === 'decimal'))) {
                    $lines[$type] = '$this->platform->registerDoctrineTypeMapping('.$this->php($type).', \'text\');';
                }
            }
        }

        ksort($lines);

        return $lines === [] ? [] : ['// Doctrine reads every table before it changes one, and would stop at these types.', ...array_values($lines), ''];
    }

    /**
     * The views with the statement that creates each, in the SQL of the engine.
     *
     * @return list<array{name: string, sql: string}>
     */
    protected function views(string $engine): array
    {
        $definitions = $this->dumps->viewDefinitions();
        $views = [];

        foreach ($this->dumps->views() as $view) {
            $sql = rtrim(trim($definitions[$view['key']] ?? ''), ';');

            if ($sql !== '') {
                $views[] = ['name' => $this->reader->quoteTable($engine, $view), 'sql' => $sql];
            }
        }

        return $views;
    }

    // ---- columns ----

    /**
     * The line that adds a column, with a comment above it when the column
     * is written in the SQL of the engine.
     *
     * @param array<string, mixed> $column
     *
     * @return list<string>
     */
    protected function column(array $column, string $engine, AbstractPlatform $platform, ?string $collation, ?string $line): array
    {
        ['type' => $type, 'options' => $options, 'exact' => $exact] = $this->type($column, $engine);
        $mysql = in_array($engine, ['mysql', 'mariadb'], true);
        $default = $this->defaultValue($column, $type, $engine);
        $exact = $exact && $default !== [] && $column['generation'] === null && $column['identity'] !== 'always' && $column['on_update'] === null;
        $notes = [];

        if ($exact) {
            if ($column['auto_increment']) {
                $options['autoincrement'] = true;
            } elseif ($default !== null) {
                $options['default'] = $default['value'];
            }

            if ($column['nullable']) {
                $options['notnull'] = false;
            }

            if ($column['collation'] !== null && $column['collation'] !== $collation && $type !== 'json') {
                $options['platformOptions'] = ['charset' => (string) strtok($column['collation'], '_'), 'collation' => $column['collation']];
            }
        } else {
            $options = ['columnDefinition' => $mysql && $line !== null ? $line : $this->reader->definition($engine, $column)];
            $notes[] = '// Written in the SQL of the database: Doctrine has no words for '.$this->code($column['type']).match (true) {
                $column['generation'] !== null => ' computed by the database',
                $column['identity'] === 'always' => ' that only the database counts',
                $column['on_update'] !== null => ' set again on each update',
                $default === [] => ' with an expression for a default',
                default => '',
            }.'.';
        }

        // The line of MySQL has the comment in it.
        if ($column['comment'] !== null && ($exact || !$mysql)) {
            $options['comment'] = $column['comment'];
        }

        $written = [];

        foreach ($options as $option => $value) {
            $written[] = $this->php($option).' => '.$this->php($value);
        }

        return [
            ...$notes,
            '$table->addColumn('.$this->php($this->name($column['name'], $platform, $engine)).', '.$this->php($type).($written === [] ? '' : ', ['.implode(', ', $written).']').');',
        ];
    }

    /**
     * The Doctrine type of a column with its options, and whether Doctrine
     * makes of it the type the column has. The dates are not the immutable
     * ones, which DBAL 3 writes in the comment of the column.
     *
     * @param array<string, mixed> $column
     *
     * @return array{type: string, options: array<string, mixed>, exact: bool}
     */
    protected function type(array $column, string $engine): array
    {
        $full = strtolower(trim((string) $column['type']));
        $base = strtolower(trim((string) $column['type_name']));
        $arguments = preg_match('/\(([^()]*)\)/', $full, $match) === 1 ? array_map('trim', explode(',', $match[1])) : [];
        $length = isset($arguments[0]) && ctype_digit($arguments[0]) ? (int) $arguments[0] : null;
        $mysql = in_array($engine, ['mysql', 'mariadb'], true);
        // SQLite keeps a value by its kind, and takes any word for a type.
        $sqlite = $engine === 'sqlite';
        $sqlsrv = $engine === 'sqlsrv';
        $unsigned = str_contains($full, 'unsigned') ? ['unsigned' => true] : [];

        $make = static fn (string $type, array $options = [], bool $exact = true): array => [
            'type' => $type,
            'options' => $options,
            'exact' => $exact && !str_contains($full, 'zerofill'),
        ];

        // `text` of MySQL and its blobs come in four sizes.
        if ($mysql && preg_match('/^(tiny|medium|long|)(text|blob)$/', $base, $match) === 1) {
            $size = self::MYSQL_LENGTHS[$match[1]];

            return $make($match[2], $size === null ? [] : ['length' => $size]);
        }

        // Without a precision PostgreSQL keeps the microseconds, and Doctrine writes none.
        $whole = match ($engine) {
            'pgsql' => $length === 0,
            'mysql', 'mariadb' => $length === null,
            default => true,
        };

        return match (true) {
            in_array($base, ['bigint', 'int8'], true) => $make('bigint', $unsigned),
            in_array($base, ['int', 'integer', 'int4'], true) => $make('integer', $unsigned),
            in_array($base, ['smallint', 'int2'], true) => $make('smallint', $unsigned),
            $base === 'mediumint' => $make('integer', [], $sqlite),
            // A boolean of Doctrine is a tinyint on MySQL, of a width that changed with DBAL 4.
            $base === 'tinyint' => $mysql && $unsigned === [] && in_array($column['default'], [null, '0', '1'], true) ? $make('boolean') : $make('smallint', [], $sqlite),
            in_array($base, ['bool', 'boolean'], true), $base === 'bit' && $sqlsrv => $make('boolean'),

            in_array($base, ['decimal', 'numeric', 'dec'], true) => count($arguments) === 2 && ctype_digit($arguments[1])
                ? $make('decimal', ['precision' => (int) $length, 'scale' => (int) $arguments[1]] + $unsigned)
                : $make('decimal', [], $sqlite),
            in_array($base, ['double', 'float8', 'double precision'], true) => $make('float', $unsigned, $arguments === []),
            in_array($base, ['float', 'real', 'float4'], true) => $make('float', [], $sqlite || ($sqlsrv && $base === 'float')),

            in_array($base, ['char', 'bpchar', 'character', 'nchar'], true) => $make('string', ['length' => (int) $length, 'fixed' => true], $length !== null && (!$sqlsrv || $base === 'nchar')),
            in_array($base, ['varchar', 'nvarchar', 'character varying'], true) => $make('string', ['length' => (int) $length], $length !== null && (!$sqlsrv || $base === 'nvarchar')),
            in_array($base, ['text', 'clob'], true) => $make('text', [], !$sqlsrv),
            $base === 'json' => $make('json'),
            $base === 'jsonb' => $make('json', ['platformOptions' => ['jsonb' => true]]),

            $base === 'date' => $make('date'),
            $base === 'datetime' => $make('datetime', [], $whole && !$sqlsrv),
            $base === 'datetime2' => $make('datetime', [], $length === 6),
            $base === 'timestamp' => $make('datetime', [], $whole && ($engine === 'pgsql' || $sqlite)),
            $base === 'timestamptz' => $make('datetimetz', [], $whole),
            $base === 'datetimeoffset' => $make('datetimetz', [], $length === 6),
            $base === 'time' => $make('time', [], $whole && (!$sqlsrv || $length === 0)),
            $base === 'timetz' => $make('time', [], false),
            $base === 'year' => $make('integer', [], false),

            in_array($base, ['binary', 'varbinary'], true) && $length !== null => $make('binary', ['length' => $length] + ($base === 'binary' ? ['fixed' => true] : [])),
            in_array($base, ['blob', 'bytea', 'varbinary', 'image'], true) => $make('blob', [], $base !== 'image'),
            in_array($base, ['uuid', 'uniqueidentifier'], true) => $make('guid'),

            // A column of SQLite with no type at all.
            $base === '' => $make('blob'),
            default => $make('string', [], false),
        };
    }

    /**
     * The default of a column as a value: null for none, empty when it is
     * an expression. An engine reports it the way it wrote it —
     * `'draft'::character varying`, `('draft')`, `draft` — so the value is
     * read back out of that.
     *
     * @param array<string, mixed> $column
     *
     * @return array{value?: string|int|float|bool}|null
     */
    protected function defaultValue(array $column, string $type, string $engine): ?array
    {
        $default = $column['default'];

        // A sequence is what makes the column count by itself.
        if (!is_string($default) || $column['auto_increment'] || preg_match('/^null(::.+)?$/i', $default) === 1) {
            return null;
        }

        $raw = trim($default);

        if ($type === 'datetime' && preg_match('/^(current_timestamp(\(0?\))?|now\(\)|getdate\(\))$/i', $raw) === 1) {
            return ['value' => 'CURRENT_TIMESTAMP'];
        }

        if ($column['expression']) {
            return [];
        }

        $value = $raw;

        if (preg_match("/^N?'((?:[^']|'')*)'(?:::[\\w .\"()\\[\\]]+)?$/s", $raw, $match) === 1 && $engine !== 'mysql') {
            $value = str_replace("''", "'", $match[1]);
            // MariaDB writes the text as a statement would, MySQL as it is.
            $value = $engine === 'mariadb' ? stripcslashes($value) : $value;
        } elseif ($engine === 'pgsql') {
            // `0`, `(-1)::numeric`
            $value = trim((string) preg_replace('/::.+$/s', '', $raw), '()');
        }

        return match (true) {
            $type === 'boolean' => match (strtolower($value)) {
                '1', 'true', 't' => ['value' => true],
                '0', 'false', 'f' => ['value' => false],
                default => [],
            },
            in_array($type, ['integer', 'smallint'], true) && preg_match('/^-?\d{1,18}$/', $value) === 1 => ['value' => (int) $value],
            $type === 'float' && is_numeric($value) => ['value' => (float) $value],
            // A decimal and a bigint as they are written: 0.10 is not the float 0.1.
            default => ['value' => $value],
        };
    }

    // ---- indexes and foreign keys ----

    /**
     * @param array<string, mixed> $index
     */
    protected function index(array $index, AbstractPlatform $platform, string $engine): string
    {
        $columns = $this->php(array_map(fn (string $column): string => $this->name($column, $platform, $engine), $index['columns']));

        if ($index['primary']) {
            return '$table->setPrimaryKey('.$columns.');';
        }

        $flags = in_array($index['type'], ['fulltext', 'spatial'], true) ? [$index['type']] : [];
        $options = array_filter($index['lengths'], static fn (?int $length): bool => $length !== null) === [] ? [] : ['lengths' => $index['lengths']];
        // SQLite names an index it made for a UNIQUE itself, and refuses that name from anyone else.
        $name = str_starts_with($index['name'], 'sqlite_autoindex') ? null : $this->name($index['name'], $platform, $engine);
        $arguments = array_filter([
            $columns,
            $name === null && $options === [] ? null : $this->php($name),
            $flags === [] && ($options === [] || $index['unique']) ? null : $this->php($flags),
        ], static fn (?string $argument): bool => $argument !== null);

        if ($options !== []) {
            $arguments[] = '['.implode(', ', array_map(fn (string $option): string => $this->php($option).' => '.$this->php($options[$option]), array_keys($options))).']';
        }

        return '$table->'.($index['unique'] ? 'addUniqueIndex' : 'addIndex').'('.implode(', ', $arguments).');';
    }

    /**
     * A word on the index Doctrine makes for a foreign key that has none.
     *
     * @param array{columns: list<string>} $foreign
     * @param array{indexes: list<array<string, mixed>>} $table
     *
     * @return list<string>
     */
    protected function indexed(array $foreign, array $table): array
    {
        foreach ($table['indexes'] as $index) {
            if (array_slice($index['columns'], 0, count($foreign['columns'])) === $foreign['columns']) {
                return [];
            }
        }

        return ['// The database has no index on '.$this->code(implode(', ', $foreign['columns'])).': Doctrine adds one with the key.'];
    }

    /**
     * @param array{name: string|null, columns: list<string>, on: string, references: list<string>, on_delete: string, on_update: string} $foreign
     */
    protected function foreign(array $foreign, AbstractPlatform $platform, string $engine): string
    {
        // InnoDB makes no difference between the two, and MariaDB reports the one nobody wrote.
        $silent = in_array($engine, ['mysql', 'mariadb'], true) ? [...self::NO_ACTION, 'restrict'] : self::NO_ACTION;
        $names = fn (array $columns): string => $this->php(array_map(fn (string $column): string => $this->name($column, $platform, $engine), $columns));
        $options = [];

        foreach (['onDelete' => $foreign['on_delete'], 'onUpdate' => $foreign['on_update']] as $option => $action) {
            if (!in_array($action, $silent, true)) {
                $options[] = $this->php($option).' => '.$this->php(strtoupper($action));
            }
        }

        return '->addForeignKeyConstraint('.implode(', ', [
            $this->php($this->name($foreign['on'], $platform, $engine)),
            $names($foreign['columns']),
            $names($foreign['references']),
            ...($options === [] && $foreign['name'] === null ? [] : ['['.implode(', ', $options).']']),
            ...($foreign['name'] === null ? [] : [$this->php($this->name($foreign['name'], $platform, $engine))]),
        ]).')';
    }

    // ---- writing ----

    /**
     * A name as Doctrine takes it: in backticks when the engine would read
     * it as something else — a word of SQL, or capitals PostgreSQL makes
     * small.
     */
    protected function name(string $name, AbstractPlatform $platform, string $engine): string
    {
        $plain = $engine === 'pgsql' ? '/^[a-z_][a-z0-9_]*$/' : '/^[A-Za-z_]\w*$/';

        return implode('.', array_map(
            static fn (string $part): string => preg_match($plain, $part) === 1 && !$platform->getReservedKeywordsList()->isKeyword($part) ? $part : '`'.$part.'`',
            $engine === 'pgsql' || $engine === 'sqlsrv' ? explode('.', $name, 2) : [$name]
        ));
    }

    /**
     * @param list<string> $up
     * @param list<string> $down
     */
    protected function migration(string $namespace, string $class, string $about, array $up, array $down): string
    {
        $body = static fn (array $lines): string => implode("\n", array_map(static fn (string $line): string => $line === '' ? '' : '        '.$line, $lines));

        return "<?php\n\ndeclare(strict_types=1);\n\n"
            .($namespace === '' ? '' : 'namespace '.$namespace.";\n\n")
            ."use Doctrine\\DBAL\\Schema\\Schema;\nuse Doctrine\\Migrations\\AbstractMigration;\n\n"
            .'final class '.$class." extends AbstractMigration\n{\n"
            ."    public function getDescription(): string\n    {\n        return ".$this->php(rtrim($about, '.')).";\n    }\n\n"
            ."    public function up(Schema \$schema): void\n    {\n".$body($up)."\n    }\n\n"
            ."    public function down(Schema \$schema): void\n    {\n".$body($down)."\n    }\n}\n";
    }

    /**
     * A value as PHP writes it.
     */
    protected function php(mixed $value): string
    {
        if (is_array($value)) {
            $items = [];

            foreach ($value as $key => $item) {
                $items[] = (is_string($key) ? $this->php($key).' => ' : '').$this->php($item);
            }

            return '['.implode(', ', $items).']';
        }

        if (is_string($value)) {
            return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
        }

        return is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? 'null' : var_export($value, true));
    }

    /**
     * A name or a type inside a comment, on one line.
     */
    protected function code(string $text): string
    {
        return '`'.mb_strimwidth((string) preg_replace('/\s+/', ' ', $text), 0, 80, '…').'`';
    }

    /**
     * The schema a name with no schema is looked for in, where the engine
     * keeps more than one: a table of that schema is named without it.
     */
    protected function currentSchema(): ?string
    {
        $connection = $this->viewer->connection();

        try {
            $schema = match ($this->databases->engine($connection)) {
                'pgsql' => $connection->fetchOne('select current_schema()'),
                'sqlsrv' => $connection->fetchOne('select schema_name()'),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }

        return is_string($schema) && $schema !== '' ? $schema : null;
    }

    /**
     * @param callable(): array<string, string> $read
     *
     * @return array<string, string>
     */
    protected function attempt(callable $read): array
    {
        try {
            return $read();
        } catch (\Throwable) {
            return [];
        }
    }
}
