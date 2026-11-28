<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use Magento\Framework\App\ResourceConnection\ConfigInterface;

final class ResourceConnectionConfig implements ConfigInterface
{
    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    public function getConnectionName($resourceName)
    {
        $connectionName = $this->deploymentConfig->get('resource/' . $resourceName . '/connection');
        if (is_string($connectionName) && $connectionName !== '') {
            return $connectionName;
        }

        if ($this->deploymentConfig->get('db/connection/' . $resourceName)) {
            return $resourceName;
        }

        return 'default';
    }
}
