<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PatchUtilityTest extends TestCase
{
    private static ?DbContainer $container;

    private ObjectManager $objectManager;
    private DatabaseUtility $databaseUtility;
    private PatchUtility $patchUtility;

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
            )
        );

        $this->databaseUtility = DatabaseUtility::create($this->objectManager);
        $this->patchUtility = PatchUtility::create($this->objectManager);
    }

    #[Test]
    public function appliesAndRevertsDataPatch()
    {
        $configuredObjectManager = $this->objectManager->withConfiguration(
            ObjectManager\PatchConfiguration::new()
        );
        $moduleDataSetup = $configuredObjectManager->get(ModuleDataSetupInterface::class);

        $patch = new class ($moduleDataSetup) implements DataPatchInterface, PatchRevertableInterface {
            public function __construct(private ModuleDataSetupInterface $moduleDataSetup)
            {
            }

            public function apply()
            {
                $this->moduleDataSetup->getConnection()->insert(
                    $this->moduleDataSetup->getTable('core_config_data'),
                    ['scope' => 'default', 'scope_id' => 0, 'path' => 'test/patch/key', 'value' => 'applied']
                );

                return $this;
            }

            public function revert()
            {
                $this->moduleDataSetup->getConnection()->delete(
                    $this->moduleDataSetup->getTable('core_config_data'),
                    ['path = ?' => 'test/patch/key']
                );
            }

            public static function getDependencies()
            {
                return [];
            }

            public function getAliases()
            {
                return [];
            }
        };

        $this->patchUtility->apply($patch);
        $this->assertTrue($this->databaseUtility->rowExists('core_config_data', ['path = ?' => 'test/patch/key']));

        $this->patchUtility->revert($patch);
        $this->assertFalse($this->databaseUtility->rowExists('core_config_data', ['path = ?' => 'test/patch/key']));
    }
}
