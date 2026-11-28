<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

/**
 * Represents added and removed rows between two TableSnapshot instances
 */
final readonly class TableDiff
{
    /**
     * Initializes table diff
     *
     * @param list<list<scalar|null>> $added
     * @param list<list<scalar|null>> $removed
     */
    public function __construct(
        private array $added,
        private array $removed,
    ) {
    }

    /**
     * Returns rows present in the later snapshot but not the earlier one
     *
     * @return list<list<scalar|null>>
     */
    public function added(): array
    {
        return $this->added;
    }

    /**
     * Returns rows present in the earlier snapshot but not the later one
     *
     * @return list<list<scalar|null>>
     */
    public function removed(): array
    {
        return $this->removed;
    }

    public function isEmpty(): bool
    {
        return $this->added === [] && $this->removed === [];
    }
}
