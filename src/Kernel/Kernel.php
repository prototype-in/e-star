<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Kernel;

use PrototypeIn\EStar\Contract\IoGateInterface;
use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;
use PrototypeIn\EStar\Gate\ConsoleGate;
use PrototypeIn\EStar\Gate\JsonGate;
use PrototypeIn\EStar\Gate\SodaFFIGate;
use PrototypeIn\EStar\Gate\SodaTransducerGate;
use PrototypeIn\EStar\Service\AccountService;
use PrototypeIn\EStar\Service\CommandBusService;
use PrototypeIn\EStar\Service\LedgerService;
use PrototypeIn\EStar\Service\UuidGeneratorService;
use PrototypeIn\EStar\Service\RouterService;
use PrototypeIn\EStar\Service\ServiceRegistry;
use PrototypeIn\EStar\Star\FileStorageAdapter;
use PrototypeIn\UrnRouter\Exception\MethodNotAllowedException;
use PrototypeIn\UrnRouter\Exception\RouteNotFoundException;

/**
 * Kernel — systemd-style boot + dispatch loop.
 *
 * ─── Fluent pre-boot API ──────────────────────────────────────────────────────
 *
 *   // Default (console, no speech):
 *   Kernel::create()->boot()->run();
 *
 *   // With SODA speech gate (nspawn bind /soda/libsoda.so):
 *   Kernel::create()
 *       ->withGate(new SodaFFIGate(enabled: true, sodaPath: '/soda/libsoda.so'))
 *       ->boot()->run();
 *
 *   // With transducer wrapping:
 *   Kernel::create()
 *       ->withGate(
 *           (new SodaTransducerGate(new ConsoleGate(), enabled: true))
 *               ->xfIn(fn($p, $next)  => $next(array_merge($p, ['_ts' => time()])))
 *               ->xfOut(fn($p, $next) => $next(['v' => '1', 'data' => $p]))
 *       )
 *       ->insmod(new MyCustomService())
 *       ->boot()->run();
 *
 * ─── Boot insmod sequence ─────────────────────────────────────────────────────
 *   1. LedgerService      (e-star.ledger)
 *   2. AccountService     (e-star.accounts)
 *   3. CommandBusService  (e-star.bus)     ← league/tactician
 *   4. RouterService      (e-star.router)  ← urn-router
 *   5. [pre-boot queue]   (user-supplied)
 *
 * ─── Gate priority ────────────────────────────────────────────────────────────
 *   withGate() gates prepended → shadow defaults.
 *   SodaFFIGate(enabled:true) → overrides ConsoleGate.
 *   First enabled gate wins.
 *
 * ─── IO protocol (ECMA-404 JSON lines) ───────────────────────────────────────
 *   Text:  {"method":"EARN","path":"/stars/earn","stars":10,"memo":"Hesburger"}
 *   Audio: {"method":"EARN","path":"/stars/earn","stars":5,"audio_chunk":"<b64 PCM>"}
 *          → SODA RNN-T → payload['transcribed'] injected before dispatch
 */
final class Kernel
{
    private ServiceRegistryInterface $registry;

    /** @var IoGateInterface[] */
    private array $gates = [];

    /** @var IoGateInterface[] pre-boot queue */
    private array $gateQueue = [];

    /** @var ServiceInterface[] pre-boot queue */
    private array $serviceQueue = [];

    private bool $booted = false;

    private function __construct() {}

    public static function create(): self { return new self(); }

    // ── Pre-boot fluent API ───────────────────────────────────────────────────

    /**
     * Register a custom gate before boot().
     * User gates prepended — first enabled wins in activeGate().
     */
    public function withGate(IoGateInterface $gate): self
    {
        if ($this->booted) {
            throw new \LogicException('withGate() must be called before boot().');
        }
        $this->gateQueue[] = $gate;
        return $this;
    }

    // ── Boot ──────────────────────────────────────────────────────────────────

    public function boot(): self
    {
        $this->registry = new ServiceRegistry();

        $this->registry->bind('e-star.storage', new FileStorageAdapter('/var/lib/e-star'));

        // Core insmod sequence
        $this->registry->insmod(new UuidGeneratorService());   // 0. uuid
        $this->registry->insmod(new LedgerService());       // 1. ledger
        $this->registry->insmod(new AccountService());      // 2. accounts
        $this->registry->insmod(new CommandBusService());   // 3. tactician bus
        $this->registry->insmod(new RouterService());       // 4. urn-router

        // Flush pre-boot user service queue
        foreach ($this->serviceQueue as $service) {
            $this->registry->insmod($service);
        }
        $this->serviceQueue = [];

        // Gate resolution: user gates shadow defaults
        $defaults        = [new ConsoleGate(enabled: true), new JsonGate(enabled: false)];
        $this->gates     = array_merge($this->gateQueue, $defaults);
        $this->gateQueue = [];

        $this->booted = true;
        return $this;
    }

    /**
     * insmod — before boot: queued. After boot: immediate live insmod.
     */
    public function insmod(ServiceInterface $service): self
    {
        $this->booted
            ? $this->registry->insmod($service)
            : ($this->serviceQueue[] = $service);
        return $this;
    }

    // ── Run ───────────────────────────────────────────────────────────────────

    public function run(): never
    {
        if (!$this->booted) { $this->boot(); }

        $gate   = $this->activeGate();
        $router = $this->registry->get('e-star.router');

        while (true) {
            $payload = $gate->read();
            if ($payload === null) { break; }

            $method = strtoupper((string) ($payload['method'] ?? 'QUERY'));
            $path   = (string) ($payload['path'] ?? '/stars/balance');

            try {
                $request = new \Nyholm\Psr7\ServerRequest($method, "console:/{$path}");
                foreach ($payload as $k => $v) {
                    $request = $request->withAttribute($k, $v);
                }

                $matched  = $router->match($request);
                $response = $matched->dispatch();

                $gate->write($response);
            } catch (RouteNotFoundException $e) {
                $gate->write(['error' => $e->getMessage(), 'code' => 404]);
            } catch (MethodNotAllowedException $e) {
                $gate->write(['error' => $e->getMessage(), 'code' => 405, 'allowed' => $e->allowed]);
            } catch (\Throwable $e) {
                $gate->write(['error' => $e->getMessage(), 'code' => 500]);
            }
        }

        $this->shutdown();
        exit(0);
    }

    // ── Shutdown ──────────────────────────────────────────────────────────────

    public function shutdown(): void
    {
        foreach (array_reverse($this->registry->lsmod()) as $name) {
            $this->registry->rmmod($name);
        }
    }

    // ── Introspection ─────────────────────────────────────────────────────────

    public function lsmod(): array         { return $this->booted ? $this->registry->lsmod() : []; }
    public function gates(): array         { return $this->gates; }
    public function registry(): ServiceRegistryInterface { return $this->registry; }

    // ── Internals ─────────────────────────────────────────────────────────────

    private function activeGate(): IoGateInterface
    {
        foreach ($this->gates as $gate) {
            if ($gate->isEnabled()) { return $gate; }
        }
        throw new \RuntimeException(
            'No enabled IO gate. Use withGate(new SodaFFIGate(...)) or ensure ConsoleGate is enabled.'
        );
    }
}
