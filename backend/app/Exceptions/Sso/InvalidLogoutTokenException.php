<?php

namespace App\Exceptions\Sso;

use RuntimeException;

class InvalidLogoutTokenException extends RuntimeException
{
    public static function reason(string $reason): self
    {
        return new self("Logout token tidak valid: {$reason}");
    }
}
