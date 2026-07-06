<?php

namespace App\Services\Sso;

use DateTimeImmutable;

class SsoProductionCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'dry_run' => true,
            'ready' => $failures === [],
            ...$this->status(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->invalidTextValue(config('sso.client_id'), 'SSO_CLIENT_ID'),
            $this->invalidTextValue(config('sso.client_secret'), 'SSO_CLIENT_SECRET'),
            ...$this->urlFailures(),
            ...$this->coordinationFailures(),
            $this->runbookExists() ? null : 'SSO_PROD_RUNBOOK',
        ]));
    }

    private function status(): array
    {
        return [
            'client_configured' => $this->validTextValue(config('sso.client_id')),
            'redirects_https' => array_filter($this->urlFailures()) === [],
            'staff_client_registered' => $this->enabled('staff_client_registered'),
            'warga_client_registered' => $this->enabled('warga_client_registered'),
            'api_audience_configured' => $this->validText('api_audience'),
            'cors_registered' => $this->corsReady(),
            'flutter_app_link_verified' => $this->enabled('flutter_app_link_verified'),
            'decisions_documented' => $this->decisionsReady(),
            'tested' => $this->tested(),
            'runbook_exists' => $this->runbookExists(),
        ];
    }

    private function urlFailures(): array
    {
        return [
            $this->invalidProdUrl(config('sso.issuer'), 'SSO_ISSUER'),
            $this->invalidProdUrl(config('sso.redirect_uri'), 'SSO_REDIRECT_URI'),
            $this->invalidProdUrl(config('sso.post_logout_redirect_uri'), 'SSO_POST_LOGOUT_REDIRECT_URI'),
            $this->invalidProdUrl(config('sso.spa_callback_url'), 'SSO_SPA_CALLBACK_URL'),
            $this->invalidProdUrl(config('sso.backchannel_logout_uri'), 'SSO_BACKCHANNEL_LOGOUT_URI'),
        ];
    }

    private function coordinationFailures(): array
    {
        return [
            $this->enabled('staff_client_registered') ? null : 'SSO_PROD_STAFF_CLIENT_REGISTERED',
            $this->enabled('warga_client_registered') ? null : 'SSO_PROD_WARGA_CLIENT_REGISTERED',
            $this->invalidText('api_audience', 'SSO_API_AUDIENCE'),
            $this->corsReady() ? null : 'SSO_CORS_ALLOWED_ORIGINS',
            $this->enabled('flutter_app_link_verified') ? null : 'SSO_FLUTTER_APP_LINK_VERIFIED',
            $this->invalidText('citizen_identity_decision', 'SSO_CITIZEN_IDENTITY_DECISION'),
            $this->invalidText('otp_gateway_decision', 'SSO_OTP_GATEWAY_DECISION'),
            $this->safeDate('staff_login_tested_at') === null ? 'SSO_STAFF_LOGIN_TESTED_AT' : null,
            $this->safeDate('warga_login_tested_at') === null ? 'SSO_WARGA_LOGIN_TESTED_AT' : null,
        ];
    }

    private function corsReady(): bool
    {
        $origin = trim((string) $this->value('web_origin'));
        $origins = $this->corsOrigins();

        return $this->validProdUrlValue($origin)
            && in_array($origin, $origins, true)
            && $this->validOrigins($origins);
    }

    private function corsOrigins(): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) $this->value('cors_allowed_origins')))
        ));
    }

    private function validOrigins(array $origins): bool
    {
        foreach ($origins as $origin) {
            if (! $this->validProdUrlValue($origin)) {
                return false;
            }
        }

        return $origins !== [];
    }

    private function decisionsReady(): bool
    {
        return $this->validText('citizen_identity_decision')
            && $this->validText('otp_gateway_decision');
    }

    private function tested(): bool
    {
        return $this->safeDate('staff_login_tested_at') !== null
            && $this->safeDate('warga_login_tested_at') !== null;
    }

    private function enabled(string $key): bool
    {
        return filter_var($this->value($key), FILTER_VALIDATE_BOOL) === true;
    }

    private function safeDate(string $key): ?string
    {
        $value = trim((string) $this->value($key));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function runbookExists(): bool
    {
        return $this->validText('runbook') && is_file($this->runbookPath());
    }

    private function runbookPath(): string
    {
        $path = trim((string) $this->value('runbook'));

        return str_starts_with($path, '/') ? $path : base_path('../'.$path);
    }

    private function invalidText(string $key, string $failure): ?string
    {
        return $this->validText($key) ? null : $failure;
    }

    private function invalidTextValue(mixed $value, string $failure): ?string
    {
        return $this->validTextValue($value) ? null : $failure;
    }

    private function invalidProdUrl(mixed $value, string $failure): ?string
    {
        return $this->validProdUrlValue($value) ? null : $failure;
    }

    private function validText(string $key): bool
    {
        return $this->validTextValue($this->value($key));
    }

    private function validTextValue(mixed $value): bool
    {
        $value = strtolower(trim((string) $value));

        return $value !== '' && ! $this->isPlaceholder($value);
    }

    private function validProdUrlValue(mixed $value): bool
    {
        $url = strtolower(trim((string) $value));

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && str_starts_with($url, 'https://')
            && ! $this->isPlaceholder($url)
            && ! $this->isLocalUrl($url);
    }

    private function isLocalUrl(string $url): bool
    {
        return str_contains($url, 'localhost') || str_contains($url, '127.0.0.1');
    }

    private function isPlaceholder(string $value): bool
    {
        return str_contains($value, 'tbd')
            || str_contains($value, 'change_me')
            || str_contains($value, 'placeholder');
    }

    private function value(string $key): mixed
    {
        return config("sso.production.$key");
    }
}
