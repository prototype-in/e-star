<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Service;

use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;
use PrototypeIn\EStar\Star\StarLedger;

/**
 * LedgerService — insmod unit that boots the StarLedger.
 *
 * Must be insmod'd BEFORE RouterService (dependency order).
 */
final class LedgerService implements ServiceInterface
{
    private StarLedger $ledger;

    public function name(): string { return 'e-star.ledger'; }

    public function boot(ServiceRegistryInterface $registry): void
    {
        $this->ledger = new StarLedger();
        $registry->bind('e-star.ledger', $this->ledger);
    }

    public function shutdown(): void {}

    public function ledger(): StarLedger { return $this->ledger; }
}
