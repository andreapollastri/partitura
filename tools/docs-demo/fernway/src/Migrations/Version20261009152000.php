<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261009152000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the check_in table';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('check_in');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('booking_id', 'integer');
        $table->addColumn('checked_in_by_id', 'integer', ['notnull' => false]);
        $table->addColumn('method', 'string', ['length' => 255, 'default' => 'front_desk']); // front_desk | qr
        $table->addColumn('checked_in_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('booking', ['booking_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('"user"', ['checked_in_by_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('check_in');
    }
}
