<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PrototypeIn\EStar\Gate\ConsoleGate;
use PrototypeIn\EStar\Gate\JsonGate;
use PrototypeIn\EStar\Service\AccountService;
use PrototypeIn\EStar\Service\LedgerService;
use PrototypeIn\EStar\Service\RouterService;
use PrototypeIn\EStar\Service\ServiceRegistry;
use PrototypeIn\EStar\Star\FileStorageAdapter;
use PrototypeIn\EStar\Star\StarLedger;

final class EStarExtendedTest extends TestCase
{
    // ── JsonGate ──────────────────────────────────────────────────────────────

    public function testJsonGatePushAndRead(): void
    {
        $gate = new JsonGate(enabled: true);
        $gate->push(
            ['method' => 'EARN', 'path' => '/stars/earn', 'stars' => 5],
            ['method' => 'QUERY', 'path' => '/stars/balance'],
        );

        $this->assertSame(2, $gate->remaining());
        $first = $gate->read();
        $this->assertSame('EARN', $first['method']);
        $this->assertSame(1, $gate->remaining());
        $gate->read();
        $this->assertNull($gate->read()); // exhausted
    }

    public function testJsonGateDisabledByDefault(): void
    {
        $gate = new JsonGate();
        $this->assertFalse($gate->isEnabled());
    }

    public function testConsoleGateEnabledByDefault(): void
    {
        $gate = new ConsoleGate();
        $this->assertTrue($gate->isEnabled());
        $this->assertSame('e-star.gate.console', $gate->name());
    }

    // ── FileStorageAdapter ────────────────────────────────────────────────────

    public function testFileStorageSaveAndLoad(): void
    {
        $dir     = sys_get_temp_dir() . '/e-star-test-' . uniqid();
        $storage = new FileStorageAdapter($dir);
        $urn     = 'e-star.account.test42';

        $snapshot = ['balance' => 10, 'entries' => [], 'total' => 0];
        $storage->save($urn, $snapshot);

        $loaded = $storage->load($urn);
        $this->assertSame(10, $loaded['balance']);

        $storage->delete($urn);
        $this->assertNull($storage->load($urn));

        // Cleanup
        rmdir($dir);
    }

    public function testFileStorageListUrns(): void
    {
        $dir     = sys_get_temp_dir() . '/e-star-list-' . uniqid();
        $storage = new FileStorageAdapter($dir);

        $storage->save('e-star.account.alice', ['balance' => 5, 'entries' => [], 'total' => 0]);
        $storage->save('e-star.account.bob',   ['balance' => 3, 'entries' => [], 'total' => 0]);

        $list = $storage->list();
        $this->assertCount(2, $list);

        // Cleanup
        array_map('unlink', glob($dir . '/*.json'));
        rmdir($dir);
    }

    // ── AccountService ────────────────────────────────────────────────────────

    private function accountRegistry(): ServiceRegistry
    {
        $dir     = sys_get_temp_dir() . '/e-star-acct-' . uniqid();
        $storage = new FileStorageAdapter($dir);

        $reg = new ServiceRegistry();
        $reg->bind('e-star.storage', $storage);
        $reg->insmod(new LedgerService());
        $reg->insmod(new AccountService());

        return $reg;
    }

    public function testAccountEarnAndBalance(): void
    {
        $reg      = $this->accountRegistry();
        /** @var \PrototypeIn\EStar\Service\AccountService $accounts */
        $accounts = $reg->get('e-star.accounts');

        $accounts->earn('e-star.account.povilas', 10, 'Starbucks latte');
        $accounts->earn('e-star.account.povilas', 5,  'Hesburger');

        $this->assertSame(15, $accounts->balance('e-star.account.povilas'));
    }

    public function testAccountRedeemReducesBalance(): void
    {
        $reg      = $this->accountRegistry();
        $accounts = $reg->get('e-star.accounts');

        $accounts->earn('e-star.account.ruka', 20, 'concert');
        $accounts->redeem('e-star.account.ruka', 8, 'free drink');

        $this->assertSame(12, $accounts->balance('e-star.account.ruka'));
    }

    public function testAccountRedeemOverdraftThrows(): void
    {
        $this->expectException(\UnderflowException::class);

        $reg      = $this->accountRegistry();
        $accounts = $reg->get('e-star.accounts');
        $accounts->redeem('e-star.account.broke', 1);
    }

    public function testAccountSnapshotStructure(): void
    {
        $reg      = $this->accountRegistry();
        $accounts = $reg->get('e-star.accounts');

        $accounts->earn('e-star.account.snap', 7, 'KFC exit pie');
        $snap = $accounts->snapshot('e-star.account.snap');

        $this->assertSame(7, $snap['balance']);
        $this->assertCount(1, $snap['entries']);
        $this->assertSame('+7', sprintf('%+d', $snap['entries'][0]['delta']));
    }
}
