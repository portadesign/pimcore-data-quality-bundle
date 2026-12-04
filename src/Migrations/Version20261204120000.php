<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Migrations;

final class Version20261204120000 extends \Doctrine\Migrations\AbstractMigration
{
    private const TABLE = \Portadesign\DataQualityBundle\Installer::SCORES_TABLE;

    public function getDescription(): string
    {
        return 'Allow scope_type "profile" in the data quality scores table and index scope_id';
    }

    public function up(\Doctrine\DBAL\Schema\Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::TABLE), 'Scores table not installed yet; the installer creates it with the profile scope.');

        $this->addSql('ALTER TABLE `' . self::TABLE . "` MODIFY `scope_type` ENUM('channel', 'category', 'profile') NOT NULL");

        if (! $schema->getTable(self::TABLE)->hasIndex('idx_scope_id')) {
            $this->addSql('ALTER TABLE `' . self::TABLE . '` ADD KEY `idx_scope_id` (`scope_id`)');
        }
    }

    public function down(\Doctrine\DBAL\Schema\Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::TABLE), 'Scores table not installed.');

        if ($schema->getTable(self::TABLE)->hasIndex('idx_scope_id')) {
            $this->addSql('ALTER TABLE `' . self::TABLE . '` DROP KEY `idx_scope_id`');
        }

        $this->addSql('DELETE FROM `' . self::TABLE . "` WHERE scope_type = 'profile'");
        $this->addSql('ALTER TABLE `' . self::TABLE . "` MODIFY `scope_type` ENUM('channel', 'category') NOT NULL");
    }
}
