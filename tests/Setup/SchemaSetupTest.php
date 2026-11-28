<?php

/**
 * Copyright © EcomDev B.V. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Setup;

use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager\PatchConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SchemaSetupTest extends TestCase
{
    private static ?DbContainer $container;

    private SchemaSetupInterface $setup;

    public static function setUpBeforeClass(): void
    {
        self::$container = DbContainerBuilder::mysql()
            ->withMagentoVersion('2.4.9')
            ->build();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $connection = self::$container->getConnectionSettings();
        $objectManager = ObjectManager::new()
            ->withConfiguration(
                DatabaseConfiguration::new(
                    DeploymentConfig::new()
                        ->withDatabaseConnection(
                            $connection->host,
                            $connection->user,
                            $connection->password,
                            $connection->database
                        )
                )
            )
            ->withConfiguration(PatchConfiguration::new());

        $this->setup = $objectManager->get(SchemaSetupInterface::class);
    }

    #[Test]
    public function mapsCustomTableName(): void
    {
        $this->setup->setTable('custom_store_alias', 'store');

        $this->assertSame('store', $this->setup->getTable('custom_store_alias'));
    }

    #[Test]
    public function resolvesTablePlaceholder(): void
    {
        $this->assertSame('store', $this->setup->getTablePlaceholder('store'));
    }

    #[Test]
    public function checksWhetherTableExists(): void
    {
        $this->assertTrue($this->setup->tableExists('store'));
        $this->assertFalse($this->setup->tableExists('non_existent_table'));
    }

    #[Test]
    public function executesRawSqlQuery(): void
    {
        $this->setup->run(
            'CREATE TABLE IF NOT EXISTS test_schema_setup_run (entity_id INT UNSIGNED NOT NULL PRIMARY KEY)'
        );

        $this->assertTrue($this->setup->tableExists('test_schema_setup_run'));
    }

    #[Test]
    public function togglesForeignKeyChecksOnStartAndEndSetup(): void
    {
        $this->setup->startSetup();
        $duringSetup = (int)$this->setup->getConnection()->fetchOne('SELECT @@FOREIGN_KEY_CHECKS');

        $this->setup->endSetup();
        $afterSetup = (int)$this->setup->getConnection()->fetchOne('SELECT @@FOREIGN_KEY_CHECKS');

        $this->assertSame([0, 1], [$duringSetup, $afterSetup]);
    }

    #[Test]
    public function generatesIndexName(): void
    {
        $this->assertSame(
            'STORE_CODE',
            $this->setup->getIdxName('store', ['code'], AdapterInterface::INDEX_TYPE_UNIQUE)
        );
    }

    #[Test]
    public function generatesIndexNameWithDefaultTypeWhenEmptyStringProvided(): void
    {
        $this->assertSame(
            'STORE_CODE',
            $this->setup->getIdxName('store', ['code'], '')
        );
    }

    #[Test]
    public function generatesForeignKeyName(): void
    {
        $this->assertSame(
            'STORE_WEBSITE_ID_STORE_WEBSITE_WEBSITE_ID',
            $this->setup->getFkName('store', 'website_id', 'store_website', 'website_id')
        );
    }
}
