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
use LogicException;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ModuleDataSetupTest extends TestCase
{
    private static ?DbContainer $container;

    private ObjectManager $objectManager;
    private ModuleDataSetupInterface $setup;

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
        $this->objectManager = ObjectManager::new()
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

        $this->setup = $this->objectManager->get(ModuleDataSetupInterface::class);
    }

    #[Test]
    public function fetchesFullRowFromTable(): void
    {
        $row = $this->setup->getTableRow('store', 'code', 'admin');

        $this->assertEquals(
            [
                'store_id' => 0,
                'code' => 'admin',
                'website_id' => 0,
                'group_id' => 0,
                'name' => 'Admin',
                'sort_order' => 0,
                'is_active' => 1,
            ],
            $row
        );
    }

    #[Test]
    public function fetchesSingleFieldWithParentCondition(): void
    {
        $this->assertSame(
            'Default Store View',
            $this->setup->getTableRow('store', 'code', 'default', 'name', 'website_id', 1)
        );
    }

    #[Test]
    public function updatesTableRowByFieldAndValue(): void
    {
        $this->setup->getConnection()->insertMultiple('core_config_data', [
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'test/setup/single', 'value' => 'initial'],
        ]);

        $this->setup->updateTableRow('core_config_data', 'path', 'test/setup/single', 'value', 'updated');

        $this->assertSame(
            'updated',
            $this->setup->getTableRow('core_config_data', 'path', 'test/setup/single', 'value')
        );
    }

    #[Test]
    public function updatesTableRowByArrayWithParentCondition(): void
    {
        $this->setup->getConnection()->insertMultiple('core_config_data', [
            ['scope' => 'stores', 'scope_id' => 1, 'path' => 'test/setup/scoped', 'value' => 'store_one'],
            ['scope' => 'stores', 'scope_id' => 2, 'path' => 'test/setup/scoped', 'value' => 'store_two'],
        ]);

        $this->setup->updateTableRow(
            'core_config_data',
            'path',
            'test/setup/scoped',
            ['value' => 'updated_one'],
            null,
            'scope_id',
            1
        );

        $this->assertSame(
            ['updated_one', 'store_two'],
            [
                $this->setup->getTableRow('core_config_data', 'path', 'test/setup/scoped', 'value', 'scope_id', 1),
                $this->setup->getTableRow('core_config_data', 'path', 'test/setup/scoped', 'value', 'scope_id', 2),
            ]
        );
    }

    #[Test]
    public function deletesTableRowWithParentCondition(): void
    {
        $this->setup->getConnection()->insertMultiple('core_config_data', [
            ['scope' => 'stores', 'scope_id' => 1, 'path' => 'test/setup/delete', 'value' => 'delete_me'],
            ['scope' => 'stores', 'scope_id' => 2, 'path' => 'test/setup/delete', 'value' => 'keep_me'],
        ]);

        $this->setup->deleteTableRow('core_config_data', 'path', 'test/setup/delete', 'scope_id', 1);

        $this->assertSame(
            [false, 'keep_me'],
            [
                $this->setup->getTableRow('core_config_data', 'path', 'test/setup/delete', 'value', 'scope_id', 1),
                $this->setup->getTableRow('core_config_data', 'path', 'test/setup/delete', 'value', 'scope_id', 2),
            ]
        );
    }

    #[Test]
    public function returnsConfiguredEventManager(): void
    {
        $this->assertSame(
            $this->objectManager->get(ManagerInterface::class),
            $this->setup->getEventManager()
        );
    }

    #[Test]
    public function throwsLogicExceptionWhenAccessingFilesystem(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('Filesystem is not configured in fake ModuleDataSetup');

        $this->setup->getFilesystem();
    }

    #[Test]
    public function throwsLogicExceptionWhenCreatingMigrationSetup(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('MigrationSetup is not configured in fake ModuleDataSetup');

        $this->setup->createMigrationSetup();
    }

    #[Test]
    public function throwsLogicExceptionWhenAccessingSetupCache(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('SetupCache is not configured in fake ModuleDataSetup');

        $this->setup->getSetupCache();
    }
}
