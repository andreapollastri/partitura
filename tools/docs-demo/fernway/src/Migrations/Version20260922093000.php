<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260922093000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the membership_plan and membership tables';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('membership_plan');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('studio_id', 'integer');
        $table->addColumn('name', 'string', ['length' => 255]);
        $table->addColumn('kind', 'string', ['length' => 255]);
        $table->addColumn('credits', 'integer', ['notnull' => false]);
        $table->addColumn('valid_days', 'integer');
        $table->addColumn('price_pence', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('studio', ['studio_id'], ['id'], ['onDelete' => 'CASCADE']);

        $table = $schema->createTable('membership');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('plan_id', 'integer');
        $table->addColumn('user_id', 'integer');
        $table->addColumn('credits_left', 'integer', ['notnull' => false]);
        $table->addColumn('starts_on', 'date_immutable');
        $table->addColumn('ends_on', 'date_immutable');
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('membership_plan', ['plan_id'], ['id']);
        $table->addForeignKeyConstraint('"user"', ['user_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('membership');
        $schema->dropTable('membership_plan');
    }
}
