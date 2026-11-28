<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Schema;

use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaReaderInterface;

/**
 * Decorates a DbSchemaReaderInterface to restrict table discovery to target tables
 *
 * @internal
 */
final readonly class FilteredDbSchemaReader implements DbSchemaReaderInterface
{
    /**
     * Initializes reader filtered to target tables
     *
     * @param string[] $allowedTables
     */
    public function __construct(
        private DbSchemaReaderInterface $inner,
        private array $allowedTables
    ) {
    }

    /**
     * Returns table options from inner reader
     *
     * @return array<string, mixed>
     */
    public function getTableOptions($tableName, $resource)
    {
        return $this->inner->getTableOptions($tableName, $resource);
    }

    /**
     * Returns column definitions from inner reader
     *
     * @return array<string, array<string, mixed>>
     */
    public function readColumns($tableName, $resource)
    {
        return $this->inner->readColumns($tableName, $resource);
    }

    /**
     * Returns index definitions from inner reader
     *
     * @return array<string, array<string, mixed>>
     */
    public function readIndexes($tableName, $resource)
    {
        return $this->inner->readIndexes($tableName, $resource);
    }

    /**
     * Returns foreign key references from inner reader
     *
     * @return array<string, array<string, mixed>>
     */
    public function readReferences($tableName, $resource)
    {
        return $this->inner->readReferences($tableName, $resource);
    }

    /**
     * Returns constraint definitions from inner reader
     *
     * @return array<string, array<string, mixed>>
     */
    public function readConstraints($tableName, $resource)
    {
        return $this->inner->readConstraints($tableName, $resource);
    }

    /**
     * Returns only the target tables for schema diffing
     *
     * @return list<string>
     */
    public function readTables($resource)
    {
        return array_values(array_intersect($this->inner->readTables($resource), $this->allowedTables));
    }
}
