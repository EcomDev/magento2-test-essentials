<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

/**
 * Represents tabular EXPLAIN output as a list of QueryPlanStep objects
 */
final readonly class QueryPlan
{
    /**
     * Initializes query plan
     *
     * @param list<QueryPlanStep> $steps
     */
    public function __construct(private array $steps)
    {
    }

    /**
     * Creates a QueryPlan from tabular EXPLAIN rows
     *
     * @param list<array<string, mixed>> $rows
     */
    public static function fromRows(array $rows): self
    {
        return new self(array_map(
            static fn (array $row): QueryPlanStep => QueryPlanStep::fromRow($row),
            $rows
        ));
    }

    /**
     * Returns all steps in execution order
     *
     * @return list<QueryPlanStep>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    /**
     * Returns steps matching a table name or alias
     *
     * @return list<QueryPlanStep>
     */
    public function step(string $tableOrAlias): array
    {
        return array_values(array_filter(
            $this->steps,
            static fn (QueryPlanStep $step): bool => $step->table() === $tableOrAlias
        ));
    }

    public function hasFullTableScan(): bool
    {
        foreach ($this->steps as $step) {
            if ($step->isFullTableScan()) {
                return true;
            }
        }

        return false;
    }

    public function usesIndex(string $table, ?string $index = null): bool
    {
        foreach ($this->step($table) as $step) {
            if ($step->key() === null) {
                continue;
            }

            if ($index === null || $step->key() === $index) {
                return true;
            }
        }

        return false;
    }
}
