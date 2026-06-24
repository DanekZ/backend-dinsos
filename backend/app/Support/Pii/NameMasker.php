<?php

declare(strict_types=1);

namespace App\Support\Pii;

final class NameMasker
{
    public static function mask(?string $name): string
    {
        if ($name === null || trim($name) === '') {
            return '';
        }

        $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        $masked = array_map(
            static fn (string $word): string => mb_substr($word, 0, 1) . '***',
            $words,
        );

        return implode(' ', $masked);
    }
}
