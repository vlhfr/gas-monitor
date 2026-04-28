<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427133938 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace explorer_api_url with chain_id (Etherscan V2 migration)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__chain AS SELECT id, slug, name, native_token, alchemy_network FROM chain');
        $this->addSql('DROP TABLE chain');
        $this->addSql('CREATE TABLE chain (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, native_token VARCHAR(8) NOT NULL, alchemy_network VARCHAR(64) DEFAULT NULL, chain_id INTEGER NOT NULL)');
        $this->addSql('INSERT INTO chain (id, slug, name, native_token, alchemy_network, chain_id) SELECT id, slug, name, native_token, alchemy_network, 0 FROM __temp__chain');
        $this->addSql('DROP TABLE __temp__chain');
        $this->addSql("UPDATE chain SET chain_id = 1     WHERE slug = 'mainnet'");
        $this->addSql("UPDATE chain SET chain_id = 42161 WHERE slug = 'arbitrum'");
        $this->addSql("UPDATE chain SET chain_id = 8453  WHERE slug = 'base'");
        $this->addSql("UPDATE chain SET chain_id = 10    WHERE slug = 'optimism'");
        $this->addSql("UPDATE chain SET chain_id = 137   WHERE slug = 'polygon'");
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B10218CA989D9B62 ON chain (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__chain AS SELECT id, slug, name, native_token, alchemy_network FROM chain');
        $this->addSql('DROP TABLE chain');
        $this->addSql('CREATE TABLE chain (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, native_token VARCHAR(8) NOT NULL, alchemy_network VARCHAR(64) DEFAULT NULL, explorer_api_url VARCHAR(255) NOT NULL)');
        $this->addSql("INSERT INTO chain (id, slug, name, native_token, alchemy_network, explorer_api_url) SELECT id, slug, name, native_token, alchemy_network, '' FROM __temp__chain");
        $this->addSql('DROP TABLE __temp__chain');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B10218CA989D9B62 ON chain (slug)');
    }
}
