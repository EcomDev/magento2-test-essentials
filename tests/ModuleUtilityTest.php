<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ModuleUtilityTest extends TestCase
{
    #[Test]
    public function findsFilePathInCatalogModule()
    {
        $this->assertEquals(
            realpath('vendor/magento/module-catalog/etc/db_schema.xml'),
            ModuleUtility::etcFile('Magento_Catalog', 'db_schema.xml')
        );
    }

    #[Test]
    public function findsNestedFilePathInEtcDirectory()
    {
        $this->assertEquals(
            realpath('vendor/magento/module-catalog/etc/frontend/di.xml'),
            ModuleUtility::etcFile('Magento_Catalog', 'frontend/di.xml')
        );
    }

    #[Test]
    public function errorsWhenFileDoesNotExist()
    {
        $this->expectException(InvalidArgumentException::class);

        ModuleUtility::etcFile('Magento_Catalog', 'some-unknown.xml');
    }

    #[Test]
    public function errorsWhenModuleIsNotRegistered()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Module Unknown_Module is not registered');

        ModuleUtility::etcFile('Unknown_Module', 'hosts');
    }

    #[Test]
    public function errorsWhenFileEscapesEtcDirectory()
    {
        $this->expectException(InvalidArgumentException::class);

        ModuleUtility::etcFile('Magento_Catalog', '../registration.php');
    }

    #[Test]
    public function errorsWhenPathIsDirectory()
    {
        $this->expectException(InvalidArgumentException::class);

        ModuleUtility::etcFile('Magento_Catalog', 'frontend');
    }
}
