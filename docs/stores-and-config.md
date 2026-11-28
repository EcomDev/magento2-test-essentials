# Stores, ScopeConfig, DeploymentConfig & Events

This package provides lightweight, faithful fake implementations for Magento's store hierarchy, scoped configuration, deployment configuration, and event dispatching.

## Store Hierarchy (`StoreManager`, `Website`, `StoreGroup`, `Store`)

All store value objects live under `EcomDev\Magento2TestEssentials\Store` and implement Magento's service-contract interfaces (`StoreManagerInterface`, `WebsiteInterface`, `GroupInterface`, `StoreInterface`).

### Building a Store Hierarchy In Memory

`StoreManager::new()` starts with the `admin` website, group, and store (ID `0`). Chain `withWebsite()`, `withGroup()`, `withStore()`, and `withDefaultWebsite()` to define your test topology:

```php
use EcomDev\Magento2TestEssentials\Store\Store;
use EcomDev\Magento2TestEssentials\Store\StoreGroup;
use EcomDev\Magento2TestEssentials\Store\StoreManager;
use EcomDev\Magento2TestEssentials\Store\Website;

$storeManager = StoreManager::new()
    ->withWebsite(
        Website::new(1, 'base')
            ->withName('Main Website')
            ->withDefaultGroup(1)
    )
    ->withDefaultWebsite(1)
    ->withGroup(
        StoreGroup::new(1, 'main_store')
            ->withName('Main Website Store')
            ->withWebsite(1)
            ->withRootCategory(2)
            ->withDefaultStore(1)
    )
    ->withStore(
        Store::new(1, 'en_us')
            ->withName('English')
            ->withWebsite(1, 1)
    )
    ->withStore(
        Store::new(2, 'nl_nl')
            ->withName('Dutch')
            ->withWebsite(1, 1)
            ->withDeactivatedState()
    );

$storeManager->setCurrentStore('en_us');
```

#### Value Object Builders

- **`Website`**: `Website::new(int $id, string $code)`, `withName(string $name)`, `withDefaultGroup(int $groupId)`
- **`StoreGroup`**: `StoreGroup::new(int $id, string $code)`, `withName(string $name)`, `withWebsite(int $websiteId)`, `withRootCategory(int $categoryId)`, `withDefaultStore(int $storeId)`
- **`Store`**: `Store::new(int $id, string $code)`, `withName(string $name)`, `withWebsite(int $websiteId, int $storeGroup)`, `withDeactivatedState()`
- **`StoreManager`**:
  - Lookups by ID, code, or scope object: `getStore($storeId = null)`, `getWebsite($websiteId = null)`, `getGroup($groupId = null)`
  - Collections: `getStores($withDefault = false, $codeKey = false)`, `getWebsites($withDefault = false, $codeKey = false)`, `getGroups($withDefault = false)`
  - Current store & single-store mode: `setCurrentStore($store)`, `hasSingleStore()`, `isSingleStoreMode()`, `setIsSingleStoreModeAllowed($value)`

### Hydrating `StoreManager` from a Live Database

When running integration tests against a MySQL testcontainer, hydrate websites, groups, and stores directly from the database (`store_website`, `store_group`, `store`):

```php
use EcomDev\Magento2TestEssentials\Store\StoreManager;

$storeManager = StoreManager::fromDatabase($objectManager);
```

`StoreManager::fromDatabase()` reads all rows from `store_website`, `store_group`, and `store`, sets the default website from `is_default = 1`, and returns a standard `StoreManager` you can still extend with `withWebsite()` / `withStore()`.

---

## Scoped Configuration (`ScopeConfig`)

`EcomDev\Magento2TestEssentials\ScopeConfig` implements `Magento\Framework\App\Config\ScopeConfigInterface` with full Magento scope fallback (`stores` → `websites` → `default`) and recursive array merging.

### Configuring Values In Memory

```php
use EcomDev\Magento2TestEssentials\ScopeConfig;
use EcomDev\Magento2TestEssentials\Store\Store;
use EcomDev\Magento2TestEssentials\Store\StoreManager;
use EcomDev\Magento2TestEssentials\Store\Website;
use Magento\Store\Model\ScopeInterface;

$storeManager = StoreManager::new()
    ->withWebsite(Website::new(1, 'base'))
    ->withStore(Store::new(1, 'default')->withWebsite(1, 1));

$scopeConfig = ScopeConfig::new()
    ->withStoreManager($storeManager)
    ->withDefaultValue('shipping/origin/country_id', 'US')
    ->withWebsiteValue('base', 'shipping/origin/country_id', 'NL')
    ->withStoreValue('default', 'general/locale/code', 'nl_NL');

$scopeConfig->getValue('shipping/origin/country_id', ScopeInterface::SCOPE_STORE, 'default'); // 'NL'
$scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, 'default');        // 'nl_NL'
$scopeConfig->isSetFlag('shipping/origin/country_id', ScopeInterface::SCOPE_STORE, 1);       // true
```

Both singular (`store`, `website`) and plural (`stores`, `websites`) scope types are accepted, and `$scopeCode` may be a code string, numeric ID, or `Magento\Framework\App\ScopeInterface` object.

### Hydrating `ScopeConfig` from `core_config_data`

Load existing `core_config_data` rows from a testcontainer and optionally chain in-memory overrides on top without mutating the database:

```php
use EcomDev\Magento2TestEssentials\ScopeConfig;
use Magento\Store\Model\ScopeInterface;

$scopeConfig = ScopeConfig::fromDatabase($objectManager)
    ->withDefaultValue('catalog/search/engine', 'opensearch')
    ->withStoreValue('default', 'web/seo/use_rewrites', '1');

$engine = $scopeConfig->getValue('catalog/search/engine', ScopeInterface::SCOPE_STORE, 'default');
```

`ScopeConfig::fromDatabase()` automatically hydrates the `StoreManager` via `StoreManager::fromDatabase($objectManager)` so website and store IDs in `core_config_data` map cleanly to their codes.

---

## `DeploymentConfig` & `ResourceConnectionConfig`

`EcomDev\Magento2TestEssentials\DeploymentConfig` extends `Magento\Framework\App\DeploymentConfig` and serves in-memory configuration without touching `app/etc/env.php`.

```php
use EcomDev\Magento2TestEssentials\DeploymentConfig;

$deploymentConfig = DeploymentConfig::new()
    ->withDatabaseConnection('127.0.0.1', 'magento', 'magento', 'magento')
    ->withDatabaseConnection('127.0.0.1', 'magento', 'magento', 'magento_sales', 'sales')
    ->withResourceConnection('sales_order', 'sales')
    ->withTablePrefix('m2_')
    ->withSetting('cache/frontend/default/backend', 'Magento\\Framework\\Cache\\Backend\\Redis');
```

### Method Reference

| Method | Description |
| --- | --- |
| `DeploymentConfig::new()` | Creates an empty deployment configuration. |
| `withDatabaseConnection(string $host, string $username, string $password, string $dbname, string $connectionName = 'default')` | Registers a MySQL connection under `db/connection/<connectionName>` with `active = 1`, `engine = 'innodb'`, and SSL server-cert verification disabled for local containers. |
| `withResourceConnection(string $resourceName, string $connectionName)` | Maps `resource/<resourceName>/connection` to `$connectionName`. |
| `withTablePrefix(string $prefix)` | Sets `db/table_prefix`. |
| `withSetting(string $path, mixed $value)` | Sets any arbitrary slash-delimited config path. |

### Connection Resolution Order (`ResourceConnectionConfig`)

When Magento resolves a connection name for a `$resourceName`, `ResourceConnectionConfig::getConnectionName()` checks in order:

1. Explicit mapping at `resource/<resourceName>/connection` (via `withResourceConnection()`)
2. Direct connection definition at `db/connection/<resourceName>` (via `withDatabaseConnection(..., $resourceName)`)
3. Fallback to `'default'`

---

## Event Spy (`Event\EventManager`)

`EcomDev\Magento2TestEssentials\Event\EventManager` implements `Magento\Framework\Event\ManagerInterface` as a recording spy. It is automatically registered as the default `ManagerInterface` by `ResourceModelConfiguration` and `PatchConfiguration`.

```php
use EcomDev\Magento2TestEssentials\Event\EventManager;

$eventManager = EventManager::new();
$eventManager->dispatch('catalog_product_save_after', ['product_id' => 42]);

$eventManager->hasDispatched('catalog_product_save_after'); // true
$eventManager->forEvent('catalog_product_save_after');      // [['product_id' => 42]]
$eventManager->events();                                    // [['name' => 'catalog_product_save_after', 'data' => ['product_id' => 42]]]
$eventManager->reset();                                     // clears recorded events
```
