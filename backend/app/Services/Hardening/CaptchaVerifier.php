<?php

namespace App\Services\Hardening;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class CaptchaVerifier
{
    private const TURNSTILE_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function verify(Request $request): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $token = $this->token($request);

        if ($token === '') {
            return false;
        }

        return $this->testingBypass($token) || $this->verifyTurnstile($token, $request->ip());
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->enabled() ? null : 'DINSOS_CAPTCHA_ENABLED',
            $this->provider() === 'turnstile' ? null : 'DINSOS_CAPTCHA_PROVIDER',
            $this->validText('secret') ? null : 'DINSOS_CAPTCHA_SECRET',
            $this->validText('site_key') ? null : 'DINSOS_CAPTCHA_SITE_KEY',
        ]));
    }

    private function verifyTurnstile(string $token, ?string $ip): bool
    {
        if ($this->provider() !== 'turnstile' || ! $this->validText('secret')) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(3)->post(self::TURNSTILE_URL, [
                'secret' => $this->value('secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]);
        } catch (Throwable) {
            return false;
        }

        return $response->ok() && $response->json('success') === true;
    }

    private function token(Request $request): string
    {
        $header = trim((string) $request->header('X-Captcha-Token', ''));

        if ($header !== '' || $request->isMethod('GET')) {
            return $header;
        }

        return trim((string) $request->input('captcha_token', ''));
    }

    private function testingBypass(string $token): bool
    {
        return config('app.env') === 'testing'
            && $token === trim((string) $this->value('test_bypass_token'));
    }

    private function enabled(): bool
    {
        return filter_var($this->value('enabled'), FILTER_VALIDATE_BOOL) === true;
    }

    private function provider(): string
    {
        return strtolower(trim((string) $this->value('provider')));
    }

    private function validText(string $key): bool
    {
        $value = strtolower(trim((string) $this->value($key)));

        return $value !== '' && ! str_contains($value, 'tbd') && ! str_contains($value, 'placeholder');
    }

    private function value(string $key): mixed
    {
        return config("dinsos.captcha.$key");
    }
}
