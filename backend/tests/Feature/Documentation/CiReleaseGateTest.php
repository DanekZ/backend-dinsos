<?php

function ciWorkflow(): string
{
    return file_get_contents(dirname(base_path()).'/.github/workflows/ci.yml');
}

function ciReleaseGateRunbook(): string
{
    return file_get_contents(dirname(base_path()).'/docs/runbooks/ci-release-gates.md');
}

function envExample(): string
{
    return file_get_contents(base_path('.env.example'));
}

it('keeps production readiness gates wired in CI but opt-in', function () {
    expect(ciWorkflow())
        ->toContain("vars.DINSOS_RUN_RELEASE_GATES == 'true'")
        ->toContain('php artisan dinsos:deployment:check')
        ->toContain('php artisan dinsos:capacity:check')
        ->toContain('php artisan dinsos:prod-config-check --force')
        ->toContain('php artisan dinsos:go-live:check')
        ->toContain('APP_ENV: production')
        ->toContain('APP_DEBUG: "false"')
        ->toContain('DINSOS_PII_PEPPER: ${{ secrets.DINSOS_PII_PEPPER }}')
        ->toContain('SSO_CLIENT_SECRET: ${{ secrets.SSO_CLIENT_SECRET }}')
        ->toContain('DINSOS_CAPTCHA_SECRET: ${{ secrets.DINSOS_CAPTCHA_SECRET }}')
        ->toContain("DINSOS_PUBLIC_CACHE_TTL_SECONDS: \${{ vars.DINSOS_PUBLIC_CACHE_TTL_SECONDS || '60' }}")
        ->toContain('DINSOS_RUNTIME_SMOKE_EVIDENCE: ${{ vars.DINSOS_RUNTIME_SMOKE_EVIDENCE }}')
        ->toContain('DINSOS_CAPACITY_LOAD_TEST_EVIDENCE: ${{ vars.DINSOS_CAPACITY_LOAD_TEST_EVIDENCE }}')
        ->toContain('DINSOS_REDIS_EVIDENCE: ${{ vars.DINSOS_REDIS_EVIDENCE }}')
        ->toContain('DINSOS_DB_POOLER_EVIDENCE: ${{ vars.DINSOS_DB_POOLER_EVIDENCE }}')
        ->toContain('DINSOS_CUTOVER_EVIDENCE: ${{ vars.DINSOS_CUTOVER_EVIDENCE }}')
        ->toContain('DINSOS_GOLIVE_EVIDENCE_TEMPLATE: docs/evidence-templates/phase07-go-live.md');
});

it('keeps staging public API smoke explicitly opt-in', function () {
    expect(ciWorkflow())
        ->toContain("vars.DINSOS_RUN_STAGING_PUBLIC_API_SMOKE == 'true'")
        ->toContain("github.ref != 'refs/heads/main'")
        ->toContain("DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS: \${{ vars.DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS || '1500' }}")
        ->toContain('php artisan dinsos:public-api:smoke --base-url="${{ vars.DINSOS_STAGING_BASE_URL }}" --max-ms="$DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS"');
});

it('keeps Cloudflare Pages staging deploy opt-in', function () {
    expect(ciWorkflow())
        ->toContain("vars.DINSOS_DEPLOY_CLOUDFLARE_STAGING == 'true'")
        ->toContain('VITE_API_BASE_URL: ${{ vars.DINSOS_STAGING_API_BASE_URL')
        ->toContain('Guard Cloudflare staging API URL')
        ->toContain('DINSOS_STAGING_API_BASE_URL must be HTTPS and end with /api')
        ->toContain('CLOUDFLARE_API_TOKEN: ${{ secrets.CLOUDFLARE_API_TOKEN }}')
        ->toContain('npx wrangler@4 pages deploy dist')
        ->toContain('--project-name="$CLOUDFLARE_PAGES_PROJECT"')
        ->toContain('--branch="$CLOUDFLARE_PAGES_BRANCH"');
});

it('runs dependency audits in CI', function () {
    expect(ciWorkflow())
        ->toContain('composer audit --locked')
        ->toContain('npm audit --audit-level=high');
});

it('documents every CI release gate variable and secret', function () {
    preg_match_all('/\\b(?:vars|secrets)\\.([A-Z0-9_]+)/', ciWorkflow(), $matches);
    $missing = collect($matches[1])
        ->unique()
        ->reject(fn (string $name) => str_contains(ciReleaseGateRunbook(), "`{$name}`"))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('keeps CI release gate inputs mirrored in env example', function () {
    preg_match_all('/\\b(?:vars|secrets)\\.([A-Z0-9_]+)/', ciWorkflow(), $matches);
    $githubOnly = [
        'CLOUDFLARE_ACCOUNT_ID',
        'CLOUDFLARE_API_TOKEN',
        'CLOUDFLARE_PAGES_BRANCH',
        'CLOUDFLARE_PAGES_PROJECT',
        'DINSOS_DEPLOY_CLOUDFLARE_STAGING',
        'DINSOS_RUN_STAGING_PUBLIC_API_SMOKE',
        'DINSOS_STAGING_PUBLIC_API_SMOKE_MAX_MS',
        'DINSOS_RUN_RELEASE_GATES',
        'DINSOS_STAGING_API_BASE_URL',
        'DINSOS_STAGING_BASE_URL',
    ];
    $missing = collect($matches[1])
        ->unique()
        ->diff($githubOnly)
        ->reject(fn (string $name) => preg_match("/^{$name}=/m", envExample()) === 1)
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('keeps every backend evidence env represented in CI inventory', function () {
    preg_match_all("/env\\('([A-Z0-9_]*_EVIDENCE)'/", file_get_contents(config_path('dinsos.php')), $matches);
    $names = collect($matches[1])->unique()->sort()->values();
    $missing = $names
        ->reject(fn (string $name) => str_contains(ciWorkflow(), $name))
        ->merge($names->reject(fn (string $name) => str_contains(ciReleaseGateRunbook(), "`{$name}`")))
        ->unique()
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('keeps public cache ttl envs represented in CI inventory', function () {
    preg_match_all("/env\\('(DINSOS_PUBLIC_CACHE_[A-Z0-9_]+)'/", file_get_contents(config_path('dinsos.php')), $matches);
    $names = collect($matches[1])->unique()->sort()->values();
    $missing = $names
        ->reject(fn (string $name) => str_contains(ciWorkflow(), $name))
        ->merge($names->reject(fn (string $name) => str_contains(ciReleaseGateRunbook(), "`{$name}`")))
        ->merge($names->reject(fn (string $name) => preg_match("/^{$name}=/m", envExample()) === 1))
        ->unique()
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
