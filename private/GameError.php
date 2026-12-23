<?php

declare(strict_types=1);

final class GameError extends RuntimeException
{
    /** Only playerMessage may leave the server. The operator's CLI also shows the hint. */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        public readonly string $playerMessage,
        ?string $operatorHint = null,
    ) {
        parent::__construct($operatorHint === null ? $playerMessage : "$playerMessage $operatorHint");
    }
}
