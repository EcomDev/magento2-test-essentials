<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

/**
 * Immutable snapshot of table rows
 */
final readonly class TableSnapshot
{
    /**
     * Initializes table snapshot with captured rows
     *
     * @param list<list<scalar|null>> $rows
     */
    public function __construct(private array $rows)
    {
    }

    /**
     * Returns captured positional rows
     *
     * @return list<list<scalar|null>>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * Computes diff against a later snapshot using a single sorted-merge pass
     */
    public function diff(self $after): TableDiff
    {
        $beforeCount = count($this->rows);
        $afterCount = count($after->rows);
        $beforeIndex = 0;
        $afterIndex = 0;
        $added = [];
        $removed = [];

        while ($beforeIndex < $beforeCount && $afterIndex < $afterCount) {
            $comparison = $this->rows[$beforeIndex] <=> $after->rows[$afterIndex];

            if ($comparison === 0) {
                $beforeIndex++;
                $afterIndex++;
            } elseif ($comparison < 0) {
                $removed[] = $this->rows[$beforeIndex++];
            } else {
                $added[] = $after->rows[$afterIndex++];
            }
        }

        while ($beforeIndex < $beforeCount) {
            $removed[] = $this->rows[$beforeIndex++];
        }

        while ($afterIndex < $afterCount) {
            $added[] = $after->rows[$afterIndex++];
        }

        return new TableDiff($added, $removed);
    }
}
