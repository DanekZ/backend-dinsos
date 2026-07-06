<?php

namespace App\Services\Privacy;

use App\Services\Hardening\BackupRestoreCheck;
use App\Services\Hardening\CapacityCheck;
use App\Services\Hardening\CaptchaVerifier;
use App\Services\Hardening\MonitoringCheck;
use App\Services\Hardening\SecurityReviewCheck;
use App\Services\Hardening\WafCheck;
use App\Services\Sso\SsoProductionCheck;

class ProductionConfigCheck
{
    public function report(bool $force = false): array
    {
        return [
            'production' => config('app.env') === 'production',
            'forced' => $force,
            'failures' => $this->failures($force),
        ];
    }

    public function failures(bool $force = false): array
    {
        if (! $force && config('app.env') !== 'production') {
            return [];
        }

        return array_values(array_unique(array_filter([
            ...$this->secretFailures(),
            ...app(BackupRestoreCheck::class)->failures(),
            ...app(MonitoringCheck::class)->failures(),
            ...app(CaptchaVerifier::class)->failures(),
            ...app(WafCheck::class)->failures(),
            ...app(SecurityReviewCheck::class)->failures(),
            ...app(CapacityCheck::class)->failures(),
            ...app(SsoProductionCheck::class)->failures(),
            ...app(PdpOperationalCheck::class)->failures(),
            $this->invalidDebugMode(),
            $this->invalidPrivacyNotice(),
        ])));
    }

    private function secretFailures(): array
    {
        return array_map(
            fn (array $secret) => $this->invalidSecret(...$secret),
            $this->requiredSecrets()
        );
    }

    private function requiredSecrets(): array
    {
        $secrets = [
            ['APP_KEY', config('app.key')],
            ['DB_PASSWORD', config('database.connections.pgsql.password')],
            ['DINSOS_PII_PEPPER', config('dinsos.pii_pepper'), 32],
            ['SSO_CLIENT_ID', config('sso.client_id')],
            ['SSO_CLIENT_SECRET', config('sso.client_secret')],
        ];

        return config('dinsos.import_disk') === 's3' ? array_merge($secrets, $this->s3Secrets()) : $secrets;
    }

    private function s3Secrets(): array
    {
        return [
            ['AWS_ACCESS_KEY_ID', config('filesystems.disks.s3.key')],
            ['AWS_SECRET_ACCESS_KEY', config('filesystems.disks.s3.secret')],
            ['AWS_DEFAULT_REGION', config('filesystems.disks.s3.region')],
            ['AWS_BUCKET', config('filesystems.disks.s3.bucket')],
            ['AWS_ENDPOINT', config('filesystems.disks.s3.endpoint')],
        ];
    }

    private function invalidSecret(string $name, mixed $value, int $minLength = 1): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || strlen($value) < $minLength) {
            return $name;
        }

        return $this->isPlaceholder($value) ? $name : null;
    }

    private function invalidPrivacyNotice(): ?string
    {
        $notice = config('dinsos.privacy_notice') ?: [];
        $version = strtolower((string) data_get($notice, 'version', ''));
        $body = json_encode($notice) ?: '';

        if ($notice === [] || $version === '' || str_starts_with($version, 'draft')) {
            return 'PRIVACY_NOTICE';
        }

        if (! $this->hasNoticeText(data_get($notice, 'portal')) || ! $this->hasNoticeText(data_get($notice, 'binding'))) {
            return 'PRIVACY_NOTICE';
        }

        return $this->isPlaceholder($body) ? 'PRIVACY_NOTICE' : null;
    }

    private function hasNoticeText(mixed $lines): bool
    {
        if (! is_array($lines)) {
            return false;
        }

        foreach ($lines as $line) {
            if (is_scalar($line) && trim((string) $line) !== '') {
                return true;
            }
        }

        return false;
    }

    private function invalidDebugMode(): ?string
    {
        return config('app.debug') === true ? 'APP_DEBUG' : null;
    }

    private function isPlaceholder(string $value): bool
    {
        $value = strtolower($value);

        return str_contains($value, 'tbd')
            || str_contains($value, 'change_me')
            || str_contains($value, 'placeholder');
    }
}
