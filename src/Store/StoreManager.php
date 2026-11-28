<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Store;

use EcomDev\Magento2TestEssentials\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Fake store manager implementation
 *
 * Manages the collection of websites, store groups, and stores.
 */
final class StoreManager implements StoreManagerInterface
{
    /**
     * Collection of websites by id
     *
     * @var Website[]
     */
    private array $websites = [];

    /**
     * Id of default website
     */
    private int $defaultWebsite = 0;

    /**
     * List of stores by id
     *
     * @var Store[]
     */
    private array $stores = [];

    /**
     * List of store groups by id
     *
     * @var StoreGroup[]
     */
    private array $groups = [];

    /**
     * Current store
     *
     * @phpstan-ignore property.unusedType
     */
    private ?int $currentStore = 0;

    /**
     * Flag for checking if single store is enabled
     */
    private bool $isAllowedSingleStoreMode = true;

    /**
     * Flag indicating whether current store was explicitly set
     */
    private bool $isCurrentStoreExplicit = false;

    /**
     * Crates a new instance of store manager
     */
    public static function new(): self
    {
        return (new self())
            ->withWebsite(Website::new(0, 'admin'))
            ->withStore(Store::new(0, 'admin'))
            ->withGroup(StoreGroup::new(0, 'admin'));
    }

    /**
     * Hydrates a store manager from the database
     */
    public static function fromDatabase(ObjectManager $objectManager): self
    {
        $resourceConnection = $objectManager->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();

        $storeManager = self::new();

        $websites = $connection->fetchAll(
            $connection->select()->from(
                $resourceConnection->getTableName('store_website'),
                ['website_id', 'code', 'name', 'default_group_id', 'is_default']
            )
        );

        foreach ($websites as $row) {
            $websiteId = (int)$row['website_id'];
            $website = Website::new($websiteId, (string)$row['code'])
                ->withName((string)$row['name'])
                ->withDefaultGroup((int)$row['default_group_id']);

            $storeManager = $storeManager->withWebsite($website);
            if ((int)($row['is_default'] ?? 0) === 1) {
                $storeManager = $storeManager->withDefaultWebsite($websiteId);
            }
        }

        $groups = $connection->fetchAll(
            $connection->select()->from(
                $resourceConnection->getTableName('store_group'),
                ['group_id', 'website_id', 'name', 'root_category_id', 'default_store_id', 'code']
            )
        );

        foreach ($groups as $row) {
            $group = StoreGroup::new((int)$row['group_id'], (string)$row['code'])
                ->setName((string)$row['name'])
                ->setWebsiteId((int)$row['website_id'])
                ->setRootCategoryId((int)$row['root_category_id'])
                ->setDefaultStoreId((int)$row['default_store_id']);

            $storeManager = $storeManager->withGroup($group);
        }

        $stores = $connection->fetchAll(
            $connection->select()->from(
                $resourceConnection->getTableName('store'),
                ['store_id', 'code', 'website_id', 'group_id', 'name', 'is_active']
            )
        );

        foreach ($stores as $row) {
            $store = Store::new((int)$row['store_id'], (string)$row['code'])
                ->setName((string)$row['name'])
                ->setWebsiteId((int)$row['website_id'])
                ->setStoreGroupId((int)$row['group_id'])
                ->setIsActive((int)$row['is_active']);

            $storeManager = $storeManager->withStore($store);
        }

        return $storeManager;
    }

    public function setIsSingleStoreModeAllowed($value)
    {
        $this->isAllowedSingleStoreMode = $value;
    }

    /**
     * Checks if single store mode is applicable
     */
    public function hasSingleStore(): bool
    {
        return $this->isAllowedSingleStoreMode && count($this->stores) < 3;
    }

    /**
     * Checks if only single store is available and single store mode is enabled
     */
    public function isSingleStoreMode(): bool
    {
        return $this->isAllowedSingleStoreMode && $this->hasSingleStore();
    }


    /**
     * Gets website by identifiers or by current store view
     */
    public function getStore($storeId = null): Store
    {
        if ($storeId === null && !$this->isCurrentStoreExplicit && $this->isSingleStoreMode()) {
            end($this->stores);
            $storeId = key($this->stores);
            reset($this->stores);
        }

        if ($storeId === null) {
            $storeId = $this->currentStore;
        }

        if ($storeId === true) {
            return $this->getDefaultStoreView();
        }

        if ($storeId instanceof StoreInterface) {
            $storeId = (int)$storeId->getId();
        }

        if ($storeId !== null && isset($this->stores[$storeId])) {
            return $this->stores[$storeId];
        }

        foreach ($this->stores as $store) {
            if ($store->getCode() === $storeId) {
                return $store;
            }
        }

        throw new NoSuchEntityException(
            __("The store that was requested wasn't found. Verify the store and try again.")
        );
    }

    /**
     * Returns list of stores
     */
    public function getStores($withDefault = false, $codeKey = false): array
    {
        $result = [];
        foreach ($this->stores as $store) {
            if ($store->getId() === 0 && !$withDefault) {
                continue;
            }

            $key = $codeKey ? $store->getCode() : $store->getId();

            $result[$key] = $store;
        }

        return $result;
    }

    /**
     * Gets website by identifier or current one from store
     */
    public function getWebsite($websiteId = null): Website
    {
        if ($websiteId === null) {
            $websiteId = $this->getStore()->getWebsiteId();
        }

        if ($websiteId === true) {
            $websiteId = $this->defaultWebsite;
        }

        if ($websiteId instanceof WebsiteInterface) {
            $websiteId = (int)$websiteId->getId();
        }

        if (isset($this->websites[$websiteId])) {
            return $this->websites[$websiteId];
        }

        foreach ($this->websites as $website) {
            if ($website->getCode() === $websiteId) {
                return $website;
            }
        }

        throw new NoSuchEntityException(
            __("The website that was requested wasn't found. Verify the website and try again.")
        );
    }

    /**
     * Lists all available websites
     */
    public function getWebsites($withDefault = false, $codeKey = false): array
    {
        $result = [];
        foreach ($this->websites as $website) {
            if ($website->getId() === 0 && !$withDefault) {
                continue;
            }

            $key = $codeKey ? $website->getCode() : $website->getId();
            $result[$key] = $website;
        }
        return $result;
    }

    /**
     * Re-initializes current store
     */
    public function reinitStores(): void
    {
        $this->currentStore = 0;
        $this->isCurrentStoreExplicit = false;
    }

    /**
     * Returns default store view of a default website
     *
     * @throws NoSuchEntityException
     */
    public function getDefaultStoreView(): Store
    {
        $website = $this->getWebsite($this->defaultWebsite);
        // @phpstan-ignore-next-line
        $group = $this->getGroup($website->getDefaultGroupId());
        return $this->getStore($group->getDefaultStoreId());
    }

    /**
     * Returns store group by identifier or by accessing current store or from default website
     */
    public function getGroup($groupId = null): StoreGroup
    {
        if ($groupId === null) {
            $groupId = $this->getStore()->getStoreGroupId();
        }

        // @phpstan-ignore-next-line
        if ($groupId === true) {
            $groupId = $this->getWebsite(true)->getDefaultGroupId();
        }

        if ($groupId instanceof GroupInterface) {
            $groupId = (int)$groupId->getId();
        }

        if (!isset($this->groups[$groupId])) {
            throw new NoSuchEntityException(
                __("The store group that was requested wasn't found. Verify the store group and try again.")
            );
        }

        return $this->groups[$groupId];
    }

    /**
     * Retrieves the groups, optionally including the default group.
     */
    public function getGroups($withDefault = false)
    {
        $result = [];
        foreach ($this->groups as $group) {
            if ($group->getId() === 0 && !$withDefault) {
                continue;
            }

            $result[$group->getId()] = $group;
        }

        return $result;
    }

    /* @inheritDoc */
    public function setCurrentStore($store)
    {
        // @phpstan-ignore-next-line
        if ($store === null) {
            $this->currentStore = $store;
            $this->isCurrentStoreExplicit = true;
            return;
        }

        $store = $this->getStore($store);
        $this->currentStore = $store->getId();
        $this->isCurrentStoreExplicit = true;
    }

    /**
     * Copies store manager with added store
     */
    public function withStore(Store $store): self
    {
        $storeManager = clone $this;
        $storeManager->stores[$store->getId()] = $store;
        return $storeManager;
    }

    /**
     * Copies store manager with added store group
     */
    public function withGroup(StoreGroup $group): self
    {
        $storeManager = clone $this;
        $storeManager->groups[$group->getId()] = $group;
        return $storeManager;
    }

    /**
     * Copies store manager with added website
     */
    public function withWebsite(Website $website): self
    {
        $storeManager = clone $this;
        $storeManager->websites[$website->getId()] = $website;
        return $storeManager;
    }

    /**
     * Copies store manager with modified default website id
     */
    public function withDefaultWebsite(int $websiteId): self
    {
        $storeManager = clone $this;
        $storeManager->defaultWebsite = $websiteId;
        return $storeManager;
    }
}
