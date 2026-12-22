<?php

declare(strict_types=1);

namespace Partitura\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Partitura\Support\App;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads the application's own database for the dashboard: the tables and
 * views of the connection the app uses, their structure, and their rows a
 * page at a time. The structure comes from {@see DatabaseSchemaReader} and
 * the rows through Doctrine DBAL, so one code path serves MySQL, MariaDB,
 * PostgreSQL, SQLite, and SQL Server alike. It only ever reads.
 */
class DatabaseViewerService implements ResetInterface
{
    public const MASK = FileManagerService::MASK;

    /** How much of a value a cell of the grid shows. */
    protected const CELL_CHARS = 120;

    /** How much of a value the row panel shows. */
    protected const VALUE_CHARS = 20000;

    /** A value longer than this is not offered as a filter link. */
    protected const LINK_CHARS = 200;

    protected const DRIVERS = [
        'mysql' => 'MySQL',
        'mariadb' => 'MariaDB',
        'pgsql' => 'PostgreSQL',
        'sqlite' => 'SQLite',
        'sqlsrv' => 'SQL Server',
        'oracle' => 'Oracle',
        'db2' => 'Db2',
    ];

    /** The letters of a ULID. */
    protected const BASE32 = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** @var array<string, array<string, array{key: string, name: string, raw: string, schema: string|null, kind: string, size: int|null, comment: string|null}>> */
    protected array $objects = [];

    public function __construct(
        protected DatabaseConnections $databases,
        protected DatabaseAnonymizer $anonymizer,
        protected DatabaseSchemaReader $reader,
    ) {
    }

    /**
     * A worker serves many requests with one kernel: a migration may have
     * run since the tables were listed.
     */
    public function reset(): void
    {
        $this->objects = [];
    }

    /**
     * The connection the viewer reads: `database_viewer.connection` when it
     * is set, otherwise the default connection of Doctrine. Empty in an
     * application that has none.
     */
    public function connectionName(): string
    {
        $configured = App::option('database_viewer.connection');

        return is_string($configured) && $configured !== '' ? $configured : (string) $this->databases->default();
    }

    /**
     * Where the connection points, from its configuration — never its
     * password or its URL, which can carry one.
     *
     * @return array{name: string, driver: string, driver_label: string, database: string, host: string|null}
     */
    public function describe(): array
    {
        $driver = '';
        $config = [];

        try {
            $connection = $this->connection();
            $config = $this->databases->parameters($connection);
            $driver = $this->databases->configuredEngine($connection);

            // Asking the platform of a database that is down would wait for
            // it to answer: only what is known already is asked.
            if ($connection->isConnected() || isset($config['serverVersion'])) {
                $driver = $this->databases->engine($connection);
            }
        } catch (\Throwable) {
            // An unknown driver fails when the connection is made: describe
            // what the configuration says and let the page report the error.
        }

        $database = is_scalar($config['dbname'] ?? null) ? (string) $config['dbname'] : '';

        if ($driver === 'sqlite') {
            $base = rtrim(App::path(), '/\\').DIRECTORY_SEPARATOR;
            $database = $this->sqliteFile($config) ?? ':memory:';
            $database = str_starts_with($database, $base) ? substr($database, strlen($base)) : $database;
        }

        return [
            'name' => $this->connectionName(),
            'driver' => $driver,
            'driver_label' => self::DRIVERS[$driver] ?? ($driver === '' ? 'Unknown' : ucfirst($driver)),
            'database' => $database,
            'host' => $driver === 'sqlite' ? null : $this->host($config),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function sqliteFile(array $config): ?string
    {
        return is_string($config['path'] ?? null) && $config['path'] !== '' && $config['path'] !== ':memory:' ? $config['path'] : null;
    }

    /**
     * The database as the start of a file name: what a download of it is
     * called, before the date and the extension.
     */
    public function fileName(): string
    {
        $database = $this->describe()['database'];
        $database = pathinfo($database, PATHINFO_FILENAME) ?: $this->connectionName();

        return trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $database), '-.') ?: 'database';
    }

    /**
     * Every table and view, with the totals the page leads with.
     *
     * @return array{connection: array{name: string, driver: string, driver_label: string, database: string, host: string|null}, objects: list<array{key: string, name: string, raw: string, schema: string|null, kind: string, size: int|null, comment: string|null, size_label: string|null}>, tables: int, views: int, size_label: string|null, schemas: bool, error: string|null}
     */
    public function overview(): array
    {
        $objects = $error = null;

        try {
            $objects = array_values($this->objects());
        } catch (\Throwable $e) {
            $error = $this->failure($e);
        }

        $connection = $this->describe();
        $result = [
            'connection' => $connection,
            'objects' => [],
            'tables' => 0,
            'views' => 0,
            'size_label' => null,
            'schemas' => false,
            'error' => $error,
        ];

        if ($objects === null) {
            return $result;
        }

        $bytes = null;

        foreach ($objects as $object) {
            if ($object['size'] !== null) {
                $bytes = ($bytes ?? 0) + $object['size'];
            }
        }

        // SQLite reports no size per table; the file is the database.
        if ($bytes === null && $connection['driver'] === 'sqlite') {
            $file = $this->sqliteFile($this->databases->parameters($this->connection()));
            $bytes = $file !== null && is_file($file) ? (int) filesize($file) : null;
        }

        $result['objects'] = array_map(fn (array $object): array => $object + [
            'size_label' => $object['size'] === null ? null : $this->formatBytes($object['size']),
        ], $objects);
        $result['tables'] = count(array_filter($objects, static fn (array $object): bool => $object['kind'] === 'table'));
        $result['views'] = count($objects) - $result['tables'];
        $result['size_label'] = $bytes === null ? null : $this->formatBytes($bytes);
        $result['schemas'] = count(array_unique(array_map(static fn (array $object): string => (string) $object['schema'], $objects))) > 1;

        return $result;
    }

    /**
     * One table or view: its structure and one page of its rows. Null when
     * the connection holds nothing by that name.
     *
     * @param array{page?: int, sort?: string|null, direction?: string|null, search?: string|null, where?: string|null, is?: string|null} $options
     *
     * @return array<string, mixed>|null
     */
    public function table(string $key, array $options = []): ?array
    {
        $overview = $this->overview();

        if ($overview['error'] !== null) {
            return $overview + ['object' => null];
        }

        $object = null;

        foreach ($overview['objects'] as $candidate) {
            if ($candidate['key'] === $key) {
                $object = $candidate;
                break;
            }
        }

        if ($object === null) {
            return null;
        }

        $connection = $this->connection();
        $engine = $this->databases->engine($connection);
        ['columns' => $described, 'indexes' => $indexes, 'foreign_keys' => $foreignKeys, 'primary' => $primary] = $this->structure($object);

        $references = $this->references($foreignKeys, $overview['objects']);
        $columns = [];

        foreach ($described as $column) {
            $name = $column['name'];
            $typeName = strtolower($column['type_name']);

            $columns[$name] = [
                'name' => $name,
                'type' => $column['type'],
                'type_name' => $typeName,
                'enum' => $column['enum'] ?? false,
                'nullable' => $column['nullable'],
                'default' => $column['default'],
                'auto_increment' => $column['auto_increment'],
                'comment' => $column['comment'],
                'primary' => in_array($name, $primary, true),
                'masked' => $this->masked($name),
                'numeric' => (bool) preg_match('/int|dec|num|float|double|real|money|serial|bit/', $typeName),
                'binary' => (bool) preg_match('/blob|binary|bytea|image/', $typeName),
                'searchable' => $this->searchable($engine, $typeName),
                'reference' => $references[$name] ?? null,
            ];
        }

        $data = [
            'connection' => $overview['connection'],
            'objects' => $overview['objects'],
            'schemas' => $overview['schemas'],
            'object' => $object,
            'columns' => array_values($columns),
            'indexes' => array_map(static fn (array $index): array => [
                'name' => $index['name'],
                // An index on an expression names no column.
                'columns' => array_map(static fn (string $column): string => $column === '' ? '(expression)' : $column, $index['columns']),
                'type' => $index['type'],
                'unique' => $index['unique'],
                'primary' => $index['primary'],
            ], $indexes),
            'foreign_keys' => $this->foreignKeyRows($foreignKeys, $overview['objects']),
            'error' => null,
        ];

        return $data + $this->rows($connection, $object, $columns, $primary, $options);
    }

    /**
     * Every table and view with its columns and where its foreign keys
     * point — the structure alone, no rows: what the diagram draws.
     *
     * @return array{connection: array{name: string, driver: string, driver_label: string, database: string, host: string|null}, objects: list<array<string, mixed>>, tables: int, views: int, size_label: string|null, schemas: bool, error: string|null, schema: list<array{key: string, name: string, schema: string|null, kind: string, columns: list<array{name: string, type: string, enum: bool, primary: bool, foreign: bool}>, foreign_keys: list<array{name: string|null, columns: list<string>, table: string, key: string|null, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>}>}
     */
    public function schema(): array
    {
        $overview = $this->overview() + ['schema' => []];

        if ($overview['error'] !== null) {
            return $overview;
        }

        foreach ($overview['objects'] as $object) {
            ['columns' => $described, 'foreign_keys' => $foreignKeys, 'primary' => $primary] = $this->structure($object);

            $foreignKeys = $this->foreignKeyRows($foreignKeys, $overview['objects']);
            $foreign = array_merge([], ...array_column($foreignKeys, 'columns'));

            $overview['schema'][] = [
                'key' => $object['key'],
                'name' => $object['name'],
                'schema' => $object['schema'],
                'kind' => $object['kind'],
                'columns' => array_map(static fn (array $column): array => [
                    'name' => $column['name'],
                    'type' => $column['type'],
                    'primary' => in_array($column['name'], $primary, true),
                    'foreign' => in_array($column['name'], $foreign, true),
                    'enum' => $column['enum'] ?? false,
                ], $described),
                'foreign_keys' => $foreignKeys,
            ];
        }

        return $overview;
    }

    /**
     * What the catalogs say of one table or view: its columns, its indexes,
     * its foreign keys, and the columns of its primary key.
     *
     * @param array{raw: string, schema: string|null, kind: string} $object
     *
     * @return array{columns: list<array<string, mixed>>, indexes: list<array<string, mixed>>, foreign_keys: list<array<string, mixed>>, primary: list<string>}
     */
    public function structure(array $object): array
    {
        $connection = $this->connection();
        $isTable = $object['kind'] === 'table';
        $indexes = $isTable ? $this->attempt(fn (): array => $this->reader->indexes($connection, $object)) : [];
        $primary = [];

        foreach ($indexes as $index) {
            if ($index['primary']) {
                $primary = $index['columns'];
                break;
            }
        }

        return [
            'columns' => $this->attempt(fn (): array => $this->reader->columns($connection, $object)),
            'indexes' => $indexes,
            'foreign_keys' => $isTable ? $this->attempt(fn (): array => $this->reader->foreignKeys($connection, $object)) : [],
            'primary' => $primary,
        ];
    }

    /**
     * @param array{key: string, raw: string, schema: string|null} $object
     * @param array<string, array<string, mixed>> $columns
     * @param list<string> $primary
     * @param array{page?: int, sort?: string|null, direction?: string|null, search?: string|null, where?: string|null, is?: string|null} $options
     *
     * @return array<string, mixed>
     */
    protected function rows(Connection $connection, array $object, array $columns, array $primary, array $options): array
    {
        $key = $object['key'];
        $engine = $this->databases->engine($connection);
        $perPage = max(1, min(500, (int) App::option('database_viewer.per_page', 50)));
        $search = mb_substr(trim((string) ($options['search'] ?? '')), 0, 200);
        $sort = (string) ($options['sort'] ?? '');
        $sort = isset($columns[$sort]) && !$columns[$sort]['masked'] ? $sort : null;
        $direction = strtolower((string) ($options['direction'] ?? '')) === 'desc' ? 'desc' : 'asc';
        $where = (string) ($options['where'] ?? '');
        $where = isset($columns[$where]) && !$columns[$where]['masked'] && isset($options['is']) ? $where : null;
        $is = $where === null ? null : (string) $options['is'];

        // A masked column is never searched: a match would tell its value.
        $searchable = array_keys(array_filter($columns, static fn (array $column): bool => $column['searchable'] && !$column['masked']));

        // A filter on a real value would say whether that person is here,
        // even when the cell shows a replacement. While anonymizing, nothing
        // is searched or filtered, and a column is sorted only when it is kept.
        if ($this->anonymizer->active()) {
            $search = '';
            $where = null;
            $is = null;
            $searchable = [];

            if ($sort !== null && $this->anonymizer->formatter($key, $sort, (bool) $columns[$sort]['masked'], (string) ($columns[$sort]['type'] ?? '')) !== 'keep') {
                $sort = null;
            }
        }

        $operator = $engine === 'pgsql' ? 'ilike' : 'like';

        $result = [
            'rows' => [],
            'total' => 0,
            'page' => 1,
            'last_page' => 1,
            'per_page' => $perPage,
            'from' => 0,
            'to' => 0,
            'sort' => $sort,
            'direction' => $direction,
            'search' => $search,
            'searchable' => $searchable !== [],
            'where' => $where,
            'is' => $is,
            'records' => [],
        ];

        $conditions = $values = $types = [];

        if ($where !== null) {
            $bytes = $columns[$where]['binary'] ? $this->bytes((string) $is) : null;
            $conditions[] = $this->reader->quote($engine, $where).' = ?';
            $values[] = $bytes ?? $is;
            $types[] = $bytes === null ? ParameterType::STRING : ParameterType::BINARY;

            // SQLite may hold the same bytes as text.
            if ($bytes !== null && $engine === 'sqlite') {
                $conditions = [$this->reader->quote($engine, $where).' in (?, cast(? as text))'];
                $values[] = $bytes;
                $types[] = ParameterType::BINARY;
            }
        }

        if ($search !== '' && $searchable !== []) {
            // `%`, `_` are wildcards to LIKE: a search for `50%` means those
            // three characters. `!` escapes them on every engine here.
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $matches = [];

            foreach ($searchable as $column) {
                $matches[] = $this->reader->quote($engine, (string) $column).' '.$operator." ? escape '!'";
                $values[] = $term;
                $types[] = ParameterType::STRING;
            }

            $conditions[] = '('.implode(' or ', $matches).')';
        }

        $from = ' from '.$this->reader->quoteTable($engine, $object).($conditions === [] ? '' : ' where '.implode(' and ', $conditions));
        $order = $sort === null ? [] : [$this->reader->quote($engine, $sort).' '.$direction];

        // Primary key last, so a page holds the same rows each time it is opened.
        foreach ($primary as $column) {
            if ($column !== $sort) {
                $order[] = $this->reader->quote($engine, $column).' asc';
            }
        }

        try {
            $total = (int) $connection->fetchOne('select count(*)'.$from, $values, $types);
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = max(1, min($lastPage, (int) ($options['page'] ?? 1)));
            $records = $connection->fetchAllAssociative($connection->getDatabasePlatform()->modifyLimitQuery(
                'select '.$this->reader->selection($engine, array_keys(array_filter($columns, static fn (array $column): bool => $column['binary']))).$from.($order === [] ? '' : ' order by '.implode(', ', $order)),
                $perPage,
                ($page - 1) * $perPage
            ), $values, $types);
        } catch (\Throwable $e) {
            return ['error' => $this->failure($e)] + $result;
        }

        // PostgreSQL hands a bytea column over as a stream, which is read once.
        $records = array_map(static fn (array $record): array => array_map(
            static fn (mixed $value): mixed => is_resource($value) ? (string) stream_get_contents($value) : $value,
            $record
        ), $records);
        $identifiers = $this->identifiers($records, $columns);

        $result['total'] = $total;
        $result['page'] = $page;
        $result['last_page'] = $lastPage;
        $result['from'] = $records === [] ? 0 : ($page - 1) * $perPage + 1;
        $result['to'] = $records === [] ? 0 : ($page - 1) * $perPage + count($records);
        $result['rows'] = array_map(fn (array $record): array => $this->row($key, $record, $columns, $identifiers), $records);
        // As the database holds them, hidden values included: for what is
        // written from them on the server, never for the page.
        $result['records'] = $records;

        return $result;
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, array<string, mixed>> $columns
     * @param array<string, 'uuid'|'ulid'> $identifiers
     *
     * @return list<array{column: string, kind: string, text: string, full: string, link: array{key: string, column: string, value: string}|null}>
     */
    protected function row(string $table, array $record, array $columns, array $identifiers = []): array
    {
        $cells = [];

        foreach ($record as $name => $value) {
            $name = (string) $name;
            $column = $columns[$name] ?? null;

            if ($column === null && str_starts_with($name, DatabaseSchemaReader::STORED)) {
                continue;
            }

            $masked = $column !== null && $column['masked'];
            $numeric = $column !== null && $column['numeric'];
            $binary = $column !== null && $column['binary'];
            $applied = $this->anonymizer->apply($table, $name, $value, $masked, $numeric, $binary, $column === null ? '' : ($column['enum'] ? 'enum ' : '').$column['type']);
            $changed = $applied['masked'] || $applied['value'] !== $value;
            $shown = !$changed && isset($identifiers[$name]) && is_string($value) && strlen($value) === 16
                ? $this->identifier($value, $identifiers[$name])
                : $applied['value'];
            $cell = $this->cell($shown, $applied['masked'] || $masked, $numeric);
            $reference = $column['reference'] ?? null;

            $cell['link'] = !$changed && is_array($reference) && in_array($cell['kind'], ['text', 'number'], true) && mb_strlen($cell['full']) <= self::LINK_CHARS
                ? ['key' => $reference['key'], 'column' => $reference['column'], 'value' => $cell['full']]
                : null;

            $cells[] = ['column' => $name] + $cell;
        }

        return $cells;
    }

    /**
     * The binary columns that hold UUIDs or ULIDs: Symfony keeps them as
     * sixteen bytes where the engine has no type for them. Told from every
     * value of the page, since the bytes of one may look like either.
     *
     * @param list<array<string, mixed>> $records
     * @param array<string, array<string, mixed>> $columns
     *
     * @return array<string, 'uuid'|'ulid'>
     */
    protected function identifiers(array $records, array $columns): array
    {
        $found = [];

        foreach ($columns as $name => $column) {
            $values = $column['binary'] ? array_filter(array_column($records, $name), static fn (mixed $value): bool => $value !== null) : [];

            if ($values === [] || array_filter($values, static fn (mixed $value): bool => !is_string($value) || strlen($value) !== 16) !== []) {
                continue;
            }

            $uuid = $timed = $dated = true;

            foreach ($values as $value) {
                $version = ord($value[6]) >> 4;
                $uuid = $uuid && $version >= 1 && $version <= 8 && ord($value[8]) >> 6 === 2;
                $timed = $timed && $version === 7;
                // Both a ULID and a UUID of version 7 start with their moment, in milliseconds: 2005 to 2100.
                $moment = hexdec(bin2hex(substr($value, 0, 6)));
                $dated = $dated && $moment > 1.1e12 && $moment < 4.1e12;
            }

            if ($uuid || $dated) {
                $found[$name] = $uuid && ($timed || !$dated) ? 'uuid' : 'ulid';
            }
        }

        return $found;
    }

    protected function identifier(string $bytes, string $form): string
    {
        if ($form === 'uuid') {
            return (string) preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', bin2hex($bytes));
        }

        // A hundred and twenty-eight bits, five for each of the 26 letters.
        $bits = '00'.implode('', array_map(static fn (string $byte): string => sprintf('%08b', ord($byte)), str_split($bytes)));

        return implode('', array_map(static fn (string $five): string => self::BASE32[(int) bindec($five)], str_split($bits, 5)));
    }

    /**
     * The bytes a filter on a binary column means: a UUID, a ULID, or the
     * `0x…` of a cell. Null for text that is none of them.
     */
    protected function bytes(string $value): ?string
    {
        if (preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $value) === 1) {
            return (string) hex2bin(str_replace('-', '', $value));
        }

        if (preg_match('/^0x((?:[0-9a-f]{2})+)$/i', $value, $match) === 1) {
            return (string) hex2bin($match[1]);
        }

        if (preg_match('/^[0-7]['.self::BASE32.']{25}$/i', $value) !== 1) {
            return null;
        }

        $bits = implode('', array_map(static fn (string $letter): string => sprintf('%05b', (int) strpos(self::BASE32, $letter)), str_split(strtoupper($value))));

        return implode('', array_map(static fn (string $byte): string => chr((int) bindec($byte)), str_split(substr($bits, 2), 8)));
    }

    /**
     * How one value is shown: its kind, the short text of the grid, and
     * the longer text of the row panel.
     *
     * @return array{kind: string, text: string, full: string}
     */
    public function cell(mixed $value, bool $masked = false, bool $numeric = false): array
    {
        if ($value === null) {
            return ['kind' => 'null', 'text' => 'NULL', 'full' => 'NULL'];
        }

        if ($masked) {
            return ['kind' => 'masked', 'text' => self::MASK, 'full' => self::MASK];
        }

        if (is_resource($value)) {
            $value = (string) stream_get_contents($value);
        }

        if (is_bool($value)) {
            return ['kind' => 'bool', 'text' => $value ? 'true' : 'false', 'full' => $value ? 'true' : 'false'];
        }

        if (is_int($value) || is_float($value)) {
            $number = is_float($value) && is_nan($value) ? 'NaN' : (string) $value;

            return ['kind' => 'number', 'text' => $number, 'full' => $number];
        }

        if (!is_scalar($value)) {
            $value = (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        $string = (string) $value;

        if (!mb_check_encoding($string, 'UTF-8')) {
            $bytes = strlen($string);
            $hex = '0x'.strtoupper(bin2hex(substr($string, 0, 16))).($bytes > 16 ? '…' : '');

            return [
                'kind' => 'binary',
                'text' => $hex,
                'full' => '0x'.strtoupper(bin2hex(substr($string, 0, 4096))).($bytes > 4096 ? '…' : '')."\n\n".number_format($bytes).' bytes of binary data',
            ];
        }

        if ($numeric && is_numeric($string)) {
            return ['kind' => 'number', 'text' => $string, 'full' => $string];
        }

        $full = $this->pretty($string);

        if (mb_strlen($full) > self::VALUE_CHARS) {
            $full = mb_substr($full, 0, self::VALUE_CHARS)."…\n\n(".number_format(mb_strlen($string)).' characters in all)';
        }

        $line = trim((string) preg_replace('/\s+/u', ' ', $string));

        return [
            'kind' => 'text',
            'text' => mb_strlen($line) > self::CELL_CHARS ? mb_substr($line, 0, self::CELL_CHARS).'…' : $line,
            'full' => $full,
        ];
    }

    /**
     * Whether a column's values stay hidden: passwords, tokens, secrets,
     * and whatever `database_viewer.masked_columns` adds.
     */
    public function masked(string $column): bool
    {
        $patterns = App::option('database_viewer.masked_columns', []);
        // `apiToken` is hidden by the pattern written for `api_token`.
        $names = [strtolower($column), strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $column))];

        foreach (is_array($patterns) ? $patterns : [] as $pattern) {
            foreach (array_unique($names) as $name) {
                if (is_string($pattern) && $pattern !== '' && fnmatch(strtolower($pattern), $name)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return max(0, $bytes).' B';
        }

        $value = $bytes / 1024;
        $unit = 'KB';

        foreach (['MB', 'GB', 'TB'] as $next) {
            if ($value < 1024) {
                break;
            }

            $value /= 1024;
            $unit = $next;
        }

        $label = number_format($value, $value < 10 ? 1 : 0, '.', ',');

        return (str_ends_with($label, '.0') ? substr($label, 0, -2) : $label).' '.$unit;
    }

    public function connection(): Connection
    {
        $name = $this->connectionName();
        $connection = $this->databases->connection($name === '' ? null : $name);

        if ($connection === null) {
            throw new \RuntimeException($this->databases->available() ? 'Doctrine has no connection named "'.$name.'".' : 'The application has no database: Doctrine is not installed, or has no connection.');
        }

        return $connection;
    }

    /**
     * The tables and views of the connection, keyed by their name, with the
     * schema in front where the engine keeps more than one.
     *
     * @return array<string, array{key: string, name: string, raw: string, schema: string|null, kind: string, size: int|null, comment: string|null}>
     */
    public function objects(): array
    {
        $name = $this->connectionName();

        if (isset($this->objects[$name])) {
            return $this->objects[$name];
        }

        $connection = $this->connection();
        $listed = [];

        foreach ($this->reader->tables($connection) as $table) {
            $listed[] = ['kind' => 'table'] + $table;
        }

        foreach ($this->attempt(fn (): array => $this->reader->views($connection)) as $view) {
            $listed[] = ['kind' => 'view', 'size' => null, 'comment' => null] + $view;
        }

        $objects = [];

        foreach ($listed as $row) {
            $key = $row['schema'] === null ? $row['name'] : $row['schema'].'.'.$row['name'];

            $objects[$key] = [
                'key' => $key,
                'name' => $row['name'],
                'raw' => $row['name'],
                'schema' => $row['schema'],
                'kind' => $row['kind'],
                'size' => $row['size'],
                'comment' => $row['comment'],
            ];
        }

        uasort($objects, static fn (array $a, array $b): int => [(string) $a['schema'], strtolower($a['name'])] <=> [(string) $b['schema'], strtolower($b['name'])]);

        return $this->objects[$name] = $objects;
    }

    /**
     * Single-column foreign keys, by column: a value in that column opens
     * the row it points at.
     *
     * @param list<array<string, mixed>> $foreignKeys
     * @param list<array<string, mixed>> $objects
     *
     * @return array<string, array{key: string, column: string}>
     */
    protected function references(array $foreignKeys, array $objects): array
    {
        $references = [];

        foreach ($foreignKeys as $foreignKey) {
            $columns = $foreignKey['columns'];
            $targets = $foreignKey['foreign_columns'];
            $key = $this->objectKey($foreignKey, $objects);

            if (count($columns) === 1 && count($targets) === 1 && $key !== null) {
                $references[$columns[0]] = ['key' => $key, 'column' => $targets[0]];
            }
        }

        return $references;
    }

    /**
     * @param list<array<string, mixed>> $foreignKeys
     * @param list<array<string, mixed>> $objects
     *
     * @return list<array{name: string|null, columns: list<string>, table: string, key: string|null, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>
     */
    protected function foreignKeyRows(array $foreignKeys, array $objects): array
    {
        return array_map(fn (array $foreignKey): array => [
            'name' => $foreignKey['name'],
            'columns' => $foreignKey['columns'],
            'table' => $foreignKey['foreign_table'],
            'key' => $this->objectKey($foreignKey, $objects),
            'foreign_columns' => $foreignKey['foreign_columns'],
            'on_update' => $foreignKey['on_update'],
            'on_delete' => $foreignKey['on_delete'],
        ], $foreignKeys);
    }

    /**
     * @param array<string, mixed> $foreignKey
     * @param list<array<string, mixed>> $objects
     */
    protected function objectKey(array $foreignKey, array $objects): ?string
    {
        $table = $foreignKey['foreign_table'];
        $owner = $foreignKey['foreign_schema'];

        foreach ($objects as $object) {
            if ($object['kind'] === 'table' && $object['raw'] === $table && ($owner === null || $object['schema'] === null || $object['schema'] === $owner)) {
                return (string) $object['key'];
            }
        }

        return null;
    }

    /**
     * Whether a column can take part in the text search. PostgreSQL refuses
     * LIKE on anything but text — `_text` is a list of them; SQLite and
     * MySQL compare any value as text.
     */
    protected function searchable(string $engine, string $typeName): bool
    {
        if (preg_match('/^(?!_).*(char|text|clob|string)/', $typeName) === 1) {
            return true;
        }

        return $engine === 'sqlite' && ($typeName === '' || preg_match('/blob/', $typeName) !== 1);
    }

    /**
     * JSON is shown indented in the row panel.
     */
    protected function pretty(string $value): string
    {
        $trimmed = ltrim($value);

        if ($trimmed === '' || !in_array($trimmed[0], ['{', '['], true)) {
            return $value;
        }

        $decoded = json_decode($value);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) && !is_object($decoded)) {
            return $value;
        }

        return (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function host(array $config): ?string
    {
        $host = $config['host'] ?? null;
        $host = is_array($host) ? implode(', ', array_filter($host, 'is_string')) : (is_scalar($host) ? (string) $host : '');

        if ($host === '') {
            return is_string($config['unix_socket'] ?? null) && $config['unix_socket'] !== '' ? $config['unix_socket'] : null;
        }

        $port = $config['port'] ?? null;

        return is_scalar($port) && (string) $port !== '' ? $host.':'.$port : $host;
    }

    /**
     * A schema question one driver cannot answer — indexes of a view, a
     * permission the user lacks — leaves that part empty, not the page.
     *
     * @param callable(): list<array<string, mixed>> $read
     *
     * @return list<array<string, mixed>>
     */
    protected function attempt(callable $read): array
    {
        try {
            return $read();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * What went wrong, without the password of the connection.
     */
    public function failure(\Throwable $e): string
    {
        $name = $this->connectionName();
        $message = str_replace($this->databases->secrets($name === '' ? null : $name), self::MASK, trim($e->getMessage()));

        return $message === '' ? (new \ReflectionClass($e))->getShortName().' while reading the database.' : $message;
    }
}
