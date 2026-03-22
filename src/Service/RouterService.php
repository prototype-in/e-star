<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Service;

use League\Tactician\CommandBus;
use PrototypeIn\EStar\Bus\Command\EarnStarsCommand;
use PrototypeIn\EStar\Bus\Command\QueryBalanceCommand;
use PrototypeIn\EStar\Bus\Command\RedeemStarsCommand;
use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;
use PrototypeIn\UrnRouter\Router;

/**
 * RouterService — insmod unit wiring prototype-in/urn-router + league/tactician.
 *
 * Routes dispatch via CommandBus — no direct ledger access.
 * SodaFFIGate injects 'transcribed' into payload before routing;
 * EarnStarsCommand captures it as 'memo' + source='soda'.
 *
 * Must be insmod'd after CommandBusService (dependency).
 */
final class RouterService implements ServiceInterface
{
    private Router $router;

    public function name(): string { return 'e-star.router'; }

    public function boot(ServiceRegistryInterface $registry): void
    {
        $this->router = new Router();

        /** @var CommandBus $bus */
        $bus = $registry->get('e-star.bus');

        // ── URN routes → tactician commands ──────────────────────────────────

        $this->router->map('EARN', '/stars/earn', function (mixed $req) use ($bus): array {
            $transcribed = (string) ($req->getAttribute('transcribed') ?? '');
            $memo        = $transcribed ?: (string) ($req->getAttribute('memo') ?? '');
            $source      = $transcribed !== '' ? 'soda' : 'manual';

            return $bus->handle(new EarnStarsCommand(
                accountUrn: (string) ($req->getAttribute('account') ?? 'e-star.account.default'),
                stars:      (int)    ($req->getAttribute('stars')   ?? 1),
                memo:       $memo,
                source:     $source,
            ));
        }, 'stars.earn');

        $this->router->map('REDEEM', '/stars/redeem', function (mixed $req) use ($bus): array {
            return $bus->handle(new RedeemStarsCommand(
                accountUrn: (string) ($req->getAttribute('account') ?? 'e-star.account.default'),
                stars:      (int)    ($req->getAttribute('stars')   ?? 1),
                memo:       (string) ($req->getAttribute('memo')    ?? ''),
            ));
        }, 'stars.redeem');

        $this->router->map('QUERY', '/stars/balance', function (mixed $req) use ($bus): array {
            return $bus->handle(new QueryBalanceCommand(
                accountUrn: (string) ($req->getAttribute('account') ?? 'e-star.account.default'),
            ));
        }, 'stars.balance');

        $registry->bind('e-star.router', $this->router);
    }

    public function shutdown(): void {}

    public function router(): Router { return $this->router; }
}
