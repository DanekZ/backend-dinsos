<?php

function stagingApiDeployWorkflow(): string
{
    return file_get_contents(dirname(base_path()).'/.github/workflows/deploy-api-staging.yml');
}

function stagingComposeFile(): string
{
    return file_get_contents(dirname(base_path()).'/compose.staging.yml');
}

it('keeps API staging deploy SSH-keyed and gated', function () {
    expect(stagingApiDeployWorkflow())
        ->toContain('workflow_dispatch')
        ->toContain('environment: staging')
        ->toContain('concurrency:')
        ->toContain('STAGING_SSH_PRIVATE_KEY')
        ->toContain('STAGING_SSH_KNOWN_HOSTS')
        ->toContain('rsync -az --delete')
        ->toContain('docker compose --env-file backend/.env -f compose.staging.yml')
        ->toContain('ps --services --filter status=running')
        ->toContain('Required service is not running')
        ->toContain('php artisan dinsos:deployment:smoke')
        ->toContain('php artisan dinsos:public-api:smoke')
        ->toContain('DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS')
        ->not->toContain('sshpass')
        ->not->toContain('password:');
});

it('keeps API staging compose on Octane, Redis, and secret-backed Postgres', function () {
    expect(stagingComposeFile())
        ->toContain('OCTANE_SERVER: frankenphp')
        ->toContain('CACHE_STORE: redis')
        ->toContain('QUEUE_CONNECTION: redis')
        ->toContain('SESSION_DRIVER: redis')
        ->toContain('POSTGRES_PASSWORD: ${DB_PASSWORD:?DB_PASSWORD is required}')
        ->not->toContain('POSTGRES_PASSWORD: dinsos');
});

it('documents every API staging deploy input', function () {
    preg_match_all('/\\b(?:vars|secrets)\\.([A-Z0-9_]+)/', stagingApiDeployWorkflow(), $matches);
    $doc = ciReleaseGateRunbook();
    $missing = collect($matches[1])
        ->unique()
        ->reject(fn (string $name) => str_contains($doc, "`{$name}`"))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
