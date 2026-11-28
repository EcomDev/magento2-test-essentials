<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\Event\EventManager;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Magento\Framework\Model\ResourceModel\Db\Context;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ResourceModelConfigurationTest extends TestCase
{
    private static ?DbContainer $container;

    private ObjectManager $objectManager;

    public static function setUpBeforeClass(): void
    {
        self::$container = DbContainerBuilder::mysql()
            ->withMagentoVersion('2.4.9')
            ->build();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $connection = self::$container->getConnectionSettings();
        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(
                DeploymentConfig::new()
                    ->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database
                    )
            ),
            ResourceModelConfiguration::new()
        );
    }

    #[Test]
    public function loadsRowsUsingAbstractDbResourceModel()
    {
        $resource = new class ($this->objectManager->get(Context::class)) extends AbstractDb {
            // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
            protected function _construct(): void
            {
                $this->_init('store', 'store_id');
            }
        };

        $model = new class ($this->objectManager->get(ManagerInterface::class)) extends AbstractModel {
            public function __construct(ManagerInterface $eventManager)
            {
                $this->_eventManager = $eventManager;
            }
        };
        $resource->load($model, 1);

        $this->assertSame('default', $model->getData('code'));
    }

    #[Test]
    public function loadsItemsUsingAbstractCollectionAndDispatchesEvents()
    {
        $resource = new class ($this->objectManager->get(Context::class)) extends AbstractDb {
            // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
            protected function _construct(): void
            {
                $this->_init('store', 'store_id');
            }
        };

        $collection = new class (
            $this->objectManager->get(EntityFactoryInterface::class),
            $this->objectManager->get(LoggerInterface::class),
            $this->objectManager->get(FetchStrategyInterface::class),
            $this->objectManager->get(ManagerInterface::class),
            null,
            $resource,
        ) extends AbstractCollection {
            // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
            protected function _construct(): void
            {
                $this->_init(DataObject::class, AbstractDb::class);
            }
        };

        $this->assertCount(2, $collection->getItems());

        $eventManager = $this->objectManager->get(ManagerInterface::class);
        $this->assertInstanceOf(EventManager::class, $eventManager);
        $this->assertTrue($eventManager->hasDispatched('core_collection_abstract_load_before'));
    }
}
