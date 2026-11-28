<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Event;

use Magento\Framework\Event\ManagerInterface;

/**
 * Spy implementation of Magento Event ManagerInterface for testing dispatched events
 */
final class EventManager implements ManagerInterface
{
    /**
     * Dispatched events in chronological order
     *
     * @var list<array{name: string, data: array<string, mixed>}>
     */
    private array $events = [];

    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    /**
     * Records dispatched event name and payload
     *
     * @param string $eventName
     * @param array<string, mixed> $data
     */
    public function dispatch($eventName, array $data = []): void
    {
        $this->events[] = [
            'name' => $eventName,
            'data' => $data,
        ];
    }

    /**
     * Returns all dispatched events
     *
     * @return list<array{name: string, data: array<string, mixed>}>
     */
    public function events(): array
    {
        return $this->events;
    }

    public function hasDispatched(string $eventName): bool
    {
        foreach ($this->events as $event) {
            if ($event['name'] === $eventName) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns payloads for all dispatches of the given event name
     *
     * @return list<array<string, mixed>>
     */
    public function forEvent(string $eventName): array
    {
        $payloads = [];
        foreach ($this->events as $event) {
            if ($event['name'] === $eventName) {
                $payloads[] = $event['data'];
            }
        }

        return $payloads;
    }

    public function reset(): void
    {
        $this->events = [];
    }
}
