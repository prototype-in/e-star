<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PrototypeIn\EStar\Gate\ConsoleGate;
use PrototypeIn\EStar\Gate\JsonGate;
use PrototypeIn\EStar\Gate\SodaTransducerGate;
use PrototypeIn\EStar\Service\LedgerService;
use PrototypeIn\EStar\Service\ServiceRegistry;

final class SodaTransducerGateTest extends TestCase
{
    // ── Basic gate wrapping ───────────────────────────────────────────────────

    public function testNameAndEnabled(): void
    {
        $gate = new SodaTransducerGate(new JsonGate(enabled: true), enabled: true);
        $this->assertSame('e-star.gate.soda-transducer', $gate->name());
        $this->assertTrue($gate->isEnabled());
    }

    public function testDisabledByDefault(): void
    {
        $gate = new SodaTransducerGate(new JsonGate());
        $this->assertFalse($gate->isEnabled());
    }

    public function testInnerGateExposed(): void
    {
        $inner = new JsonGate(enabled: true);
        $gate  = new SodaTransducerGate($inner, enabled: true);
        $this->assertSame($inner, $gate->inner());
    }

    // ── xfIn transducers ─────────────────────────────────────────────────────

    public function testXfInTransformsReadPayload(): void
    {
        $inner = new JsonGate(enabled: true);
        $inner->push(['method' => 'QUERY', 'path' => '/stars/balance']);

        $gate = new SodaTransducerGate($inner, enabled: true);

        // Enrich with a fixed timestamp
        $gate->xfIn(fn($p, $next) => $next(array_merge($p, ['_enriched' => true])));

        $payload = $gate->read();
        $this->assertTrue($payload['_enriched']);
        $this->assertSame('QUERY', $payload['method']);
    }

    public function testXfInStackLeftToRight(): void
    {
        $inner = new JsonGate(enabled: true);
        $inner->push(['val' => 0]);

        $gate = new SodaTransducerGate($inner, enabled: true);

        // Two xfIn: first adds 10, second multiplies by 3
        $gate->xfIn(fn($p, $next) => $next(array_merge($p, ['val' => $p['val'] + 10])));
        $gate->xfIn(fn($p, $next) => $next(array_merge($p, ['val' => $p['val'] * 3])));

        $payload = $gate->read();
        // left-to-right: (0+10)*3 = 30
        $this->assertSame(30, $payload['val']);
    }

    public function testXfInReturnsNullOnExhausted(): void
    {
        $inner = new JsonGate(enabled: true); // empty queue
        $gate  = new SodaTransducerGate($inner, enabled: true);
        $gate->xfIn(fn($p, $next) => $next($p));

        $this->assertNull($gate->read());
    }

    // ── xfOut transducers ────────────────────────────────────────────────────

    public function testXfOutWrapsWritePayload(): void
    {
        $written = null;

        // Spy inner gate via anonymous subclass trick — use JsonGate with output capture
        $inner = new class(enabled: true) extends JsonGate {
            public mixed $lastWritten = null;
            public function write(mixed $payload): void { $this->lastWritten = $payload; }
        };

        $gate = new SodaTransducerGate($inner, enabled: true);
        $gate->xfOut(fn($p, $next) => $next(['envelope' => $p]));

        $gate->write(['ok' => true]);

        $this->assertSame(['envelope' => ['ok' => true]], $inner->lastWritten);
    }

    public function testXfOutStackRightToLeft(): void
    {
        $inner = new class(enabled: true) extends JsonGate {
            public mixed $lastWritten = null;
            public function write(mixed $payload): void { $this->lastWritten = $payload; }
        };

        $gate = new SodaTransducerGate($inner, enabled: true);

        // Two xfOut: first wraps in 'a', second wraps in 'b'
        // right-to-left means 'b' executes closest to wire, 'a' outermost
        $gate->xfOut(fn($p, $next) => $next(['a' => $p]));
        $gate->xfOut(fn($p, $next) => $next(['b' => $p]));

        $gate->write('payload');

        // right-to-left: 'b' runs first on wire → ['b' => 'payload'],
        // then 'a' wraps → ['a' => ['b' => 'payload']]
        $this->assertSame(['a' => ['b' => 'payload']], $inner->lastWritten);
    }

    // ── Kernel integration ────────────────────────────────────────────────────

    public function testKernelWithGateOverridesConsole(): void
    {
        $kernel = \PrototypeIn\EStar\Kernel\Kernel::create();

        $soda = new SodaTransducerGate(
            new JsonGate(enabled: true),
            enabled: true,
        );

        $kernel->withGate($soda)->boot();

        // Active gate should be SodaTransducerGate (first in list)
        $gates = $kernel->gates();
        $this->assertInstanceOf(SodaTransducerGate::class, $gates[0]);
    }

    public function testKernelPreBootInsmodQueued(): void
    {
        $kernel = \PrototypeIn\EStar\Kernel\Kernel::create();

        // insmod a dummy service pre-boot
        $dummy = new class implements \PrototypeIn\EStar\Contract\ServiceInterface {
            public bool $booted = false;
            public function name(): string { return 'e-star.dummy'; }
            public function boot(\PrototypeIn\EStar\Contract\ServiceRegistryInterface $r): void {
                $this->booted = true;
            }
            public function shutdown(): void {}
        };

        $kernel->insmod($dummy)->boot();

        $this->assertContains('e-star.dummy', $kernel->lsmod());
        $this->assertTrue($dummy->booted);
    }

    public function testWithGateAfterBootThrows(): void
    {
        $this->expectException(\LogicException::class);

        $kernel = \PrototypeIn\EStar\Kernel\Kernel::create()->boot();
        $kernel->withGate(new JsonGate(enabled: true));
    }
}
