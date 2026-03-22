<?php

declare(strict_types=1);

namespace PrototypeIn\EStar\Bus\Command;

final class EarnStarsCommand implements CommandInterface
{
    public function __construct(
        public readonly string $accountUrn,
        public readonly int    $stars,
        public readonly string $memo       = '',
        public readonly string $source     = 'manual', // 'manual' | 'soda' | 'api'
    ) {}
}
