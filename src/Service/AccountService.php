<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Service;

use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;
use PrototypeIn\EStar\Contract\StorageAdapterInterface;
use PrototypeIn\EStar\Star\FileStorageAdapter;
use PrototypeIn\EStar\Star\StarLedger;

/**
 * AccountService — multi-account ledger manager.
 *
 * Each account is identified by a URN: 'e-star.account.{id}'
 * Ledgers are lazy-loaded from StorageAdapter on first access.
 * Persisted automatically on every mutation.
 *
 * insmod after LedgerService:
 *   insmod(new AccountService())
 */
final class AccountService implements ServiceInterface
{
    /** @var array<string, StarLedger> */
    private array $accounts = [];

    private StorageAdapterInterface $storage;

    public function name(): string { return 'e-star.accounts'; }

    public function boot(ServiceRegistryInterface $registry): void
    {
        // Use bound storage adapter or fall back to file-based
        $this->storage = $registry->get('e-star.storage')
            ?? new FileStorageAdapter();

        $registry->bind('e-star.accounts', $this);
    }

    public function shutdown(): void
    {
        // Flush all dirty ledgers
        foreach ($this->accounts as $urn => $ledger) {
            $this->storage->save($urn, $ledger->snapshot());
        }
    }

    // ── Account lifecycle ─────────────────────────────────────────────────────

    public function get(string $accountUrn): StarLedger
    {
        if (!isset($this->accounts[$accountUrn])) {
            $this->accounts[$accountUrn] = $this->hydrate($accountUrn);
        }

        return $this->accounts[$accountUrn];
    }

    public function earn(string $accountUrn, int $stars, string $memo = ''): int
    {
        $ledger = $this->get($accountUrn);
        $ledger->credit($stars, 'e-star.earn', $memo);
        $this->storage->save($accountUrn, $ledger->snapshot());
        return $ledger->balance();
    }

    public function redeem(string $accountUrn, int $stars, string $memo = ''): int
    {
        $ledger = $this->get($accountUrn);
        $ledger->debit($stars, 'e-star.redeem', $memo);
        $this->storage->save($accountUrn, $ledger->snapshot());
        return $ledger->balance();
    }

    public function balance(string $accountUrn): int
    {
        return $this->get($accountUrn)->balance();
    }

    public function snapshot(string $accountUrn): array
    {
        return $this->get($accountUrn)->snapshot();
    }

    public function list(): array
    {
        return $this->storage->list();
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    private function hydrate(string $urn): StarLedger
    {
        $ledger   = new StarLedger();
        $snapshot = $this->storage->load($urn);

        if ($snapshot === null) {
            return $ledger;
        }

        // Replay entries to restore balance
        foreach ($snapshot['entries'] ?? [] as $entry) {
            if ($entry['delta'] > 0) {
                $ledger->credit($entry['delta'], $entry['urn'], $entry['memo'] ?? '');
            } else {
                $ledger->debit(abs($entry['delta']), $entry['urn'], $entry['memo'] ?? '');
            }
        }

        return $ledger;
    }
}
