<?php

/**
 * Copyright © EcomDev B.V. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\Store\Store;
use EcomDev\Magento2TestEssentials\Store\StoreManager;
use EcomDev\Magento2TestEssentials\Store\Website;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ScopeInterface as AppScope;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;

class ScopeConfigTest extends TestCase
{
    #[Test]
    public function simpleDefaultValueRetrieval()
    {
        $this->assertEquals(
            'test',
            ScopeConfig::new()
                ->withDefaultValue('some/thing/enabled', 'test')
                ->getValue('some/thing/enabled')
        );
    }

    #[Test]
    public function defaultValueOverridenByWebsiteScope()
    {
        $this->assertEquals(
            'base_website_value',
            ScopeConfig::new()
                ->withStoreManager(
                    StoreManager::new()
                        ->withWebsite(
                            Website::new(1, 'base')
                        )
                )
                ->withDefaultValue('some/other/value', 'default_value')
                ->withWebsiteValue('base', 'some/other/value', 'base_website_value')
                ->withWebsiteValue('default', 'some/other/value', 'default_website_value')
                ->getValue('some/other/value', ScopeInterface::SCOPE_WEBSITE, 'base')
        );
    }

    #[Test]
    public function configurationValuesMergedFromRightStoreChain()
    {
        $this->assertEquals(
            [
                'path_one' => 'default_one_value',
                'path_two' => 'base_website_value',
                'path_three' => 'default_store_value',
            ],
            ScopeConfig::new()
                ->withStoreManager(
                    StoreManager::new()
                        ->withWebsite(
                            Website::new(1, 'base')
                        )
                        ->withStore(
                            Store::new(1, 'default')
                                ->withWebsite(1, 1)
                        )
                        ->withStore(
                            Store::new(2, 'english')
                                ->withWebsite(1, 1)
                        )
                )
                ->withDefaultValue('some/other/path_one', 'default_one_value')
                ->withDefaultValue('some/other/path_two', 'default_one_value')
                ->withDefaultValue('some/other/path_three', 'default_one_value')
                ->withWebsiteValue('base', 'some/other/path_two', 'base_website_value')
                ->withStoreValue('default', 'some/other/path_three', 'default_store_value')
                ->withStoreValue('english', 'some/other/path_three', 'eng_store_value')
                ->getValue('some/other', ScopeInterface::SCOPE_STORE, 'default')
        );
    }

    #[Test]
    public function mergesValuesOnlyIfBothPathsAreArraysOrOneIsNull()
    {
        $config = ScopeConfig::new()
            ->withStoreManager(
                StoreManager::new()
                    ->withWebsite(
                        Website::new(1, 'base')
                    )
                    ->withStore(
                        Store::new(1, 'default')
                            ->withWebsite(1, 1)
                    )
                    ->withStore(
                        Store::new(2, 'english')
                            ->withWebsite(1, 1)
                    )
            )
            ->withDefaultValue('some/other', 'default_one_value')
            ->withWebsiteValue('base', 'some/other/path_two', 'base_website_value')
            ->withStoreValue('default', 'some/other/path_three', 'default_store_value')
            ->withStoreValue('english', 'some/other', null);

        $this->assertEquals(
            [
                'path_two' => 'base_website_value',
                'path_three' => 'default_store_value',
            ],
            $config->getValue('some/other', ScopeInterface::SCOPE_STORE, 'default')
        );

        $this->assertEquals(
            [
                'path_two' => 'base_website_value'
            ],
            $config->getValue('some/other', ScopeInterface::SCOPE_STORE, 'english')
        );
    }

    #[Test]
    public function resolvesScopeIntoStringCode()
    {
        $config = ScopeConfig::new()
            ->withStoreManager(
                StoreManager::new()
                    ->withWebsite(
                        Website::new(1, 'base')
                    )
                    ->withStore(
                        Store::new(1, 'default')
                            ->withWebsite(1, 1)
                    )
                    ->withStore(
                        Store::new(2, 'english')
                            ->withWebsite(1, 1)
                    )
            )
            ->withWebsiteValue('base', 'some/other/path_two', 'base_website_value')
        ;
        $this->assertEquals(
            'base_website_value',
            $config->getValue(
                'some/other/path_two',
                ScopeInterface::SCOPE_STORE,
                new class implements AppScope {
                    public function getScopeId()
                    {
                    }

                    public function getCode()
                    {
                        return 'english';
                    }

                    public function getId()
                    {
                    }

                    public function getScopeType()
                    {
                    }

                    public function getScopeTypeName()
                    {
                    }

                    public function getName()
                    {
                    }
                }
            )
        );
    }

    #[Test]
    public function castsOnlyTruthyValuesInFlagCheck()
    {
        $config = ScopeConfig::new()
                ->withDefaultValue('some/flag/one', 'true')
                ->withDefaultValue('some/flag/two', '1')
                ->withDefaultValue('some/flag/three', '0')
                ->withDefaultValue('some/flag/four', 'false')
                ->withDefaultValue('some/flag/five', '')
        ;
        $this->assertEquals(
            [
                true,
                true,
                false,
                true,
                false
            ],
            [
                $config->isSetFlag('some/flag/one'),
                $config->isSetFlag('some/flag/two'),
                $config->isSetFlag('some/flag/three'),
                $config->isSetFlag('some/flag/four'),
                $config->isSetFlag('some/flag/five'),
            ]
        );
    }

    #[Test]
    #[DataProvider('combinations')]
    public function checkVariousPathCombinations(string $path, string $scope, string $scopeCode, mixed $expectedValue)
    {
        $config = ScopeConfig::new()
            ->withStoreManager(
                StoreManager::new()
                    ->withWebsite(
                        Website::new(1, 'base')
                    )
                    ->withStore(
                        Store::new(1, 'default')
                            ->withWebsite(1, 1)
                    )
                    ->withStore(
                        Store::new(2, 'english')
                            ->withWebsite(1, 1)
                    )
            )
            ->withDefaultValue('some/other', 'default_one_value')
            ->withWebsiteValue('base', 'some/other/path_two', 'base_website_value')
            ->withStoreValue('default', 'some/other/path_three', 'default_store_value')
            ->withStoreValue('english', 'some/other', null);

        $this->assertEquals(
            $expectedValue,
            $config->getValue($path, $scope, $scopeCode)
        );
    }

    public static function combinations()
    {
        return [
            ['some/other/path_three', ScopeInterface::SCOPE_STORE, 'default', 'default_store_value'],
            ['some/other', ScopeInterface::SCOPE_STORES, 'english', [
                'path_two' => 'base_website_value'
            ]],
            ['some/other/path_two', ScopeInterface::SCOPE_WEBSITE, 'base', 'base_website_value'],
            ['some/other/path_two', ScopeInterface::SCOPE_WEBSITES, 'default', null],
            ['some/other', ScopeConfigInterface::SCOPE_TYPE_DEFAULT, '', 'default_one_value'],
        ];
    }

    #[Test]
    public function resolvesCurrentStoreWhenScopeCodeIsNull()
    {
        $storeManager = StoreManager::new()
            ->withWebsite(Website::new(1, 'base'))
            ->withStore(Store::new(1, 'default')->withWebsite(1, 1))
            ->withStore(Store::new(2, 'english')->withWebsite(1, 1));
        $storeManager->setCurrentStore('english');

        $config = ScopeConfig::new()
            ->withStoreManager($storeManager)
            ->withDefaultValue('some/path', 'default_value')
            ->withStoreValue('english', 'some/path', 'english_value');

        $this->assertEquals(
            'english_value',
            $config->getValue('some/path', ScopeInterface::SCOPE_STORE)
        );
    }

    #[Test]
    public function resolvesCurrentWebsiteWhenScopeCodeIsNull()
    {
        $storeManager = StoreManager::new()
            ->withWebsite(Website::new(1, 'base'))
            ->withStore(Store::new(1, 'default')->withWebsite(1, 1))
            ->withStore(Store::new(2, 'english')->withWebsite(1, 1));
        $storeManager->setCurrentStore('english');

        $config = ScopeConfig::new()
            ->withStoreManager($storeManager)
            ->withDefaultValue('some/path', 'default_value')
            ->withWebsiteValue('base', 'some/path', 'base_value');

        $this->assertEquals(
            'base_value',
            $config->getValue('some/path', ScopeInterface::SCOPE_WEBSITE)
        );
    }

    #[Test]
    public function resolvesStoreValueByNumericStoreId()
    {
        $config = ScopeConfig::new()
            ->withStoreManager(
                StoreManager::new()
                    ->withWebsite(Website::new(1, 'base'))
                    ->withStore(Store::new(1, 'default')->withWebsite(1, 1))
                    ->withStore(Store::new(2, 'english')->withWebsite(1, 1))
            )
            ->withStoreValue('english', 'some/path', 'english_value');

        $this->assertEquals(
            'english_value',
            $config->getValue('some/path', ScopeInterface::SCOPE_STORE, 2)
        );
        $this->assertEquals(
            'english_value',
            $config->getValue('some/path', ScopeInterface::SCOPE_STORE, '2')
        );
    }

    #[Test]
    public function resolvesWebsiteValueByNumericWebsiteId()
    {
        $config = ScopeConfig::new()
            ->withStoreManager(
                StoreManager::new()
                    ->withWebsite(Website::new(1, 'base'))
            )
            ->withWebsiteValue('base', 'some/path', 'base_value');

        $this->assertEquals(
            'base_value',
            $config->getValue('some/path', ScopeInterface::SCOPE_WEBSITE, 1)
        );
        $this->assertEquals(
            'base_value',
            $config->getValue('some/path', ScopeInterface::SCOPE_WEBSITE, '1')
        );
    }

    #[Test]
    public function overwritesScalarPathWithNestedPathInSameScope()
    {
        $config = ScopeConfig::new()
            ->withDefaultValue('some/path', 'scalar_value')
            ->withDefaultValue('some/path/nested', 'nested_value');

        $this->assertEquals(
            ['nested' => 'nested_value'],
            $config->getValue('some/path')
        );
    }

    #[Test]
    public function returnsNullWhenTraversingThroughScalarValueWithNumericSegment()
    {
        $config = ScopeConfig::new()
            ->withDefaultValue('some/path', 'hello');

        $this->assertNull(
            $config->getValue('some/path/0')
        );
    }

    #[Test]
    public function hydratesFromDatabaseAndSupportsChainedOverrides()
    {
        $container = DbContainerBuilder::mysql()
            ->withMagentoVersion('2.4.9')
            ->build();

        $connectionSettings = $container->getConnectionSettings();
        $objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(
                DeploymentConfig::new()->withDatabaseConnection(
                    $connectionSettings->host,
                    $connectionSettings->user,
                    $connectionSettings->password,
                    $connectionSettings->database
                )
            )
        );

        $connection = $objectManager->get(ResourceConnection::class)->getConnection();
        $connection->insertMultiple('core_config_data', [
            [
                'scope' => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
                'scope_id' => 0,
                'path' => 'test_section/group/default_field',
                'value' => 'db_default',
            ],
            [
                'scope' => ScopeInterface::SCOPE_WEBSITES,
                'scope_id' => 1,
                'path' => 'test_section/group/website_field',
                'value' => 'db_website',
            ],
            [
                'scope' => ScopeInterface::SCOPE_STORES,
                'scope_id' => 1,
                'path' => 'test_section/group/store_field',
                'value' => 'db_store',
            ],
        ]);

        $scopeConfig = ScopeConfig::fromDatabase($objectManager)
            ->withDefaultValue('test_section/group/default_field', 'override_default');

        $this->assertEquals(
            [
                'default_field' => 'override_default',
                'website_field' => 'db_website',
                'store_field' => 'db_store',
            ],
            $scopeConfig->getValue('test_section/group', ScopeInterface::SCOPE_STORE, 'default')
        );
    }
}
