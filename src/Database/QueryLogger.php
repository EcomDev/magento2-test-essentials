<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

use Magento\Framework\DB\Logger\Quiet;
use Magento\Framework\DB\LoggerInterface;

/**
 * Captures SQL queries executed through Magento's DB adapter for test assertions
 */
final class QueryLogger extends Quiet
{
    /**
     * Captured SQL queries
     *
     * @var list<string>
     */
    private array $queries = [];

    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    /**
     * Records executed SQL queries
     *
     * @param string $type
     * @param string $sql
     * @param array<mixed> $bind
     * @param mixed $result
     */
    public function logStats($type, $sql, $bind = [], $result = null): void
    {
        if ($type === LoggerInterface::TYPE_QUERY) {
            $this->queries[] = $sql;
        }
    }

    /**
     * Returns all captured SQL queries
     *
     * @return list<string>
     */
    public function queries(): array
    {
        return $this->queries;
    }

    /**
     * Returns captured DDL SQL queries
     *
     * @return list<string>
     */
    public function ddlQueries(): array
    {
        return $this->matching('/^\s*(ALTER|CREATE|DROP|RENAME|TRUNCATE)\b/i');
    }

    /**
     * Returns captured SQL queries matching a regular expression
     *
     * @return list<string>
     */
    public function matching(string $pattern): array
    {
        return array_values(array_filter(
            $this->queries,
            static fn (string $sql): bool => preg_match($pattern, $sql) === 1
        ));
    }

    /**
     * Clears captured queries
     */
    public function reset(): void
    {
        $this->queries = [];
    }
}
