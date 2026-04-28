<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260428000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add wallet_address to gas_transaction for multi-address support';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE gas_transaction ADD COLUMN wallet_address VARCHAR(42) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__gas_transaction AS SELECT id, chain_id, tx_hash, block_number, block_timestamp, gas_used, gas_price_wei, gas_cost_native, native_price_usd, gas_cost_usd FROM gas_transaction');
        $this->addSql('DROP TABLE gas_transaction');
        $this->addSql('CREATE TABLE gas_transaction (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, chain_id INTEGER NOT NULL, tx_hash VARCHAR(66) NOT NULL, block_number INTEGER NOT NULL, block_timestamp DATETIME DEFAULT NULL, gas_used INTEGER NOT NULL, gas_price_wei VARCHAR(40) NOT NULL, gas_cost_native DOUBLE PRECISION NOT NULL, native_price_usd DOUBLE PRECISION DEFAULT NULL, gas_cost_usd DOUBLE PRECISION DEFAULT NULL)');
        $this->addSql('INSERT INTO gas_transaction SELECT id, chain_id, tx_hash, block_number, block_timestamp, gas_used, gas_price_wei, gas_cost_native, native_price_usd, gas_cost_usd FROM __temp__gas_transaction');
        $this->addSql('DROP TABLE __temp__gas_transaction');
    }
}
