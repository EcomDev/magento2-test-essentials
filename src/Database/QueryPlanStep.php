<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

/**
 * Represents a single row from MySQL/MariaDB tabular EXPLAIN output
 */
final readonly class QueryPlanStep
{
    /**
     * Initializes query plan step
     *
     * @param list<string> $possibleKeys
     */
    public function __construct(
        private string $selectType,
        private ?string $table,
        private ?string $type,
        private array $possibleKeys,
        private ?string $key,
        private ?int $rows,
        private ?string $extra,
    ) {
    }

    /**
     * Creates a step from a tabular EXPLAIN row
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $possibleKeys = $row['possible_keys'] ?? null;
        $parsedPossibleKeys = is_string($possibleKeys) && $possibleKeys !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $possibleKeys)), static fn (string $k): bool => $k !== ''))
            : [];

        return new self(
            is_string($row['select_type'] ?? null) ? $row['select_type'] : '',
            is_string($row['table'] ?? null) ? $row['table'] : null,
            is_string($row['type'] ?? null) ? $row['type'] : null,
            $parsedPossibleKeys,
            is_string($row['key'] ?? null) ? $row['key'] : null,
            isset($row['rows']) && is_numeric($row['rows']) ? (int)$row['rows'] : null,
            is_string($row['Extra'] ?? null) ? $row['Extra'] : null,
        );
    }

    public function selectType(): string
    {
        return $this->selectType;
    }

    public function table(): ?string
    {
        return $this->table;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    /**
     * Returns candidate index names considered by the optimizer
     *
     * @return list<string>
     */
    public function possibleKeys(): array
    {
        return $this->possibleKeys;
    }

    public function key(): ?string
    {
        return $this->key;
    }

    public function rows(): ?int
    {
        return $this->rows;
    }

    public function extra(): ?string
    {
        return $this->extra;
    }

    public function isFullTableScan(): bool
    {
        return $this->type === 'ALL';
    }
}
