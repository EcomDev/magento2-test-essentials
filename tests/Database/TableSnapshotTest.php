<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TableSnapshotTest extends TestCase
{
    #[Test]
    public function exposesCapturedRows()
    {
        $snapshot = new TableSnapshot([[1, 'default']]);

        $this->assertSame([[1, 'default']], $snapshot->rows());
    }

    #[Test]
    public function computesDiffWithTrailingAddedAndRemovedRows()
    {
        $before = new TableSnapshot([['a'], ['b'], ['d']]);
        $withTrailingAdded = new TableSnapshot([['b'], ['c'], ['e']]);

        $diff = $before->diff($withTrailingAdded);
        $this->assertFalse($diff->isEmpty());
        $this->assertSame([['c'], ['e']], $diff->added());
        $this->assertSame([['a'], ['d']], $diff->removed());

        $withTrailingRemoved = new TableSnapshot([['a']]);
        $removedDiff = $before->diff($withTrailingRemoved);
        $this->assertSame([], $removedDiff->added());
        $this->assertSame([['b'], ['d']], $removedDiff->removed());
    }

    #[Test]
    public function reportsEmptyDiffWhenSnapshotsMatch()
    {
        $before = new TableSnapshot([['a'], ['b']]);
        $after = new TableSnapshot([['a'], ['b']]);

        $diff = $before->diff($after);

        $this->assertTrue($diff->isEmpty());
        $this->assertSame([], $diff->added());
        $this->assertSame([], $diff->removed());
    }
}
