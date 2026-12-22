<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260930093000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the payment table';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('payment');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('membership_id', 'integer');
        $table->addColumn('provider', 'string', ['length' => 255]);
        $table->addColumn('provider_reference', 'string', ['length' => 255]);
        $table->addColumn('amount_pence', 'integer');
        $table->addColumn('currency', 'string', ['length' => 3]);
        $table->addColumn('status', 'string', ['length' => 255]);
        $table->addColumn('paid_at', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['provider_reference']);
        $table->addForeignKeyConstraint('membership', ['membership_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('payment');
    }
}
