<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Setup;

use LogicException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;

/**
 * Lightweight ModuleDataSetupInterface implementation backed by ResourceConnection
 *
 * @internal
 */
final class ModuleDataSetup extends AbstractSetup implements ModuleDataSetupInterface
{
    public function __construct(
        ResourceConnection $resourceConnection,
        private readonly ManagerInterface $eventManager,
    ) {
        parent::__construct($resourceConnection);
    }

    /**
     * Fetches a row or single field value from a table
     *
     * @param string $table
     * @param string $idField
     * @param mixed $rowId
     * @param string|null $field
     * @param string|null $parentField
     * @param mixed $parentId
     *
     * @return mixed
     */
    public function getTableRow($table, $idField, $rowId, $field = null, $parentField = null, $parentId = 0)
    {
        $select = $this->getConnection()->select()
            ->from($this->getTable($table), $field === null ? '*' : [$field])
            ->where($idField . ' = ?', $rowId);

        if ($parentField !== null) {
            $select->where($parentField . ' = ?', $parentId);
        }

        return $field === null
            ? $this->getConnection()->fetchRow($select)
            : $this->getConnection()->fetchOne($select);
    }

    public function deleteTableRow($table, $idField, $rowId, $parentField = null, $parentId = 0): self
    {
        $conditions = [$idField . ' = ?' => $rowId];
        if ($parentField !== null) {
            $conditions[$parentField . ' = ?'] = $parentId;
        }

        $this->getConnection()->delete($this->getTable($table), $conditions);

        return $this;
    }

    /**
     * Updates a row in a table
     *
     * @param string $table
     * @param string $idField
     * @param mixed $rowId
     * @param string|array<string, mixed> $field
     * @param mixed $value
     * @param string|null $parentField
     * @param mixed $parentId
     */
    public function updateTableRow(
        $table,
        $idField,
        $rowId,
        $field,
        $value = null,
        $parentField = null,
        $parentId = 0
    ): self {
        $conditions = [$idField . ' = ?' => $rowId];
        if ($parentField !== null) {
            $conditions[$parentField . ' = ?'] = $parentId;
        }

        $data = is_array($field) ? $field : [$field => $value];
        $this->getConnection()->update($this->getTable($table), $data, $conditions);

        return $this;
    }

    public function getEventManager(): ManagerInterface
    {
        return $this->eventManager;
    }

    public function getFilesystem(): never
    {
        throw new LogicException('Filesystem is not configured in fake ModuleDataSetup');
    }

    /**
     * Unsupported migration setup stub
     *
     * @param array<string, mixed> $data
     */
    public function createMigrationSetup(array $data = []): never
    {
        throw new LogicException('MigrationSetup is not configured in fake ModuleDataSetup');
    }

    public function getSetupCache(): never
    {
        throw new LogicException('SetupCache is not configured in fake ModuleDataSetup');
    }
}
