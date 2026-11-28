<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use PDO;

final readonly class DatabaseUtility
{
    private function __construct(private ResourceConnection $resourceConnection)
    {
    }

    public static function create(ObjectManager $objectManager): self
    {
        return new self(
            $objectManager->get(ResourceConnection::class)
        );
    }

    public function isTableExists(
        string $tableName,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): bool {
        return $this->connection($connectionName)
            ->isTableExists($this->resourceConnection->getTableName($tableName));
    }

    /**
     * Populate table with data
     *
     * @param list<string> $columns
     * @param list<list<scalar|null>> $data
     */
    public function populateTable(
        string $tableName,
        array $columns,
        array $data,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): void {
        if ($data === []) {
            return;
        }

        $this->connection($connectionName)
            ->insertArray(
                $this->resourceConnection->getTableName($tableName),
                $columns,
                $data
            );
    }

    /**
     * Fetches table data from table
     *
     * @param list<string> $columns
     * @param array<string, scalar|null|array<scalar>> $conditions
     * @param list<string> $order
     *
     * @return list<list<scalar|null>>
     */
    public function tableData(
        string $tableName,
        array $columns,
        array $conditions = [],
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION,
        array $order = []
    ): array {
        $connection = $this->connection($connectionName);
        $previousStringify = $this->disableStringify($connection);

        try {
            $select = $connection->select()
                ->from($this->resourceConnection->getTableName($tableName), $columns);

            foreach ($conditions as $condition => $value) {
                // @phpstan-ignore-next-line
                $select->where($condition, $value);
            }

            if ($order !== []) {
                $select->order($order);
            }

            $result = [];

            $statement = $connection->prepare((string)$select);
            $statement->execute();

            while ($row = $statement->fetch(PDO\Mysql::FETCH_NUM)) {
                $result[] = $row;
            }

            return $result;
        } finally {
            $this->restoreStringify($connection, $previousStringify);
        }
    }

    /**
     * Wrapper for connection retrieval with proper type hint
     *
     * @return Mysql
     */
    private function connection(string $connectionName): AdapterInterface
    {
        // @phpstan-ignore-next-line
        return $this->resourceConnection->getConnection($connectionName);
    }

    /**
     * Makes connection preserve type of fetched data and returns previous stringify value
     *
     * @param Mysql $adapter
     */
    private function disableStringify(AdapterInterface $adapter): bool
    {
        return $this->stringifyAttribute($adapter, false);
    }

    /**
     * Sets stringify attribute on adapter and returns previous value
     *
     * @param Mysql $adapter
     */
    private function stringifyAttribute(AdapterInterface $adapter, bool $value): bool
    {
        $connection = $this->pdo($adapter);
        $previousValue = (bool)$connection->getAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES);
        $connection->setAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES, $value);

        return $previousValue;
    }

    /**
     * Returns underlying PDO connection from adapter
     *
     * @param Mysql $adapter
     */
    private function pdo(AdapterInterface $adapter): PDO
    {
        // @phpstan-ignore-next-line
        return $adapter->getConnection();
    }

    /**
     * Restore previous stringify behavior on adapter
     *
     * @param Mysql $adapter
     */
    private function restoreStringify(AdapterInterface $adapter, bool $previousValue): void
    {
        $this->stringifyAttribute($adapter, $previousValue);
    }
}
