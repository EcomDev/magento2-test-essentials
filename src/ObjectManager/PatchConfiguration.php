<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\Event\EventManager;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\Setup\ModuleDataSetup;
use EcomDev\Magento2TestEssentials\Setup\SchemaSetup;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

/**
 * Configures ModuleDataSetupInterface and SchemaSetupInterface for Data/Schema patch testing
 */
final readonly class PatchConfiguration implements Configuration
{
    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    public function configure(ObjectManager $objectManager): ObjectManager
    {
        return $objectManager
            ->withDefaultObject(ManagerInterface::class, EventManager::new())
            ->withFactory(
                ModuleDataSetupInterface::class,
                static fn (ObjectManager $objectManager): ModuleDataSetup => new ModuleDataSetup(
                    $objectManager->get(ResourceConnection::class),
                    $objectManager->get(ManagerInterface::class)
                )
            )
            ->withFactory(
                SchemaSetupInterface::class,
                static fn (ObjectManager $objectManager): SchemaSetup => new SchemaSetup(
                    $objectManager->get(ResourceConnection::class)
                )
            );
    }
}
