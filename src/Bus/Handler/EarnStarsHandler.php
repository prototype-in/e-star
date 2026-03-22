<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Handler;

use PrototypeIn\EStar\Bus\Command\EarnStarsCommand;
use PrototypeIn\EStar\Service\AccountService;

final class EarnStarsHandler
{
    public function __construct(
        private readonly AccountService $accounts,
    ) {}

    public function handle(EarnStarsCommand $command): array
    {
        $balance = $this->accounts->earn(
            $command->accountUrn,
            $command->stars,
            $command->memo,
        );

        return [
            'ok'      => true,
            'balance' => $balance,
            'earned'  => $command->stars,
            'source'  => $command->source,
        ];
    }
}
