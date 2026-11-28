# Declarative Schema (`db_schema.xml`) & Patches

Test your module's `db_schema.xml` declarations and Data/Schema patches directly against a real MySQL testcontainer without running `bin/magento setup:upgrade`.

## Applying and Inspecting `db_schema.xml` (`SchemaUtility`)

`SchemaUtility` wires Magento's native declarative schema stack (`SchemaConfiguration`), diffs your XML declarations against the live database, and executes only the required DDL statements — **without dropping unrelated tables** already present in the container.

```php
use EcomDev\Magento2TestEssentials\SchemaUtility;

$schema = SchemaUtility::create($objectManager);

// Apply one or more explicit db_schema.xml files
$schema->applySchemaFile(__DIR__ . '/../etc/db_schema.xml');

// Or apply directly from registered Magento modules via ComponentRegistrar
$schema->applyModuleSchema('Vendor_MyModule');
```

### Inspecting Live Schema Metadata

`SchemaUtility` wraps Magento's `DbSchemaReaderInterface` so you can assert on the actual MySQL columns, indexes, and foreign keys created by your schema or patches:

| Method | Description |
| --- | --- |
| `SchemaUtility::create(ObjectManager $objectManager): self` | Creates `SchemaUtility` with `SchemaConfiguration` applied. |
| `applySchemaFile(string ...$schemaFiles): void` | Parses, validates against Magento's `schema.xsd`, diffs against existing target tables, and executes DDL. Throws `InvalidArgumentException` if a file does not exist. |
| `applyModuleSchema(string ...$moduleNames): void` | Resolves each module's `etc/db_schema.xml` via `ModuleUtility::etcFile()` and applies them together. |
| `tableColumns(string $tableName, string $connectionName = 'default'): array` | Returns live column definitions keyed by column name. |
| `tableIndexes(string $tableName, string $connectionName = 'default'): array` | Returns live index definitions keyed by index name. |
| `tableForeignKeys(string $tableName, string $connectionName = 'default'): array` | Returns live foreign key definitions keyed by constraint name. |

> [!TIP]
> Re-applying the same `db_schema.xml` file is idempotent. Pair `SchemaUtility` with `QueryLogger` (`$queryLogger->ddlQueries()`) to assert that a second apply emits zero DDL statements.

---

## Resolving Module `etc/` Files (`ModuleUtility`)

`ModuleUtility::etcFile()` resolves a file inside a registered Magento module's `etc/` directory using `Magento\Framework\Component\ComponentRegistrar`, with path-traversal protection:

```php
use EcomDev\Magento2TestEssentials\ModuleUtility;

$schemaFile = ModuleUtility::etcFile('Magento_Catalog', 'db_schema.xml');
```

Throws `InvalidArgumentException` if the module is not registered, the file does not exist, or the resolved path escapes the module's `etc/` directory.

---

## Testing Data & Schema Patches (`PatchUtility` & `PatchConfiguration`)

`PatchUtility` runs `DataPatchInterface`, `SchemaPatchInterface`, and `PatchRevertableInterface` implementations wrapped in `startSetup()` / `endSetup()`, backed by lightweight `ModuleDataSetupInterface` and `SchemaSetupInterface` fakes connected to your testcontainer.

### Applying and Reverting a Data Patch

```php
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager\PatchConfiguration;
use EcomDev\Magento2TestEssentials\PatchUtility;
use Magento\Framework\Setup\ModuleDataSetupInterface;

$configuredObjectManager = $objectManager->withConfiguration(PatchConfiguration::new());
$patchUtility = PatchUtility::create($configuredObjectManager);
$database = DatabaseUtility::create($configuredObjectManager);

$patch = $configuredObjectManager->create(MyDataPatch::class);

$patchUtility->apply($patch);
$this->assertTrue($database->rowExists('core_config_data', ['path = ?' => 'my_module/general/flag']));

$patchUtility->revert($patch);
$this->assertFalse($database->rowExists('core_config_data', ['path = ?' => 'my_module/general/flag']));
```

Both `apply(PatchInterface ...$patches)` and `revert(PatchRevertableInterface ...$patches)` accept variadic arguments so you can execute dependent patches in sequence.

### Supported Setup Operations

`PatchConfiguration` registers:

- **`SchemaSetupInterface`** (`Setup\SchemaSetup`):
  - `getConnection()`, `setTable()`, `getTable()`, `getTablePlaceholder()`, `tableExists()`, `run()`, `startSetup()`, `endSetup()`
  - `getIdxName()`, `getFkName()`
- **`ModuleDataSetupInterface`** (`Setup\ModuleDataSetup`):
  - All `SchemaSetup` base methods above
  - `getTableRow()`, `updateTableRow()`, `deleteTableRow()` (including optional `$parentField` / `$parentId` filters)
  - `getEventManager()` (returns the registered `ManagerInterface`, defaulting to `Event\EventManager`)

### Intentional Limitations of Fake `ModuleDataSetup`

To keep patch tests focused and fast, the following legacy/framework-heavy methods on `ModuleDataSetup` throw `LogicException` if called:

- `getFilesystem()`
- `createMigrationSetup()`
- `getSetupCache()`

If a patch requires custom filesystem or cache collaborators, inject them via constructor dependencies and wire them through `ObjectManager`.
