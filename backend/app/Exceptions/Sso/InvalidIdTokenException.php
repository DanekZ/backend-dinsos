<?php

namespace App\Exceptions\Sso;

use RuntimeException;

class InvalidIdTokenException extends RuntimeException
{
    public static function for(string $reason): self
    {
        return new self("Invalid id_token: {$reason}");
    }
}
