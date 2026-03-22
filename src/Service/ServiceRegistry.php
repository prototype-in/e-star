<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Service;

use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;

/**
 * ServiceRegistry — the live insmod table.
 *
 * Manages service units and arbitrary bindings.
 * Units are keyed by ServiceInterface::name().
 */
final class ServiceRegistry implements ServiceRegistryInterface
{
    /** @var array<string, ServiceInterface> */
    private array $units = [];

    /** @var array<string, mixed> */
    private array $bindings = [];

    public function insmod(ServiceInterface $service): void
    {
        $name = $service->name();

        if (isset($this->units[$name])) {
            throw new \LogicException("Unit '{$name}' already loaded. rmmod first.");
        }

        $this->units[$name] = $service;
        $service->boot($this);
    }

    public function rmmod(string $name): void
    {
        if (!isset($this->units[$name])) {
            throw new \LogicException("Unit '{$name}' not loaded.");
        }

        $this->units[$name]->shutdown();
        unset($this->units[$name]);
    }

    public function lsmod(): array
    {
        return array_keys($this->units);
    }

    public function resolve(string $name): ServiceInterface
    {
        return $this->units[$name]
            ?? throw new \RuntimeException("Unit '{$name}' not found in registry.");
    }

    public function bind(string $key, mixed $value): void
    {
        $this->bindings[$key] = $value;
    }

    public function get(string $key): mixed
    {
        return $this->bindings[$key]
            ?? throw new \RuntimeException("Binding '{$key}' not found.");
    }
}
