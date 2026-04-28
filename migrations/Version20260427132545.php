<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260427132545 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE chain (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, native_token VARCHAR(8) NOT NULL, explorer_api_url VARCHAR(255) NOT NULL, alchemy_network VARCHAR(64) DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B10218CA989D9B62 ON chain (slug)');
        $this->addSql('CREATE TABLE gas_transaction (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, tx_hash VARCHAR(66) NOT NULL, block_number INTEGER NOT NULL, block_timestamp DATETIME DEFAULT NULL, gas_used INTEGER NOT NULL, gas_price_wei VARCHAR(40) NOT NULL, gas_cost_native DOUBLE PRECISION NOT NULL, native_price_usd DOUBLE PRECISION DEFAULT NULL, gas_cost_usd DOUBLE PRECISION DEFAULT NULL, chain_id INTEGER NOT NULL, CONSTRAINT FK_4F5F464B966C2F62 FOREIGN KEY (chain_id) REFERENCES chain (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_4F5F464B966C2F62 ON gas_transaction (chain_id)');
        $this->addSql('CREATE INDEX IDX_4F5F464B966C2F629539662B ON gas_transaction (chain_id, block_timestamp)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_4F5F464B966C2F6228854154 ON gas_transaction (chain_id, tx_hash)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE chain');
        $this->addSql('DROP TABLE gas_transaction');
    }
}
