<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\ObjectManager;

/**
 * Applies a reusable configuration preset to an ObjectManager instance
 */
interface Configuration
{
    public function configure(ObjectManager $objectManager): ObjectManager;
}
