<?php

declare(strict_types=1);

namespace Partitura\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\DB2Platform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Partitura\Support\App;

/**
 * The databases of the application, through its own Doctrine. An application
 * without one has none, and says so.
 */
class DatabaseConnections
{
    /** The engine each driver of the DBAL talks to. */
    protected const DRIVERS = [
        'pdo_mysql' => 'mysql',
        'mysqli' => 'mysql',
        'pdo_pgsql' => 'pgsql',
        'pgsql' => 'pgsql',
        'pdo_sqlite' => 'sqlite',
        'sqlite3' => 'sqlite',
        'pdo_sqlsrv' => 'sqlsrv',
        'sqlsrv' => 'sqlsrv',
        'pdo_oci' => 'oracle',
        'oci8' => 'oracle',
        'ibm_db2' => 'db2',
    ];

    /**
     * Doctrine registry of the application: `ManagerRegistry`, or the bare
     * `ConnectionRegistry` when only the DBAL is there.
     */
    protected function registry(): ?object
    {
        $registry = App::runtime()->optional('doctrine');

        return $registry !== null && method_exists($registry, 'getConnectionNames') ? $registry : null;
    }

    public function available(): bool
    {
        return $this->names() !== [];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = $this->registry()?->getConnectionNames();

        return is_array($names) ? array_map('strval', array_keys($names)) : [];
    }

    public function default(): ?string
    {
        $name = $this->registry()?->getDefaultConnectionName();

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function connection(?string $name = null): ?Connection
    {
        if (!in_array($name ?? $this->default(), $this->names(), true)) {
            return null;
        }

        $connection = $this->registry()?->getConnection($name);

        return $connection instanceof Connection ? $connection : null;
    }

    /**
     * The engine: `mysql`, `mariadb`, `pgsql`, `sqlite`, `sqlsrv`, `oracle`.
     * Asking for the platform may open the connection, when the project does
     * not write `serverVersion`: a database that is down throws here.
     */
    public function engine(Connection $connection): string
    {
        $platform = $connection->getDatabasePlatform();

        return match (true) {
            $platform instanceof MariaDBPlatform => 'mariadb',
            $platform instanceof AbstractMySQLPlatform => 'mysql',
            // The case of its letters changed with DBAL 4.
            is_a($platform, SQLitePlatform::class) || str_ends_with(strtolower($platform::class), 'sqliteplatform') => 'sqlite',
            $platform instanceof SQLServerPlatform => 'sqlsrv',
            $platform instanceof OraclePlatform => 'oracle',
            $platform instanceof DB2Platform => 'db2',
            default => 'pgsql',
        };
    }

    /**
     * The engine as the configuration names it, for a database that does not
     * answer; empty when the configuration does not say.
     */
    public function configuredEngine(Connection $connection): string
    {
        $parameters = $this->parameters($connection);
        $engine = self::DRIVERS[is_string($parameters['driver'] ?? null) ? $parameters['driver'] : ''] ?? '';
        $version = $parameters['serverVersion'] ?? '';

        return $engine === 'mysql' && is_string($version) && stripos($version, 'mariadb') !== false ? 'mariadb' : $engine;
    }

    /**
     * What the connection was made with: of the primary, where there are
     * replicas. It holds the password: none of it goes on a page unread.
     *
     * @return array<string, mixed>
     */
    public function parameters(Connection $connection): array
    {
        /** @var array<string, mixed> $parameters */
        $parameters = $connection->getParams();
        $primary = $parameters['primary'] ?? null;

        return is_array($primary) ? $primary + $parameters : $parameters;
    }

    /**
     * The values of a connection a message must not carry: its password and
     * its address, which holds one — and, with `$where`, what says where the
     * database is and who reads it.
     *
     * @return list<string>
     */
    public function secrets(?string $name = null, bool $where = false): array
    {
        try {
            $connection = $this->connection($name);
        } catch (\Throwable) {
            return [];
        }

        if ($connection === null) {
            return [];
        }

        $parameters = $this->parameters($connection);
        $keys = ['password', 'url', ...($where ? ['path', 'dbname', 'host', 'unix_socket', 'user'] : [])];
        $values = [];

        foreach ($keys as $key) {
            $value = $parameters[$key] ?? null;
            $value = is_scalar($value) ? trim((string) $value) : '';

            // A word of two letters is in every other word.
            if (mb_strlen($value) >= 3) {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }
}
