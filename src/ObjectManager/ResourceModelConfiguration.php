<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\Event\EventManager;
use EcomDev\Magento2TestEssentials\ObjectManager;
use Magento\Framework\Data\Collection\Db\FetchStrategy\Query;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactory;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\Framework\Model\ResourceModel\Db\ObjectRelationProcessor;
use Magento\Framework\Model\ResourceModel\Db\TransactionManager;
use Magento\Framework\Model\ResourceModel\Db\TransactionManagerInterface;

/**
 * Configures Magento ResourceModel and Collection dependencies
 */
final readonly class ResourceModelConfiguration implements Configuration
{
    private const AUTOWIRED_CLASSES = [
        Context::class,
        TransactionManager::class,
        ObjectRelationProcessor::class,
        EntityFactory::class,
        Query::class,
    ];

    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    public function configure(ObjectManager $objectManager): ObjectManager
    {
        foreach (self::AUTOWIRED_CLASSES as $class) {
            $objectManager = $objectManager->withAutowire($class);
        }

        return $objectManager
            ->withFactory(
                TransactionManagerInterface::class,
                static fn (ObjectManager $objectManager, array $arguments) => $objectManager
                    ->create(TransactionManager::class, $arguments)
            )
            ->withFactory(
                EntityFactoryInterface::class,
                static fn (ObjectManager $objectManager, array $arguments) => $objectManager
                    ->create(EntityFactory::class, $arguments)
            )
            ->withFactory(
                FetchStrategyInterface::class,
                static fn (ObjectManager $objectManager, array $arguments) => $objectManager
                    ->create(Query::class, $arguments)
            )
            ->withDefaultObject(ManagerInterface::class, EventManager::new());
    }
}
