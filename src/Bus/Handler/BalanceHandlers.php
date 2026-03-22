<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Handler;

use PrototypeIn\EStar\Bus\Command\QueryBalanceCommand;
use PrototypeIn\EStar\Bus\Command\RedeemStarsCommand;
use PrototypeIn\EStar\Service\AccountService;

final class RedeemStarsHandler
{
    public function __construct(
        private readonly AccountService $accounts,
    ) {}

    public function handle(RedeemStarsCommand $command): array
    {
        $balance = $this->accounts->redeem(
            $command->accountUrn,
            $command->stars,
            $command->memo,
        );

        return [
            'ok'       => true,
            'balance'  => $balance,
            'redeemed' => $command->stars,
        ];
    }
}

final class QueryBalanceHandler
{
    public function __construct(
        private readonly AccountService $accounts,
    ) {}

    public function handle(QueryBalanceCommand $command): array
    {
        return $this->accounts->snapshot($command->accountUrn);
    }
}
