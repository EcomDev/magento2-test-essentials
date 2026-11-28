<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use Magento\Framework\Setup\Declaration\Schema\Sharding;

final class IntegrationUtility
{
    public static function withSetupDatabaseObjects(
        ObjectManager $objectManager,
        DeploymentConfig $deploymentConfig
    ): ObjectManager {
        return $objectManager->withConfiguration(
            DatabaseConfiguration::new($deploymentConfig)
        );
    }

    public static function setupDatabaseObjects(DeploymentConfig $deploymentConfig): ObjectManager
    {
        return self::withSetupDatabaseObjects(ObjectManager::new(), $deploymentConfig);
    }

    /**
     * Configure sharding for database connections
     *
     * @param string[] $resources
     */
    public static function configureSharding(ObjectManager $objectManager, array $resources = []): ObjectManager
    {
        return $objectManager->withDefaultArguments(Sharding::class, [
            'resources' => ['default', ...$resources]
        ]);
    }
}
