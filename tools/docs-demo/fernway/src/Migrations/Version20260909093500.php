<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260909093500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the studio and instructor tables';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('studio');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('owner_id', 'integer');
        $table->addColumn('name', 'string', ['length' => 255]);
        $table->addColumn('slug', 'string', ['length' => 255]);
        $table->addColumn('city', 'string', ['length' => 255]);
        $table->addColumn('timezone', 'string', ['length' => 255]);
        $table->addColumn('late_cancel_minutes', 'integer');
        $table->addColumn('brand_color', 'string', ['length' => 7]);
        $table->addColumn('created_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['slug']);
        $table->addForeignKeyConstraint('"user"', ['owner_id'], ['id']);

        $table = $schema->createTable('instructor');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('studio_id', 'integer');
        $table->addColumn('user_id', 'integer');
        $table->addColumn('display_name', 'string', ['length' => 255]);
        $table->addColumn('role', 'string', ['length' => 255]);
        $table->addColumn('bio', 'text', ['notnull' => false]);
        $table->addColumn('invited_at', 'datetime_immutable');
        $table->addColumn('accepted_at', 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('studio', ['studio_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('"user"', ['user_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('instructor');
        $schema->dropTable('studio');
    }
}
