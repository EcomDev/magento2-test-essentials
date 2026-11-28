<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\Store\StoreManager;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\App\ScopeInterface as AppScope;

/**
 * Fake implementation of scoped config
 *
 * Allows testing functionalities
 * that rely on custom configuration value to change its behaviour
 */
final class ScopeConfig implements ScopeConfigInterface
{
    private function __construct(
        private readonly StoreManager $storeManager,
        private readonly ArrayConfig $data,
    ) {
    }

    public static function new(): self
    {
        return new self(StoreManager::new(), ArrayConfig::new());
    }

    /**
     * Hydrates a scoped config from the database
     */
    public static function fromDatabase(ObjectManager $objectManager): self
    {
        $storeManager = StoreManager::fromDatabase($objectManager);
        $resourceConnection = $objectManager->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();

        $rows = $connection->fetchAll(
            $connection->select()->from(
                $resourceConnection->getTableName('core_config_data'),
                ['scope', 'scope_id', 'path', 'value']
            )
        );

        $scopeConfig = self::new()->withStoreManager($storeManager);

        foreach ($rows as $row) {
            $scope = (string)$row['scope'];
            $scopeId = (int)$row['scope_id'];
            $path = (string)$row['path'];
            $value = $row['value'];

            $scopeConfig = match ($scope) {
                ScopeInterface::SCOPE_STORES => $scopeConfig->withStoreValue(
                    $storeManager->getStore($scopeId)->getCode(),
                    $path,
                    $value
                ),
                ScopeInterface::SCOPE_WEBSITES => $scopeConfig->withWebsiteValue(
                    $storeManager->getWebsite($scopeId)->getCode(),
                    $path,
                    $value
                ),
                default => $scopeConfig->withDefaultValue($path, $value),
            };
        }

        return $scopeConfig;
    }

    /**
     * Configures custom storage manager for testing
     */
    public function withStoreManager(StoreManager $storeManager): self
    {
        return new self($storeManager, $this->data);
    }

    /**
     * Adds configuration value in the specific store
     */
    public function withStoreValue(string $code, string $path, mixed $value): self
    {
        return new self(
            $this->storeManager,
            $this->data->withValue(
                sprintf('%s/%s', ScopeInterface::SCOPE_STORES, $code),
                $path,
                $value
            )
        );
    }

    /**
     * Adds configuration value in the specific website
     */
    public function withWebsiteValue(string $code, string $path, mixed $value): self
    {
        return new self(
            $this->storeManager,
            $this->data->withValue(
                sprintf('%s/%s', ScopeInterface::SCOPE_WEBSITES, $code),
                $path,
                $value
            )
        );
    }

    /**
     * Adds configuration value for default scope
     */
    public function withDefaultValue(string $path, mixed $value): self
    {
        return new self(
            $this->storeManager,
            $this->data->withValue(
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
                $path,
                $value
            )
        );
    }

    private function unifyScope(string $scopeType): string
    {
        return match ($scopeType) {
            ScopeInterface::SCOPE_WEBSITES, ScopeInterface::SCOPE_WEBSITE => ScopeInterface::SCOPE_WEBSITES,
            ScopeInterface::SCOPE_STORES, ScopeInterface::SCOPE_STORE => ScopeInterface::SCOPE_STORES,
            default => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
        };
    }

    /**
     * Returns merged configuration value for requested scope and path
     */
    public function getValue($path, $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scopeCode = null): mixed
    {
        $scopeType = $this->unifyScope($scopeType);
        if ($scopeCode instanceof AppScope) {
            $scopeCode = $scopeCode->getCode();
        }

        if ($scopeType === ScopeInterface::SCOPE_STORES) {
            $store = $this->storeManager->getStore($scopeCode);
            $scope = sprintf('%s/%s', ScopeInterface::SCOPE_STORES, $store->getCode());
            $fallbackValue = $this->getValue(
                $path,
                ScopeInterface::SCOPE_WEBSITE,
                $this->storeManager->getWebsite($store->getWebsiteId())->getCode()
            );
        } elseif ($scopeType === ScopeInterface::SCOPE_WEBSITES) {
            $scope = sprintf('%s/%s', ScopeInterface::SCOPE_WEBSITES, $this->resolveWebsiteCode($scopeCode));
            $fallbackValue = $this->getValue($path);
        } else {
            $scope = ScopeConfigInterface::SCOPE_TYPE_DEFAULT;
            $fallbackValue = null;
        }

        $value = $this->data->getValueByPath($scope, $path);

        if (is_array($value) && is_array($fallbackValue)) {
            return array_replace_recursive($fallbackValue, $value);
        }

        return $value ?? $fallbackValue;
    }

    /**
     * Resolves website scope code from null, numeric id, website object, or code string
     *
     * @param null|bool|int|string|\Magento\Store\Api\Data\WebsiteInterface $scopeCode
     */
    private function resolveWebsiteCode(mixed $scopeCode): string
    {
        if (is_string($scopeCode) && !is_numeric($scopeCode)) {
            return $scopeCode;
        }

        return $this->storeManager->getWebsite($scopeCode)->getCode();
    }

    /**
     * Checks if truthy value is set in the configuration
     */
    public function isSetFlag($path, $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scopeCode = null): bool
    {
        return !!$this->getValue($path, $scopeType, $scopeCode);
    }
}
