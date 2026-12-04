<?php

declare(strict_types=1);

namespace Core\Database;

final readonly class RawExpression
{
    public function __construct(
        public string $sql,
    ) {
    }
}
