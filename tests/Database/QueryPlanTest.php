<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class QueryPlanTest extends TestCase
{
    #[Test]
    public function parsesTabularExplainRowIntoStep()
    {
        $plan = QueryPlan::fromRows([
            [
                'select_type' => 'SIMPLE',
                'table' => 'cpe',
                'type' => 'const',
                'possible_keys' => 'PRIMARY, CATALOG_PRODUCT_ENTITY_SKU',
                'key' => 'PRIMARY',
                'rows' => '1',
                'Extra' => 'Using index',
            ],
        ]);

        $this->assertEquals(
            new QueryPlanStep(
                'SIMPLE',
                'cpe',
                'const',
                ['PRIMARY', 'CATALOG_PRODUCT_ENTITY_SKU'],
                'PRIMARY',
                1,
                'Using index'
            ),
            $plan->steps()[0]
        );
    }

    #[Test]
    public function filtersStepsByTableOrAlias()
    {
        $plan = QueryPlan::fromRows([
            ['table' => 'cpe', 'type' => 'const'],
            ['table' => 'cpev', 'type' => 'ALL'],
        ]);

        $this->assertCount(1, $plan->step('cpev'));
        $this->assertSame('cpev', $plan->step('cpev')[0]->table());
    }

    #[Test]
    public function detectsFullTableScanWhenAnyStepUsesTypeAll()
    {
        $plan = QueryPlan::fromRows([
            ['table' => 'cpe', 'type' => 'const'],
            ['table' => 'cpev', 'type' => 'ALL'],
        ]);

        $this->assertTrue($plan->hasFullTableScan());
    }

    #[Test]
    public function reportsNoFullTableScanWhenAllStepsUseIndexes()
    {
        $plan = QueryPlan::fromRows([
            ['table' => 'store', 'type' => 'ref', 'key' => 'STORE_CODE'],
        ]);

        $this->assertFalse($plan->hasFullTableScan());
    }

    #[Test]
    public function checksWhetherTableUsesAnyIndexOrSpecificIndex()
    {
        $plan = QueryPlan::fromRows([
            ['table' => 'cpe', 'key' => 'PRIMARY'],
            ['table' => 'cpev', 'key' => null],
        ]);

        $this->assertTrue($plan->usesIndex('cpe'));
        $this->assertTrue($plan->usesIndex('cpe', 'PRIMARY'));
        $this->assertFalse($plan->usesIndex('cpe', 'CATALOG_PRODUCT_ENTITY_SKU'));
        $this->assertFalse($plan->usesIndex('cpev'));
    }
}
