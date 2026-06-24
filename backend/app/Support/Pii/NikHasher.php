<?php

namespace App\Support\Pii;

class NikHasher
{
    public static function hash(string $nik): string
    {
        $pepper = config('dinsos.pii_pepper');

        if ($pepper === null || $pepper === '') {
            throw new \RuntimeException('DINSOS_PII_PEPPER tidak dikonfigurasi.');
        }

        return hash_hmac('sha256', $nik, (string) $pepper);
    }
}
