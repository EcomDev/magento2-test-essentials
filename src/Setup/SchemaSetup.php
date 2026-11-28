<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Setup;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

/**
 * Lightweight SchemaSetupInterface implementation backed by ResourceConnection
 *
 * @internal
 */
final class SchemaSetup extends AbstractSetup implements SchemaSetupInterface
{
    /**
     * Generates index name for table fields
     *
     * @param string $tableName
     * @param string|string[] $fields
     * @param string $indexType
     */
    public function getIdxName($tableName, $fields, $indexType = AdapterInterface::INDEX_TYPE_INDEX): string
    {
        return $this->resourceConnection->getIdxName(
            $tableName,
            $fields,
            $indexType !== '' ? $indexType : AdapterInterface::INDEX_TYPE_INDEX
        );
    }

    public function getFkName($priTableName, $priColumnName, $refTableName, $refColumnName): string
    {
        return $this->resourceConnection->getFkName($priTableName, $priColumnName, $refTableName, $refColumnName);
    }
}
