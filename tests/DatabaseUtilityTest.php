<?php

/**
 * Copyright © EcomDev B.V. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use LogicException;
use Magento\Framework\App\ResourceConnection;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Zend_Db_Statement_Exception;

class DatabaseUtilityTest extends TestCase
{
    private static ?DbContainer $container;

    private DatabaseUtility $databaseUtility;
    private ObjectManager $objectManager;

    public static function setUpBeforeClass(): void
    {
        self::$container = DbContainerBuilder::mysql()
            ->withSampleData()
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
        $this->objectManager = IntegrationUtility::setupDatabaseObjects(
            DeploymentConfig::new()
                ->withDatabaseConnection(
                    $connection->host,
                    $connection->user,
                    $connection->password,
                    $connection->database
                )
        );

        $this->databaseUtility = DatabaseUtility::create($this->objectManager);
    }

    #[Test]
    public function checksTableExistence()
    {
        $this->assertTrue(
            $this->databaseUtility->isTableExists('catalog_product_entity')
        );
        $this->assertFalse(
            $this->databaseUtility->isTableExists('non_existing_table')
        );
    }

    #[Test]
    public function readsAllDataFromTable()
    {
        $this->assertEquals(
            [
                [0, 'admin'],
                [1, 'default'],
            ],
            $this->databaseUtility->tableData('store', ['store_id', 'code'])
        );
    }

    #[Test]
    public function readsFilteredDataFromTable()
    {
        $this->assertEquals(
            [
                ['24-WG080', 'bundle', 11],
            ],
            $this->databaseUtility->tableData(
                'catalog_product_entity',
                ['sku', 'type_id', 'attribute_set_id'],
                ['type_id = ?' => 'bundle']
            )
        );
    }


    #[Test]
    public function insertsDataIntoTable()
    {
        $this->databaseUtility->populateTable(
            'catalog_product_entity',
            ['sku', 'type_id', 'attribute_set_id'],
            [
                ['first_sku', 'simple', 11],
                ['second_sku', 'configurable', 11]
            ],
        );

        $this->assertEquals(
            [
                ['first_sku', 'simple', 11],
                ['second_sku', 'configurable', 11]
            ],
            $this->databaseUtility->tableData(
                'catalog_product_entity',
                [ 'sku', 'type_id', 'attribute_set_id'],
                ['sku IN(?)' => ['first_sku', 'second_sku']]
            )
        );
    }

    #[Test]
    public function ignoresEmptyDataWhenPopulatingTable()
    {
        $this->databaseUtility->populateTable('store', ['store_id', 'code'], []);

        $this->assertEquals(
            [
                [0, 'admin'],
                [1, 'default'],
            ],
            $this->databaseUtility->tableData('store', ['store_id', 'code'])
        );
    }

    #[Test]
    public function handlesNullValuesWhenPopulatingAndReadingTable()
    {
        $this->databaseUtility->populateTable(
            'core_config_data',
            ['scope', 'scope_id', 'path', 'value'],
            [
                ['default', 0, 'test/null/value', null],
            ]
        );

        $this->assertSame(
            [
                ['test/null/value', null],
            ],
            $this->databaseUtility->tableData(
                'core_config_data',
                ['path', 'value'],
                ['path = ?' => 'test/null/value']
            )
        );
    }

    #[Test]
    public function ordersTableDataWhenOrderProvided()
    {
        $this->assertSame(
            [
                [1, 'default'],
                [0, 'admin'],
            ],
            $this->databaseUtility->tableData(
                'store',
                ['store_id', 'code'],
                order: ['store_id DESC']
            )
        );
    }

    #[Test]
    public function sharesDatabaseConnectionWithObjectManager()
    {
        $resourceConnection = $this->objectManager->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();
        $connection->beginTransaction();

        $connection->insert(
            $resourceConnection->getTableName('catalog_product_entity'),
            [
                'sku' => 'uncommitted_sku',
                'type_id' => 'simple',
                'attribute_set_id' => 11,
            ]
        );

        $this->assertEquals(
            [['uncommitted_sku', 'simple', 11]],
            $this->databaseUtility->tableData(
                'catalog_product_entity',
                ['sku', 'type_id', 'attribute_set_id'],
                ['sku = ?' => 'uncommitted_sku']
            )
        );
    }

    #[Test]
    public function restoresStringifyAttributeAfterReadingTableData()
    {
        $connection = $this->dbConnection();

        $this->databaseUtility->tableData('store', ['store_id', 'code']);

        $this->assertTrue((bool)$connection->getAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES));
    }

    #[Test]
    public function restoresStringifyAttributeWhenTableDataQueryFails()
    {
        $connection = $this->dbConnection();

        try {
            $this->databaseUtility->tableData('non_existing_table', ['id']);
            $this->fail('Expected query against non-existing table to throw an exception');
        } catch (Zend_Db_Statement_Exception) {
            // Expected exception
        }

        $this->assertTrue((bool)$connection->getAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES));
    }

    #[Test]
    public function preservesDisabledStringifyAttributeWhenAlreadyDisabled()
    {
        $connection = $this->dbConnection();
        $connection->setAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES, false);

        $this->databaseUtility->tableData('store', ['store_id', 'code']);

        $this->assertFalse((bool)$connection->getAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES));
    }

    #[Test]
    public function rollsBackChangesAfterInTransactionCallback()
    {
        $result = $this->databaseUtility->inTransaction(function (DatabaseUtility $database): string {
            $database->populateTable(
                'catalog_product_entity',
                ['sku', 'type_id', 'attribute_set_id'],
                [['tx_rollback_sku', 'simple', 11]]
            );

            $this->assertCount(
                1,
                $database->tableData(
                    'catalog_product_entity',
                    ['sku'],
                    ['sku = ?' => 'tx_rollback_sku']
                )
            );

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame(
            [],
            $this->databaseUtility->tableData(
                'catalog_product_entity',
                ['sku'],
                ['sku = ?' => 'tx_rollback_sku']
            )
        );
    }

    #[Test]
    public function rollsBackTransactionWhenCallbackThrows()
    {
        try {
            $this->databaseUtility->inTransaction(function (DatabaseUtility $database): void {
                $database->populateTable(
                    'catalog_product_entity',
                    ['sku', 'type_id', 'attribute_set_id'],
                    [['tx_exception_sku', 'simple', 11]]
                );

                throw new RuntimeException('error');
            });

            $this->fail('Expected RuntimeException to be rethrown');
        } catch (RuntimeException) {
        }

        $this->assertSame(
            [],
            $this->databaseUtility->tableData(
                'catalog_product_entity',
                ['sku'],
                ['sku = ?' => 'tx_exception_sku']
            )
        );
    }

    #[Test]
    public function errorsWhenTransactionIsImplicitlyCommittedByDdl()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('Transaction was implicitly committed before rollback');

        $this->databaseUtility->inTransaction(function (): void {
            $this->dbConnection()->exec('TRUNCATE TABLE catalog_product_index_price_tmp');
        });
    }

    #[Test]
    public function disablesAndRestoresForeignKeyChecks()
    {
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $this->assertSame('1', $connection->fetchOne('SELECT @@FOREIGN_KEY_CHECKS'));

        $result = $this->databaseUtility->withoutForeignKeyChecks(function () use ($connection): string {
            $this->assertSame('0', $connection->fetchOne('SELECT @@FOREIGN_KEY_CHECKS'));
            return 'ok';
        });

        $this->assertSame('ok', $result);
        $this->assertSame('1', $connection->fetchOne('SELECT @@FOREIGN_KEY_CHECKS'));
    }

    #[Test]
    public function deletesMatchingRowsAndTruncatesTable()
    {
        $this->databaseUtility->populateTable(
            'catalog_product_index_price_tmp',
            ['entity_id', 'customer_group_id', 'website_id', 'tax_class_id', 'price', 'final_price'],
            [
                [1, 0, 1, 2, 10.0, 10.0],
                [2, 0, 1, 2, 20.0, 20.0],
            ]
        );

        $deleted = $this->databaseUtility->deleteRows(
            'catalog_product_index_price_tmp',
            ['entity_id = ?' => 1]
        );

        $this->assertSame(1, $deleted);
        $this->assertEquals(
            [[2]],
            $this->databaseUtility->tableData('catalog_product_index_price_tmp', ['entity_id'])
        );

        $this->databaseUtility->truncateTable('catalog_product_index_price_tmp');

        $this->assertSame(
            [],
            $this->databaseUtility->tableData('catalog_product_index_price_tmp', ['entity_id'])
        );
    }

    #[Test]
    public function countsRowsAndChecksRowExistence()
    {
        $this->assertSame(2, $this->databaseUtility->countRows('store'));
        $this->assertSame(1, $this->databaseUtility->countRows('store', ['code = ?' => 'admin']));
        $this->assertTrue($this->databaseUtility->rowExists('store', ['code = ?' => 'default']));
        $this->assertFalse($this->databaseUtility->rowExists('store', ['code = ?' => 'missing']));
    }

    #[Test]
    public function supportsIsNullConditionsAcrossQueryAndDeleteHelpers()
    {
        $this->databaseUtility->inTransaction(function (DatabaseUtility $database): void {
            $database->populateTable(
                'core_config_data',
                ['scope', 'scope_id', 'path', 'value'],
                [
                    ['default', 0, 'test/is_null/one', null],
                    ['default', 0, 'test/is_null/two', 'non_null'],
                ]
            );

            $this->assertSame(
                [['test/is_null/one']],
                $database->tableData(
                    'core_config_data',
                    ['path'],
                    ['path LIKE ?' => 'test/is_null/%', 'value IS NULL' => null]
                )
            );

            $this->assertSame(
                1,
                $database->countRows('core_config_data', ['path LIKE ?' => 'test/is_null/%', 'value IS NULL'])
            );
            $this->assertTrue(
                $database->rowExists('core_config_data', ['path LIKE ?' => 'test/is_null/%', 'value IS NULL'])
            );

            $deleted = $database->deleteRows(
                'core_config_data',
                ['path LIKE ?' => 'test/is_null/%', 'value IS NULL']
            );
            $this->assertSame(1, $deleted);
            $this->assertFalse(
                $database->rowExists('core_config_data', ['path LIKE ?' => 'test/is_null/%', 'value IS NULL'])
            );
        });
    }

    #[Test]
    public function capturesSnapshotAndComputesDiff()
    {
        $this->databaseUtility->inTransaction(function (DatabaseUtility $database): void {
            $database->populateTable(
                'core_config_data',
                ['scope', 'scope_id', 'path', 'value'],
                [
                    ['default', 0, 'test/snap/a', '1'],
                    ['default', 0, 'test/snap/b', '2'],
                ]
            );

            $before = $database->snapshot(
                'core_config_data',
                ['path', 'value'],
                ['path LIKE ?' => 'test/snap/%'],
                order: ['path ASC']
            );

            $database->deleteRows('core_config_data', ['path = ?' => 'test/snap/a']);
            $database->populateTable(
                'core_config_data',
                ['scope', 'scope_id', 'path', 'value'],
                [['default', 0, 'test/snap/c', '3']]
            );

            $after = $database->snapshot(
                'core_config_data',
                ['path', 'value'],
                ['path LIKE ?' => 'test/snap/%'],
                order: ['path ASC']
            );

            $diff = $before->diff($after);

            $this->assertFalse($diff->isEmpty());
            $this->assertSame([['test/snap/c', '3']], $diff->added());
            $this->assertSame([['test/snap/a', '1']], $diff->removed());
        });
    }

    #[Test]
    public function capturesDiffAroundScopedCallback()
    {
        $this->databaseUtility->inTransaction(function (DatabaseUtility $database): void {
            $database->populateTable(
                'core_config_data',
                ['scope', 'scope_id', 'path', 'value'],
                [['default', 0, 'test/capture/a', '1']]
            );

            $diff = $database->captureDiff(
                'core_config_data',
                ['path', 'value'],
                static function (DatabaseUtility $database): void {
                    $database->populateTable(
                        'core_config_data',
                        ['scope', 'scope_id', 'path', 'value'],
                        [['default', 0, 'test/capture/b', '2']]
                    );
                },
                ['path LIKE ?' => 'test/capture/%'],
                order: ['path ASC']
            );

            $this->assertSame([['test/capture/b', '2']], $diff->added());
            $this->assertSame([], $diff->removed());
        });
    }

    #[Test]
    public function explainsSelectQuery()
    {
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $select = $connection->select()
            ->from('catalog_product_entity', ['entity_id'])
            ->where('entity_id = ?', 1);

        $plan = $this->databaseUtility->explain($select);

        $this->assertTrue($plan->usesIndex('catalog_product_entity', 'PRIMARY'));
    }

    #[Test]
    public function explainsRawSqlQuery()
    {
        $plan = $this->databaseUtility->explain('SELECT * FROM store');

        $this->assertTrue($plan->hasFullTableScan());
    }

    private function dbConnection(): PDO
    {
        return $this->objectManager
            ->get(ResourceConnection::class)
            ->getConnection()
            ->getConnection();
    }
}
