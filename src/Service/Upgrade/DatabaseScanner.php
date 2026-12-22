<?php

declare(strict_types=1);

namespace Partitura\Service\Upgrade;

/**
 * What in the code depends on the database it runs on today, measured
 * against the one it is moving to: SQL written for MySQL on its way to
 * PostgreSQL, a word MySQL 8.0 reserved, a server option MySQL 8.4 removed.
 *
 * DQL and the types of Doctrine speak every engine; the risk is in SQL
 * written by hand (`executeQuery`, native queries, the text given to a query
 * builder), in the migrations, which Doctrine writes in the SQL of one
 * engine, in a mapping that names a type one engine lacks, and in the
 * configuration around them. Each finding names the file and the line; the
 * checklist names what no scan can see (data, users, privileges, collations
 * on the live server).
 */
class DatabaseScanner
{
    /**
     * Folders read, from the project root.
     *
     * @var list<string>
     */
    public const FOLDERS = ['src', 'migrations', 'config', 'tests', 'fixtures', 'lib', 'app', 'packages', 'database', 'sql', 'docker', '.docker', 'frankenphp'];

    /**
     * Root files read for server options, service images, and addresses.
     *
     * @var list<string>
     */
    public const ROOT_FILES = ['docker-compose.yml', 'docker-compose.yaml', 'docker-compose.override.yml', 'compose.yml', 'compose.yaml', 'compose.override.yml', 'compose.override.yaml', '.env', '.env.dev', '.env.test', '.env.example', 'phpunit.xml', 'phpunit.dist.xml', 'phpunit.xml.dist'];

    private const MAX_FILES = 6000;

    private const MAX_OCCURRENCES = 25;

    /**
     * A line that hands SQL to a connection, or a piece of it to a query
     * builder.
     */
    private const RAW = '/->\s*(addSql|executeQuery|executeStatement|executeUpdate|exec|prepare|createNativeQuery|createQuery|(fetch|iterate)(All|First|One|Associative|Numeric|KeyValue|Column)\w*|(add)?(select|groupBy|orderBy)|(and|or)?(where|having)|(left|right|inner)?join|(add|set)(Select|OrderBy|GroupBy|Value))\s*\(/i';

    /**
     * What a string of SQL starts with, or holds.
     */
    private const SQL = '/^\W*(select|insert\s+into|update|delete|alter\s+table|create\s+(or\s+replace\s+)?(table|(unique\s+)?index|(materialized\s+)?view|trigger|function|procedure|extension)|drop\s+(table|index|view)|replace\s+into|with\s+\w+\s+as|set\s+\w+\s*=)\b|\b(SELECT|INSERT\s+INTO|DELETE\s+FROM|INNER\s+JOIN|LEFT\s+JOIN|ORDER\s+BY|GROUP\s+BY|ALTER\s+TABLE|CREATE\s+TABLE)\b/i';

    /**
     * A file that says what the tables look like: a mapping of Doctrine.
     */
    private const MAPPING = '/\bORM\\\\(Entity|MappedSuperclass|Embeddable|Column|Table)\b/';

    /**
     * Words MySQL 8.0 reserved that 5.7 did not.
     *
     * @var list<string>
     */
    public const MYSQL8_RESERVED = ['CUME_DIST', 'DENSE_RANK', 'EMPTY', 'EXCEPT', 'FIRST_VALUE', 'GROUPING', 'GROUPS', 'JSON_TABLE', 'LAG', 'LAST_VALUE', 'LATERAL', 'LEAD', 'NTH_VALUE', 'NTILE', 'OF', 'OVER', 'PERCENT_RANK', 'RANK', 'RECURSIVE', 'ROW_NUMBER', 'SYSTEM', 'WINDOW'];

    /**
     * The engine family of a target, as the rules know it.
     */
    public static function family(string $engine): string
    {
        return match (strtolower($engine)) {
            'postgres', 'postgresql', 'pgsql' => 'pgsql',
            'mariadb' => 'mariadb',
            'sqlite' => 'sqlite',
            'sqlsrv', 'mssql', 'sqlserver' => 'sqlsrv',
            default => 'mysql',
        };
    }

    /**
     * @return array{transition: string, kind: string, findings: list<array<string, mixed>>, checklist: list<array{level: string, title: string, detail: string, raise?: bool}>, files_scanned: int, truncated: bool}
     */
    public function scan(string $root, string $fromEngine, ?string $fromVersion, string $toEngine, ?string $toVersion): array
    {
        $from = self::family($fromEngine);
        $to = self::family($toEngine);
        $kind = $from === $to ? 'upgrade' : 'switch';
        $rules = $this->rules($from, $fromVersion, $to, $toVersion);
        $findings = [];
        $scanned = 0;
        $truncated = false;

        foreach ($this->files($root) as $relative) {
            if (++$scanned > self::MAX_FILES) {
                $truncated = true;
                break;
            }

            $path = $root.'/'.$relative;

            if (filesize($path) > 1024 * 1024) {
                continue;
            }

            $source = (string) file_get_contents($path);
            $lines = preg_split('/\R/', $source) ?: [];
            $isPhp = str_ends_with($relative, '.php');
            $isMigration = $isPhp && preg_match('~(^|/)migrations/~i', $relative) === 1;
            // A mapping, written as attributes or in a file of its own.
            $isMapping = str_ends_with($relative, '.xml') ? str_starts_with($relative, 'config/') || str_starts_with($relative, 'src/') : $isPhp && preg_match(self::MAPPING, $source) === 1;
            // A `.sql` file is raw SQL on every line, not infrastructure.
            $isSql = str_ends_with($relative, '.sql');
            $isInfra = !$isSql && !$isPhp && !$isMapping;
            $sql = $isPhp ? $this->sqlLines($source) : [];

            foreach ($lines as $index => $line) {
                if (trim($line) === '') {
                    continue;
                }

                $raw = $isSql || isset($sql[$index + 1]) || ($isPhp && preg_match(self::RAW, $line) === 1);

                foreach ($rules as $id => $rule) {
                    $scope = $rule['scope'];

                    if (($scope === 'raw' && !$raw)
                        // Written again for the new engine: one finding says so.
                        || ($scope === 'raw' && $kind === 'switch' && $isMigration)
                        || ($scope === 'migration' && !$isMigration)
                        || ($scope === 'schema' && !$isMapping && !$isMigration)
                        || ($scope === 'infra' && !$isInfra)
                        || (!in_array($scope, ['infra', 'any'], true) && $isInfra)
                        || (isset($rule['files']) && preg_match($rule['files'], $relative) !== 1)) {
                        continue;
                    }

                    if (preg_match($rule['pattern'], $line) !== 1) {
                        continue;
                    }

                    $findings[$id] ??= [
                        'id' => $id,
                        'level' => $rule['level'],
                        'title' => $rule['title'],
                        'fix' => $rule['fix'],
                        'count' => 0,
                        'occurrences' => [],
                    ];

                    ++$findings[$id]['count'];

                    if (count($findings[$id]['occurrences']) < self::MAX_OCCURRENCES) {
                        $findings[$id]['occurrences'][] = [
                            'file' => $relative,
                            'line' => $index + 1,
                            // The address of a database carries its password.
                            'text' => mb_substr((string) preg_replace('~(://[^:/@\s]*:)[^@\s]+@~', '$1…@', trim($line)), 0, 180),
                        ];
                    }
                }
            }
        }

        $order = ['blocker' => 0, 'high' => 1, 'medium' => 2, 'low' => 3, 'info' => 4];
        $findings = array_values($findings);
        usort($findings, static fn (array $a, array $b): int => [$order[$a['level']] ?? 9, -$a['count']] <=> [$order[$b['level']] ?? 9, -$b['count']]);

        return [
            'transition' => $from.($fromVersion ? ' '.$fromVersion : '').' → '.$to.($toVersion ? ' '.$toVersion : ''),
            'kind' => $kind,
            'findings' => $findings,
            'checklist' => $this->checklist($from, $fromVersion, $to, $toVersion),
            'files_scanned' => min($scanned, self::MAX_FILES),
            'truncated' => $truncated,
        ];
    }

    /**
     * The lines of a file that belong to a string of SQL or DQL, however
     * many it runs over.
     *
     * @return array<int, true>
     */
    protected function sqlLines(string $source): array
    {
        // Most files hold none: only the others are tokenized.
        if (preg_match('/\b(select|insert|update|delete|alter|create|replace|drop)\s|<<<[\'"]?\w*(SQL|DQL)\b/i', $source) !== 1) {
            return [];
        }

        $lines = [];
        $text = null;
        $start = 0;
        $told = false;

        foreach (\PhpToken::tokenize($source) as $token) {
            $opens = $text === null && $token->is([T_START_HEREDOC, '"']);

            if ($opens) {
                $text = '';
                $start = $token->line;
                $told = $token->is(T_START_HEREDOC) && preg_match('/SQL|DQL/i', $token->text) === 1;

                continue;
            }

            if ($text === null && !$token->is(T_CONSTANT_ENCAPSED_STRING)) {
                continue;
            }

            if ($text !== null && !$token->is([T_END_HEREDOC, '"'])) {
                $text .= $token->text;

                continue;
            }

            $whole = $text ?? $token->text;
            $first = $text === null ? $token->line : $start;

            if ($told || preg_match(self::SQL, $whole) === 1) {
                foreach (range($first, $token->line + substr_count($token->text, "\n")) as $line) {
                    $lines[$line] = true;
                }
            }

            $text = null;
            $told = false;
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    protected function files(string $root): array
    {
        $files = [];

        foreach (self::ROOT_FILES as $file) {
            if (is_file($root.'/'.$file)) {
                $files[] = $file;
            }
        }

        foreach (self::FOLDERS as $folder) {
            if (!is_dir($root.'/'.$folder)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($root.'/'.$folder, \FilesystemIterator::SKIP_DOTS),
                    static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['vendor', 'node_modules', '.git', 'var', 'storage', 'build', 'dist'], true)
                )
            );

            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }

                $name = $file->getFilename();

                if (str_ends_with($name, '.php') || preg_match('/\.(ya?ml|cnf|conf|ini|sql|(orm|dcm|mapping)\.xml)$/', $name) === 1 || str_starts_with(strtolower($name), 'dockerfile')) {
                    $files[] = ltrim(substr($file->getPathname(), strlen($root)), '/');
                }

                if (count($files) > self::MAX_FILES) {
                    return $files;
                }
            }
        }

        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * The rules that apply to one transition. `scope` says where a rule
     * looks: `raw` (lines that carry SQL), `migration`, `schema` (a mapping
     * or a migration), `code` (any PHP line), `infra` (compose, Docker,
     * YAML, addresses), or `any`. `files` narrows it to some of them.
     *
     * @return array<string, array{level: string, title: string, fix: string, pattern: string, scope: string, files?: string}>
     */
    protected function rules(string $from, ?string $fromVersion, string $to, ?string $toVersion): array
    {
        $rules = [];
        $mysqlish = static fn (string $engine): bool => in_array($engine, ['mysql', 'mariadb'], true);

        // Another engine, MySQL and MariaDB counted as one.
        if ($from !== $to && !($mysqlish($from) && $mysqlish($to))) {
            $rules += [
                'migrations-sql' => ['level' => 'high', 'scope' => 'migration', 'pattern' => '/->\s*addSql\s*\(/', 'title' => 'Migrations written in the SQL of one engine', 'fix' => 'Doctrine writes a migration for the engine it is generated on: these do not run on another. Point DATABASE_URL at an empty database of the new engine, make one migration of the whole schema with doctrine:migrations:diff --from-empty-schema, and put the old ones away.'],
                'column-definition' => ['level' => 'high', 'scope' => 'schema', 'pattern' => '/\bcolumnDefinition\b|\bcolumn-definition\b/', 'title' => 'Columns written in the SQL of one engine (columnDefinition)', 'fix' => 'Doctrine passes it on as it is: use a type of Doctrine, or write it again for the new engine.'],
            ];
        }

        // Leaving MySQL or MariaDB for another engine.
        if ($mysqlish($from) && !$mysqlish($to)) {
            $rules += [
                'mysql-backticks' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/`[A-Za-z_][A-Za-z0-9_]*`/', 'title' => 'Identifiers quoted with backticks in raw SQL', 'fix' => 'Backticks are MySQL only. Drop them, or quote with quoteSingleIdentifier(), which quotes for the engine; better, move the query to DQL.'],
                'mysql-functions' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/\b(GROUP_CONCAT|IFNULL|DATE_FORMAT|STR_TO_DATE|UNIX_TIMESTAMP|FROM_UNIXTIME|FIND_IN_SET|TIMESTAMPDIFF|CURDATE|CURTIME|LAST_INSERT_ID|SUBSTRING_INDEX|DATE_(ADD|SUB)\s*\([^)]*\bINTERVAL)\s*\(?/i', 'title' => 'MySQL-only functions in raw SQL', 'fix' => 'PostgreSQL equivalents: GROUP_CONCAT → string_agg, IFNULL → COALESCE, DATE_FORMAT → to_char, UNIX_TIMESTAMP → extract(epoch from …), DATE_ADD → + interval, FIND_IN_SET → = ANY(string_to_array(…)).'],
                'mysql-dql-functions' => ['level' => 'high', 'scope' => 'any', 'pattern' => '/\b(DoctrineExtensions\\\\{1,2}Query|DoctrineJsonFunctions\\\\{1,2}Query[\w\\\\]*)\\\\{1,2}(Mysql|Mariadb)\b/i', 'title' => 'DQL functions written for MySQL', 'fix' => 'A DQL function of these packages writes the SQL of one engine: register the one of the new engine, or write it.'],
                'mysql-if' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/\bIF\s*\((?!\s*[$!])/', 'title' => 'IF() in raw SQL', 'fix' => 'Use CASE WHEN … THEN … ELSE … END, which every engine understands.'],
                'mysql-rand' => ['level' => 'medium', 'scope' => 'raw', 'pattern' => '/\bRAND\s*\(\s*\)|\bFIELD\s*\(/i', 'title' => 'RAND() or FIELD() in raw SQL', 'fix' => 'PostgreSQL and SQLite call it random(); replace ORDER BY FIELD(…) with a CASE expression.'],
                'mysql-upsert' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/ON\s+DUPLICATE\s+KEY|INSERT\s+IGNORE|REPLACE\s+INTO/i', 'title' => 'MySQL insert variants in raw SQL', 'fix' => 'Write INSERT … ON CONFLICT … DO UPDATE, or DO NOTHING.'],
                'mysql-limit-offset' => ['level' => 'medium', 'scope' => 'raw', 'pattern' => '/\bLIMIT\s+\d+\s*,\s*\d+/i', 'title' => 'LIMIT offset, count in raw SQL', 'fix' => 'Write LIMIT count OFFSET offset, or use setFirstResult() and setMaxResults().'],
                'mysql-hints' => ['level' => 'medium', 'scope' => 'raw', 'pattern' => '/\b(FORCE|USE|IGNORE)\s+INDEX\b|SQL_CALC_FOUND_ROWS|FOUND_ROWS\s*\(|STRAIGHT_JOIN/i', 'title' => 'MySQL index hints and row counters', 'fix' => 'Remove the hints; replace SQL_CALC_FOUND_ROWS with a separate count, or the Paginator of Doctrine.'],
                'mysql-fulltext' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/MATCH\s*\(.*AGAINST/i', 'title' => 'MATCH … AGAINST full-text search', 'fix' => 'On PostgreSQL write to_tsvector(…) @@ plainto_tsquery(…), or move the search to a search engine.'],
                'mysql-json-functions' => ['level' => 'medium', 'scope' => 'raw', 'pattern' => '/\b(JSON_EXTRACT|JSON_UNQUOTE|JSON_CONTAINS|JSON_SEARCH|JSON_SET|JSON_LENGTH)\s*\(|->>\s*\'\$/i', 'title' => 'MySQL JSON functions in raw SQL', 'fix' => 'PostgreSQL has ->, ->>, @> and jsonb_set(): write them again, on a jsonb column.'],
                'mysql-foreign-key-checks' => ['level' => 'high', 'scope' => 'any', 'pattern' => '/FOREIGN_KEY_CHECKS|\bSET\s+NAMES\b|SET\s+(SESSION\s+)?sql_mode/i', 'title' => 'MySQL session statements', 'fix' => 'On PostgreSQL make the foreign keys deferrable and SET CONSTRAINTS ALL DEFERRED; drop SET NAMES and sql_mode statements.'],
                'mysql-set-type' => ['level' => 'high', 'scope' => 'schema', 'pattern' => '/\bSET\s*\(\s*[\'"\\\\]/i', 'title' => 'SET columns', 'fix' => 'SET exists in MySQL only: use a JSON column or a table of its own.'],
                'mysql-spatial' => ['level' => 'medium', 'scope' => 'schema', 'pattern' => '/type:\s*[\'"](geometry|geography|point|polygon|linestring|multipoint|multipolygon)[\'"]|\\\\Spatial\\\\/i', 'title' => 'Spatial columns', 'fix' => 'On PostgreSQL spatial types need the PostGIS extension: install it on every environment before migrating.'],
                'mysql-charset' => ['level' => 'medium', 'scope' => 'any', 'pattern' => '/[\'"](charset|collate|collation)[\'"]\s*=>|^\s*(charset|collate|collation)\s*:|[?&]charset=utf8/i', 'title' => 'Charset or collation set on a table, a column, or the connection', 'fix' => 'MySQL charset and collation names mean nothing to PostgreSQL: remove them (default_table_options, options, DATABASE_URL), or map them to an ICU collation on purpose.'],
                'mysql-unsigned' => ['level' => 'info', 'scope' => 'schema', 'pattern' => '/[\'"]unsigned[\'"]\s*=>\s*true|name="unsigned"/', 'title' => 'Unsigned integers', 'fix' => 'PostgreSQL has no unsigned types: the range is halved. Check columns that store values above 2^31 (or 2^63).'],
                'mysql-enum' => ['level' => 'low', 'scope' => 'schema', 'pattern' => '/\bENUM\s*\(\s*[\'"\\\\]|Types::ENUM\b|type:\s*[\'"]enum[\'"]/i', 'title' => 'Enum columns', 'fix' => 'Doctrine makes a plain VARCHAR of Types::ENUM on another engine: nothing checks the values there. Add a CHECK, or trust the PHP enum.'],
                'like-case' => ['level' => 'medium', 'scope' => 'code', 'pattern' => '/->\s*(like|notLike)\s*\(|[\'"]like[\'"]\s*,|\bLIKE\s+([\'"%?:]|CONCAT|LOWER)/i', 'title' => 'LIKE comparisons', 'fix' => 'LIKE is case-sensitive on PostgreSQL. Where users search, put LOWER() on both sides, or use ILIKE in native SQL.'],
                'mysql-zero-date' => ['level' => 'medium', 'scope' => 'code', 'pattern' => '/0000-00-00/', 'title' => 'Zero dates', 'fix' => '0000-00-00 is not a date on PostgreSQL: use NULL.'],
                'boolean-int' => ['level' => 'low', 'scope' => 'raw', 'pattern' => '/\b(is_?|has_?|active|enabled|published|visible)\w*\s*=\s*[01]\b/i', 'title' => 'Boolean columns compared with 0 or 1 in raw SQL', 'fix' => 'PostgreSQL booleans compare with true / false: `= 1` on a boolean column is an error, in DQL too.'],
            ];
        }

        // Leaving PostgreSQL.
        if ($from === 'pgsql' && $to !== 'pgsql') {
            $rules += [
                'pgsql-dql-functions' => ['level' => 'high', 'scope' => 'any', 'pattern' => '/\b(DoctrineExtensions\\\\{1,2}Query|DoctrineJsonFunctions\\\\{1,2}Query[\w\\\\]*)\\\\{1,2}Postgresql\b|\bMartinGeorgiev\\\\{1,2}Doctrine\b/i', 'title' => 'DQL functions and types written for PostgreSQL', 'fix' => 'A DQL function of these packages writes the SQL of one engine: register the one of the new engine, or write it.'],
                'pgsql-sequences' => ['level' => 'medium', 'scope' => 'schema', 'pattern' => '/strategy:\s*[\'"]SEQUENCE[\'"]|\bSequenceGenerator\b|strategy="SEQUENCE"/', 'title' => 'Keys from a sequence', 'fix' => 'Doctrine makes no sequence on MySQL, MariaDB, or SQLite: use the strategy IDENTITY.'],
                'pgsql-partial-index' => ['level' => 'medium', 'scope' => 'schema', 'pattern' => '/(Index|UniqueConstraint)\(.*[\'"]where[\'"]\s*=>/', 'title' => 'Indexes on some of the rows', 'fix' => 'MySQL has none: Doctrine leaves the condition out, and a unique index then refuses rows it took before.'],
            ];
        }

        // Arriving on MySQL or MariaDB from another engine.
        if (!$mysqlish($from) && $mysqlish($to)) {
            $rules += [
                'pgsql-ilike' => ['level' => 'high', 'scope' => 'code', 'pattern' => '/\bilike\b/i', 'title' => 'ILIKE', 'fix' => 'MySQL has no ILIKE; its default collations compare case-insensitively already. Use plain LIKE.'],
                'pgsql-casts' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/::(text|int|integer|bigint|numeric|date|timestamp|jsonb?|uuid|boolean|varchar)\b(?!\s*\(\s*\$)/', 'title' => 'PostgreSQL :: casts in raw SQL', 'fix' => 'Write CAST(… AS …).'],
                'pgsql-functions' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/\b(string_agg|array_agg|to_char|to_tsvector|to_tsquery|plainto_tsquery|generate_series|date_trunc|gen_random_uuid|uuid_generate_v4|nextval|setval|regexp_replace|jsonb_[a-z_]+)\s*\(/i', 'title' => 'PostgreSQL-only functions in raw SQL', 'fix' => 'string_agg → GROUP_CONCAT, to_char → DATE_FORMAT, date_trunc → DATE_FORMAT / DATE(), gen_random_uuid → a UUID made in PHP.'],
                'pgsql-returning' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/\bRETURNING\b|\bON\s+CONFLICT\b|\bDISTINCT\s+ON\b/i', 'title' => 'RETURNING, ON CONFLICT, DISTINCT ON', 'fix' => 'Use lastInsertId() and ON DUPLICATE KEY UPDATE; rewrite DISTINCT ON with a window function or a grouped subquery.'],
                'pgsql-types' => ['level' => 'medium', 'scope' => 'schema', 'pattern' => '/[\'"]jsonb[\'"]|Types::JSONB\b|type:\s*[\'"](inet|cidr|macaddr|tsvector|interval|\w+\[\])[\'"]/i', 'title' => 'PostgreSQL column types', 'fix' => 'jsonb becomes json; arrays and tsvector have no MySQL type — use a JSON column or a table of its own.'],
                'pgsql-extensions' => ['level' => 'high', 'scope' => 'any', 'pattern' => '/CREATE\s+EXTENSION|search_path|pgvector|type:\s*[\'"]vector[\'"]/i', 'title' => 'Extensions, schemas, and vectors', 'fix' => 'MySQL has no extensions or schemas in the PostgreSQL sense; vector columns need another store.'],
                'double-quotes' => ['level' => 'medium', 'scope' => 'raw', 'pattern' => '/"[a-z_]+"\."[a-z_]+"/', 'title' => 'Identifiers quoted with double quotes', 'fix' => 'MySQL reads double quotes as strings unless ANSI_QUOTES is on: use quoteSingleIdentifier() or backticks.'],
            ];
        }

        // MySQL 5.7 → 8.x.
        if ($from === 'mysql' && $to === 'mysql' && self::below($fromVersion, '8.0') && !self::below($toVersion ?? '8.0', '8.0')) {
            $words = implode('|', self::MYSQL8_RESERVED);
            $rules += [
                // `OF` is left to the column rule: in a raw line it is as often English as SQL.
                'mysql8-reserved' => ['level' => 'medium', 'scope' => 'raw', 'pattern' => '/(?<![`\'"$>:.\w])('.implode('|', array_diff(self::MYSQL8_RESERVED, ['OF'])).')\b(?![`\'"(:])/i', 'title' => 'Words MySQL 8.0 reserved, unquoted in raw SQL', 'fix' => 'Quote them with backticks, or rename the column.'],
                'mysql8-reserved-columns' => ['level' => 'high', 'scope' => 'schema', 'pattern' => '/\b(name:\s*|addColumn\(\s*)[\'"]('.$words.')[\'"]|^\s*(private|protected|public)\s+(\(set\)\s+)?\??[\w\\\\|]+\s+\$('.$words.')\b/i', 'title' => 'Tables and columns named with a word MySQL 8.0 reserved', 'fix' => 'Doctrine writes a name as the mapping does, unquoted: put backticks in it (name: \'`rank`\'), or rename the column.'],
                'mysql8-group-by-order' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/GROUP\s+BY\s+(?:(?!ORDER\s+BY)[^;])*?\b(ASC|DESC)\b/i', 'title' => 'GROUP BY … ASC / DESC', 'fix' => 'Removed in 8.0: add an explicit ORDER BY.'],
                'mysql8-removed-functions' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/(?<![>:\w])(PASSWORD|ENCODE|DECODE|DES_ENCRYPT|DES_DECRYPT|ENCRYPT)\s*\(/i', 'title' => 'Functions removed in MySQL 8.0', 'fix' => 'Hash with a password hasher of Symfony, and encrypt in PHP.'],
                'mysql8-sql-mode' => ['level' => 'high', 'scope' => 'any', 'pattern' => '/NO_AUTO_CREATE_USER/', 'title' => 'NO_AUTO_CREATE_USER in the sql modes', 'fix' => 'The mode was removed in 8.0 and the server refuses it: delete it from the options of the connection.'],
                'mysql8-utf8mb3' => ['level' => 'medium', 'scope' => 'any', 'pattern' => '/\bcharset[\'"]?\s*(=>|:|=)\s*[\'"]?utf8(?!mb4)\b|\butf8_(unicode|general)_ci/i', 'title' => 'utf8 (utf8mb3) charset', 'fix' => 'utf8mb3 is deprecated: move to utf8mb4 / utf8mb4_unicode_ci (or utf8mb4_0900_ai_ci) and convert the tables.'],
                'mysql8-zero-date' => ['level' => 'medium', 'scope' => 'code', 'pattern' => '/0000-00-00/', 'title' => 'Zero dates', 'fix' => 'Strict mode rejects them by default: use NULL.'],
                'mysql8-found-rows' => ['level' => 'low', 'scope' => 'raw', 'pattern' => '/SQL_CALC_FOUND_ROWS|FOUND_ROWS\s*\(/i', 'title' => 'SQL_CALC_FOUND_ROWS', 'fix' => 'Deprecated since 8.0.17: use a separate count.'],
            ];
        }

        // MySQL 8.0 → 8.4 (and later): server options and authentication.
        if ($from === 'mysql' && $to === 'mysql' && self::below($fromVersion, '8.4') && !self::below($toVersion ?? '8.4', '8.4')) {
            $rules += [
                'mysql84-native-password' => ['level' => 'blocker', 'scope' => 'infra', 'pattern' => '/default[-_]authentication[-_]plugin|mysql_native_password/i', 'title' => 'mysql_native_password / default_authentication_plugin', 'fix' => 'MySQL 8.4 disables mysql_native_password by default and removed default_authentication_plugin: a server started with that option does not start. Remove the option and move the users to caching_sha2_password.'],
                'mysql84-removed-options' => ['level' => 'high', 'scope' => 'infra', 'pattern' => '/expire[-_]logs[-_]days|skip[-_]host[-_]cache|binlog[-_]transaction[-_]dependency[-_]tracking|log[-_]bin[-_]use[-_]v1[-_]row[-_]events|innodb[-_]log[-_]file[-_]size/i', 'title' => 'Server options removed or replaced in MySQL 8.4', 'fix' => 'expire_logs_days → binlog_expire_logs_seconds, --skip-host-cache → host_cache_size=0, innodb_log_file_size → innodb_redo_log_capacity. Remove the others.'],
                'mysql84-fk-non-unique' => ['level' => 'medium', 'scope' => 'schema', 'pattern' => '/\breferencedColumnName:\s*[\'"](?!id[\'"])\w+[\'"]|referenced-column-name="(?!id")/', 'title' => 'Foreign keys that reference a column other than id', 'fix' => 'MySQL 8.4 refuses a foreign key to a column that is not a primary key or unique (restrict_fk_on_non_standard_key): make sure the referenced column is unique.'],
            ];
        }

        // MySQL → MariaDB.
        if ($from === 'mysql' && $to === 'mariadb') {
            $rules += [
                'mariadb-0900-collation' => ['level' => 'high', 'scope' => 'any', 'pattern' => '/utf8mb4_0900_[a-z_]+/', 'title' => 'MySQL 8 collations (utf8mb4_0900_*)', 'fix' => 'MariaDB before 11.4.5 does not know them: use utf8mb4_unicode_ci, or utf8mb4_uca1400_ai_ci on MariaDB 11.'],
                'mariadb-json' => ['level' => 'low', 'scope' => 'raw', 'pattern' => '/->>|JSON_TABLE|JSON_OVERLAPS|MEMBER\s+OF/i', 'title' => 'JSON operators and functions', 'fix' => 'MariaDB stores JSON as LONGTEXT with a check; ->> and some JSON functions differ. Use JSON_VALUE() and JSON_EXTRACT(), which both have.'],
            ];
        }

        // Towards SQLite.
        if ($to === 'sqlite' && $from !== 'sqlite') {
            $rules += [
                'sqlite-alter' => ['level' => 'medium', 'scope' => 'migration', 'pattern' => '/->\s*(changeColumn|modifyColumn|removeForeignKey|dropForeignKey|renameColumn)\s*\(/', 'title' => 'Column changes in migrations', 'fix' => 'SQLite alters a column by rebuilding the table, which Doctrine does for you; test every migration on SQLite.'],
                'sqlite-raw-ddl' => ['level' => 'high', 'scope' => 'raw', 'pattern' => '/ALTER\s+TABLE\s+\S+\s+(MODIFY|CHANGE|ALTER\s+COLUMN)/i', 'title' => 'Raw ALTER TABLE … MODIFY / ALTER COLUMN', 'fix' => 'SQLite cannot: use the Schema of Doctrine.'],
            ];
        }

        // Upgrading PostgreSQL across majors.
        if ($from === 'pgsql' && $to === 'pgsql') {
            $rules += [
                'pgsql-extensions-upgrade' => ['level' => 'medium', 'scope' => 'code', 'pattern' => '/CREATE\s+EXTENSION|postgis|pgvector|pg_trgm|uuid-ossp/i', 'title' => 'Extensions in use', 'fix' => 'Every extension must exist, at a compatible version, on the new server before pg_upgrade or the restore.'],
                'pgsql-md5' => ['level' => 'low', 'scope' => 'infra', 'pattern' => '/\bmd5\b|POSTGRES_HOST_AUTH_METHOD/i', 'title' => 'md5 password authentication', 'fix' => 'PostgreSQL 18 deprecates md5 passwords: use scram-sha-256.'],
            ];
        }

        // Doctrine chooses the SQL it writes by the version it is told.
        if ($to !== 'sqlite') {
            $same = $from === $to && $toVersion !== null ? '(?![\'"]?'.preg_quote($toVersion, '/').'\b)' : '';
            $rules['server-version'] = ['level' => 'medium', 'scope' => 'any', 'pattern' => '/^(?!\s*#).*(\bserverVersion=|\bserver_version[\'"]?\s*(?::|=>)\s*)'.$same.'/', 'title' => 'The version of the server Doctrine is told', 'fix' => 'Write that of the new server in DATABASE_URL (serverVersion=…) or in server_version'.($to === 'mariadb' ? ', whole and with its name, such as 11.4.2-MariaDB' : '').': Doctrine chooses its SQL by it.'];
        }

        // Tests that run on another engine than production.
        $rules['tests-engine'] = ['level' => 'info', 'scope' => 'infra', 'files' => '/^(phpunit|\.env\.test)/', 'pattern' => '/^(?!\s*#).*\bDATABASE_URL\b.*\b(sqlite3?|mysql2?|mariadb|postgres(ql)?|pgsql|pdo-\w+):/i', 'title' => 'The engine the test suite runs on', 'fix' => 'Run the suite on the target engine at least once (and in CI): a suite on SQLite does not prove the move.'];

        return $rules;
    }

    /**
     * What no scan can see, for one transition.
     *
     * `raise` marks what the readiness check reports as a criticality too.
     *
     * @return list<array{level: string, title: string, detail: string, raise?: bool}>
     */
    protected function checklist(string $from, ?string $fromVersion, string $to, ?string $toVersion): array
    {
        $items = [];

        $items[] = ['level' => 'high', 'title' => 'Backup and a rehearsed rollback', 'detail' => 'A dump taken just before, restored once on a scratch server, and the steps to point the application back.'];

        if ($from !== $to) {
            $items[] = ['level' => 'high', 'raise' => true, 'title' => 'Move the data with a tool, not with the migrations', 'detail' => 'Create the schema on an empty target, then copy the data (pgloader for MySQL → PostgreSQL; mysqldump or a dedicated script the other way), then compare row counts table by table.'];
            $items[] = ['level' => 'high', 'raise' => true, 'title' => 'Reset the sequences after the copy', 'detail' => 'Auto-increment counters do not travel: on PostgreSQL run setval on each table\'s sequence to MAX(id).'];
            if (($from === 'pgsql') !== ($to === 'pgsql')) {
                $items[] = ['level' => 'medium', 'title' => 'UUID and ULID columns', 'detail' => 'Doctrine keeps them in sixteen bytes on MySQL and SQLite, and in a uuid column on PostgreSQL: the copy must convert them.'];
            }
            $items[] = ['level' => 'medium', 'title' => 'GROUP BY strictness', 'detail' => 'PostgreSQL rejects a select of columns that are neither grouped nor aggregated, which MySQL without ONLY_FULL_GROUP_BY accepted.'];
            $items[] = ['level' => 'medium', 'title' => 'Ordering and comparison of text', 'detail' => 'Collations differ: check the order of sorted lists and case-sensitivity of unique indexes (emails, slugs).'];
            $items[] = ['level' => 'medium', 'title' => 'Packages that speak SQL', 'detail' => 'Search, audit, reporting, and backup bundles may support one engine only: check each in the dependency list.'];
        }

        if ($from === 'mysql' && $to === 'mysql' && self::below($fromVersion, '8.0') && !self::below($toVersion ?? '8.0', '8.0')) {
            $items[] = ['level' => 'medium', 'title' => 'Default collation', 'detail' => 'MySQL 8.0 creates tables with utf8mb4_0900_ai_ci; keep default_table_options and existing tables on one collation, or joins across them fail with "Illegal mix of collations".'];
            $items[] = ['level' => 'medium', 'title' => 'Authentication plugin', 'detail' => 'New users default to caching_sha2_password: PHP 7.4+ (mysqlnd) supports it; older clients and some GUI tools do not.'];
        }

        if ($from === 'mysql' && $to === 'mysql' && self::below($fromVersion, '8.4') && !self::below($toVersion ?? '8.4', '8.4')) {
            $items[] = ['level' => 'high', 'raise' => true, 'title' => 'Users on mysql_native_password', 'detail' => 'SELECT user, host, plugin FROM mysql.user; move each to caching_sha2_password (ALTER USER … IDENTIFIED WITH caching_sha2_password BY …) before the upgrade.'];
            $items[] = ['level' => 'medium', 'title' => 'Upgrade path', 'detail' => 'MySQL supports an in-place upgrade from 8.0 to 8.4 LTS; from 5.7, go through 8.0 first.'];
        }

        if ($from === 'pgsql' && $to === 'pgsql') {
            $items[] = ['level' => 'high', 'title' => 'pg_upgrade or dump and restore', 'detail' => 'A major upgrade needs pg_upgrade (fast, same machine) or pg_dump / pg_restore. PostgreSQL 18 enables data checksums by default: pg_upgrade from a cluster without them needs --no-data-checksums on initdb.'];
            if (self::below($fromVersion, '15') && !self::below($toVersion ?? '15', '15')) {
                $items[] = ['level' => 'high', 'raise' => true, 'title' => 'CREATE on the public schema', 'detail' => 'PostgreSQL 15 no longer lets every user create tables in public: grant it to the application user, or make it the owner, or migrations fail.'];
            }
            $items[] = ['level' => 'low', 'title' => 'Statistics', 'detail' => 'Run ANALYZE (vacuumdb --analyze-in-stages) after pg_upgrade, or the first queries plan badly.'];
        }

        if ($to === 'mariadb') {
            $items[] = ['level' => 'medium', 'title' => 'One-way move', 'detail' => 'MariaDB and MySQL have diverged: a MariaDB data directory cannot go back to MySQL in place. Keep the MySQL dump.'];
        }

        if ($to === 'sqlite') {
            $items[] = ['level' => 'medium', 'title' => 'A file for each environment', 'detail' => 'Doctrine adds no dbname_suffix to a file of SQLite: name it by the environment (var/data_%kernel.environment%.db), or the tests empty that of development.'];
        }

        $items[] = ['level' => 'medium', 'title' => 'Every environment', 'detail' => 'Local (Docker, the Symfony CLI), CI service containers, staging, production, and the backups: the same engine and version everywhere.'];
        $items[] = ['level' => 'medium', 'title' => 'PHP extension', 'detail' => 'pdo_pgsql / pdo_mysql on every server, CI image, and Docker image.'];

        return $items;
    }

    /**
     * Whether a version is older than another; an unknown version is not.
     */
    public static function below(?string $version, string $than): bool
    {
        if ($version === null || preg_match('/(\d+(?:\.\d+)?)/', $version, $m) !== 1) {
            return false;
        }

        return version_compare($m[1], $than, '<');
    }
}
