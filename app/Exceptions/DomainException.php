<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Foydalanuvchiga ko'rsatiladigan biznes qoidasi xatosi (xabar o'zbekcha).
 */
final class DomainException extends RuntimeException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
