<?php

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbConnectionSettings;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\LoggerInterface;
use Magento\Framework\DB\Logger\Quiet;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Setup\Declaration\Schema\Sharding;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface as PsrLoggerInterface;
use Psr\Log\NullLogger;

class IntegrationUtilityTest extends TestCase
{
    #[Test]
    public function createsDefaultConnectionConfiguredResourceModel()
    {
        $connection = $this->connectionSettings();
        $objectManager = IntegrationUtility::setupDatabaseObjects(
            DeploymentConfig::new()
                ->withDatabaseConnection(
                    $connection->host,
                    $connection->user,
                    $connection->password,
                    $connection->database
                )
        );

        /* @var ResourceConnection $resourceConnection */
        $resourceConnection = $objectManager->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();
        $select = $connection->select()
            ->from($resourceConnection->getTableName('catalog_product_entity'), ['type_id', 'count(entity_id)'])
            ->group('type_id');

        $this->assertEquals(
            [
                'simple' => 1891,
                'grouped' => 1,
                'configurable' => 147,
                'bundle' => 1
            ],
            $connection->fetchPairs($select)
        );
    }

    #[Test]
    public function createsResourceConnectionsWithCustomNames()
    {
        $connection = $this->connectionSettings();

        $objectManager = IntegrationUtility::setupDatabaseObjects(
            DeploymentConfig::new()
                ->withDatabaseConnection(
                    $connection->host,
                    $connection->user,
                    $connection->password,
                    $connection->database
                )
                ->withDatabaseConnection(
                    $connection->host,
                    $connection->user,
                    $connection->password,
                    $connection->database,
                    'indexer'
                )
        );

        $resourceConnection = $objectManager->get(ResourceConnection::class);

        $defaultConnection = $resourceConnection->getConnection();
        $indexerConnection = $resourceConnection->getConnection('indexer');
        $anotherConnection = $resourceConnection->getConnection('another');

        $this->assertSame($defaultConnection, $anotherConnection);
        $this->assertNotSame($defaultConnection, $indexerConnection);
    }

    #[Test]
    public function allowsSpecifyingCustomSharding()
    {
        $connection = $this->connectionSettings();

        $objectManager = IntegrationUtility::configureSharding(
            IntegrationUtility::setupDatabaseObjects(
                DeploymentConfig::new()
                    ->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database
                    )
                    ->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database,
                        'quote'
                    )
            ),
            ['quote', 'sales']
        );

        $sharding = $objectManager->get(Sharding::class);

        $this->assertSame(
            ['default', 'quote'],
            $sharding->getResources()
        );
    }

    #[Test]
    public function autoDetectsConnectionCharsetAndCollation()
    {
        $connection = $this->connectionSettings();
        $objectManager = IntegrationUtility::setupDatabaseObjects(
            DeploymentConfig::new()
                ->withDatabaseConnection(
                    $connection->host,
                    $connection->user,
                    $connection->password,
                    $connection->database
                )
        );

        $adapter = $objectManager->get(ResourceConnection::class)->getConnection();

        $this->assertEquals(
            [
                'character_set_client' => 'utf8mb4',
                'character_set_connection' => 'utf8mb4',
                'character_set_results' => 'utf8mb4',
                'collation_connection' => 'utf8mb4_general_ci',
            ],
            $adapter->fetchPairs(
                $adapter->quoteInto(
                    'SHOW SESSION VARIABLES WHERE Variable_name IN (?)',
                    [
                        'character_set_client',
                        'character_set_connection',
                        'character_set_results',
                        'collation_connection',
                    ]
                )
            )
        );
    }

    #[Test]
    public function preservesPreRegisteredServicesWhenSettingUpDatabaseObjects()
    {
        $customDbLogger = new Quiet();
        $customPsrLogger = new NullLogger();
        $customSerializer = new Json();

        $objectManager = IntegrationUtility::withSetupDatabaseObjects(
            ObjectManager::new()
                ->withObject(LoggerInterface::class, $customDbLogger)
                ->withObject(PsrLoggerInterface::class, $customPsrLogger)
                ->withObject(SerializerInterface::class, $customSerializer),
            DeploymentConfig::new()
        );

        $this->assertSame($customDbLogger, $objectManager->get(LoggerInterface::class));
        $this->assertSame($customPsrLogger, $objectManager->get(PsrLoggerInterface::class));
        $this->assertSame($customSerializer, $objectManager->get(SerializerInterface::class));
    }

    #[Test]
    public function configuresShardingViaDatabaseConfiguration()
    {
        $connection = $this->connectionSettings();

        $objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(
                DeploymentConfig::new()
                    ->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database
                    )
                    ->withDatabaseConnection(
                        $connection->host,
                        $connection->user,
                        $connection->password,
                        $connection->database,
                        'quote'
                    )
            )->withSharding('quote', 'sales')
        );

        $sharding = $objectManager->get(Sharding::class);

        $this->assertSame(
            ['default', 'quote'],
            $sharding->getResources()
        );
    }

    private function connectionSettings(): DbConnectionSettings
    {
        $container = DbContainerBuilder::mysql()
            ->withSampleData()
            ->shared('utility');

        return $container->getConnectionSettings();
    }
}
