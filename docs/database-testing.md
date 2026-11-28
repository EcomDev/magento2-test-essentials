# Database Testing, Snapshots, Query Logging & EXPLAIN

Combine `DatabaseConfiguration` and `DatabaseUtility` with [ecomdev/testcontainers-magento-data](https://github.com/EcomDev/testcontainer-magento-data-php) to run real MySQL integration tests in seconds — no PHPUnit mocks required.

## Bootstrapping a Testcontainer

```php
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use PHPUnit\Framework\TestCase;

class MyRepositoryTest extends TestCase
{
    private static ?DbContainer $container;

    private ObjectManager $objectManager;
    private DatabaseUtility $database;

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
}
```

## `DatabaseUtility`

Create it via `DatabaseUtility::create($objectManager)`. Every method accepts an optional `$connectionName` defaulting to `ResourceConnection::DEFAULT_CONNECTION`.

### Table Inspection, Seeding & Assertions

| Method | Description |
| --- | --- |
| `isTableExists(string $tableName, string $connectionName = 'default'): bool` | Checks whether a table exists (automatically applying any configured table prefix). |
| `populateTable(string $tableName, array $columns, array $data, string $connectionName = 'default'): void` | Bulk-inserts positional rows using `insertArray()`. No-ops cleanly if `$data` is empty. |
| `tableData(string $tableName, array $columns, array $conditions = [], string $connectionName = 'default', array $order = []): array` | Reads positional rows with **native PHP scalar types preserved** (temporarily disables `PDO\Mysql::ATTR_STRINGIFY_FETCHES` and restores it in `finally`). Supports both `['col = ?' => $val]` and list-style raw conditions (`['col IS NOT NULL']`). |
| `countRows(string $tableName, array $conditions = [], string $connectionName = 'default'): int` | Returns row count matching `$conditions`. |
| `rowExists(string $tableName, array $conditions = [], string $connectionName = 'default'): bool` | Efficient `SELECT 1 ... LIMIT 1` existence check. |
| `deleteRows(string $tableName, array $conditions = [], string $connectionName = 'default'): int` | Deletes matching rows and returns the affected row count. |
| `truncateTable(string $tableName, string $connectionName = 'default'): void` | Truncates the table. |

```php
$this->database->populateTable(
    'catalog_product_entity',
    ['sku', 'type_id', 'attribute_set_id'],
    [
        ['sku_one', 'simple', 4],
        ['sku_two', 'virtual', 4],
    ]
);

$rows = $this->database->tableData(
    'catalog_product_entity',
    ['sku', 'type_id', 'attribute_set_id'],
    ['sku IN(?)' => ['sku_one', 'sku_two']],
    order: ['sku ASC']
);
// [['sku_one', 'simple', 4], ['sku_two', 'virtual', 4]] — integers stay int
```

### Transaction Isolation & Foreign Key Helpers

#### `inTransaction(callable $callback)`

Runs `$callback($this->database)` inside a transaction and **always rolls back** afterward (even if `$callback` returns normally or throws). If a DDL statement inside the callback causes MySQL to implicitly commit the transaction, `inTransaction()` detects it and throws a `LogicException`.

```php
$count = $this->database->inTransaction(function (DatabaseUtility $database): int {
    $database->populateTable('store', ['code', 'website_id', 'group_id', 'name'], [
        ['temp_store', 1, 1, 'Temporary'],
    ]);

    return $database->countRows('store', ['code = ?' => 'temp_store']);
});

// $count === 1, and the row is already rolled back
```

#### `withoutForeignKeyChecks(callable $callback)`

Temporarily sets `FOREIGN_KEY_CHECKS = 0` for the duration of `$callback` (useful for seeding partial fixtures or truncating parent tables) and always restores the previous value in `finally`:

```php
$this->database->withoutForeignKeyChecks(function (DatabaseUtility $database): void {
    $database->truncateTable('catalog_product_entity');
});
```

---

## Table Snapshots & Diffs (`TableSnapshot`, `TableDiff`)

Verify the exact set of rows inserted, modified, or deleted by an operation without manually querying before and after.

```php
use EcomDev\Magento2TestEssentials\Database\TableDiff;

$diff = $this->database->captureDiff(
    'core_config_data',
    ['scope', 'scope_id', 'path', 'value'],
    function () use ($service): void {
        $service->syncSettings();
    },
    conditions: ['path LIKE ?' => 'my_module/%'],
    order: ['path ASC', 'scope ASC', 'scope_id ASC']
);

$this->assertEquals(
    new TableDiff(
        added: [['default', 0, 'my_module/general/enabled', '1']],
        removed: []
    ),
    $diff
);
```

- Always pass deterministic `order` columns so `TableSnapshot::diff()` compares sorted rows in a single linear merge pass.
- You can also capture snapshots manually with `$before = $this->database->snapshot(...)` and compute `$before->diff($after)`.
- `TableDiff` exposes `added()`, `removed()`, and `isEmpty()`.

---

## Query Execution Plans (`explain`, `QueryPlan`, `QueryPlanStep`)

Guard against accidental full table scans or missing indexes in custom SQL / `Select` builders using MySQL `EXPLAIN`:

```php
$connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
$select = $connection->select()
    ->from('store')
    ->where('code = ?', 'default');

$plan = $this->database->explain($select);

$this->assertFalse($plan->hasFullTableScan());
$this->assertTrue($plan->usesIndex('store', 'STORE_CODE'));
```

### `QueryPlan` & `QueryPlanStep` API

- **`QueryPlan`**:
  - `steps(): list<QueryPlanStep>` — all rows returned by `EXPLAIN`.
  - `step(string $tableOrAlias): list<QueryPlanStep>` — steps matching a table name or alias.
  - `hasFullTableScan(): bool` — `true` if any step has `type === 'ALL'`.
  - `usesIndex(string $table, ?string $index = null): bool` — `true` if a step for `$table` uses any index (or the exact `$index` name when provided).
- **`QueryPlanStep`**:
  - `selectType(): string`
  - `table(): ?string`
  - `type(): ?string`
  - `possibleKeys(): list<string>`
  - `key(): ?string`
  - `rows(): ?int`
  - `extra(): ?string`
  - `isFullTableScan(): bool`

---

## Capturing SQL Queries (`QueryLogger`)

`EcomDev\Magento2TestEssentials\Database\QueryLogger` extends Magento's `Quiet` DB logger and records every SQL query executed by Magento's DB adapter. Register it on `ObjectManager` **before** applying `DatabaseConfiguration`:

```php
use EcomDev\Magento2TestEssentials\Database\QueryLogger;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use Magento\Framework\DB\LoggerInterface;

$queryLogger = QueryLogger::new();

$objectManager = ObjectManager::new()
    ->withObject(LoggerInterface::class, $queryLogger)
    ->withConfiguration(DatabaseConfiguration::new($deploymentConfig));

// Execute code under test...

$queryLogger->queries();              // all captured SQL strings
$queryLogger->ddlQueries();           // ALTER / CREATE / DROP / RENAME / TRUNCATE statements
$queryLogger->matching('/\bJOIN\b/i'); // queries matching a regex
$queryLogger->reset();                // clear captured queries
```

---

## Testing ResourceModels & Collections (`ResourceModelConfiguration`)

Add `ResourceModelConfiguration::new()` alongside `DatabaseConfiguration` to instantiate real Magento `AbstractDb` ResourceModels and `AbstractCollection` classes — including `Context`, `TransactionManager`, `ObjectRelationProcessor`, `EntityFactory`, `FetchStrategy`, and an `EventManager` spy:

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
```
