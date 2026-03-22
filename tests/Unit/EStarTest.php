<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PrototypeIn\EStar\Service\LedgerService;
use PrototypeIn\EStar\Service\RouterService;
use PrototypeIn\EStar\Service\ServiceRegistry;
use PrototypeIn\EStar\Star\StarLedger;

final class EStarTest extends TestCase
{
    private function registry(): ServiceRegistry
    {
        $reg = new ServiceRegistry();
        $reg->insmod(new LedgerService());
        $reg->insmod(new RouterService());
        return $reg;
    }

    // ── ServiceRegistry ───────────────────────────────────────────────────────

    public function testInsmodLoadsServices(): void
    {
        $reg = $this->registry();
        $this->assertContains('e-star.ledger', $reg->lsmod());
        $this->assertContains('e-star.router', $reg->lsmod());
    }

    public function testDuplicateInsmodThrows(): void
    {
        $this->expectException(\LogicException::class);
        $reg = new ServiceRegistry();
        $reg->insmod(new LedgerService());
        $reg->insmod(new LedgerService()); // duplicate
    }

    public function testRmmodUnloadsService(): void
    {
        $reg = new ServiceRegistry();
        $reg->insmod(new LedgerService());
        $reg->rmmod('e-star.ledger');
        $this->assertNotContains('e-star.ledger', $reg->lsmod());
    }

    // ── StarLedger ────────────────────────────────────────────────────────────

    public function testCreditIncreasesBalance(): void
    {
        $l = new StarLedger();
        $l->credit(10, 'e-star.earn', 'Hesburger');
        $this->assertSame(10, $l->balance());
    }

    public function testDebitDecreasesBalance(): void
    {
        $l = new StarLedger();
        $l->credit(10, 'e-star.earn');
        $l->debit(4, 'e-star.redeem');
        $this->assertSame(6, $l->balance());
    }

    public function testDebitUnderflowThrows(): void
    {
        $this->expectException(\UnderflowException::class);
        $l = new StarLedger();
        $l->debit(1, 'e-star.redeem');
    }

    public function testSnapshotStructure(): void
    {
        $l = new StarLedger();
        $l->credit(5, 'e-star.earn', 'KFC');
        $snap = $l->snapshot();

        $this->assertSame(5, $snap['balance']);
        $this->assertCount(1, $snap['entries']);
        $this->assertSame(1, $snap['total']);
    }

    // ── Router dispatch ───────────────────────────────────────────────────────

    public function testEarnRouteDispatch(): void
    {
        $reg    = $this->registry();
        $router = $reg->get('e-star.router');

        $req = (new \Nyholm\Psr7\ServerRequest('EARN', 'console://e-star/stars/earn'))
            ->withAttribute('stars', 7)
            ->withAttribute('memo', 'Starbucks');

        $result = $router->match($req)->dispatch();

        $this->assertTrue($result['ok']);
        $this->assertSame(7, $result['balance']);
    }

    public function testBalanceRouteDispatch(): void
    {
        $reg    = $this->registry();
        $router = $reg->get('e-star.router');

        $earn = (new \Nyholm\Psr7\ServerRequest('EARN', 'console://e-star/stars/earn'))
            ->withAttribute('stars', 3);
        $router->match($earn)->dispatch();

        $query  = new \Nyholm\Psr7\ServerRequest('QUERY', 'console://e-star/stars/balance');
        $result = $router->match($query)->dispatch();

        $this->assertSame(3, $result['balance']);
    }
}
