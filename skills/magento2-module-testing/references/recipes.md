# Magento 2 Module Testing Recipes

Copy-pasteable PHPUnit 13 templates using `ecomdev/magento2-test-essentials` and `ecomdev/testcontainers-magento-data`.

## 1. Unit Test with `StoreManager`, `ScopeConfig`, and Constructorless Models

```php
<?php

declare(strict_types=1);

namespace Vendor\Module\Test\Unit;

use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ScopeConfig;
use EcomDev\Magento2TestEssentials\Store\Store;
use EcomDev\Magento2TestEssentials\Store\StoreManager;
use EcomDev\Magento2TestEssentials\Store\Website;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vendor\Module\Model\ProductTagService;

final class ProductTagServiceTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $storeManager = StoreManager::new()
            ->withWebsite(Website::new(1, 'base'))
            ->withStore(Store::new(1, 'en_us')->withWebsite(1, 1))
            ->withStore(Store::new(2, 'nl_nl')->withWebsite(1, 1));
        $storeManager->setCurrentStore('nl_nl');

        $this->objectManager = ObjectManager::new()
            ->withObject(StoreManagerInterface::class, $storeManager)
            ->withFactory(
                ScopeConfigInterface::class,
                static fn (ObjectManager $objectManager): ScopeConfig => ScopeConfig::new()
                    ->withStoreManager($objectManager->get(StoreManagerInterface::class))
                    ->withDefaultValue('vendor_module/general/prefix', 'default')
                    ->withStoreValue('nl_nl', 'vendor_module/general/prefix', 'nl')
            );
    }

    #[Test]
    public function appliesStorePrefixToProduct(): void
    {
        $service = $this->objectManager->create(ProductTagService::class);
        $product = $this->objectManager->get(Product::class);
        $product->setData('sku', 'ABC-123');

        $this->assertSame('nl:ABC-123', $service->formatTag($product));
    }
}
```

## 2. Database Integration Test (`DbContainerBuilder`, `DatabaseUtility`, `captureDiff`, `explain`, `QueryLogger`)

```php
<?php

declare(strict_types=1);

namespace Vendor\Module\Test\Integration;

use EcomDev\Magento2TestEssentials\Database\QueryLogger;
use EcomDev\Magento2TestEssentials\Database\TableDiff;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\SchemaUtility;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\LoggerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vendor\Module\Model\CatalogQueryService;

final class CatalogQueryServiceTest extends TestCase
{
    private static ?DbContainer $container;

    private ObjectManager $objectManager;
    private DatabaseUtility $database;
    private QueryLogger $queryLogger;

    public static function setUpBeforeClass(): void
    {
        self::$container = DbContainerBuilder::mysql()
            ->withMagentoVersion('2.4.9')
            ->build();

        // If your module defines custom tables/columns in etc/db_schema.xml,
        // apply them once here so every test in this class sees the full schema:
        $connection = self::$container->getConnectionSettings();
        $setupObjectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(
                DeploymentConfig::new()->withDatabaseConnection(
                    $connection->host,
                    $connection->user,
                    $connection->password,
                    $connection->database
                )
            )
        );
        SchemaUtility::create($setupObjectManager)->applySchemaFile(
            __DIR__ . '/../../etc/db_schema.xml'
        );
        // Or for registered modules (including dependencies):
        // SchemaUtility::create($setupObjectManager)->applyModuleSchema('Vendor_Base', 'Vendor_Module');
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $connection = self::$container->getConnectionSettings();
        $this->queryLogger = QueryLogger::new();

        // Register spies BEFORE DatabaseConfiguration so withDefaultObject() keeps them
        $this->objectManager = ObjectManager::new()
            ->withObject(LoggerInterface::class, $this->queryLogger)
            ->withConfiguration(
                DatabaseConfiguration::new(
                    DeploymentConfig::new()->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database
                    )
                )
            );

        $this->database = DatabaseUtility::create($this->objectManager);
    }

    #[Test]
    public function recordsOnlyExpectedConfigChanges(): void
    {
        $service = $this->objectManager->create(CatalogQueryService::class);

        $diff = $this->database->inTransaction(
            fn (): TableDiff => $this->database->captureDiff(
                'core_config_data',
                ['scope', 'scope_id', 'path', 'value'],
                static fn () => $service->saveFlag('1'),
                conditions: ['path = ?' => 'vendor_module/general/flag'],
                order: ['scope ASC', 'scope_id ASC']
            )
        );

        $this->assertEquals(
            new TableDiff(added: [['default', 0, 'vendor_module/general/flag', '1']], removed: []),
            $diff
        );
    }

    #[Test]
    public function usesIndexWithoutFullTableScan(): void
    {
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $select = $connection->select()
            ->from('store')
            ->where('code = ?', 'default');

        $plan = $this->database->explain($select);

        $this->assertFalse($plan->hasFullTableScan());
        $this->assertTrue($plan->usesIndex('store', 'STORE_CODE'));
    }
}
```

## 3. ResourceModel, Collection & Event Spy (`ResourceModelConfiguration`)

```php
use EcomDev\Magento2TestEssentials\Event\EventManager;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager\ResourceModelConfiguration;
use Magento\Framework\Event\ManagerInterface;

$eventManager = EventManager::new();

$objectManager = ObjectManager::new()
    ->withObject(ManagerInterface::class, $eventManager)
    ->withConfiguration(
        DatabaseConfiguration::new($deploymentConfig),
        ResourceModelConfiguration::new()
    );

$resourceModel = $objectManager->create(MyEntityResourceModel::class);
$collection = $objectManager->create(MyEntityCollection::class);

$resourceModel->save($entity);

$this->assertTrue($eventManager->hasDispatched('my_entity_save_after'));
```

## 4. Declarative Schema (`db_schema.xml`) Test (`SchemaUtility` + `QueryLogger`)

```php
use EcomDev\Magento2TestEssentials\Database\QueryLogger;
use EcomDev\Magento2TestEssentials\SchemaUtility;

$schemaUtility = SchemaUtility::create($this->objectManager);
$schemaUtility->applyModuleSchema('Vendor_Module');

$columns = $schemaUtility->tableColumns('vendor_custom_table');
$indexes = $schemaUtility->tableIndexes('vendor_custom_table');
$foreignKeys = $schemaUtility->tableForeignKeys('vendor_custom_table');

$this->assertArrayHasKey('entity_id', $columns);
$this->assertArrayHasKey('VENDOR_CUSTOM_TABLE_CODE', $indexes);
$this->assertArrayHasKey('VENDOR_CUSTOM_TABLE_STORE_ID_STORE_STORE_ID', $foreignKeys);

// Verify idempotency: second apply emits zero DDL queries
$this->queryLogger->reset();
$schemaUtility->applyModuleSchema('Vendor_Module');
$this->assertSame([], $this->queryLogger->ddlQueries());
```

## 5. Data/Schema Patch Test (`PatchUtility`) & Live DB Hydration (`ScopeConfig::fromDatabase()`)

```php
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager\PatchConfiguration;
use EcomDev\Magento2TestEssentials\PatchUtility;
use EcomDev\Magento2TestEssentials\ScopeConfig;
use Magento\Store\Model\ScopeInterface;

$configuredObjectManager = $this->objectManager->withConfiguration(PatchConfiguration::new());
$patchUtility = PatchUtility::create($configuredObjectManager);
$database = DatabaseUtility::create($configuredObjectManager);

$patch = $configuredObjectManager->create(AddDefaultSettingsPatch::class);

$patchUtility->apply($patch);
$this->assertTrue($database->rowExists('core_config_data', ['path = ?' => 'vendor_module/general/enabled']));

// Hydrate ScopeConfig from the live DB after patch execution, with optional in-memory overrides
$scopeConfig = ScopeConfig::fromDatabase($configuredObjectManager)
    ->withStoreValue('default', 'vendor_module/general/mode', 'strict');

$this->assertSame('1', $scopeConfig->getValue('vendor_module/general/enabled', ScopeInterface::SCOPE_STORE, 'default'));

$patchUtility->revert($patch);
$this->assertFalse($database->rowExists('core_config_data', ['path = ?' => 'vendor_module/general/enabled']));
```
