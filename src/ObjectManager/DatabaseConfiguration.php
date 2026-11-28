<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ResourceConnectionConfig;
use Magento\Framework\App\DeploymentConfig as MagentoDeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConfigInterface;
use Magento\Framework\App\ResourceConnection\ConnectionAdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql as PdoMysql;
use Magento\Framework\DB\Adapter\Pdo\MysqlFactory;
use Magento\Framework\DB\Adapter\SqlVersionProvider;
use Magento\Framework\DB\Logger\Quiet;
use Magento\Framework\DB\LoggerInterface;
use Magento\Framework\Model\ResourceModel\Type\Db\ConnectionFactory;
use Magento\Framework\Model\ResourceModel\Type\Db\ConnectionFactoryInterface;
use Magento\Framework\Model\ResourceModel\Type\Db\Pdo\Mysql;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Table;
use Magento\Framework\Setup\Declaration\Schema\Sharding;
use Psr\Log\LoggerInterface as PsrLoggerInterface;
use Psr\Log\NullLogger;

/**
 * Configures Magento ResourceConnection and database adapter dependencies
 */
final readonly class DatabaseConfiguration implements Configuration
{
    /**
     * Initializes database configuration
     *
     * @param string[] $shardingResources
     */
    private function __construct(
        private DeploymentConfig $deploymentConfig,
        private array $shardingResources = [],
    ) {
    }

    public static function new(DeploymentConfig $deploymentConfig): self
    {
        return new self($deploymentConfig);
    }

    /**
     * Configures additional sharding resource names alongside "default"
     */
    public function withSharding(string ...$resources): self
    {
        return new self($this->deploymentConfig, $resources);
    }

    public function configure(ObjectManager $objectManager): ObjectManager
    {
        return $objectManager
            ->withConfiguration(SelectConfiguration::new())
            ->withObject(MagentoDeploymentConfig::class, $this->deploymentConfig)
            ->withObject(DeploymentConfig::class, $this->deploymentConfig)
            ->withDefaultArguments(Sharding::class, [
                'resources' => ['default', ...$this->shardingResources],
            ])
            ->withAutowire(Sharding::class)
            ->withAutowire(ConnectionFactory::class)
            ->withAutowire(SqlVersionProvider::class)
            ->withAutowire(Table::class)
            ->withAutowire(PdoMysql::class)
            ->withAutoResolvedArgument(PdoMysql::class, 'dtoFactoriesTable', Table::class)
            ->withAutoResolvedArgument(PdoMysql::class, 'serializer', SerializerInterface::class)
            ->withAutoResolvedArgument(PdoMysql::class, 'logger', LoggerInterface::class)
            ->withFactory(
                ConnectionFactoryInterface::class,
                static fn (ObjectManager $objectManager, array $arguments) => $objectManager
                    ->create(ConnectionFactory::class, $arguments)
            )
            ->withDefaultObject(LoggerInterface::class, new Quiet())
            ->withDefaultObject(PsrLoggerInterface::class, new NullLogger())
            ->withDefaultObject(SerializerInterface::class, new Json())
            ->withAutowire(MysqlFactory::class)
            ->withFactory(
                ConnectionAdapterInterface::class,
                static fn (ObjectManager $objectManager, array $arguments) => $objectManager
                    ->create(Mysql::class, $arguments)
            )
            ->withAutoResolvedArgument(Mysql::class, 'mysqlFactory', MysqlFactory::class)
            ->withFactory(
                ConfigInterface::class,
                static fn (ObjectManager $objectManager) => $objectManager
                    ->create(ResourceConnectionConfig::class)
            )
            ->withAutowire(ResourceConnection::class);
    }
}
