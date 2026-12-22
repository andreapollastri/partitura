<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261008094000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the late-cancel fields to booking';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('booking');
        $table->addColumn('late_cancelled', 'boolean', ['default' => false]);
        $table->addColumn('credit_forfeited', 'boolean', ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('booking');
        $table->dropColumn('late_cancelled');
        $table->dropColumn('credit_forfeited');
    }
}
