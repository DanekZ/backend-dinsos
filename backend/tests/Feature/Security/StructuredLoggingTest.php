<?php

use App\Support\Logging\RedactSensitiveLogData;
use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;

it('writes structured logs without nik, tokens, or callback urls', function (): void {
    $path = configureStructuredLogTest();
    Log::channel('single')->warning(unsafeLogMessage(), unsafeLogContext());
    $log = (string) file_get_contents($path);
    $payload = json_decode($log, true);

    expect($payload)->toBeArray()
        ->and($payload['message'])->toBe('[REDACTED_CALLBACK_URL]')
        ->and($payload['context']['nik'])->toBe('[REDACTED]')
        ->and($payload['context']['nested']['safe'])->toBe('ok')
        ->and($log)->not->toContain('6472010101010001')
        ->not->toContain('6472019999999999')
        ->not->toContain('token-rahasia')
        ->not->toContain('secret-code');
});

function configureStructuredLogTest(): string
{
    $path = storage_path('logs/structured-logging-test.log');
    @unlink($path);
    config()->set('logging.channels.single.path', $path);
    config()->set('logging.channels.single.tap', [RedactSensitiveLogData::class]);
    config()->set('logging.channels.single.formatter', JsonFormatter::class);
    Log::forgetChannel('single');

    return $path;
}

function unsafeLogMessage(): string
{
    return 'https://dinsos.test/api/auth/sso/callback?code=secret-code&state=secret-state';
}

function unsafeLogContext(): array
{
    return [
        'nik' => '6472010101010001',
        'authorization' => 'Bearer token-rahasia',
        'nested' => ['no_kk' => '6472019999999999', 'safe' => 'ok'],
    ];
}
