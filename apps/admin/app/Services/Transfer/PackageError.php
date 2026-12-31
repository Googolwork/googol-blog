<?php

namespace App\Services\Transfer;

use RuntimeException;

final class PackageError extends RuntimeException
{
    public static function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new self($message);
        }
    }
}
