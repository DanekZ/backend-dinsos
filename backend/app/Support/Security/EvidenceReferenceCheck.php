<?php

namespace App\Support\Security;

class EvidenceReferenceCheck
{
    public function failures(array $references): array
    {
        return array_values(array_filter(array_map(
            fn (array $reference) => $this->failure($reference),
            $references
        )));
    }

    public function containsSensitiveValue(string $value): bool
    {
        $value = trim($value);

        return $value !== '' && ($this->hasSecretPattern($value) || $this->hasPiiNumber($value));
    }

    public function isUnsafeReference(string $value): bool
    {
        $value = trim($value);

        return $value !== '' && (
            $this->containsSensitiveValue($value) || $this->hasUrl($value) || $this->looksPasted($value)
        );
    }

    private function failure(array $reference): ?string
    {
        [$value, $failure] = $reference;

        return $this->isUnsafeReference((string) $value) ? $failure : null;
    }

    private function hasSecretPattern(string $value): bool
    {
        return preg_match(
            '/(?:authorization\s*:\s*bearer|[?&](?:token|secret|password|api[_-]?key)=|(?:token|secret|password|api[_-]?key)\s*[:=])/i',
            $value
        ) === 1;
    }

    private function hasPiiNumber(string $value): bool
    {
        return preg_match('/\b\d{16}\b/', $value) === 1;
    }

    private function hasUrl(string $value): bool
    {
        return preg_match('/https?:\/\//i', $value) === 1;
    }

    private function looksPasted(string $value): bool
    {
        return str_contains($value, "\n") || strlen($value) > 80;
    }
}
