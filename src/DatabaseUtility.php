<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use LogicException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use PDO;
use Throwable;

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
     * Executes callback inside a database transaction and always rolls back afterwards
     *
     * @param callable(self): T $callback
     *
     * @return   T
     * @template T
     */
    public function inTransaction(
        callable $callback,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): mixed {
        $connection = $this->connection($connectionName);
        $connection->beginTransaction();
        $thrown = false;

        try {
            return $callback($this);
        } catch (Throwable $exception) {
            $thrown = true;
            throw $exception;
        } finally {
            if ($this->dbConnection($connection)->inTransaction()) {
                $connection->rollBack();
            } elseif (!$thrown) {
                throw new LogicException('Transaction was implicitly committed before rollback');
            }
        }
    }

    /**
     * Executes callback with MySQL foreign key checks temporarily disabled
     *
     * @param callable(self): T $callback
     *
     * @return   T
     * @template T
     */
    public function withoutForeignKeyChecks(
        callable $callback,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): mixed {
        $connection = $this->connection($connectionName);
        $currentSetting = (int)$connection->fetchOne('SELECT @@FOREIGN_KEY_CHECKS');
        $statement = $connection->prepare('SET FOREIGN_KEY_CHECKS = ?');
        $statement->bindValue(1, 0, PDO::PARAM_INT);
        $statement->execute();

        try {
            return $callback($this);
        } finally {
            $statement->bindValue(1, $currentSetting, PDO::PARAM_INT);
            $statement->execute();
        }
    }

    /**
     * Truncates a table
     */
    public function truncateTable(
        string $tableName,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): void {
        $this->connection($connectionName)
            ->truncateTable($this->resourceConnection->getTableName($tableName));
    }

    /**
     * Deletes rows matching conditions and returns affected row count
     *
     * @param array<string, scalar|null|array<scalar>> $conditions
     */
    public function deleteRows(
        string $tableName,
        array $conditions = [],
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): int {
        return $this->connection($connectionName)
            ->delete($this->resourceConnection->getTableName($tableName), $conditions);
    }

    /**
     * Wrapper for connection retrieval with proper type hint
     *
     * @return Mysql
     */
    private function connection(string $connectionName): AdapterInterface
    {
        /**
         * Magento always returns MySQL connection
         *
         * @var Mysql $connection
         */
        $connection = $this->resourceConnection->getConnection($connectionName);
        return $connection;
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
        $connection = $this->dbConnection($adapter);
        $previousValue = (bool)$connection->getAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES);
        $connection->setAttribute(PDO\Mysql::ATTR_STRINGIFY_FETCHES, $value);

        return $previousValue;
    }

    /**
     * Returns underlying PDO connection from adapter
     *
     * @param Mysql $adapter
     */
    private function dbConnection(AdapterInterface $adapter): PDO
    {
        /**
         * Connection is always PDO in Magento
         *
         * @var PDO $pdoConnection
         */
        $pdoConnection = $adapter->getConnection();

        return $pdoConnection;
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
