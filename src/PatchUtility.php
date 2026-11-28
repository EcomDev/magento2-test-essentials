<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\PatchConfiguration;
use Magento\Framework\Setup\Patch\PatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

/**
 * Executes Magento Data and Schema patches in tests
 */
final readonly class PatchUtility
{
    private function __construct(private ObjectManager $objectManager)
    {
    }

    public static function create(ObjectManager $objectManager): self
    {
        return new self(
            $objectManager->withConfiguration(PatchConfiguration::new())
        );
    }

    public function apply(PatchInterface ...$patches): void
    {
        $setup = $this->objectManager->get(SchemaSetupInterface::class);
        foreach ($patches as $patch) {
            $setup->startSetup();
            $patch->apply();
            $setup->endSetup();
        }
    }

    public function revert(PatchRevertableInterface ...$patches): void
    {
        $setup = $this->objectManager->get(SchemaSetupInterface::class);
        foreach ($patches as $patch) {
            $setup->startSetup();
            $patch->revert();
            $setup->endSetup();
        }
    }
}
