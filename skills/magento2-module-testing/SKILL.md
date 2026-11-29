---
name: magento2-module-testing
description: >-
  Write fast, mock-free unit and database integration tests for Magento 2 and
  Mage-OS modules using ecomdev/magento2-test-essentials and
  ecomdev/testcontainers-magento-data. Use when creating, updating, or
  reviewing PHPUnit tests for Magento services, ResourceModels, collections,
  db_schema.xml declarations, Data/Schema patches, or store/config-dependent
  code.
---

# Testing Magento 2 Modules with `magento2-test-essentials`

Write tests that exercise **real behavior** using lightweight fake objects and ephemeral MySQL testcontainers instead of brittle mock chains.

For complete copy-pasteable PHPUnit 13 templates, read [references/recipes.md](references/recipes.md).

## Non-Negotiable Rules

1. **No PHPUnit mocks or stubs for Magento core collaborators.**
   - Never call `createMock()` or `createStub()` on `ResourceConnection`, `AdapterInterface`, `Select`, `StoreManagerInterface`, `ScopeConfigInterface`, `Event\ManagerInterface`, `DeploymentConfig`, `ModuleDataSetupInterface`, `SchemaSetupInterface`, or `ObjectManagerInterface`.
   - Use fakes from `EcomDev\Magento2TestEssentials` for in-memory dependencies and real MySQL containers via `DbContainerBuilder` for anything that executes SQL.
2. **One behavior per `#[Test]` method.**
   - Keep assertions minimal and focused on a single scenario.
   - Compare structured results or value objects with `$this->assertEquals($expected, $actual)` instead of asserting individual getters.
3. **Clean PHPUnit 13 exception assertions.**
   - Test one exception case per `#[Test]` method using `$this->expectException(...)` + `$this->expectExceptionMessageIs(...)` (or `expectExceptionMessageMatches()`).
   - Never use `try`/`catch` + `$this->fail()`, and never use the deprecated `expectExceptionMessage()`.
4. **Start every test file with `declare(strict_types=1);`** and use full, descriptive variable names (`$objectManager`, `$connection`, `$storeManager`).

## Decision Matrix: Choosing the Right Tool

| What You Are Testing | Recommended Setup |
| --- | --- |
| Service using stores or system config | `StoreManager::new()`, `Website`, `StoreGroup`, `Store`, `ScopeConfig::new()`, `ObjectManager::new()` |
| Magento data models (`Product`, `Customer`, `Quote`, etc.) | `$objectManager->get(Model::class)` (instantiates without invoking Magento's heavy constructor) |
| Module with custom tables/columns (`etc/db_schema.xml`) | Apply once in `setUpBeforeClass()` via `SchemaUtility::create($objectManager)->applyModuleSchema('Vendor_Module')` or `applySchemaFile(...)` right after starting `DbContainerBuilder::mysql()` |
| Service running SQL via `ResourceConnection` or `Select` | `DbContainerBuilder::mysql()` + `DatabaseConfiguration::new($deploymentConfig)` + `DatabaseUtility::create($objectManager)` |
| `AbstractDb` ResourceModel or `AbstractCollection` | `DatabaseConfiguration` + `ResourceModelConfiguration::new()` + `EventManager::new()` spy |
| Module `etc/db_schema.xml` declarations | `SchemaUtility::create($objectManager)` (`applySchemaFile()`, `applyModuleSchema()`, `tableColumns()`, `tableIndexes()`, `tableForeignKeys()`) |
| `DataPatchInterface` / `SchemaPatchInterface` / `PatchRevertableInterface` | `PatchUtility::create($objectManager)` + `PatchConfiguration::new()` |
| Code needing real DB stores/config with test overrides | `StoreManager::fromDatabase($objectManager)` and `ScopeConfig::fromDatabase($objectManager)->with*Value(...)` |
| Exact row additions/deletions caused by an operation | `DatabaseUtility::captureDiff(...)` returning `TableDiff` (`added()`, `removed()`, `isEmpty()`) |
| SQL performance / index usage assertions | `DatabaseUtility::explain($select)` returning `QueryPlan` (`hasFullTableScan()`, `usesIndex()`) |
| Asserting executed SQL or DDL idempotency | `QueryLogger::new()` registered as `Magento\Framework\DB\LoggerInterface` (`queries()`, `ddlQueries()`, `matching()`) |
| Multiple DB connections / sharding | `DeploymentConfig::withDatabaseConnection(..., 'sales')->withResourceConnection('resource', 'sales')` + `DatabaseConfiguration::withSharding('sales')` |

## Common Pitfalls & Anti-Patterns

- **Mocking `ResourceConnection` / `AdapterInterface` / `Select`**:
  - ❌ `$connection = $this->createStub(AdapterInterface::class);`
  - ✅ Spin up `DbContainerBuilder::mysql()->withMagentoVersion('2.4.9')->build()` once in `setUpBeforeClass()`, wire `DatabaseConfiguration`, and run real SQL.
- **Forgetting to import the module's own `etc/db_schema.xml`**:
  - Stock Magento testcontainers only contain core Magento tables. If the module under test (or its dependency modules) adds custom tables, columns, or indexes via `etc/db_schema.xml`, apply them once in `setUpBeforeClass()` with `SchemaUtility::create($objectManager)->applyModuleSchema('Vendor_Module', ...)` or `applySchemaFile(__DIR__ . '/../../etc/db_schema.xml')`. `SchemaUtility` only diffs declared tables and never drops unrelated core tables.
- **Registering spies *after* presets**:
  - Presets use `withDefaultObject()` for `LoggerInterface` and `Event\ManagerInterface`. Always register `QueryLogger` or `EventManager` via `withObject(...)` **before** calling `withConfiguration(...)`.
- **Using `get()` vs `create()` on `ObjectManager`**:
  - `get($class)` returns a cached constructorless instance unless the class has a factory, registered object, or `withAutowire($class)`.
  - Use `create($class, $args)` for the subject under test (always runs constructor + autowires dependencies), or mark shared services with `withAutowire($class)`.
- **Using `inTransaction()` around DDL**:
  - MySQL implicitly commits active transactions on DDL (`CREATE`, `ALTER`, `DROP`, `TRUNCATE`), which causes `DatabaseUtility::inTransaction()` to throw `LogicException`. Use `inTransaction()` only for DML (`INSERT`/`UPDATE`/`DELETE`) isolation.
- **Omitting `order` in `tableData()` or `captureDiff()`**:
  - Always pass deterministic `order: [...]` columns so row comparisons and `TableSnapshot::diff()` are deterministic.
- **Redundant `try`/`finally` `rollBack()`**:
  - When a testcontainer is torn down in `tearDownAfterClass()`, don't add manual `try`/`finally` cleanup unless you are specifically isolating tests via `DatabaseUtility::inTransaction()`.
- **Calling unsupported `ModuleDataSetup` methods**:
  - `getFilesystem()`, `createMigrationSetup()`, and `getSetupCache()` intentionally throw `LogicException` on fake `ModuleDataSetup`. Inject explicit collaborators into your patch constructor instead.

## Workflow for Writing a New Test

1. Inspect the class under test and list its real collaborators (stores, config, DB tables, events, patches, schema).
2. If the code touches the database, check whether the module (or its dependencies) defines `etc/db_schema.xml`. When custom tables or columns are present, apply those schema files once in `setUpBeforeClass()` via `SchemaUtility` right after booting the container.
3. Pick the matching row from the Decision Matrix above and copy the closest pattern from [references/recipes.md](references/recipes.md).
4. If your module has reusable DI wiring across multiple tests, extract a `final readonly class ... implements ObjectManager\Configuration`.
5. Write focused `#[Test]` methods — one scenario per method, minimal assertions.
6. Run the test suite (`vendor/bin/paratest` or `vendor/bin/phpunit`) and confirm:
   - All tests pass with zero warnings or PHPUnit deprecations.
   - No `createMock()` or `createStub()` calls were introduced for Magento collaborators.
