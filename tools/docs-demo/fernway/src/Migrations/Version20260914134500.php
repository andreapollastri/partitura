<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260914134500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the class_type and class_session tables';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('class_type');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('studio_id', 'integer');
        $table->addColumn('name', 'string', ['length' => 255]);
        $table->addColumn('intensity', 'string', ['length' => 255]);
        $table->addColumn('duration_minutes', 'integer');
        $table->addColumn('default_capacity', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('studio', ['studio_id'], ['id'], ['onDelete' => 'CASCADE']);

        $table = $schema->createTable('class_session');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('class_type_id', 'integer');
        $table->addColumn('instructor_id', 'integer');
        $table->addColumn('room', 'string', ['length' => 255]);
        $table->addColumn('starts_at', 'datetime_immutable');
        $table->addColumn('ends_at', 'datetime_immutable');
        $table->addColumn('capacity', 'integer');
        $table->addColumn('cancelled', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['starts_at']);
        $table->addForeignKeyConstraint('class_type', ['class_type_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('instructor', ['instructor_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('class_session');
        $schema->dropTable('class_type');
    }
}
