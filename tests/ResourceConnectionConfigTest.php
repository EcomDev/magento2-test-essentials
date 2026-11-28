<?php

/**
 * Copyright © EcomDev B.V. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ResourceConnectionConfigTest extends TestCase
{
    #[Test]
    public function returnsMappedResourceConnectionName(): void
    {
        $deploymentConfig = DeploymentConfig::new()
            ->withDatabaseConnection('localhost', 'user', 'pass', 'sales_db', 'sales')
            ->withResourceConnection('custom_sales', 'sales');

        $config = new ResourceConnectionConfig($deploymentConfig);

        $this->assertEquals('sales', $config->getConnectionName('custom_sales'));
    }

    #[Test]
    public function fallsBackToConnectionWithSameName(): void
    {
        $deploymentConfig = DeploymentConfig::new()
            ->withDatabaseConnection('localhost', 'user', 'pass', 'checkout_db', 'checkout');

        $config = new ResourceConnectionConfig($deploymentConfig);

        $this->assertEquals('checkout', $config->getConnectionName('checkout'));
    }

    #[Test]
    public function fallsBackToDefaultConnection(): void
    {
        $config = new ResourceConnectionConfig(DeploymentConfig::new());

        $this->assertEquals('default', $config->getConnectionName('unknown'));
    }
}
