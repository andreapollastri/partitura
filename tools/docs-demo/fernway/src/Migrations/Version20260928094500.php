<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260928094500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the waitlist_entry table';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('waitlist_entry');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('class_session_id', 'integer');
        $table->addColumn('user_id', 'integer');
        $table->addColumn('position', 'integer');
        $table->addColumn('promoted_at', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['class_session_id', 'user_id']);
        $table->addForeignKeyConstraint('class_session', ['class_session_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('"user"', ['user_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('waitlist_entry');
    }
}
