<?php

declare(strict_types=1);

namespace Partitura\Service;

use Carbon\Carbon;
use Doctrine\DBAL\Connection;
use Partitura\Support\ForgetsBetweenRequests;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Writes the application's database as one SQL file: the structure, the
 * rows, and what has to come after them, in the dialect of the engine it
 * was read from, so the file goes back into the same kind of database.
 *
 * MySQL, MariaDB, and SQLite give their own CREATE statements; PostgreSQL
 * is rebuilt from its catalogs the way pg_dump does it, constraints after
 * the rows; SQL Server and any other engine from what its catalogs say.
 * The file is written a piece at a time and read inside one snapshot, so
 * a large database neither fills the memory nor comes out half-updated.
 *
 * The same reading serves what else is made of the database: the statement
 * that creates one table, on its page, and the rows of the fixtures.
 */
class DatabaseDumpService implements ResetInterface
{
    use ForgetsBetweenRequests;

    /** Rows in one INSERT statement. */
    protected const ROWS_PER_INSERT = 100;

    /** An INSERT statement is closed past this many bytes. */
    protected const BYTES_PER_INSERT = 1048576;

    /** Rows read from the database at a time. */
    protected const ROWS_PER_READ = 1000;

    /** A row larger than this is not offered as a statement to copy. */
    protected const BYTES_PER_COPY = 262144;

    protected Connection $connection;

    protected string $driver = '';

    /** @var callable(string): void */
    protected $write;

    public function __construct(
        protected DatabaseViewerService $viewer,
        protected DatabaseAnonymizer $anonymizer,
        protected DatabaseConnections $databases,
        protected DatabaseSchemaReader $reader,
    ) {
    }

    /**
     * The name of the file: the database and the moment it was taken.
     */
    public function filename(bool $rows = true): string
    {
        return $this->viewer->fileName().($rows ? '' : '-structure').'-'.Carbon::now()->format('Y-m-d-His').'.sql';
    }

    /**
     * Write the dump through `$write`, a piece at a time. With
     * `$credentials` off, a column the viewer hides goes out as NULL, or
     * as an empty string when it cannot be NULL — and as a placeholder of
     * its own on each row when a unique index holds it, so the file still
     * goes back in. With `$rows` off the file builds the tables and the
     * views and fills none.
     *
     * @param callable(string): void $write
     *
     * @return array{tables: int, views: int, rows: int, hidden: list<string>}
     */
    public function dump(callable $write, bool $credentials = false, bool $rows = true): array
    {
        $this->write = $write;

        $tables = $this->tables();
        $views = $this->views();

        $plans = [];
        $hidden = [];

        foreach ($rows ? $tables : [] as $table) {
            $plans[$table['key']] = $plan = $this->plan($table, $credentials);

            foreach ($plan['hidden'] as $column) {
                $hidden[] = $table['key'].'.'.$column;
            }
        }

        $summary = ['tables' => count($tables), 'views' => count($views), 'rows' => 0, 'hidden' => $hidden];

        $this->header($summary, $credentials, $rows);

        $this->within(function () use ($tables, $views, $plans, $rows, &$summary): void {
            try {
                $structure = $this->structure($tables, $views);

                foreach ($structure['before'] as $statement) {
                    $this->statement($statement);
                }

                foreach ($structure['tables'] as $key => $parts) {
                    $this->comment('Table '.$key);

                    foreach ([...$parts['drop'], ...$parts['create']] as $statement) {
                        // The next id belongs to the rows, and there are none.
                        $this->statement($rows ? $statement : $this->withoutCounter($statement));
                    }
                }

                foreach ($rows ? $tables : [] as $table) {
                    $summary['rows'] += $this->rows($table, $plans[$table['key']]);
                }

                $this->comment($rows ? 'After the rows' : 'After the tables');

                $after = [
                    ...array_merge([], ...array_column($structure['tables'], 'after')),
                    ...array_merge([], ...array_column($structure['tables'], 'foreign')),
                    ...($rows ? $structure['values']() : []),
                    ...array_values($structure['views']()),
                ];

                foreach ($after as $statement) {
                    $this->statement($statement);
                }

                $this->footer();
            } catch (\Throwable $e) {
                $this->out("\n-- The dump stopped here, so this file is incomplete:\n-- ".str_replace("\n", "\n-- ", $this->viewer->failure($e))."\n");
            }
        });

        return $summary;
    }

    /**
     * The statements that build one table or view, as the dump writes
     * them: the table, then its constraints and indexes, then its foreign
     * keys. None when the engine gives none.
     *
     * @return list<string>
     */
    public function definition(string $key): array
    {
        try {
            $this->open();

            $object = $this->viewer->objects()[$key] ?? null;

            if ($object === null) {
                return [];
            }

            if ($object['kind'] === 'view') {
                $statements = [$this->structure([], [$object])['views']()[$key] ?? ''];
            } else {
                $parts = $this->structure([$object], [])['tables'][$key] ?? ['create' => [], 'after' => [], 'foreign' => []];
                $statements = [...$parts['create'], ...$parts['after'], ...$parts['foreign']];
            }
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_filter(array_map(static fn (string $statement): string => rtrim(trim($statement), ';'), $statements), static fn (string $statement): bool => $statement !== ''));
    }

    /**
     * The statement that creates each view, by the key of the view.
     *
     * @return array<string, string>
     */
    public function viewDefinitions(): array
    {
        return $this->structure([], $this->views())['views']();
    }

    /**
     * The tables a dump holds, in the order of their names.
     *
     * @return list<array<string, mixed>>
     */
    public function tables(): array
    {
        return $this->listed('table');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function views(): array
    {
        return $this->listed('view');
    }

    /**
     * Run `$read` inside one read-only snapshot, where the engine gives
     * one: the rows of the last table are as old as those of the first.
     *
     * @template TRead
     *
     * @param callable(): TRead $read
     *
     * @return TRead
     */
    public function within(callable $read): mixed
    {
        $this->open();

        $snapshot = $this->snapshot();

        try {
            return $read();
        } finally {
            if ($snapshot) {
                try {
                    $this->connection->rollBack();
                } catch (\Throwable) {
                    // The snapshot only read; nothing is lost if it cannot be closed.
                }
            }
        }
    }

    protected function open(): void
    {
        $this->connection = $this->viewer->connection();
        $this->driver = $this->databases->engine($this->connection);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function listed(string $kind): array
    {
        $this->open();

        return array_values(array_filter(
            $this->viewer->objects(),
            static fn (array $object): bool => $object['kind'] === $kind
        ));
    }

    /**
     * What one table needs to have its rows written.
     *
     * @param array<string, mixed> $table
     *
     * @return array{columns: list<array{name: string, nullable: bool, binary: bool, numeric: bool, hidden: bool, distinct: bool, serial: bool, type: string, nothing: bool|int|string|null}>, order: list<string>, hidden: list<string>, identity: bool, overriding: bool}
     */
    public function plan(array $table, bool $credentials): array
    {
        $this->open();

        $structure = $this->viewer->structure($table);
        $columns = [];
        $hidden = [];
        $identity = false;
        $order = $structure['primary'];
        $unique = [];

        $uniqueOrder = [];

        foreach ($structure['indexes'] as $index) {
            // An index on an expression has a column without a name.
            if ($index['unique'] && !in_array('', $index['columns'], true)) {
                $unique = array_merge($unique, $index['columns']);
                $uniqueOrder = $uniqueOrder === [] ? $index['columns'] : $uniqueOrder;
            }
        }

        // Pages are read with OFFSET: without an order the engine may hand
        // the same row twice and another never. A unique index orders as
        // well as a key; SQLite and Postgres have a row address to fall on.
        $order = $order !== [] ? $order : $uniqueOrder;

        if ($order === []) {
            $order = match ($this->driver) {
                'sqlite' => ['rowid'],
                'pgsql' => ['ctid'],
                default => [],
            };
        }

        foreach ($structure['columns'] as $column) {
            // A generated column is computed again on the way in.
            if ($column['generation'] !== null) {
                continue;
            }

            $name = $column['name'];
            $hide = !$credentials && $this->viewer->masked($name);
            $identity = $identity || $column['auto_increment'];

            if ($hide) {
                $hidden[] = $name;
            }

            $typeName = strtolower($column['type_name']);

            $columns[] = [
                'name' => $name,
                'nullable' => $column['nullable'],
                'binary' => (bool) preg_match('/blob|binary|bytea|^image$/', $typeName),
                'numeric' => (bool) preg_match('/int|dec|num|float|double|real|money|serial/', $typeName),
                'hidden' => $hide,
                // Two rows cannot share one value under a unique index.
                'distinct' => in_array($name, $unique, true),
                'serial' => $column['auto_increment'],
                // As the engine writes it — `varchar(40)`, `enum('a','b')` — for the anonymizer.
                'type' => (($column['enum'] ?? false) ? 'enum ' : '').$column['type'],
                'nothing' => $column['nullable'] ? null : $this->nothing($column),
            ];
        }

        return [
            'columns' => $columns,
            'order' => $order,
            'hidden' => $hidden,
            'identity' => $identity,
            'overriding' => in_array('always', array_column($structure['columns'], 'identity'), true),
        ];
    }

    /**
     * The rows of a table as the database holds them, one at a time, in an
     * order that stays the same from one reading to the next.
     *
     * @param array<string, mixed> $table
     * @param array{columns: list<array{name: string, binary: bool}>, order: list<string>} $plan
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function records(array $table, array $plan): \Generator
    {
        $binary = array_column(array_filter($plan['columns'], static fn (array $column): bool => $column['binary']), 'name');
        $sql = 'select '.$this->reader->selection($this->driver, $binary).' from '.$this->table($table);

        if ($plan['order'] === []) {
            // A heap with no key and no unique index (MySQL, SQL Server):
            // OFFSET pages have no stable order, so it is read in one pass.
            yield from $this->connection->iterateAssociative($sql);

            return;
        }

        $sql .= ' order by '.implode(', ', array_map(fn (string $column): string => $this->quote($column), $plan['order']));
        $platform = $this->connection->getDatabasePlatform();
        $offset = 0;

        do {
            $records = $this->connection->fetchAllAssociative($platform->modifyLimitQuery($sql, self::ROWS_PER_READ, $offset));
            $offset += self::ROWS_PER_READ;

            foreach ($records as $record) {
                yield $record;
            }
        } while (count($records) === self::ROWS_PER_READ);
    }

    /**
     * Whether this download is anonymizing rows.
     */
    public function anonymizing(): bool
    {
        return $this->anonymizer->active();
    }

    /**
     * The value of one column as a dump or a fixture may write it. A hidden
     * column, and a column the map hides, becomes the placeholder. Any
     * other column is replaced when anonymizing is on.
     *
     * @param array{name: string, nullable: bool, binary: bool, numeric: bool, hidden: bool, distinct: bool, serial: bool, type: string, nothing: bool|int|string|null} $column
     */
    public function exportedValue(string $table, array $column, mixed $value, int $row): mixed
    {
        if ($column['hidden']) {
            return $this->hiddenValue($column, $row);
        }

        if (!$this->anonymizer->active()) {
            return $value;
        }

        $applied = $this->anonymizer->apply($table, $column['name'], $value, false, $column['numeric'], $column['binary'], $column['type']);

        return $applied['masked'] ? $this->hiddenValue($column, $row) : $applied['value'];
    }

    /**
     * What a hidden column holds in place of its value: NULL, or nothing
     * when it cannot be NULL. Under a unique index every row gets a value
     * of its own instead — the same one twice would refuse the restore,
     * and SQL Server takes NULL only once.
     *
     * @param array{nullable: bool, numeric: bool, distinct: bool, type: string, nothing: bool|int|string|null} $column
     */
    public function hiddenValue(array $column, int $row): bool|int|string|null
    {
        if ($column['distinct'] && (!$column['nullable'] || $this->driver === 'sqlsrv')) {
            return match (true) {
                $column['numeric'] => $row,
                (bool) preg_match('/^(uuid|uniqueidentifier)$/i', $column['type']) => sprintf('00000000-0000-0000-0000-%012x', $row),
                default => 'hidden-'.$row,
            };
        }

        return $column['nothing'];
    }

    /**
     * What a column that cannot be NULL takes when it is told nothing: an
     * empty text, unless its type would refuse one.
     *
     * @param array{type: string, type_name: string, enum?: bool} $column
     */
    protected function nothing(array $column): bool|int|string
    {
        if ($column['enum'] ?? false) {
            foreach ($this->reader->enums($this->connection) as $enum) {
                if ($enum['name'] === $column['type_name']) {
                    return preg_match("/^'((?:[^']|'')*)'/", $enum['labels'], $label) === 1 ? str_replace("''", "'", $label[1]) : '';
                }
            }
        }

        if (preg_match("/^enum\s*\('((?:[^']|'')*)'/i", $column['type'], $label) === 1) {
            return str_replace("''", "'", $label[1]);
        }

        $category = $this->anonymizer->category($column['type']);

        return match (true) {
            str_ends_with($column['type'], '[]') => '{}',
            str_ends_with($column['type'], 'range') => 'empty',
            $category === 'json' => '{}',
            $category === 'boolean' => $column['type_name'] === 'bit' ? 0 : false,
            $category === 'uuid' => '00000000-0000-0000-0000-000000000000',
            $category === 'date' => '2000-01-01',
            $category === 'datetime' => '2000-01-01 00:00:00',
            $category === 'time' => '00:00:00',
            $category === 'year' => 2000,
            $category === 'ip' => '0.0.0.0',
            $category === 'mac' => '00:00:00:00:00:00',
            $category === 'numeric' => 0,
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $table
     * @param array{columns: list<array{name: string, nullable: bool, binary: bool, numeric: bool, hidden: bool, distinct: bool, serial: bool, type: string, nothing: bool|int|string|null}>, order: list<string>, hidden: list<string>, identity: bool, overriding: bool} $plan
     */
    protected function rows(array $table, array $plan): int
    {
        if ($plan['columns'] === []) {
            return 0;
        }

        $target = $this->table($table);
        $head = $this->insertHead($table, $plan);
        $identityInsert = $this->driver === 'sqlsrv' && $plan['identity'];

        $this->comment('Rows of '.$table['key']);

        if ($identityInsert) {
            $this->statement('SET IDENTITY_INSERT '.$target.' ON');
        }

        $written = 0;
        $batch = [];
        $bytes = 0;

        foreach ($this->records($table, $plan) as $record) {
            $tuple = $this->tuple($plan, $record, $written + 1, (string) $table['key']);
            $batch[] = $tuple;
            $bytes += strlen($tuple);
            ++$written;

            if (count($batch) >= self::ROWS_PER_INSERT || $bytes >= self::BYTES_PER_INSERT) {
                $this->statement($head."\n".implode(",\n", $batch));
                $batch = [];
                $bytes = 0;
            }
        }

        if ($batch !== []) {
            $this->statement($head."\n".implode(",\n", $batch));
        }

        if ($identityInsert) {
            $this->statement('SET IDENTITY_INSERT '.$target.' OFF');
        }

        return $written;
    }

    /**
     * Each of `$records` as an INSERT statement of its own, written the
     * way the dump writes a row — the columns named, the values as
     * literals of the engine, what the viewer hides left out. Null for a
     * row too large to be copied.
     *
     * @param array<string, mixed> $table
     * @param list<array<string, mixed>> $records
     *
     * @return list<string|null>
     */
    public function inserts(array $table, array $records, int $from = 1): array
    {
        try {
            $plan = $this->plan($table, false);

            if ($plan['columns'] === []) {
                return [];
            }

            $target = $this->table($table);
            $head = ($plan['hidden'] === [] ? '' : '-- Left out, as the page hides them: '.implode(', ', $plan['hidden'])."\n")
                .($this->anonymizer->active() ? "-- Personal columns are anonymized.\n" : '')
                .$this->insertHead($table, $plan);
            $identityInsert = $this->driver === 'sqlsrv' && $plan['identity'];
            $inserts = [];

            foreach (array_values($records) as $index => $record) {
                $statement = $head."\n".$this->tuple($plan, $record, $from + $index, (string) $table['key']).';';

                if ($identityInsert) {
                    $statement = 'SET IDENTITY_INSERT '.$target." ON;\n".$statement."\nSET IDENTITY_INSERT ".$target.' OFF;';
                }

                $inserts[] = strlen($statement) > self::BYTES_PER_COPY ? null : $statement;
            }

            return $inserts;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $table
     * @param array{columns: list<array{name: string}>, overriding: bool} $plan
     */
    protected function insertHead(array $table, array $plan): string
    {
        $names = implode(', ', array_map(fn (array $column): string => $this->quote($column['name']), $plan['columns']));

        return 'INSERT INTO '.$this->table($table).' ('.$names.')'.($plan['overriding'] ? ' OVERRIDING SYSTEM VALUE' : '').' VALUES';
    }

    /**
     * The values of one row, in the order of the columns of the plan.
     *
     * @param array{columns: list<array{name: string, nullable: bool, binary: bool, numeric: bool, hidden: bool, distinct: bool, serial: bool, type: string, nothing: bool|int|string|null}>} $plan
     * @param array<string, mixed> $record
     */
    protected function tuple(array $plan, array $record, int $row, string $table): string
    {
        $values = [];

        foreach ($plan['columns'] as $column) {
            $value = $this->exportedValue($table, $column, $record[$column['name']] ?? null, $row);
            $asBinary = $column['hidden']
                ? $column['binary'] && is_string($value) && $value !== ''
                : $column['binary'];
            $literal = $this->literal($value, $asBinary);
            $values[] = $asBinary && $value !== null && $this->storedAsText($record, $column['name']) ? 'CAST('.$literal.' AS TEXT)' : $literal;
        }

        return '('.implode(', ', $values).')';
    }

    /**
     * Whether SQLite holds the value of a binary column as text.
     *
     * @param array<string, mixed> $record
     */
    public function storedAsText(array $record, string $column): bool
    {
        return ($record[DatabaseSchemaReader::STORED.$column] ?? null) === 'text';
    }

    // ---- the structure ----

    /**
     * What builds the tables and the views, in the pieces a dump puts in
     * order: what comes before any table, then for each table what drops
     * it, what creates it, what has to wait for the rows — its constraints
     * and indexes — and its foreign keys, which wait for every table. The
     * numbers the sequences are at and the views are read when asked for,
     * after the rows.
     *
     * @param list<array<string, mixed>> $tables
     * @param list<array<string, mixed>> $views
     *
     * @return array{before: list<string>, tables: array<string, array{drop: list<string>, create: list<string>, after: list<string>, foreign: list<string>}>, values: callable(): list<string>, views: callable(): array<string, string>}
     */
    protected function structure(array $tables, array $views): array
    {
        return match ($this->driver) {
            'mysql', 'mariadb' => $this->mysqlStructure($tables, $views),
            'sqlite' => $this->sqliteStructure($tables, $views),
            'pgsql' => $this->pgsqlStructure($tables, $views),
            default => $this->genericStructure($tables, $views),
        };
    }

    /**
     * MySQL writes the next AUTO_INCREMENT number among the options of the
     * table, on the line that closes it.
     */
    protected function withoutCounter(string $statement): string
    {
        return in_array($this->driver, ['mysql', 'mariadb'], true)
            ? (string) preg_replace('/^(\)[^\n]*?) AUTO_INCREMENT=\d+/m', '$1', $statement)
            : $statement;
    }

    // ---- MySQL and MariaDB ----

    /**
     * @param list<array<string, mixed>> $tables
     * @param list<array<string, mixed>> $views
     *
     * @return array{before: list<string>, tables: array<string, array{drop: list<string>, create: list<string>, after: list<string>, foreign: list<string>}>, values: callable(): list<string>, views: callable(): array<string, string>}
     */
    protected function mysqlStructure(array $tables, array $views): array
    {
        $structure = [
            'before' => array_map(fn (array $view): string => 'DROP VIEW IF EXISTS '.$this->table($view), $views),
            'tables' => [],
            'values' => static fn (): array => [],
            'views' => function () use ($views): array {
                $definitions = [];

                foreach ($views as $view) {
                    // A view keeps the account that made it only where that account exists.
                    $definitions[(string) $view['key']] = (string) preg_replace(
                        '/\s+DEFINER\s*=\s*`(?:[^`]|``)*`@`(?:[^`]|``)*`/',
                        '',
                        $this->secondColumn('SHOW CREATE VIEW '.$this->table($view))
                    );
                }

                return $definitions;
            },
        ];

        foreach ($tables as $table) {
            $structure['tables'][(string) $table['key']] = [
                'drop' => ['DROP TABLE IF EXISTS '.$this->table($table)],
                'create' => [$this->secondColumn('SHOW CREATE TABLE '.$this->table($table))],
                'after' => [],
                'foreign' => [],
            ];
        }

        return $structure;
    }

    protected function secondColumn(string $sql): string
    {
        $row = $this->connection->fetchNumeric($sql) ?: [];

        return (string) ($row[1] ?? '');
    }

    // ---- SQLite ----

    /**
     * @param list<array<string, mixed>> $tables
     * @param list<array<string, mixed>> $views
     *
     * @return array{before: list<string>, tables: array<string, array{drop: list<string>, create: list<string>, after: list<string>, foreign: list<string>}>, values: callable(): list<string>, views: callable(): array<string, string>}
     */
    protected function sqliteStructure(array $tables, array $views): array
    {
        $tableKeys = array_column($tables, 'key', 'raw');
        $viewKeys = array_column($views, 'key', 'raw');
        $master = $this->connection->fetchAllAssociative(
            "select type, name, tbl_name, sql from sqlite_master where sql is not null and name not like 'sqlite\\_%' escape '\\' "
            ."order by case type when 'table' then 0 when 'index' then 1 when 'trigger' then 2 else 3 end, rowid"
        );

        $created = [];
        $definitions = [];

        foreach ($master as $entry) {
            $type = (string) $entry['type'];
            $name = (string) $entry['name'];
            $owner = (string) $entry['tbl_name'];

            if ($type === 'table' && isset($tableKeys[$name])) {
                $created[(string) $tableKeys[$name]] = [
                    'drop' => ['DROP TABLE IF EXISTS '.$this->quote($name)],
                    'create' => [(string) $entry['sql']],
                    'after' => [],
                    'foreign' => [],
                ];
            } elseif (($type === 'index' || $type === 'trigger') && isset($tableKeys[$owner], $created[(string) $tableKeys[$owner]])) {
                // A trigger would fire on every row of the dump: it waits for them.
                $created[(string) $tableKeys[$owner]]['after'][] = (string) $entry['sql'];
            } elseif ($type === 'view' && isset($viewKeys[$name])) {
                $definitions[(string) $viewKeys[$name]] = (string) $entry['sql'];
            }
        }

        $names = array_keys($tableKeys);

        return [
            'before' => array_map(fn (array $view): string => 'DROP VIEW IF EXISTS '.$this->table($view), $views),
            'tables' => $created,
            'values' => function () use ($names): array {
                // The next AUTOINCREMENT number of each table.
                $sequence = $this->connection->fetchOne("select name from sqlite_master where type = 'table' and name = 'sqlite_sequence'") !== false
                    ? array_values(array_filter(
                        $this->connection->fetchAllAssociative('select name, seq from sqlite_sequence'),
                        static fn (array $row): bool => in_array($row['name'], $names, true)
                    ))
                    : [];

                if ($sequence === []) {
                    return [];
                }

                return [
                    'DELETE FROM "sqlite_sequence" WHERE "name" IN ('.implode(', ', array_map(fn (array $row): string => $this->literal($row['name']), $sequence)).')',
                    'INSERT INTO "sqlite_sequence" ("name", "seq") VALUES '.implode(', ', array_map(fn (array $row): string => '('.$this->literal($row['name']).', '.$this->literal($row['seq']).')', $sequence)),
                ];
            },
            'views' => static fn (): array => $definitions,
        ];
    }

    // ---- PostgreSQL ----

    /**
     * Tables without their constraints, the rows, then the primary keys,
     * the unique and check constraints, the indexes, the foreign keys, the
     * sequence values, and the views — the order pg_dump writes in, so
     * the rows load whatever order the tables come in.
     *
     * @param list<array<string, mixed>> $tables
     * @param list<array<string, mixed>> $views
     *
     * @return array{before: list<string>, tables: array<string, array{drop: list<string>, create: list<string>, after: list<string>, foreign: list<string>}>, values: callable(): list<string>, views: callable(): array<string, string>}
     */
    protected function pgsqlStructure(array $tables, array $views): array
    {
        $before = [];

        foreach ($views as $view) {
            $before[] = 'DROP VIEW IF EXISTS '.$this->table($view).' CASCADE';
        }

        foreach ($tables as $table) {
            $before[] = 'DROP TABLE IF EXISTS '.$this->table($table).' CASCADE';
        }

        $enums = $this->reader->enums($this->connection);
        $extensions = $this->reader->extensions($this->connection);
        // The ones a column owns are made with their table.
        $counters = $this->reader->sequences($this->connection);

        $schemas = array_unique(array_merge(
            array_map(static fn (array $object): string => (string) $object['schema'], array_merge($tables, $views)),
            array_column($enums, 'schema'),
            array_values($extensions),
            array_column($counters, 'schema')
        ));

        foreach ($schemas as $schema) {
            if (!in_array($schema, ['', 'public', 'pg_catalog'], true)) {
                $before[] = 'CREATE SCHEMA IF NOT EXISTS '.$this->quote($schema);
            }
        }

        foreach ($extensions as $extension => $schema) {
            $before[] = 'CREATE EXTENSION IF NOT EXISTS '.$this->quote($extension).($schema === 'pg_catalog' ? '' : ' WITH SCHEMA '.$this->quote($schema));
        }

        foreach ($counters as $counter) {
            $sequence = $this->quote($counter['schema'], $counter['name']);
            $before[] = 'DROP SEQUENCE IF EXISTS '.$sequence.' CASCADE';
            $before[] = 'CREATE SEQUENCE '.$sequence.($counter['step'] === 1 ? '' : ' INCREMENT BY '.$counter['step']);
        }

        foreach ($enums as $enum) {
            $type = $this->quote((string) $enum['schema'], (string) $enum['name']);
            $before[] = 'DROP TYPE IF EXISTS '.$type.' CASCADE';
            $before[] = 'CREATE TYPE '.$type.' AS ENUM ('.$enum['labels'].')';
        }

        $created = [];
        $sequences = [];

        foreach ($tables as $table) {
            [$owner, $name] = [(string) $table['schema'], (string) $table['raw']];
            $qualified = $this->table($table);
            $parts = ['drop' => [], 'create' => [], 'after' => [], 'foreign' => []];

            $owned = $this->connection->fetchAllAssociative(
                'select sn.nspname as schema, s.relname as name, a.attname as "column", d.deptype as kind from pg_depend d '
                ."join pg_class s on s.oid = d.objid and s.relkind = 'S' join pg_namespace sn on sn.oid = s.relnamespace "
                .'join pg_class t on t.oid = d.refobjid join pg_namespace tn on tn.oid = t.relnamespace '
                .'join pg_attribute a on a.attrelid = t.oid and a.attnum = d.refobjsubid '
                ."where d.classid = 'pg_class'::regclass and d.refclassid = 'pg_class'::regclass and d.deptype in ('a', 'i') "
                .'and tn.nspname = ? and t.relname = ?',
                [$owner, $name]
            );

            // A serial column's default names its sequence: it has to exist first.
            foreach ($owned as $sequence) {
                if ($sequence['kind'] === 'a') {
                    $parts['create'][] = 'CREATE SEQUENCE IF NOT EXISTS '.$this->quote((string) $sequence['schema'], (string) $sequence['name']);
                }
            }

            $columns = $this->reader->columns($this->connection, $table);
            $definitions = array_map(fn (array $column): string => $this->quote($column['name']).' '.$this->reader->definition('pgsql', $column), $columns);

            $parts['create'][] = 'CREATE TABLE '.$qualified." (\n    ".implode(",\n    ", $definitions)."\n)";

            foreach ($owned as $sequence) {
                if ($sequence['kind'] === 'a') {
                    $parts['create'][] = 'ALTER SEQUENCE '.$this->quote((string) $sequence['schema'], (string) $sequence['name']).' OWNED BY '.$this->quote($owner, $name, (string) $sequence['column']);
                }

                $sequences[] = [$this->quote((string) $sequence['schema'], (string) $sequence['name']), $qualified, (string) $sequence['column']];
            }

            foreach ($this->connection->fetchAllAssociative(
                'select con.conname as name, con.contype as type, pg_get_constraintdef(con.oid) as definition from pg_constraint con '
                .'join pg_class t on t.oid = con.conrelid join pg_namespace n on n.oid = t.relnamespace '
                ."where n.nspname = ? and t.relname = ? and con.contype in ('p', 'u', 'c', 'x', 'f') "
                ."order by case con.contype when 'p' then 0 when 'u' then 1 when 'c' then 2 when 'x' then 3 else 4 end, con.conname",
                [$owner, $name]
            ) as $constraint) {
                $sql = 'ALTER TABLE ONLY '.$qualified.' ADD CONSTRAINT '.$this->quote((string) $constraint['name']).' '.$constraint['definition'];

                $parts[$constraint['type'] === 'f' ? 'foreign' : 'after'][] = $sql;
            }

            $comment = $table['comment'] ?? null;

            if (is_string($comment) && $comment !== '') {
                $parts['after'][] = 'COMMENT ON TABLE '.$qualified.' IS '.$this->literal($comment);
            }

            // Doctrine DBAL 3 keeps the type of a column in its comment.
            foreach ($columns as $column) {
                if ($column['comment'] !== null) {
                    $parts['after'][] = 'COMMENT ON COLUMN '.$qualified.'.'.$this->quote($column['name']).' IS '.$this->literal($column['comment']);
                }
            }

            foreach ($this->connection->fetchFirstColumn(
                'select pg_get_indexdef(ix.indexrelid) as definition from pg_index ix '
                .'join pg_class t on t.oid = ix.indrelid join pg_namespace n on n.oid = t.relnamespace '
                .'where n.nspname = ? and t.relname = ? and not exists '
                ."(select 1 from pg_constraint con where con.conindid = ix.indexrelid and con.conrelid = ix.indrelid and con.contype in ('p', 'u', 'x'))",
                [$owner, $name]
            ) as $index) {
                $parts['after'][] = (string) $index;
            }

            $created[(string) $table['key']] = $parts;
        }

        return [
            'before' => $before,
            'tables' => $created,
            'values' => function () use ($sequences, $counters): array {
                $values = [];

                foreach ($counters as $counter) {
                    if ($counter['last'] !== null) {
                        $values[] = 'SELECT pg_catalog.setval('.$this->literal($this->quote($counter['schema'], $counter['name'])).', '.$counter['last'].', true)';
                    }
                }

                foreach ($sequences as [$sequence, $table, $column]) {
                    $state = $this->connection->fetchAssociative('select last_value, is_called from '.$sequence) ?: [];

                    if (isset($state['last_value'])) {
                        $values[] = 'SELECT pg_catalog.setval(pg_get_serial_sequence('.$this->literal($table).', '.$this->literal($column).'), '
                            .(int) $state['last_value'].', '.(!empty($state['is_called']) ? 'true' : 'false').')';
                    }
                }

                return $values;
            },
            'views' => function () use ($views): array {
                $definitions = [];

                foreach ($views as $view) {
                    $definition = (string) $this->connection->fetchOne(
                        'select pg_get_viewdef(c.oid, true) from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = ? and c.relname = ?',
                        [(string) $view['schema'], (string) $view['raw']]
                    );
                    $definitions[(string) $view['key']] = 'CREATE OR REPLACE VIEW '.$this->table($view).' AS '.rtrim(trim($definition), ';');
                }

                return $definitions;
            },
        ];
    }

    // ---- SQL Server and any other engine ----

    /**
     * Rebuilt from what {@see DatabaseSchemaReader} reports: columns, the
     * primary key, then indexes and foreign keys after the rows.
     *
     * @param list<array<string, mixed>> $tables
     * @param list<array<string, mixed>> $views
     *
     * @return array{before: list<string>, tables: array<string, array{drop: list<string>, create: list<string>, after: list<string>, foreign: list<string>}>, values: callable(): list<string>, views: callable(): array<string, string>}
     */
    protected function genericStructure(array $tables, array $views): array
    {
        $created = [];
        $raw = [];

        foreach ($this->viewer->objects() as $object) {
            if ($object['kind'] === 'table') {
                $raw[$object['schema'].'.'.$object['raw']] = $object;
            }
        }

        foreach ($tables as $table) {
            $parts = ['drop' => [], 'create' => [], 'after' => [], 'foreign' => []];
            $definitions = [];

            $structure = $this->viewer->structure($table);

            foreach ($structure['columns'] as $column) {
                $definitions[] = $this->quote($column['name']).' '.$this->reader->definition($this->driver, $column);
            }

            foreach ($structure['indexes'] as $index) {
                $columns = implode(', ', array_map(fn (string $column): string => $this->quote($column), $index['columns']));

                if ($columns === '') {
                    continue;
                }

                if ($index['primary']) {
                    $definitions[] = 'PRIMARY KEY ('.$columns.')';
                } else {
                    $parts['after'][] = 'CREATE '.($index['unique'] ? 'UNIQUE ' : '').'INDEX '.$this->quote($index['name']).' ON '.$this->table($table).' ('.$columns.')';
                }
            }

            foreach ($structure['foreign_keys'] as $key) {
                $target = $raw[($key['foreign_schema'] ?? $table['schema']).'.'.$key['foreign_table']] ?? null;
                $references = $target !== null
                    ? $this->table($target)
                    : $this->quote(...array_values(array_filter([(string) $key['foreign_schema'], $key['foreign_table']], static fn (string $part): bool => $part !== '')));

                $parts['foreign'][] = 'ALTER TABLE '.$this->table($table).' ADD '
                    .($key['name'] !== null ? 'CONSTRAINT '.$this->quote($key['name']).' ' : '')
                    .'FOREIGN KEY ('.implode(', ', array_map(fn (string $column): string => $this->quote($column), $key['columns'])).') '
                    .'REFERENCES '.$references.' ('.implode(', ', array_map(fn (string $column): string => $this->quote($column), $key['foreign_columns'])).')'
                    .($key['on_delete'] !== null ? ' ON DELETE '.strtoupper($key['on_delete']) : '')
                    .($key['on_update'] !== null ? ' ON UPDATE '.strtoupper($key['on_update']) : '');
            }

            $parts['create'][] = 'CREATE TABLE '.$this->table($table)." (\n    ".implode(",\n    ", $definitions)."\n)";
            $created[(string) $table['key']] = $parts;
        }

        return [
            'before' => [],
            'tables' => $created,
            'values' => static fn (): array => [],
            'views' => function () use ($views): array {
                $definitions = [];

                foreach ($this->reader->views($this->connection) as $row) {
                    foreach ($views as $view) {
                        if ($row['name'] === $view['raw'] && $row['schema'] === $view['schema']) {
                            $definitions[(string) $view['key']] = preg_match('/^create\s/i', $row['definition']) === 1 ? $row['definition'] : 'CREATE VIEW '.$this->table($view).' AS '.$row['definition'];
                        }
                    }
                }

                return $definitions;
            },
        ];
    }

    // ---- writing ----

    /**
     * @param array{tables: int, views: int, rows: int, hidden: list<string>} $summary
     */
    protected function header(array $summary, bool $credentials, bool $rows = true): void
    {
        $connection = $this->viewer->describe();
        $where = $connection['database'].($connection['host'] !== null ? ' @ '.$connection['host'] : '');
        $restore = match ($this->driver) {
            'mysql', 'mariadb' => 'mysql DATABASE < FILE.sql',
            'pgsql' => 'psql -d DATABASE -f FILE.sql',
            'sqlite' => 'sqlite3 database.sqlite < FILE.sql',
            'sqlsrv' => 'sqlcmd -d DATABASE -i FILE.sql',
            default => null,
        };

        $lines = [
            'Partitura database dump',
            'Driver:      '.$connection['driver_label'],
            'Database:    '.$where.' (connection '.$connection['name'].')',
            'Made:        '.Carbon::now()->utc()->format('Y-m-d H:i:s').' UTC',
            'Contents:    '.$summary['tables'].' '.($summary['tables'] === 1 ? 'table' : 'tables').', '.$summary['views'].' '.($summary['views'] === 1 ? 'view' : 'views').', '.($rows ? 'every row' : 'no rows — the structure alone'),
        ];

        // With no row there is no value to leave out.
        if ($rows && $credentials) {
            $lines[] = 'Credentials: included — passwords, tokens, and secrets are in this file. Keep it private.';
        } elseif ($rows && $summary['hidden'] === []) {
            $lines[] = 'Credentials: no column holds any.';
        } elseif ($rows) {
            $lines[] = 'Credentials: left out — written as NULL, or as an empty string where NULL is not allowed';
            $lines[] = '             (as hidden-N, one for each row, where the column is unique):';

            foreach ($summary['hidden'] as $column) {
                $lines[] = '               '.$column;
            }
        }

        if ($rows && $this->anonymizer->active()) {
            $lines[] = 'Rows:        anonymized — the map in .partitura/anonymization.yaml, and a safe default for every other personal column.';
        }

        $lines[] = '';
        $lines[] = in_array($this->driver, ['mysql', 'mariadb', 'sqlite', 'pgsql'], true)
            ? 'Each table and view is dropped first if it exists. Triggers'.($this->driver === 'sqlite' ? ' are kept; functions' : ', functions,').' and grants are not part of the dump.'
            : 'Restore into an empty database. Triggers, functions, and grants are not part of the dump.';

        if ($restore !== null) {
            $lines[] = 'Restore:     '.$restore;
        }

        $this->out('-- '.implode("\n-- ", $lines)."\n\n");

        match ($this->driver) {
            'mysql', 'mariadb' => $this->out(
                "SET NAMES utf8mb4;\n"
                ."SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS = 0;\n"
                ."SET @OLD_UNIQUE_CHECKS = @@UNIQUE_CHECKS, UNIQUE_CHECKS = 0;\n"
                ."SET @OLD_SQL_MODE = @@SQL_MODE, SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n"
            ),
            'sqlite' => $this->out("PRAGMA foreign_keys = OFF;\nBEGIN TRANSACTION;\n"),
            'pgsql' => $this->out(
                "SET client_encoding = 'UTF8';\n"
                ."SET standard_conforming_strings = on;\n"
                ."SET check_function_bodies = false;\n"
                ."SET client_min_messages = warning;\n"
            ),
            default => null,
        };
    }

    protected function footer(): void
    {
        match ($this->driver) {
            'mysql', 'mariadb' => $this->out(
                "\nSET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS;\n"
                ."SET UNIQUE_CHECKS = @OLD_UNIQUE_CHECKS;\n"
                ."SET SQL_MODE = @OLD_SQL_MODE;\n"
            ),
            'sqlite' => $this->out("\nCOMMIT;\nPRAGMA foreign_keys = ON;\n"),
            default => null,
        };

        $this->out("\n-- Dump complete.\n");
    }

    /**
     * Opens the snapshot `within()` reads in. False when the engine gives
     * none, or refuses it.
     */
    protected function snapshot(): bool
    {
        if (!in_array($this->driver, ['mysql', 'mariadb', 'pgsql', 'sqlite'], true)) {
            return false;
        }

        try {
            $this->connection->beginTransaction();
        } catch (\Throwable) {
            return false;
        }

        try {
            if ($this->driver === 'pgsql') {
                $this->connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                // With no search path the catalogs name every table, type, and
                // sequence with its schema, so the file restores under any path.
                $this->connection->executeStatement("SELECT pg_catalog.set_config('search_path', '', true)");
            }
        } catch (\Throwable) {
            // Nothing more is read in a transaction PostgreSQL has given up on.
            $this->connection->rollBack();

            return false;
        }

        return true;
    }

    protected function statement(string $sql): void
    {
        $sql = rtrim(trim($sql), ';');

        if ($sql === '') {
            return;
        }

        // SQL Server tools run a script in batches: a view must open one.
        $this->out($sql.";\n".($this->driver === 'sqlsrv' ? "GO\n" : ''));
    }

    protected function comment(string $text): void
    {
        $this->out("\n-- ".str_replace("\n", ' ', $text)."\n");
    }

    protected function out(string $chunk): void
    {
        ($this->write)($chunk);
    }

    /**
     * A value as a literal of the engine.
     */
    protected function literal(mixed $value, bool $binary = false): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_resource($value)) {
            // The page may have read the stream before the statement is written.
            if (stream_get_meta_data($value)['seekable']) {
                rewind($value);
            }

            $value = (string) stream_get_contents($value);
        }

        if (is_bool($value)) {
            return $this->driver === 'pgsql' ? ($value ? 'TRUE' : 'FALSE') : ($value ? '1' : '0');
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? var_export($value, true) : $this->literal(is_nan($value) ? 'NaN' : ($value > 0 ? 'Infinity' : '-Infinity'));
        }

        $string = is_scalar($value) ? (string) $value : (string) json_encode($value);

        if ($binary || !mb_check_encoding($string, 'UTF-8')) {
            return $this->bytes($string);
        }

        // SQLite reads a quoted string up to its first NUL byte.
        if ($this->driver === 'sqlite' && str_contains($string, "\0")) {
            return 'CAST('.$this->bytes($string).' AS TEXT)';
        }

        $quoted = $this->connection->quote($string);

        // pdo_sqlsrv already answers `N'…'` under UTF-8; a second N would not parse.
        return $this->driver === 'sqlsrv' && !str_starts_with($quoted, 'N\'') ? 'N'.$quoted : $quoted;
    }

    protected function bytes(string $bytes): string
    {
        $hex = strtoupper(bin2hex($bytes));

        return match ($this->driver) {
            'pgsql' => "decode('".$hex."', 'hex')",
            'sqlite' => "X'".$hex."'",
            default => $hex === '' ? "''" : '0x'.$hex,
        };
    }

    /**
     * @param array<string, mixed> $object
     */
    protected function table(array $object): string
    {
        return $this->reader->quoteTable($this->driver, $object);
    }

    protected function quote(string ...$parts): string
    {
        return $this->reader->quote($this->driver, ...$parts);
    }
}
