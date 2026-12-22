<?php

declare(strict_types=1);

use Partitura\Service\Upgrade\DatabaseScanner;
use Partitura\Tests\Support\ScratchProject;

/**
 * What the scanner finds in the scratch project: the lines of each rule,
 * as file and line, by the name of the rule.
 *
 * @return array<string, list<string>>
 */
function databaseFindings(string $from, ?string $fromVersion, string $to, ?string $toVersion): array
{
    $scan = (new DatabaseScanner())->scan(project_path(), $from, $fromVersion, $to, $toVersion);

    return array_map(
        static fn (array $finding): array => array_map(static fn (array $place): string => $place['file'].':'.$place['line'], $finding['occurrences']),
        array_column($scan['findings'], null, 'id')
    );
}

beforeEach(function (): void {
    ScratchProject::write('src/Repository/OrderRepository.php', <<<'CODE'
        <?php

        namespace App\Repository;

        final class OrderRepository
        {
            /** IFNULL(total, 0) in a comment is not a query. */
            public function totals(\Doctrine\DBAL\Connection $connection): array
            {
                return $connection->fetchAllAssociative(<<<'SQL'
                    SELECT IFNULL(total, 0), GROUP_CONCAT(name)
                    FROM `orders`
                    SQL);
            }

            public function next(\Doctrine\DBAL\Connection $connection): mixed
            {
                return $connection->fetchOne("SELECT nextval('orders_id_seq')");
            }
        }
        CODE);
    ScratchProject::write('src/Service/Label.php', "<?php\n\nfinal class Label\n{\n    public string \$text = 'Use IFNULL or `backticks` as you like';\n}\n");
    ScratchProject::write('migrations/Version20260101000000.php', "<?php\n\nnamespace DoctrineMigrations;\n\nfinal class Version20260101000000 extends \\Doctrine\\Migrations\\AbstractMigration\n{\n    public function up(\\Doctrine\\DBAL\\Schema\\Schema \$schema): void\n    {\n        \$this->addSql('CREATE TABLE `orders` (id INT AUTO_INCREMENT NOT NULL) ENGINE = InnoDB');\n    }\n}\n");
});

it('finds the SQL of one engine in the queries, not in a comment or a sentence', function (): void {
    $findings = databaseFindings('mysql', '8.0', 'pgsql', '17');

    expect($findings)->toHaveKeys(['mysql-functions', 'mysql-backticks', 'migrations-sql'])
        ->and($findings['mysql-functions'])->each->toStartWith('src/Repository/OrderRepository.php:')
        // The migrations are told once, as a whole.
        ->and(implode(' ', $findings['mysql-backticks']))->not->toContain('migrations/')->not->toContain('Label.php')
        ->and($findings['migrations-sql'])->each->toStartWith('migrations/');
});

it('finds the sequences of PostgreSQL on the way to MySQL', function (): void {
    ScratchProject::write('src/Entity/Order.php', "<?php\n\nnamespace App\\Entity;\n\nuse Doctrine\\ORM\\Mapping as ORM;\n\n#[ORM\\Entity]\nclass Order\n{\n    #[ORM\\Id, ORM\\Column, ORM\\GeneratedValue(strategy: 'SEQUENCE')]\n    private ?int \$id = null;\n}\n");

    $findings = databaseFindings('pgsql', '16', 'mysql', '8.4');

    expect($findings['pgsql-functions'])->toBe(['src/Repository/OrderRepository.php:18'])
        ->and($findings['pgsql-sequences'])->toBe(['src/Entity/Order.php:10']);
});

it('never repeats the password of an address it quotes', function (): void {
    ScratchProject::write('config/packages/doctrine.yaml', "doctrine:\n    dbal:\n        url: 'mysql://shop:hunter2-do-not-show@db:3306/shop?serverVersion=8.0&charset=utf8mb4'\n");

    $scan = (new DatabaseScanner())->scan(project_path(), 'mysql', '8.0', 'pgsql', '17');

    expect((string) json_encode($scan, JSON_UNESCAPED_SLASHES))->toContain('config/packages/doctrine.yaml')->not->toContain('hunter2-do-not-show');
});
