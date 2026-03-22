<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Contract;

/**
 * ServiceRegistryInterface — the insmod table.
 *
 * Services register dependencies here and pull them by name.
 * Intentionally minimal — not a full DI container.
 */
interface ServiceRegistryInterface
{
    /** insmod: load a service unit into the registry */
    public function insmod(ServiceInterface $service): void;

    /** rmmod: unload by name */
    public function rmmod(string $name): void;

    /** lsmod: list all loaded unit names */
    public function lsmod(): array;

    /** Resolve a loaded service by name */
    public function resolve(string $name): ServiceInterface;

    /** Bind an arbitrary value (config, factory, shared instance) */
    public function bind(string $key, mixed $value): void;

    /** Pull a bound value */
    public function get(string $key): mixed;
}
