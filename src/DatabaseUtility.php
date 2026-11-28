<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\Database\QueryPlan;
use EcomDev\Magento2TestEssentials\Database\TableDiff;
use EcomDev\Magento2TestEssentials\Database\TableSnapshot;
use LogicException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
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
     * @param array<int|string, scalar|null|array<scalar>> $conditions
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

            $this->applyConditions($select, $conditions);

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
     * @param array<int|string, scalar|null|array<scalar>> $conditions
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
     * Counts rows matching conditions
     *
     * @param array<int|string, scalar|null|array<scalar>> $conditions
     */
    public function countRows(
        string $tableName,
        array $conditions = [],
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): int {
        $connection = $this->connection($connectionName);
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName($tableName), ['COUNT(*)']);

        $this->applyConditions($select, $conditions);

        return (int)$connection->fetchOne($select);
    }

    /**
     * Checks whether at least one row matches conditions
     *
     * @param array<int|string, scalar|null|array<scalar>> $conditions
     */
    public function rowExists(
        string $tableName,
        array $conditions = [],
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): bool {
        $connection = $this->connection($connectionName);
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName($tableName), [new Expression('1')])
            ->limit(1);

        $this->applyConditions($select, $conditions);

        return (bool)$connection->fetchOne($select);
    }

    /**
     * Captures a snapshot of table rows for later diffing
     *
     * @param list<string> $columns
     * @param array<int|string, scalar|null|array<scalar>> $conditions
     * @param list<string> $order
     */
    public function snapshot(
        string $tableName,
        array $columns,
        array $conditions = [],
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION,
        array $order = []
    ): TableSnapshot {
        return new TableSnapshot(
            $this->tableData($tableName, $columns, $conditions, $connectionName, $order)
        );
    }

    /**
     * Captures table snapshots before and after executing callback and returns the diff
     *
     * @param list<string> $columns
     * @param callable(self): void $callback
     * @param array<int|string, scalar|null|array<scalar>> $conditions
     * @param list<string> $order
     */
    public function captureDiff(
        string $tableName,
        array $columns,
        callable $callback,
        array $conditions = [],
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION,
        array $order = []
    ): TableDiff {
        $before = $this->snapshot($tableName, $columns, $conditions, $connectionName, $order);
        $callback($this);
        $after = $this->snapshot($tableName, $columns, $conditions, $connectionName, $order);

        return $before->diff($after);
    }

    /**
     * Runs tabular EXPLAIN on a Select or SQL string and returns a QueryPlan value object
     */
    public function explain(
        Select|string $query,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): QueryPlan {
        $connection = $this->connection($connectionName);

        /**
         * Magento fetchAll returns list of associative EXPLAIN rows
         *
         * @var list<array<string, mixed>> $rows
         */
        $rows = $connection->fetchAll('EXPLAIN ' . $query);

        return QueryPlan::fromRows($rows);
    }

    /**
     * Applies Magento-style conditions (including list-style raw conditions) to a Select
     *
     * @param array<int|string, scalar|null|array<scalar>> $conditions
     */
    private function applyConditions(Select $select, array $conditions): void
    {
        foreach ($conditions as $condition => $value) {
            if (is_int($condition) && is_string($value)) {
                $select->where($value);
                continue;
            }

            // @phpstan-ignore-next-line
            $select->where($condition, $value);
        }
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
