<?php

/**
 * Copyright © EcomDev B.V. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\Configuration;
use InvalidArgumentException;
use LogicException;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ObjectManagerTest extends TestCase
{
    #[Test]
    public function returnsSelfWhenObjectManagerInterfaceRequested()
    {
        $objectManager = ObjectManager::new();

        $this->assertSame($objectManager, $objectManager->get(ObjectManagerInterface::class));
    }

    #[Test]
    public function instantiatesComplexObjectFromCoreWithoutInvokingConstructor()
    {
        $objectManager = ObjectManager::new();

        $this->assertInstanceOf(Product::class, $objectManager->get(Product::class));
    }

    #[Test]
    public function createsDependenciesFromArguments()
    {
        $objectManager = ObjectManager::new();

        $this->assertEquals(
            new DataObject(['key1' => 'value1']),
            $objectManager->create(DataObject::class, ['data' => ['key1' => 'value1']])
        );
    }

    #[Test]
    public function createsDependencyWithComplexArgumentsAutomaticallyResolved()
    {
        $objectManager = ObjectManager::new();

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo()),
            $objectManager->create(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function createsObjectWithoutConstructor()
    {
        $objectManger = ObjectManager::new();
        $this->assertEquals(new DependencyOne(), $objectManger->create(DependencyOne::class));
    }

    #[Test]
    public function createsInstanceOnlyOnceOnGet()
    {
        $objectManager = ObjectManager::new();

        $this->assertSame(
            $objectManager->get(DependencyOne::class),
            $objectManager->get(DependencyOne::class)
        );
    }

    #[Test]
    public function createsNewInstanceEachTimeOnCreate()
    {
        $objectManager = ObjectManager::new();

        $this->assertNotSame(
            $objectManager->create(DependencyOne::class),
            $objectManager->create(DependencyOne::class)
        );
    }

    #[Test]
    public function errorsOnConfigurationArrayChange()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Fake ObjectManager does not support native configure');
        ObjectManager::new()->configure([]);
    }

    #[Test]
    public function usesProvidedInstanceWhenGettingType()
    {
        $instance = new DependencyOne();

        $objectManager = ObjectManager::new()
            ->withObject(DependencyOne::class, $instance);

        $this->assertEquals($instance, $objectManager->get(DependencyOne::class));
    }

    #[Test]
    public function usesProvidedInstanceWhenCreatingTypeWithItAsDependency()
    {
        $instanceOne = new DependencyOne();
        $instanceTwo = new DependencyTwo();

        $objectManager = ObjectManager::new()
            ->withObject(DependencyOne::class, $instanceOne)
            ->withObject(DependencyTwo::class, $instanceTwo);

        $objectWithDependency = new ObjectWithDependencyOneAndTwo($instanceOne, $instanceTwo);
        $objectWithDependency->assertSame(
            $objectManager->create(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function usesCustomFactoryForObjectCreation()
    {
        $objectManager = ObjectManager::new()
            ->withFactory(
                ObjectWithDependencyOneAndTwo::class,
                fn (ObjectManagerInterface $objectManager, array $arguments) => new ObjectWithDependencyOneAndTwo(
                    $objectManager->get(DependencyOne::class),
                    $objectManager->get(DependencyTwo::class),
                    $arguments['someText'] ?? 'factoryText'
                )
            );

        $this->assertEquals(
            [
                new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'factoryText'),
                new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'my_custom_text'),
            ],
            [
                $objectManager->create(ObjectWithDependencyOneAndTwo::class),
                $objectManager->create(ObjectWithDependencyOneAndTwo::class, ['someText' => 'my_custom_text'])
            ]
        );
    }

    #[Test]
    public function passesDefaultArgumentsToFactoryMethod()
    {
        $objectManager = ObjectManager::new()
            ->withDefaultArguments(ObjectWithDependencyOneAndTwo::class, ['someText' => 'defaultText'])
            ->withFactory(
                ObjectWithDependencyOneAndTwo::class,
                fn (ObjectManagerInterface $objectManager, array $arguments) => new ObjectWithDependencyOneAndTwo(
                    $objectManager->get(DependencyOne::class),
                    $objectManager->get(DependencyTwo::class),
                    $arguments['someText'] ?? 'factoryText'
                )
            );

        $this->assertEquals(
            [
                new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'defaultText'),
                new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'my_custom_text'),
            ],
            [
                $objectManager->create(ObjectWithDependencyOneAndTwo::class),
                $objectManager->create(ObjectWithDependencyOneAndTwo::class, ['someText' => 'my_custom_text'])
            ]
        );
    }

    #[Test]
    public function usesCustomFactoryForSharedObjectCreation()
    {
        $objectManager = ObjectManager::new()
            ->withFactory(
                ObjectWithDependencyOneAndTwo::class,
                function (ObjectManagerInterface $objectManager, array $arguments) {
                    return new ObjectWithDependencyOneAndTwo(
                        $objectManager->get(DependencyOne::class),
                        $objectManager->get(DependencyTwo::class),
                        'sharedObject'
                    );
                }
            );

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'sharedObject'),
            $objectManager->get(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function usesDefaultArgumentsForObjectCreation()
    {
        $objectManager = ObjectManager::new()
            ->withDefaultArguments(ObjectWithDependencyOneAndTwo::class, [
                'someText' => 'Text from default arguments',
            ]);

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'Text from default arguments'),
            $objectManager->create(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function creationOfObjectWithScalarArgumentFailsWhenNoValueProvided()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains("Argument \$someString is required");

        $objectManager = ObjectManager::new();
        $objectManager->create(DependencyWithStringArgument::class);
    }

    #[Test]
    public function allowsAutowiringOfArguments()
    {
        $objectManager = ObjectManager::new()
            ->withAutowire(ObjectWithDependencyOneAndTwo::class)
            ->withDefaultArguments(ObjectWithDependencyOneAndTwo::class, [
                'someText' => 'defaultText',
            ]);

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'defaultText'),
            $objectManager->get(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function allowsAutoResolvedParameters()
    {
        $dependencyTwo = new class extends DependencyTwo
        {
        };

        $objectManager = ObjectManager::new()
            ->withAutowire(ObjectWithOptionalDependencyTwo::class)
            ->withObject(DependencyTwo::class, $dependencyTwo)
            ->withAutoResolvedArgument(ObjectWithOptionalDependencyTwo::class, 'dependencyTwo', DependencyTwo::class);

        $this->assertEquals(
            new ObjectWithOptionalDependencyTwo(new DependencyOne(), $dependencyTwo),
            $objectManager->get(ObjectWithOptionalDependencyTwo::class)
        );
    }

    #[Test]
    public function doesNotAllowUnionTypesAutoResolving()
    {
        $objectManager = ObjectManager::new()
            ->withAutowire(ObjectWithUnionType::class);

        $this->expectException(InvalidArgumentException::class);
        $objectManager->get(ObjectWithUnionType::class);
    }

    #[Test]
    public function doesNotAllowIntersectTypesAutoResolving()
    {
        $objectManager = ObjectManager::new()
            ->withAutowire(ObjectWithIntersectionType::class);

        $this->expectException(InvalidArgumentException::class);
        $objectManager->get(ObjectWithIntersectionType::class);
    }

    #[Test]
    public function createAutoWiredObject()
    {
        $dependency = ObjectManager::new()->createAutowiredObject(ObjectWithDependencyOneAndTwo::class, []);

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo()),
            $dependency
        );
    }

    #[Test]
    public function allowsPassingExplicitNullForNullableArgument()
    {
        $objectManager = ObjectManager::new();

        $this->assertEquals(
            new ObjectWithNullableRequiredDependency(null),
            $objectManager->create(ObjectWithNullableRequiredDependency::class, ['dependencyOne' => null])
        );
    }

    #[Test]
    public function allowsOverridingAutoResolvedArgumentWithNull()
    {
        $objectManager = ObjectManager::new()
            ->withAutoResolvedArgument(ObjectWithOptionalDependencyTwo::class, 'dependencyTwo', DependencyTwo::class);

        $this->assertEquals(
            new ObjectWithOptionalDependencyTwo(new DependencyOne(), null),
            $objectManager->create(ObjectWithOptionalDependencyTwo::class, ['dependencyTwo' => null])
        );
    }

    #[Test]
    public function creationOfObjectWithUntypedRequiredArgumentFailsWhenNoValueProvided()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Argument $untyped is required');

        ObjectManager::new()->create(ObjectWithUntypedArgument::class);
    }

    #[Test]
    public function invalidatesCachedInstanceWhenFactoryIsConfigured()
    {
        $objectManager = ObjectManager::new();
        $objectManager->get(ObjectWithDependencyOneAndTwo::class);

        $updated = $objectManager->withFactory(
            ObjectWithDependencyOneAndTwo::class,
            static fn (ObjectManagerInterface $objectManager) => new ObjectWithDependencyOneAndTwo(
                $objectManager->get(DependencyOne::class),
                $objectManager->get(DependencyTwo::class),
                'fromFactory'
            )
        );

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'fromFactory'),
            $updated->get(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function invalidatesCachedInstanceWhenDefaultArgumentsAreConfigured()
    {
        $objectManager = ObjectManager::new()
            ->withAutowire(ObjectWithDependencyOneAndTwo::class);
        $objectManager->get(ObjectWithDependencyOneAndTwo::class);

        $updated = $objectManager->withDefaultArguments(
            ObjectWithDependencyOneAndTwo::class,
            ['someText' => 'updatedText']
        );

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo(), 'updatedText'),
            $updated->get(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function invalidatesCachedInstanceWhenAutowireIsConfigured()
    {
        $objectManager = ObjectManager::new();
        $objectManager->get(ObjectWithDependencyOneAndTwo::class);

        $updated = $objectManager->withAutowire(ObjectWithDependencyOneAndTwo::class);

        $this->assertEquals(
            new ObjectWithDependencyOneAndTwo(new DependencyOne(), new DependencyTwo()),
            $updated->get(ObjectWithDependencyOneAndTwo::class)
        );
    }

    #[Test]
    public function invalidatesCachedInstanceWhenAutoResolvedArgumentIsConfigured()
    {
        $objectManager = ObjectManager::new()
            ->withAutowire(ObjectWithOptionalDependencyTwo::class);
        $objectManager->get(ObjectWithOptionalDependencyTwo::class);

        $updated = $objectManager->withAutoResolvedArgument(
            ObjectWithOptionalDependencyTwo::class,
            'dependencyTwo',
            DependencyTwo::class
        );

        $this->assertEquals(
            new ObjectWithOptionalDependencyTwo(new DependencyOne(), new DependencyTwo()),
            $updated->get(ObjectWithOptionalDependencyTwo::class)
        );
    }

    #[Test]
    public function registersDefaultObjectWhenNotConfigured()
    {
        $instance = new DependencyOne();

        $objectManager = ObjectManager::new()
            ->withDefaultObject(DependencyOne::class, $instance);

        $this->assertSame($instance, $objectManager->get(DependencyOne::class));
    }

    #[Test]
    public function doesNotOverwriteExistingObjectOrFactoryWithDefaultObject()
    {
        $existing = new DependencyOne();
        $fallback = new DependencyOne();

        $withObject = ObjectManager::new()
            ->withObject(DependencyOne::class, $existing)
            ->withDefaultObject(DependencyOne::class, $fallback);

        $withFactory = ObjectManager::new()
            ->withFactory(DependencyOne::class, static fn () => $existing)
            ->withDefaultObject(DependencyOne::class, $fallback);

        $this->assertSame($existing, $withObject->get(DependencyOne::class));
        $this->assertSame($existing, $withFactory->get(DependencyOne::class));
    }

    #[Test]
    public function appliesConfigurationPresetsInOrder()
    {
        $first = new DependencyOne();
        $second = new DependencyTwo();

        $configOne = new class ($first) implements Configuration {
            public function __construct(private DependencyOne $dependency)
            {
            }

            public function configure(ObjectManager $objectManager): ObjectManager
            {
                return $objectManager->withObject(DependencyOne::class, $this->dependency);
            }
        };

        $configTwo = new class ($second) implements Configuration {
            public function __construct(private DependencyTwo $dependency)
            {
            }

            public function configure(ObjectManager $objectManager): ObjectManager
            {
                return $objectManager->withObject(DependencyTwo::class, $this->dependency);
            }
        };

        $objectManager = ObjectManager::new()->withConfiguration($configOne, $configTwo);

        $this->assertSame($first, $objectManager->get(DependencyOne::class));
        $this->assertSame($second, $objectManager->get(DependencyTwo::class));
    }
}
