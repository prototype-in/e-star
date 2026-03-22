<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Command;

final class RedeemStarsCommand implements CommandInterface
{
    public function __construct(
        public readonly string $accountUrn,
        public readonly int    $stars,
        public readonly string $memo = '',
    ) {}
}
