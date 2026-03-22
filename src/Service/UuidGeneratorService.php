<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Service;

use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * UuidGeneratorService — ramsey/uuid v7 (time-ordered) generator.
 *
 * Provides UUID v7 for:
 *   - Ledger entry IDs (time-sortable, no ULID dep)
 *   - Account URN suffixes: 'e-star.account.{uuid7}'
 *   - CommandSeal IDs (SodiumSealMiddleware)
 *
 * insmod'd as 'e-star.uuid'.
 *
 *   $gen = $registry->get('e-star.uuid');
 *   $id  = $gen->v7();          // UuidInterface
 *   $str = $gen->v7string();    // '019xxx...'
 *   $urn = $gen->accountUrn();  // 'e-star.account.019xxx...'
 */
final class UuidGeneratorService implements ServiceInterface
{
    public function name(): string { return 'e-star.uuid'; }

    public function boot(ServiceRegistryInterface $registry): void
    {
        $registry->bind('e-star.uuid', $this);
    }

    public function shutdown(): void {}

    // ── Generation ────────────────────────────────────────────────────────────

    /** UUID v7 — time-ordered (monotonic, ms precision) */
    public function v7(): UuidInterface
    {
        return Uuid::uuid7();
    }

    /** UUID v7 as string */
    public function v7string(): string
    {
        return $this->v7()->toString();
    }

    /** UUID v4 — random (for secrets, nonces) */
    public function v4(): UuidInterface
    {
        return Uuid::uuid4();
    }

    /** Generate a typed account URN: 'e-star.account.{uuid7}' */
    public function accountUrn(): string
    {
        return 'e-star.account.' . $this->v7string();
    }

    /** Generate a typed command URN: 'e-star.cmd.{uuid7}' */
    public function commandUrn(): string
    {
        return 'e-star.cmd.' . $this->v7string();
    }
}
