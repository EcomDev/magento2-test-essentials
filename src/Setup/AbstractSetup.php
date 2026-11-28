<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Setup;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\SetupInterface;

/**
 * Base SetupInterface implementation backed by ResourceConnection
 *
 * @internal
 */
abstract class AbstractSetup implements SetupInterface
{
    public function __construct(protected readonly ResourceConnection $resourceConnection)
    {
    }

    public function getConnection(string $connectionName = ResourceConnection::DEFAULT_CONNECTION): AdapterInterface
    {
        return $this->resourceConnection->getConnection($connectionName);
    }

    public function setTable($tableName, $realTableName): self
    {
        $this->resourceConnection->setMappedTableName($tableName, $realTableName);

        return $this;
    }

    /**
     * Resolves table name with prefix
     *
     * @param string|string[] $tableName
     */
    public function getTable($tableName): string
    {
        return $this->resourceConnection->getTableName($tableName);
    }

    public function getTablePlaceholder($tableName): string
    {
        return $this->resourceConnection->getTablePlaceholder($tableName);
    }

    public function tableExists($table): bool
    {
        return $this->getConnection()->isTableExists($this->getTable($table));
    }

    public function run($sql): self
    {
        $this->getConnection()->query($sql);

        return $this;
    }

    public function startSetup(): self
    {
        $this->getConnection()->startSetup();

        return $this;
    }

    public function endSetup(): self
    {
        $this->getConnection()->endSetup();

        return $this;
    }
}
