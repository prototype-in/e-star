<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Command;

final class QueryBalanceCommand implements CommandInterface
{
    public function __construct(
        public readonly string $accountUrn,
    ) {}
}
