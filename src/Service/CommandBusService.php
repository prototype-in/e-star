<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Service;

use League\Tactician\CommandBus;
use League\Tactician\Handler\CommandHandlerMiddleware;
use League\Tactician\Handler\CommandNameExtractor\ClassNameExtractor;
use League\Tactician\Handler\Locator\InMemoryLocator;
use League\Tactician\Handler\MethodNameInflector\HandleInflector;
use PrototypeIn\EStar\Bus\Command\EarnStarsCommand;
use PrototypeIn\EStar\Bus\Command\QueryBalanceCommand;
use PrototypeIn\EStar\Bus\Command\RedeemStarsCommand;
use PrototypeIn\EStar\Bus\Handler\EarnStarsHandler;
use PrototypeIn\EStar\Bus\Handler\QueryBalanceHandler;
use PrototypeIn\EStar\Bus\Handler\RedeemStarsHandler;
use PrototypeIn\EStar\Bus\Middleware\AsrCommandMiddleware;
use PrototypeIn\EStar\Bus\Middleware\SodiumSealMiddleware;
use PrototypeIn\EStar\Contract\ServiceInterface;
use PrototypeIn\EStar\Contract\ServiceRegistryInterface;

/**
 * CommandBusService — insmod unit wiring league/tactician.
 *
 * Middleware stack (outermost → innermost):
 *   SodiumSealMiddleware  — XCHACHA20-POLY1305 AEAD + ramsey/uuid v7 audit ID
 *   AsrCommandMiddleware  — ASR/speech source tagging (was: SodaMiddleware)
 *   CommandHandlerMiddleware — dispatch to handler
 *
 * Must be insmod'd after AccountService.
 */
final class CommandBusService implements ServiceInterface
{
    private CommandBus $bus;

    public function name(): string { return 'e-star.bus'; }

    public function boot(ServiceRegistryInterface $registry): void
    {
        /** @var AccountService $accounts */
        $accounts = $registry->get('e-star.accounts');

        $locator = new InMemoryLocator([
            EarnStarsCommand::class    => new EarnStarsHandler($accounts),
            RedeemStarsCommand::class  => new RedeemStarsHandler($accounts),
            QueryBalanceCommand::class => new QueryBalanceHandler($accounts),
        ]);

        $handlerMiddleware = new CommandHandlerMiddleware(
            new ClassNameExtractor(),
            $locator,
            new HandleInflector(),
        );

        // Sodium key from ENV — falls back to dev zero-key with E_USER_WARNING
        $sodiumKey = getenv('E_STAR_SODIUM_KEY') ?: '';

        $this->bus = new CommandBus([
            new SodiumSealMiddleware($sodiumKey),  // XCHACHA20-POLY1305 + uuid7
            new AsrCommandMiddleware(),             // ASR source tagging
            $handlerMiddleware,
        ]);

        $registry->bind('e-star.bus', $this->bus);
    }

    public function shutdown(): void {}

    public function bus(): CommandBus { return $this->bus; }
}
