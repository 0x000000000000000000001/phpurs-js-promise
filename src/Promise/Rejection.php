<?php
declare(strict_types=1);

namespace Promise\Rejection;

function fromError(mixed $a): mixed
{
    return $a;
}

function _toError(callable $just, mixed $nothing, mixed $ref): mixed
{
    if ($ref instanceof \Throwable) {
        return $just($ref);
    }
    return $nothing;
}
