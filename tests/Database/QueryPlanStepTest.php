<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class QueryPlanStepTest extends TestCase
{
    #[Test]
    public function exposesStepProperties()
    {
        $step = new QueryPlanStep(
            'SIMPLE',
            'cpe',
            'const',
            ['PRIMARY', 'CATALOG_PRODUCT_ENTITY_SKU'],
            'PRIMARY',
            1,
            'Using index'
        );

        $this->assertSame('SIMPLE', $step->selectType());
        $this->assertSame('cpe', $step->table());
        $this->assertSame('const', $step->type());
        $this->assertSame(['PRIMARY', 'CATALOG_PRODUCT_ENTITY_SKU'], $step->possibleKeys());
        $this->assertSame('PRIMARY', $step->key());
        $this->assertSame(1, $step->rows());
        $this->assertSame('Using index', $step->extra());
    }

    #[Test]
    public function detectsFullTableScanWhenTypeIsAll()
    {
        $fullScan = QueryPlanStep::fromRow(['type' => 'ALL']);
        $indexScan = QueryPlanStep::fromRow(['type' => 'ref']);

        $this->assertTrue($fullScan->isFullTableScan());
        $this->assertFalse($indexScan->isFullTableScan());
    }
}
