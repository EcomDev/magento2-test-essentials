<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Event;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EventManagerTest extends TestCase
{
    #[Test]
    public function recordsDispatchedEvents()
    {
        $eventManager = EventManager::new();
        $eventManager->dispatch('store_save_after', ['store_id' => 1]);

        $this->assertSame(
            [['name' => 'store_save_after', 'data' => ['store_id' => 1]]],
            $eventManager->events()
        );
    }

    #[Test]
    public function checksWhetherEventWasDispatched()
    {
        $eventManager = EventManager::new();
        $eventManager->dispatch('store_save_after', ['store_id' => 1]);

        $this->assertTrue($eventManager->hasDispatched('store_save_after'));
        $this->assertFalse($eventManager->hasDispatched('other_event'));
    }

    #[Test]
    public function filtersPayloadsByEventName()
    {
        $eventManager = EventManager::new();
        $eventManager->dispatch('store_save_after', ['store_id' => 1]);
        $eventManager->dispatch('other_event', ['foo' => 'bar']);
        $eventManager->dispatch('store_save_after', ['store_id' => 2]);

        $this->assertSame(
            [['store_id' => 1], ['store_id' => 2]],
            $eventManager->forEvent('store_save_after')
        );
    }

    #[Test]
    public function resetsDispatchedEvents()
    {
        $eventManager = EventManager::new();
        $eventManager->dispatch('store_save_after', ['store_id' => 1]);
        $eventManager->reset();

        $this->assertSame([], $eventManager->events());
    }
}
