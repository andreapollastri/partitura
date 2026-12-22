<?php

declare(strict_types=1);

namespace Partitura\Service;

use Doctrine\DBAL\Connection;

/**
 * What the catalogs of a database say of its tables, in one shape for every
 * engine: columns with the type as the engine writes it, indexes, foreign
 * keys, views.
 *
 * The schema manager of the DBAL speaks of Doctrine types, and stops at a
 * column whose type it does not know — an enum of PostgreSQL, a point of
 * MySQL. A page that shows a database cannot stop there, and a dump needs
 * the type as it is: so MySQL, MariaDB, PostgreSQL, SQLite, and SQL Server
 * are asked themselves, and the schema manager answers for the others. It
 * only ever reads.
 *
 * @phpstan-type DescribedColumn array{name: string, type_name: string, type: string, nullable: bool, default: string|null, expression: bool, auto_increment: bool, comment: string|null, generation: array{type: string, expression: string}|null, identity: string|null, on_update: string|null, collation: string|null, enum?: bool}
 * @phpstan-type DescribedIndex array{name: string, columns: list<string>, type: string|null, unique: bool, primary: bool, plain: bool, lengths: list<int|null>, definition: string|null}
 * @phpstan-type DescribedKey array{name: string|null, columns: list<string>, foreign_schema: string|null, foreign_table: string, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}
 */
class DatabaseSchemaReader
{
    /** What {@see selection} puts before the name of a column whose storage it asks for. */
    public const STORED = 'typeof:';

    /** The letters PostgreSQL keeps the action of a foreign key as. */
    protected const PGSQL_ACTIONS = ['a' => 'no action', 'r' => 'restrict', 'c' => 'cascade', 'n' => 'set null', 'd' => 'set default'];

    /** @var \WeakMap<Connection, int> */
    protected \WeakMap $versions;

    public function __construct(protected DatabaseConnections $databases)
    {
        $this->versions = new \WeakMap();
    }

    /**
     * @return list<array{name: string, schema: string|null, size: int|null, comment: string|null}>
     */
    public function tables(Connection $connection): array
    {
        $rows = match ($this->databases->engine($connection)) {
            'mysql', 'mariadb' => $connection->fetchAllAssociative(
                'select table_name as `name`, null as `schema`, data_length + index_length as `size`, table_comment as `comment` '
                ."from information_schema.tables where table_schema = database() and table_type in ('BASE TABLE', 'SYSTEM VERSIONED') order by table_name"
            ),
            // A partition is read through the table it is a part of, and what an extension keeps is not the application's.
            'pgsql' => $connection->fetchAllAssociative(
                'select c.relname as name, n.nspname as schema, pg_total_relation_size(c.oid) as size, obj_description(c.oid, \'pg_class\') as comment '
                .'from pg_class c join pg_namespace n on n.oid = c.relnamespace '
                ."where c.relkind in ('r', 'p') and not c.relispartition and n.nspname <> 'information_schema' and n.nspname !~ '^pg_' "
                ."and not exists (select 1 from pg_depend d where d.classid = 'pg_class'::regclass and d.objid = c.oid and d.deptype = 'e') "
                .'order by n.nspname, c.relname'
            ),
            'sqlite' => $connection->fetchAllAssociative(
                "select name, null as \"schema\", null as size, null as comment from sqlite_master where type = 'table' and name not like 'sqlite!_%' escape '!' order by name"
            ),
            'sqlsrv' => $connection->fetchAllAssociative(
                'select t.name as name, schema_name(t.schema_id) as [schema], sum(u.total_pages) * 8 * 1024 as size, null as comment '
                .'from sys.tables t join sys.partitions p on p.object_id = t.object_id join sys.allocation_units u on u.container_id = p.hobt_id '
                ."where t.is_ms_shipped = 0 and t.name <> 'sysdiagrams' group by t.name, t.schema_id order by 2, 1"
            ),
            default => array_map(
                static fn (string $name): array => ['name' => $name, 'schema' => null, 'size' => null, 'comment' => null],
                array_values($connection->createSchemaManager()->listTableNames())
            ),
        };

        return array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'schema' => self::text($row['schema']),
            'size' => is_numeric($row['size']) ? (int) $row['size'] : null,
            'comment' => self::text($row['comment']),
        ], $rows);
    }

    /**
     * @return list<array{name: string, schema: string|null, definition: string}>
     */
    public function views(Connection $connection): array
    {
        $rows = match ($this->databases->engine($connection)) {
            'mysql', 'mariadb' => $connection->fetchAllAssociative(
                'select table_name as `name`, null as `schema`, view_definition as `definition` from information_schema.views where table_schema = database() order by table_name'
            ),
            'pgsql' => $connection->fetchAllAssociative(
                'select c.relname as name, n.nspname as schema, pg_get_viewdef(c.oid, true) as definition '
                .'from pg_class c join pg_namespace n on n.oid = c.relnamespace '
                ."where c.relkind = 'v' and n.nspname <> 'information_schema' and n.nspname !~ '^pg_' "
                ."and not exists (select 1 from pg_depend d where d.classid = 'pg_class'::regclass and d.objid = c.oid and d.deptype = 'e') "
                .'order by n.nspname, c.relname'
            ),
            'sqlite' => $connection->fetchAllAssociative(
                "select name, null as \"schema\", sql as definition from sqlite_master where type = 'view' order by name"
            ),
            'sqlsrv' => $connection->fetchAllAssociative(
                'select v.name as name, schema_name(v.schema_id) as [schema], m.definition as definition from sys.views v '
                .'join sys.sql_modules m on m.object_id = v.object_id where v.is_ms_shipped = 0 order by 2, 1'
            ),
            default => array_map(
                static fn (object $view): array => ['name' => $view->getName(), 'schema' => null, 'definition' => $view->getSql()],
                array_values($connection->createSchemaManager()->listViews())
            ),
        };

        return array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'schema' => self::text($row['schema']),
            'definition' => trim((string) $row['definition']),
        ], $rows);
    }

    /**
     * The columns of a table or a view, in their order.
     *
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedColumn>
     */
    public function columns(Connection $connection, array $object): array
    {
        return match ($this->databases->engine($connection)) {
            'mysql', 'mariadb' => $this->mysqlColumns($connection, $object['raw']),
            'pgsql' => $this->pgsqlColumns($connection, $object),
            'sqlite' => $this->sqliteColumns($connection, $object['raw']),
            'sqlsrv' => $this->sqlsrvColumns($connection, $object),
            default => $this->managedColumns($connection, $object['raw']),
        };
    }

    /**
     * The indexes of a table, the primary key among them. `plain` is an
     * index every engine has a word for: on whole columns, over all the
     * rows, in the order and with the method of the engine. The others keep
     * their `definition`, where the engine gives it.
     *
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedIndex>
     */
    public function indexes(Connection $connection, array $object): array
    {
        return match ($this->databases->engine($connection)) {
            'mysql', 'mariadb' => $this->mysqlIndexes($connection, $object['raw']),
            'pgsql' => $this->pgsqlIndexes($connection, $object),
            'sqlite' => $this->sqliteIndexes($connection, $object['raw']),
            'sqlsrv' => $this->sqlsrvIndexes($connection, $object),
            default => $this->managedIndexes($connection, $object['raw']),
        };
    }

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedKey>
     */
    public function foreignKeys(Connection $connection, array $object): array
    {
        return match ($this->databases->engine($connection)) {
            'mysql', 'mariadb' => $this->mysqlForeignKeys($connection, $object['raw']),
            'pgsql' => $this->pgsqlForeignKeys($connection, $object),
            'sqlite' => $this->sqliteForeignKeys($connection, $object['raw']),
            'sqlsrv' => $this->sqlsrvForeignKeys($connection, $object),
            default => $this->managedForeignKeys($connection, $object['raw']),
        };
    }

    /**
     * What a table has that is neither a column, an index, nor a foreign
     * key: its CHECK and exclusion constraints, by name, the way the engine
     * writes them. SQLite tells none apart from the statement of its table.
     *
     * @param array{raw: string, schema: string|null} $object
     *
     * @return array<string, string>
     */
    public function checks(Connection $connection, array $object): array
    {
        $rows = match ($this->databases->engine($connection)) {
            'pgsql' => $connection->fetchAllKeyValue(
                'select k.conname, pg_get_constraintdef(k.oid) from pg_constraint k join pg_class c on c.oid = k.conrelid join pg_namespace n on n.oid = c.relnamespace '
                ."where k.contype in ('c', 'x') and n.nspname = ? and c.relname = ? order by k.contype, k.conname",
                [(string) $object['schema'], $object['raw']]
            ),
            'mysql' => $connection->fetchAllKeyValue(
                "select c.constraint_name, concat('CHECK ', c.check_clause) from information_schema.check_constraints c "
                .'join information_schema.table_constraints t on t.constraint_schema = c.constraint_schema and t.constraint_name = c.constraint_name '
                .'where c.constraint_schema = database() and t.table_name = ? order by c.constraint_name',
                [$object['raw']]
            ),
            // That a column holds JSON is written with the column.
            'mariadb' => $connection->fetchAllKeyValue(
                "select constraint_name, concat('CHECK (', check_clause, ')') from information_schema.check_constraints "
                ."where constraint_schema = database() and table_name = ? and level = 'Table' order by constraint_name",
                [$object['raw']]
            ),
            default => [],
        };

        return array_map('strval', $rows);
    }

    /**
     * How MySQL and MariaDB keep the tables, by name.
     *
     * @return array<string, array{engine: string, collation: string}>
     */
    public function mysqlOptions(Connection $connection): array
    {
        $options = [];

        foreach ($connection->fetchAllAssociative(
            'select table_name as `name`, engine as `engine`, table_collation as `collation` from information_schema.tables where table_schema = database() and table_collation is not null'
        ) as $row) {
            $options[(string) $row['name']] = ['engine' => (string) $row['engine'], 'collation' => (string) $row['collation']];
        }

        return $options;
    }

    /**
     * The lines of a CREATE TABLE of MySQL: what follows the name of each
     * column, and the whole line of each index.
     *
     * @param array{raw: string, schema: string|null} $object
     *
     * @return array{columns: array<string, string>, indexes: array<string, string>}
     */
    public function mysqlLines(Connection $connection, array $object): array
    {
        $lines = ['columns' => [], 'indexes' => []];
        $statement = (string) (($connection->fetchNumeric('show create table '.$this->quote('mysql', $object['raw'])) ?: [])[1] ?? '');

        foreach (explode("\n", $statement) as $line) {
            if (preg_match('/^\s+`((?:[^`]|``)+)` (.+?),?$/', $line, $match) === 1) {
                $lines['columns'][str_replace('``', '`', $match[1])] = $match[2];
            } elseif (preg_match('/^\s+((?:UNIQUE |FULLTEXT |SPATIAL )?KEY `((?:[^`]|``)+)` .+?),?$/', $line, $match) === 1) {
                $lines['indexes'][str_replace('``', '`', $match[2])] = $match[1];
            }
        }

        return $lines;
    }

    /**
     * What follows the name of a column in a CREATE TABLE of the engine it
     * was read from. MySQL gives its own: {@see mysqlLines}.
     *
     * @param DescribedColumn $column
     */
    public function definition(string $engine, array $column): string
    {
        $generation = $column['generation'];

        if ($engine === 'sqlsrv' && $generation !== null) {
            return 'AS ('.$generation['expression'].')'.($generation['type'] === 'stored' ? ' PERSISTED' : '');
        }

        return trim($column['type']
            .match (true) {
                $generation !== null => ' GENERATED ALWAYS AS ('.$generation['expression'].') '.strtoupper($generation['type']),
                $column['identity'] !== null => ' GENERATED '.strtoupper($column['identity']).' AS IDENTITY',
                $engine === 'sqlsrv' && $column['auto_increment'] => ' IDENTITY(1,1)',
                $column['default'] !== null => ' DEFAULT '.$column['default'],
                default => '',
            }
            .($column['nullable'] ? '' : ' NOT NULL'));
    }

    /**
     * What to select from a table to read whole rows. SQLite keeps text in
     * a binary column when it was bound as text, as Symfony binds its UUIDs,
     * and text never equals a blob of the same bytes: there the rows also
     * tell how each binary value is stored.
     *
     * @param list<string> $binary
     */
    public function selection(string $engine, array $binary): string
    {
        return '*'.($engine === 'sqlite' ? implode('', array_map(
            fn (string $column): string => ', typeof('.$this->quote($engine, $column).') as '.$this->quote($engine, self::STORED.$column),
            $binary
        )) : '');
    }

    /**
     * A name as the engine quotes it, its parts joined with a dot.
     */
    public function quote(string $engine, string ...$parts): string
    {
        return implode('.', array_map(static fn (string $part): string => match ($engine) {
            'mysql', 'mariadb' => '`'.str_replace('`', '``', $part).'`',
            'sqlsrv' => '['.str_replace(']', ']]', $part).']',
            default => '"'.str_replace('"', '""', $part).'"',
        }, $parts));
    }

    /**
     * A table as a statement names it: with its schema where the engine
     * keeps more than one, never with the name of the database.
     *
     * @param array{raw: string, schema: string|null} $object
     */
    public function quoteTable(string $engine, array $object): string
    {
        return in_array($engine, ['pgsql', 'sqlsrv'], true) && $object['schema'] !== null
            ? $this->quote($engine, $object['schema'], $object['raw'])
            : $this->quote($engine, $object['raw']);
    }

    // ---- MySQL and MariaDB ----

    /**
     * @return list<DescribedColumn>
     */
    protected function mysqlColumns(Connection $connection, string $table): array
    {
        $mariadb = $this->databases->engine($connection) === 'mariadb';
        $json = $mariadb ? $this->mariadbJson($connection, $table) : [];

        return array_map(static function (array $row) use ($mariadb, $json): array {
            $extra = strtolower((string) $row['extra']);
            $expression = trim((string) $row['expression']);
            $default = $row['default'] === null ? null : (string) $row['default'];
            $moment = $default !== null && preg_match('/^(current_timestamp|now|localtimestamp|curdate|curtime)\b/i', $default) === 1;
            $isJson = in_array((string) $row['name'], $json, true);

            // MariaDB writes a default the way SQL does: text in quotes, NULL for none.
            if ($mariadb && $default !== null && strtoupper($default) === 'NULL') {
                $default = null;
            }

            return [
                'name' => (string) $row['name'],
                'type_name' => $isJson ? 'json' : strtolower((string) $row['type_name']),
                'type' => $isJson ? 'json' : (string) $row['type'],
                'nullable' => $row['nullable'] === 'YES',
                'default' => $default,
                'expression' => $default !== null && ($moment || str_contains($extra, 'default_generated')
                    || ($mariadb && preg_match("/^('.*'|-?[\\d.]+)$/s", $default) !== 1)),
                'auto_increment' => str_contains($extra, 'auto_increment'),
                'comment' => self::text($row['comment']),
                'generation' => $expression === '' ? null : [
                    'type' => str_contains($extra, 'virtual') ? 'virtual' : 'stored',
                    'expression' => $expression,
                ],
                'identity' => null,
                'on_update' => preg_match('/on update (\S+)/', $extra, $match) === 1 ? $match[1] : null,
                'collation' => self::text($row['collation']),
            ];
        }, $connection->fetchAllAssociative(
            'select column_name as `name`, data_type as `type_name`, column_type as `type`, is_nullable as `nullable`, column_default as `default`, '
            .'column_comment as `comment`, generation_expression as `expression`, extra as `extra`, collation_name as `collation` '
            .'from information_schema.columns where table_schema = database() and table_name = ? order by ordinal_position',
            [$table]
        ));
    }

    /**
     * The columns made as JSON: MariaDB keeps them as text with a check
     * that the text is JSON.
     *
     * @return list<string>
     */
    protected function mariadbJson(Connection $connection, string $table): array
    {
        try {
            $checks = $connection->fetchFirstColumn(
                'select check_clause from information_schema.check_constraints where constraint_schema = database() and table_name = ?',
                [$table]
            );
        } catch (\Throwable) {
            return [];
        }

        $columns = [];

        foreach ($checks as $check) {
            if (preg_match('/^json_valid\(`(.+)`\)$/i', trim((string) $check), $match) === 1) {
                $columns[] = str_replace('``', '`', $match[1]);
            }
        }

        return $columns;
    }

    /**
     * @return list<DescribedIndex>
     */
    protected function mysqlIndexes(Connection $connection, string $table): array
    {
        $indexes = [];

        foreach ($connection->fetchAllAssociative(
            'select index_name as `name`, column_name as `column`, index_type as `type`, non_unique as `repeats`, sub_part as `length`, collation as `direction` '
            .'from information_schema.statistics where table_schema = database() and table_name = ? order by index_name, seq_in_index',
            [$table]
        ) as $row) {
            $name = (string) $row['name'];
            $type = strtolower((string) $row['type']);
            $indexes[$name] ??= [
                'name' => $name,
                'columns' => [],
                'type' => $type,
                'unique' => !(bool) $row['repeats'],
                'primary' => $name === 'PRIMARY',
                'plain' => in_array($type, ['btree', 'fulltext', 'spatial'], true),
                'lengths' => [],
                'definition' => null,
            ];

            // An index on an expression names no column.
            if ($row['column'] === null || $row['direction'] === 'D') {
                $indexes[$name]['plain'] = false;
            }

            $indexes[$name]['columns'][] = (string) $row['column'];
            $indexes[$name]['lengths'][] = $row['length'] === null || $type === 'spatial' ? null : (int) $row['length'];
        }

        return array_values($indexes);
    }

    /**
     * @return list<DescribedKey>
     */
    protected function mysqlForeignKeys(Connection $connection, string $table): array
    {
        return $this->grouped($connection->fetchAllAssociative(
            'select k.constraint_name as `name`, k.column_name as `column`, null as `foreign_schema`, k.referenced_table_name as `foreign_table`, '
            .'k.referenced_column_name as `foreign_column`, r.update_rule as `on_update`, r.delete_rule as `on_delete` '
            .'from information_schema.key_column_usage k join information_schema.referential_constraints r '
            .'on r.constraint_schema = k.constraint_schema and r.constraint_name = k.constraint_name and r.table_name = k.table_name '
            .'where k.table_schema = database() and k.table_name = ? and k.referenced_table_name is not null order by k.constraint_name, k.ordinal_position',
            [$table]
        ));
    }

    // ---- PostgreSQL ----

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedColumn>
     */
    protected function pgsqlColumns(Connection $connection, array $object): array
    {
        $generated = $this->pgsqlVersion($connection) >= 120000 ? 'a.attgenerated' : "''";

        return array_map(static function (array $row): array {
            $default = self::text($row['default']);
            $default = $default !== null && preg_match('/^NULL(::.+)?$/', $default) === 1 ? null : $default;
            $isGenerated = trim((string) $row['generated']) !== '';
            $counts = trim((string) $row['identity']) !== '' || ($default !== null && str_starts_with($default, 'nextval('));

            return [
                'name' => (string) $row['name'],
                'type_name' => (string) $row['type_name'],
                'type' => (string) $row['type'],
                'nullable' => !(bool) $row['required'],
                'default' => $isGenerated ? null : $default,
                // `'draft'::character varying` is a value, `now()` is not.
                'expression' => !$isGenerated && $default !== null
                    && preg_match("/^(-?[\\d.]+|true|false|NULL|'(?:[^']|'')*')(::[\\w .\"()\\[\\]]+)?$/s", $default) !== 1,
                'auto_increment' => $counts,
                'comment' => self::text($row['comment']),
                'generation' => $isGenerated ? ['type' => $row['generated'] === 'v' ? 'virtual' : 'stored', 'expression' => (string) $default] : null,
                'identity' => match ($row['identity']) {
                    'a' => 'always',
                    'd' => 'by default',
                    default => null,
                },
                'on_update' => null,
                'collation' => null,
                'enum' => (bool) $row['enum'],
            ];
        }, $connection->fetchAllAssociative(
            'select a.attname as name, t.typname as type_name, t.typtype = \'e\' as enum, format_type(a.atttypid, a.atttypmod) as type, a.attnotnull as required, '
            .'pg_get_expr(d.adbin, d.adrelid) as "default", a.attidentity as identity, '.$generated.' as generated, col_description(c.oid, a.attnum) as comment '
            .'from pg_attribute a join pg_class c on c.oid = a.attrelid join pg_namespace n on n.oid = c.relnamespace join pg_type t on t.oid = a.atttypid '
            .'left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum '
            .'where n.nspname = ? and c.relname = ? and a.attnum > 0 and not a.attisdropped order by a.attnum',
            [(string) $object['schema'], $object['raw']]
        ));
    }

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedIndex>
     */
    protected function pgsqlIndexes(Connection $connection, array $object): array
    {
        $indexes = [];

        // Without a column number the definition is the whole statement.
        foreach ($connection->fetchAllAssociative(
            'select i.relname as name, am.amname as type, x.indisunique as "unique", x.indisprimary as "primary", '
            .'x.indpred is not null or x.indexprs is not null or x.indnatts > cardinality(string_to_array(x.indoption::text, \' \')) '
            ."or x.indoption::text ~ '[1-9]' or am.amname <> 'btree' as special, "
            .'pg_get_indexdef(x.indexrelid) as definition, a.attname as "column" '
            .'from pg_index x join pg_class i on i.oid = x.indexrelid join pg_am am on am.oid = i.relam '
            .'join pg_class c on c.oid = x.indrelid join pg_namespace n on n.oid = c.relnamespace '
            .'cross join lateral unnest(x.indkey::int2[]) with ordinality as k(number, place) '
            .'left join pg_attribute a on a.attrelid = c.oid and a.attnum = k.number '
            .'where n.nspname = ? and c.relname = ? order by x.indisprimary desc, i.relname, k.place',
            [(string) $object['schema'], $object['raw']]
        ) as $row) {
            $name = (string) $row['name'];
            $definition = (string) $row['definition'];
            $indexes[$name] ??= [
                'name' => $name,
                'columns' => [],
                'type' => (string) $row['type'],
                'unique' => (bool) $row['unique'],
                'primary' => (bool) $row['primary'],
                'plain' => !(bool) $row['special'] && preg_match('/\w_ops\b|NULLS NOT DISTINCT/', $definition) !== 1,
                'lengths' => [],
                'definition' => $definition,
            ];
            $indexes[$name]['columns'][] = (string) $row['column'];
        }

        return array_values($indexes);
    }

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedKey>
     */
    protected function pgsqlForeignKeys(Connection $connection, array $object): array
    {
        return $this->grouped(array_map(static fn (array $row): array => [
            'on_update' => self::PGSQL_ACTIONS[(string) $row['on_update']] ?? null,
            'on_delete' => self::PGSQL_ACTIONS[(string) $row['on_delete']] ?? null,
        ] + $row, $connection->fetchAllAssociative(
            'select k.conname as name, a.attname as "column", fn.nspname as foreign_schema, f.relname as foreign_table, fa.attname as foreign_column, '
            .'k.confupdtype as on_update, k.confdeltype as on_delete '
            .'from pg_constraint k join pg_class c on c.oid = k.conrelid join pg_namespace n on n.oid = c.relnamespace '
            .'join pg_class f on f.oid = k.confrelid join pg_namespace fn on fn.oid = f.relnamespace '
            .'cross join lateral unnest(k.conkey, k.confkey) with ordinality as p(own, other, place) '
            .'join pg_attribute a on a.attrelid = c.oid and a.attnum = p.own join pg_attribute fa on fa.attrelid = f.oid and fa.attnum = p.other '
            ."where k.contype = 'f' and n.nspname = ? and c.relname = ? order by k.conname, p.place",
            [(string) $object['schema'], $object['raw']]
        )));
    }

    /**
     * The enums the application made, with their labels as literals.
     *
     * @return list<array{schema: string, name: string, labels: string}>
     */
    public function enums(Connection $connection): array
    {
        /* @var list<array{schema: string, name: string, labels: string}> */
        return $connection->fetchAllAssociative(
            "select n.nspname as schema, t.typname as name, string_agg(quote_literal(e.enumlabel), ', ' order by e.enumsortorder) as labels "
            .'from pg_type t join pg_enum e on e.enumtypid = t.oid join pg_namespace n on n.oid = t.typnamespace '
            ."where n.nspname <> 'information_schema' and n.nspname !~ '^pg_' "
            ."and not exists (select 1 from pg_depend d where d.classid = 'pg_type'::regclass and d.objid = t.oid and d.deptype = 'e') "
            .'group by n.nspname, t.typname order by 1, 2'
        );
    }

    /**
     * The sequences no column owns, with the number each is at: Doctrine
     * asks them for the key of an entity before it writes the row.
     *
     * @return list<array{schema: string, name: string, step: int, last: int|null}>
     */
    public function sequences(Connection $connection): array
    {
        return array_map(static fn (array $row): array => [
            'schema' => (string) $row['schema'],
            'name' => (string) $row['name'],
            'step' => (int) $row['step'],
            'last' => is_numeric($row['last']) ? (int) $row['last'] : null,
        ], $connection->fetchAllAssociative(
            'select n.nspname as schema, c.relname as name, s.increment_by as step, s.last_value as last from pg_class c join pg_namespace n on n.oid = c.relnamespace '
            .'join pg_sequences s on s.schemaname = n.nspname and s.sequencename = c.relname '
            ."where c.relkind = 'S' and n.nspname !~ '^pg_' and n.nspname <> 'information_schema' "
            ."and not exists (select 1 from pg_depend d where d.classid = 'pg_class'::regclass and d.objid = c.oid and d.deptype in ('a', 'i', 'e')) order by 1, 2"
        ));
    }

    /**
     * The extensions of PostgreSQL the application added, with their schema.
     *
     * @return array<string, string>
     */
    public function extensions(Connection $connection): array
    {
        return array_map('strval', $connection->fetchAllKeyValue(
            "select e.extname, n.nspname from pg_extension e join pg_namespace n on n.oid = e.extnamespace where e.extname <> 'plpgsql' order by e.oid"
        ));
    }

    public function pgsqlVersion(Connection $connection): int
    {
        return $this->versions[$connection] ??= (int) $connection->fetchOne('show server_version_num');
    }

    // ---- SQLite ----

    /**
     * @return list<DescribedColumn>
     */
    protected function sqliteColumns(Connection $connection, string $table): array
    {
        $rows = $connection->fetchAllAssociative('select name, type, "notnull" as required, dflt_value, pk, hidden from pragma_table_xinfo(?) order by cid', [$table]);
        $alone = count(array_filter($rows, static fn (array $row): bool => (int) $row['pk'] > 0)) === 1;
        $sql = '';

        foreach ($rows as $row) {
            if (in_array((int) $row['hidden'], [2, 3], true)) {
                $sql = $this->sqliteStatement($connection, $table);
                break;
            }
        }

        $columns = [];

        foreach ($rows as $row) {
            // What a virtual table keeps for itself.
            if ((int) $row['hidden'] === 1) {
                continue;
            }

            $type = strtolower(trim((string) $row['type']));
            $default = self::text($row['dflt_value']);
            $isGenerated = in_array((int) $row['hidden'], [2, 3], true);

            $columns[] = [
                'name' => (string) $row['name'],
                'type_name' => trim((string) strtok($type.'(', '(')),
                'type' => $type,
                'nullable' => !(bool) $row['required'],
                'default' => $default !== null && strtoupper($default) === 'NULL' ? null : $default,
                'expression' => $default !== null && preg_match("/^(-?[\\d.]+|true|false|null|'.*'|\".*\")$/is", $default) !== 1,
                // `integer primary key` is the number of the row itself.
                'auto_increment' => $alone && (int) $row['pk'] > 0 && $type === 'integer',
                'comment' => null,
                'generation' => $isGenerated ? [
                    'type' => (int) $row['hidden'] === 3 ? 'stored' : 'virtual',
                    'expression' => $this->sqliteExpression($sql, (string) $row['name']),
                ] : null,
                'identity' => null,
                'on_update' => null,
                'collation' => null,
            ];
        }

        return $columns;
    }

    protected function sqliteStatement(Connection $connection, string $table): string
    {
        return (string) $connection->fetchOne("select sql from sqlite_master where type = 'table' and name = ?", [$table]);
    }

    /**
     * What a generated column computes, from the statement of its table:
     * no pragma tells it.
     */
    protected function sqliteExpression(string $sql, string $column): string
    {
        $name = preg_quote($column, '/');

        if (preg_match('/[(,]\s*["`\[]?'.$name.'["`\]]?\s[^,]*?\bas\s*(\((?:[^()]++|(?1))*\))/is', $sql, $match) !== 1) {
            return '';
        }

        return trim(substr($match[1], 1, -1));
    }

    /**
     * @return list<DescribedIndex>
     */
    protected function sqliteIndexes(Connection $connection, string $table): array
    {
        $primary = $connection->fetchFirstColumn('select name from pragma_table_xinfo(?) where pk > 0 order by pk', [$table]);
        $indexes = $primary === [] ? [] : [[
            'name' => 'primary',
            'columns' => array_map('strval', $primary),
            'type' => null,
            'unique' => true,
            'primary' => true,
            'plain' => true,
            'lengths' => [],
            'definition' => null,
        ]];

        foreach ($connection->fetchAllAssociative(
            'select l.name as name, l."unique" as is_unique, l.origin as origin, l.partial as partial, m.sql as sql '
            ."from pragma_index_list(?) l left join sqlite_master m on m.type = 'index' and m.name = l.name order by l.name",
            [$table]
        ) as $row) {
            if ($row['origin'] === 'pk') {
                continue;
            }

            $parts = $connection->fetchAllAssociative('select name, "desc" as descending, cid from pragma_index_xinfo(?) where "key" = 1 order by seqno', [(string) $row['name']]);

            $indexes[] = [
                'name' => (string) $row['name'],
                'columns' => array_map(static fn (array $part): string => (string) $part['name'], $parts),
                'type' => null,
                'unique' => (bool) $row['is_unique'],
                'primary' => false,
                'plain' => !(bool) $row['partial'] && array_filter($parts, static fn (array $part): bool => (int) $part['cid'] === -2 || (bool) $part['descending']) === [],
                'lengths' => [],
                'definition' => self::text($row['sql']),
            ];
        }

        return $indexes;
    }

    /**
     * @return list<DescribedKey>
     */
    protected function sqliteForeignKeys(Connection $connection, string $table): array
    {
        $rows = $connection->fetchAllAssociative(
            'select id, "table" as foreign_table, "from" as "column", "to" as foreign_column, on_update, on_delete from pragma_foreign_key_list(?) order by id desc, seq',
            [$table]
        );

        if ($rows === []) {
            return [];
        }

        $keys = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $keys[$id] ??= [
                'name' => null,
                'columns' => [],
                'foreign_schema' => null,
                'foreign_table' => (string) $row['foreign_table'],
                'foreign_columns' => [],
                'on_update' => strtolower((string) $row['on_update']),
                'on_delete' => strtolower((string) $row['on_delete']),
            ];
            $keys[$id]['columns'][] = (string) $row['column'];

            if ($row['foreign_column'] !== null) {
                $keys[$id]['foreign_columns'][] = (string) $row['foreign_column'];
            }
        }

        $names = $this->sqliteKeyNames($this->sqliteStatement($connection, $table));

        foreach ($keys as $id => $key) {
            $keys[$id]['name'] = $names[strtolower(implode(',', $key['columns']))] ?? null;

            // With no column named, a key points at the primary key.
            if ($key['foreign_columns'] === []) {
                $keys[$id]['foreign_columns'] = array_map('strval', $connection->fetchFirstColumn(
                    'select name from pragma_table_xinfo(?) where pk > 0 order by pk',
                    [$key['foreign_table']]
                ));
            }
        }

        return array_values($keys);
    }

    /**
     * The names of the foreign keys, by their columns, from the statement
     * of the table: the pragma leaves them out.
     *
     * @return array<string, string>
     */
    protected function sqliteKeyNames(string $sql): array
    {
        $names = [];

        if (preg_match_all('/\bconstraint\s+(["`\[]?)([^"`\]\s]+)["`\]]?\s+foreign\s+key\s*\(([^)]*)\)/i', $sql, $matches, PREG_SET_ORDER) !== false) {
            foreach ($matches as $match) {
                $columns = array_map(static fn (string $column): string => trim($column, " \t\n\r\"`[]"), explode(',', $match[3]));
                $names[strtolower(implode(',', $columns))] = $match[2];
            }
        }

        return $names;
    }

    // ---- SQL Server ----

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedColumn>
     */
    protected function sqlsrvColumns(Connection $connection, array $object): array
    {
        return array_map(static function (array $row): array {
            $name = strtolower((string) $row['type_name']);
            $length = (int) $row['length'];
            // The length of a national type is given in bytes, two for each character.
            $length = in_array($name, ['nchar', 'nvarchar'], true) && $length > 0 ? intdiv($length, 2) : $length;
            $default = self::text($row['default']);

            // A default comes in brackets, a number in two pairs.
            while ($default !== null && preg_match('/^\(((?:[^()]++|(\((?:[^()]++|(?2))*\)))*)\)$/s', $default, $match) === 1) {
                $default = trim($match[1]);
            }

            return [
                'name' => (string) $row['name'],
                'type_name' => $name,
                'type' => match (true) {
                    in_array($name, ['binary', 'varbinary', 'char', 'varchar', 'nchar', 'nvarchar'], true) => $name.'('.($length < 0 ? 'max' : $length).')',
                    in_array($name, ['decimal', 'numeric'], true) => $name.'('.$row['precision'].','.$row['places'].')',
                    in_array($name, ['datetime2', 'datetimeoffset', 'time'], true) => $name.'('.$row['places'].')',
                    default => $name,
                },
                'nullable' => (bool) $row['nullable'],
                'default' => $default,
                'expression' => $default !== null && preg_match("/^(-?[\\d.]+|N?'(?:[^']|'')*')$/s", $default) !== 1,
                'auto_increment' => (bool) $row['counts'],
                'comment' => self::text($row['comment']),
                'generation' => self::text($row['expression']) === null ? null : [
                    'type' => (bool) $row['persisted'] ? 'stored' : 'virtual',
                    'expression' => (string) $row['expression'],
                ],
                'identity' => null,
                'on_update' => null,
                'collation' => null,
            ];
        }, $connection->fetchAllAssociative(
            'select c.name as name, t.name as type_name, c.max_length as length, c.precision as precision, c.scale as places, c.is_nullable as nullable, '
            .'d.definition as [default], c.is_identity as counts, m.definition as [expression], m.is_persisted as persisted, cast(p.value as nvarchar(max)) as comment '
            .'from sys.columns c join sys.types t on t.user_type_id = c.user_type_id join sys.objects o on o.object_id = c.object_id '
            .'left join sys.default_constraints d on d.object_id = c.default_object_id '
            .'left join sys.computed_columns m on m.object_id = c.object_id and m.column_id = c.column_id '
            ."left join sys.extended_properties p on p.major_id = c.object_id and p.minor_id = c.column_id and p.name = 'MS_Description' "
            ."where o.type in ('U', 'V') and o.name = ? and schema_name(o.schema_id) = ? order by c.column_id",
            [$object['raw'], (string) $object['schema']]
        ));
    }

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedIndex>
     */
    protected function sqlsrvIndexes(Connection $connection, array $object): array
    {
        $indexes = [];

        foreach ($connection->fetchAllAssociative(
            'select i.name as name, i.type_desc as type, i.is_unique as [unique], i.is_primary_key as [primary], i.has_filter as partial, c.name as [column] '
            .'from sys.indexes i join sys.tables t on t.object_id = i.object_id '
            .'join sys.index_columns k on k.object_id = i.object_id and k.index_id = i.index_id and k.is_included_column = 0 '
            .'join sys.columns c on c.object_id = k.object_id and c.column_id = k.column_id '
            .'where t.name = ? and schema_name(t.schema_id) = ? order by i.index_id, k.key_ordinal',
            [$object['raw'], (string) $object['schema']]
        ) as $row) {
            $name = (string) $row['name'];
            $indexes[$name] ??= [
                'name' => $name,
                'columns' => [],
                'type' => strtolower((string) $row['type']),
                'unique' => (bool) $row['unique'],
                'primary' => (bool) $row['primary'],
                'plain' => !(bool) $row['partial'],
                'lengths' => [],
                'definition' => null,
            ];
            $indexes[$name]['columns'][] = (string) $row['column'];
        }

        return array_values($indexes);
    }

    /**
     * @param array{raw: string, schema: string|null} $object
     *
     * @return list<DescribedKey>
     */
    protected function sqlsrvForeignKeys(Connection $connection, array $object): array
    {
        return $this->grouped($connection->fetchAllAssociative(
            'select k.name as name, c.name as [column], schema_name(f.schema_id) as foreign_schema, f.name as foreign_table, fc.name as foreign_column, '
            ."replace(k.update_referential_action_desc, '_', ' ') as on_update, replace(k.delete_referential_action_desc, '_', ' ') as on_delete "
            .'from sys.foreign_keys k join sys.tables t on t.object_id = k.parent_object_id join sys.tables f on f.object_id = k.referenced_object_id '
            .'join sys.foreign_key_columns p on p.constraint_object_id = k.object_id '
            .'join sys.columns c on c.object_id = p.parent_object_id and c.column_id = p.parent_column_id '
            .'join sys.columns fc on fc.object_id = p.referenced_object_id and fc.column_id = p.referenced_column_id '
            .'where t.name = ? and schema_name(t.schema_id) = ? order by k.name, p.constraint_column_id',
            [$object['raw'], (string) $object['schema']]
        ));
    }

    // ---- any other engine, through the schema manager of the DBAL ----

    /**
     * @return list<DescribedColumn>
     */
    protected function managedColumns(Connection $connection, string $table): array
    {
        $platform = $connection->getDatabasePlatform();

        return array_map(static function (object $column) use ($platform): array {
            $type = strtolower($column->getType()->getSQLDeclaration($column->toArray(), $platform));
            $default = $column->getDefault();

            return [
                'name' => $column->getName(),
                'type_name' => trim((string) strtok($type.'(', '(')),
                'type' => $type,
                'nullable' => !$column->getNotnull(),
                'default' => is_scalar($default) ? (string) $default : null,
                'expression' => false,
                'auto_increment' => $column->getAutoincrement(),
                'comment' => self::text($column->getComment()),
                'generation' => null,
                'identity' => null,
                'on_update' => null,
                'collation' => null,
            ];
        }, array_values($connection->createSchemaManager()->listTableColumns($table)));
    }

    /**
     * @return list<DescribedIndex>
     */
    protected function managedIndexes(Connection $connection, string $table): array
    {
        return array_map(static fn (object $index): array => [
            'name' => $index->getName(),
            'columns' => array_values($index->getColumns()),
            'type' => null,
            'unique' => $index->isUnique(),
            'primary' => $index->isPrimary(),
            'plain' => !$index->hasOption('where'),
            'lengths' => [],
            'definition' => null,
        ], array_values($connection->createSchemaManager()->listTableIndexes($table)));
    }

    /**
     * @return list<DescribedKey>
     */
    protected function managedForeignKeys(Connection $connection, string $table): array
    {
        return array_map(static fn (object $key): array => [
            'name' => self::text($key->getName()),
            'columns' => array_values($key->getLocalColumns()),
            'foreign_schema' => null,
            'foreign_table' => $key->getForeignTableName(),
            'foreign_columns' => array_values($key->getForeignColumns()),
            'on_update' => self::text(strtolower((string) $key->onUpdate())),
            'on_delete' => self::text(strtolower((string) $key->onDelete())),
        ], array_values($connection->createSchemaManager()->listTableForeignKeys($table)));
    }

    /**
     * One foreign key for the rows of its columns.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<DescribedKey>
     */
    protected function grouped(array $rows): array
    {
        $keys = [];

        foreach ($rows as $row) {
            $name = (string) $row['name'];
            $keys[$name] ??= [
                'name' => self::text($row['name']),
                'columns' => [],
                'foreign_schema' => self::text($row['foreign_schema']),
                'foreign_table' => (string) $row['foreign_table'],
                'foreign_columns' => [],
                'on_update' => $row['on_update'] === null ? null : strtolower((string) $row['on_update']),
                'on_delete' => $row['on_delete'] === null ? null : strtolower((string) $row['on_delete']),
            ];
            $keys[$name]['columns'][] = (string) $row['column'];
            $keys[$name]['foreign_columns'][] = (string) $row['foreign_column'];
        }

        return array_values($keys);
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
