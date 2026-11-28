<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\Database\QueryLogger;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use InvalidArgumentException;
use Magento\Framework\DB\LoggerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SchemaUtilityTest extends TestCase
{
    private static ?DbContainer $container;

    private ObjectManager $objectManager;
    private DatabaseUtility $databaseUtility;
    private SchemaUtility $schemaUtility;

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
        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(
                DeploymentConfig::new()
                    ->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database
                    )
            )
        );

        $this->databaseUtility = DatabaseUtility::create($this->objectManager);
        $this->schemaUtility = SchemaUtility::create($this->objectManager);
    }

    #[Test]
    public function appliesSchemaFileAndCreatesTableWithoutDroppingExistingTables()
    {
        $this->assertTrue($this->databaseUtility->isTableExists('store'));
        $this->assertFalse($this->databaseUtility->isTableExists('test_essentials_item'));

        $this->schemaUtility->applySchemaFile(__DIR__ . '/fixtures/db_schema.xml');

        $this->assertTrue($this->databaseUtility->isTableExists('test_essentials_item'));
        $this->assertTrue($this->databaseUtility->isTableExists('store'));

        $columns = $this->schemaUtility->tableColumns('test_essentials_item');
        $this->assertArrayHasKey('item_id', $columns);
        $this->assertArrayHasKey('sku', $columns);
        $this->assertArrayHasKey('store_id', $columns);
        $this->assertSame('varchar', $columns['sku']['type']);
        $this->assertEquals(64, $columns['sku']['length']);

        $indexes = $this->schemaUtility->tableIndexes('test_essentials_item');
        $this->assertArrayHasKey('TEST_ESSENTIALS_ITEM_STORE_ID', $indexes);
    }

    #[Test]
    public function appliesModuleSchemaFromRegisteredModule()
    {
        $this->schemaUtility->applyModuleSchema('Magento_Store');

        $this->assertTrue($this->databaseUtility->isTableExists('store'));
        $foreignKeys = $this->schemaUtility->tableForeignKeys('store');
        $this->assertNotEmpty($foreignKeys);
    }

    #[Test]
    public function ignoresEmptySchemaFileList()
    {
        $this->schemaUtility->applySchemaFile();
        $this->assertTrue($this->databaseUtility->isTableExists('store'));
    }

    #[Test]
    public function ignoresSchemaFileWithoutTables()
    {
        $this->schemaUtility->applySchemaFile(__DIR__ . '/fixtures/db_schema_empty.xml');
        $this->assertTrue($this->databaseUtility->isTableExists('store'));
    }

    #[Test]
    public function errorsWhenSchemaFileDoesNotExist()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/^Schema file ".*" does not exist$/');

        $this->schemaUtility->applySchemaFile(__DIR__ . '/fixtures/non_existing_db_schema.xml');
    }

    #[Test]
    public function inspectsTableForeignKeys()
    {
        $foreignKeys = $this->schemaUtility->tableForeignKeys('store');

        $this->assertArrayHasKey('STORE_WEBSITE_ID_STORE_WEBSITE_WEBSITE_ID', $foreignKeys);
        $this->assertSame(
            'store_website',
            $foreignKeys['STORE_WEBSITE_ID_STORE_WEBSITE_WEBSITE_ID']['referenceTable']
        );
    }

    #[Test]
    public function preservesJsonColumnWhenApplyingExistingTableSchema()
    {
        $schemaFile = __DIR__ . '/fixtures/db_schema_json.xml';

        SchemaUtility::create($this->objectManager)->applySchemaFile($schemaFile);

        $logger = QueryLogger::new();

        $connection = self::$container->getConnectionSettings();
        $reloadObjectManager = ObjectManager::new()
            ->withObject(LoggerInterface::class, $logger)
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
            );

        SchemaUtility::create($reloadObjectManager)->applySchemaFile($schemaFile);

        $this->assertNotEmpty($logger->queries());
        $this->assertSame([], $logger->ddlQueries());

        $columns = $this->schemaUtility->tableColumns('test_essentials_json');
        $this->assertArrayHasKey('payload', $columns);
        $this->assertSame('json', $columns['payload']['type']);
    }
}
