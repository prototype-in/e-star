<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Contract;

/**
 * ServiceInterface — systemd unit contract.
 *
 * Every service insmod'd into the Kernel must implement this.
 * Lifecycle: register → boot → (optional) shutdown
 */
interface ServiceInterface
{
    /** Unit name — used as systemd-style identifier: 'e-star.ledger', 'e-star.router' */
    public function name(): string;

    /** Boot the service — called once during Kernel::boot() */
    public function boot(ServiceRegistryInterface $registry): void;

    /** Teardown — called on Kernel::shutdown() */
    public function shutdown(): void;
}
