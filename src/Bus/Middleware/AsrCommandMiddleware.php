<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Middleware;

use League\Tactician\Middleware;
use PrototypeIn\EStar\Bus\Command\EarnStarsCommand;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * AsrCommandMiddleware — tactician middleware for ASR/speech-sourced commands.
 *
 * Renamed from SodaMiddleware → avoids collision with ext-sodium / libsodium.
 * ASR = Automatic Speech Recognition (SODA RNN-T backend).
 */
final class AsrCommandMiddleware implements Middleware
{
    public function __construct(
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function execute(object $command, callable $next): mixed
    {
        if ($command instanceof EarnStarsCommand && $command->source === 'soda') {
            $this->logger->info('e-star.asr: earned via speech', [
                'account' => $command->accountUrn,
                'stars'   => $command->stars,
                'memo'    => $command->memo,
            ]);
        }

        return $next($command);
    }
}
