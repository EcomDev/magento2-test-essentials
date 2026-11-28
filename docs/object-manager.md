# ObjectManager & Configuration Presets

`EcomDev\Magento2TestEssentials\ObjectManager` is an immutable, reflection-backed implementation of `Magento\Framework\ObjectManagerInterface` designed for fast, deterministic tests without booting the Magento application or mocking every dependency.

## Creating and Configuring `ObjectManager`

Every `with*` method returns a cloned `ObjectManager` instance, leaving the original untouched so you can share a base configuration across tests and specialize it per test case.

```php
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ScopeConfig;
use EcomDev\Magento2TestEssentials\Store\Store;
use EcomDev\Magento2TestEssentials\Store\StoreManager;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;

$storeManager = StoreManager::new()
    ->withStore(Store::new(1, 'default'));

$objectManager = ObjectManager::new()
    ->withObject(StoreManagerInterface::class, $storeManager)
    ->withFactory(
        ScopeConfigInterface::class,
        static fn (ObjectManager $objectManager): ScopeConfig => ScopeConfig::new()
            ->withStoreManager($objectManager->get(StoreManagerInterface::class))
            ->withDefaultValue('catalog/frontend/list_mode', 'grid')
    );
```

### Method Reference

| Method | Description |
| --- | --- |
| `ObjectManager::new()` | Creates an empty `ObjectManager` instance. |
| `get(string $type): object` | Returns a shared singleton instance for `$type`. Requesting `ObjectManagerInterface::class` returns the `ObjectManager` itself. |
| `create(string $type, array $arguments = []): object` | Always creates a new instance of `$type`, resolving constructor arguments via reflection and registered factories/objects. |
| `withObject(string $type, object $instance): self` | Registers a shared object instance for `$type`. |
| `withDefaultObject(string $type, object $instance): self` | Registers a fallback object for `$type` only if no instance or factory is already configured. |
| `withFactory(string $type, callable $factory): self` | Registers a factory `fn (ObjectManager $objectManager, array $arguments): object` for `$type` and clears any cached instance. |
| `withDefaultArguments(string $type, array $arguments): self` | Provides default named constructor arguments for `$type` (merged with arguments passed to `create()`). |
| `withAutoResolvedArgument(string $type, string $name, string $reference): self` | Maps a constructor parameter `$name` on `$type` to `$objectManager->get($reference)`. Useful when a constructor parameter is typed loosely or needs a concrete class/interface override. |
| `withAutowire(string $type): self` | Marks `$type` to run its constructor with autowired dependencies even when resolved via `get()`. |
| `withConfiguration(Configuration ...$configurations): self` | Applies one or more reusable `ObjectManager\Configuration` presets in order. |

> [!NOTE]
> Calling `configure(array $configuration)` throws a `LogicException`. Use the fluent `with*` methods or `Configuration` presets instead.

## `get()` vs `create()` vs `withAutowire()`

Understanding how `ObjectManager` instantiates classes makes test wiring concise:

- **`get($type)` (default, not autowired)**: If no instance or factory is registered and `$type` is not marked with `withAutowire()`, `ObjectManager` creates it **without invoking the constructor** (`ReflectionClass::newInstanceWithoutConstructor()`). This is ideal for Magento data models like `Magento\Catalog\Model\Product` whose constructors pull in dozens of unrelated dependencies when you only need `setData()` / `getData()`.
- **`create($type, $arguments)`**: Always invokes the constructor and autowires type-hinted class/interface parameters via `$objectManager->get(...)`.
- **`withAutowire($type)`**: Makes `get($type)` invoke the constructor and autowire dependencies too, while still caching the shared instance.

### Constructor Argument Resolution Order

When instantiating a class via constructor reflection, each parameter is resolved in this order:

1. Explicit argument passed to `create($type, $arguments)`
2. Default argument registered via `withDefaultArguments($type, $arguments)`
3. Explicit reference registered via `withAutoResolvedArgument($type, $name, $reference)`
4. PHP parameter default value (`$parameter->isDefaultValueAvailable()`)
5. Automatic lookup via `$objectManager->get($parameterType->getName())` for non-builtin named types

Built-in required parameters without defaults, union types, and intersection types throw an `InvalidArgumentException` unless supplied explicitly.

## Built-in Configuration Presets

Presets implement `EcomDev\Magento2TestEssentials\ObjectManager\Configuration` and wire entire Magento subsystems with a single `withConfiguration(...)` call:

| Preset | Purpose | Key Services Wired |
| --- | --- | --- |
| `DatabaseConfiguration::new($deploymentConfig)` | Wires Magento's database layer | `DeploymentConfig`, `ResourceConnection`, `ConnectionFactoryInterface`, `ConnectionAdapterInterface`, `ConfigInterface`, `Sharding`, `SelectConfiguration`, default `LoggerInterface` (`Quiet`), `Psr\Log\LoggerInterface` (`NullLogger`), `SerializerInterface` (`Json`) |
| `SelectConfiguration::new()` | Wires `Magento\Framework\DB\Select` rendering | `SelectRenderer` (all 10 SQL clause renderers), `SelectFactory` |
| `ResourceModelConfiguration::new()` | Wires Magento ResourceModels and Collections | `ResourceModel\Db\Context`, `TransactionManagerInterface`, `ObjectRelationProcessor`, `EntityFactoryInterface`, `FetchStrategyInterface`, default `Event\ManagerInterface` (`EventManager`) |
| `SchemaConfiguration::new()` | Wires declarative schema (`db_schema.xml`) stack | `DbSchemaReaderInterface`, `DbSchemaWriterInterface`, `SchemaConfigInterface`, `ReaderComposite`, `SchemaDiff`, `OperationsExecutor`, all column/index/constraint DTO factories and validators |
| `PatchConfiguration::new()` | Wires Data and Schema patch setup objects | `ModuleDataSetupInterface` (`Setup\ModuleDataSetup`), `SchemaSetupInterface` (`Setup\SchemaSetup`), default `Event\ManagerInterface` (`EventManager`) |

### Composing Multiple Presets

Presets use `withDefaultObject()` for shared collaborators like `LoggerInterface` and `Event\ManagerInterface`, so you can register your own spies (such as `QueryLogger` or `EventManager`) **before** applying presets:

```php
use EcomDev\Magento2TestEssentials\Database\QueryLogger;
use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\Event\EventManager;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager\PatchConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager\ResourceModelConfiguration;
use Magento\Framework\DB\LoggerInterface;
use Magento\Framework\Event\ManagerInterface;

$queryLogger = QueryLogger::new();
$eventManager = EventManager::new();

$objectManager = ObjectManager::new()
    ->withObject(LoggerInterface::class, $queryLogger)
    ->withObject(ManagerInterface::class, $eventManager)
    ->withConfiguration(
        DatabaseConfiguration::new($deploymentConfig),
        ResourceModelConfiguration::new(),
        PatchConfiguration::new()
    );
```

### Multi-Connection Sharding

Use `DatabaseConfiguration::withSharding(...)` when testing split databases (e.g., `sales`, `checkout`):

```php
$deploymentConfig = DeploymentConfig::new()
    ->withDatabaseConnection($host, $user, $password, $defaultDb)
    ->withDatabaseConnection($host, $user, $password, $salesDb, 'sales')
    ->withResourceConnection('sales_order', 'sales');

$objectManager = ObjectManager::new()->withConfiguration(
    DatabaseConfiguration::new($deploymentConfig)->withSharding('sales')
);
```

## Writing Custom Configuration Presets

Group module-specific DI wiring into your own `Configuration` class to keep test setup DRY:

```php
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\Configuration;
use Vendor\Module\Api\RepositoryInterface;
use Vendor\Module\Model\Repository;

final readonly class MyModuleConfiguration implements Configuration
{
    public static function new(): self
    {
        return new self();
    }

    public function configure(ObjectManager $objectManager): ObjectManager
    {
        return $objectManager
            ->withAutowire(Repository::class)
            ->withFactory(
                RepositoryInterface::class,
                static fn (ObjectManager $objectManager): Repository => $objectManager->get(Repository::class)
            );
    }
}
```

## `IntegrationUtility` Shortcuts

`IntegrationUtility` provides static shortcuts around `DatabaseConfiguration`:

- `IntegrationUtility::setupDatabaseObjects(DeploymentConfig $deploymentConfig): ObjectManager` — creates a new `ObjectManager` with `DatabaseConfiguration`.
- `IntegrationUtility::withSetupDatabaseObjects(ObjectManager $objectManager, DeploymentConfig $deploymentConfig): ObjectManager` — applies `DatabaseConfiguration` to an existing `ObjectManager`.
- `IntegrationUtility::configureSharding(ObjectManager $objectManager, array $resources = []): ObjectManager` — configures `Sharding` resources alongside `'default'`.
