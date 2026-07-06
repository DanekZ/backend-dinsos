<?php

function stagingApiDeployWorkflow(): string
{
    return file_get_contents(dirname(base_path()).'/.github/workflows/deploy-api-staging.yml');
}

function stagingComposeFile(): string
{
    return file_get_contents(dirname(base_path()).'/compose.staging.yml');
}

function stagingCiReleaseGateRunbook(): string
{
    return file_get_contents(dirname(base_path()).'/docs/runbooks/ci-release-gates.md');
}

it('keeps API staging deploy self-hosted and gated', function () {
    expect(stagingApiDeployWorkflow())
        ->toContain('workflow_dispatch')
        ->toContain('runs-on: [self-hosted, Linux, X64, dinsos-staging]')
        ->toContain('environment: staging')
        ->toContain('concurrency:')
        ->toContain('RUNNER_ENVIRONMENT')
        ->toContain('rsync -az --delete')
        ->toContain('docker compose --env-file backend/.env -f compose.staging.yml')
        ->toContain('packages: write')
        ->toContain('ghcr.io/${GITHUB_REPOSITORY,,}/backend')
        ->toContain('docker push "$DINSOS_BACKEND_IMAGE"')
        ->toContain('docker image rm "$DINSOS_BACKEND_IMAGE"')
        ->toContain('$compose pull api queue scheduler')
        ->toContain('$compose up -d --no-build --remove-orphans db redis api queue scheduler')
        ->toContain('ps --services --filter status=running')
        ->toContain('Required service is not running')
        ->toContain('php artisan dinsos:deployment:smoke')
        ->toContain('php artisan dinsos:public-api:smoke')
        ->toContain('DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS')
        ->not->toContain('STAGING_SSH_PRIVATE_KEY')
        ->not->toContain('STAGING_SSH_KNOWN_HOSTS')
        ->not->toContain('ssh -i')
        ->not->toContain('sshpass')
        ->not->toContain('password:');
});

it('keeps API staging compose on Octane, Redis, and secret-backed Postgres', function () {
    expect(stagingComposeFile())
        ->toContain('image: ${DINSOS_BACKEND_IMAGE:-dinsos-backend:staging-local}')
        ->toContain('context: ./backend')
        ->toContain('OCTANE_SERVER: frankenphp')
        ->toContain('CACHE_STORE: redis')
        ->toContain('QUEUE_CONNECTION: redis')
        ->toContain('SESSION_DRIVER: redis')
        ->toContain('POSTGRES_PASSWORD: ${DB_PASSWORD:?DB_PASSWORD is required}')
        ->not->toContain('POSTGRES_PASSWORD: dinsos');
});

it('documents every API staging deploy input', function () {
    preg_match_all('/\\b(?:vars|secrets)\\.([A-Z0-9_]+)/', stagingApiDeployWorkflow(), $matches);
    $doc = stagingCiReleaseGateRunbook();
    $missing = collect($matches[1])
        ->unique()
        ->reject(fn (string $name) => str_contains($doc, "`{$name}`"))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
