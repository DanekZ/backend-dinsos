<?php

namespace App\Support\Pii;

class NikHasher
{
    public static function hash(string $nik): string
    {
        $pepper = (string) config('dinsos.pii_pepper');

        return hash_hmac('sha256', $nik, $pepper);
    }
}
