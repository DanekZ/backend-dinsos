<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Services\AggregationService;
use function Pest\Laravel\get;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function k6PublicCachedEndpoints(): array
{
    $script = file_get_contents(dirname(base_path()).'/scripts/k6/public-cached.js');

    preg_match_all("/'\\/api\\/public\\/[^']+'/", $script, $matches);

    return array_values(array_unique(array_map(fn (string $path) => trim($path, "'"), $matches[0])));
}

function capacityDocEndpoints(string $path, string $heading): array
{
    preg_match_all('/\/api\/public\/[A-Za-z0-9_\/.-]+/', markdownSection($path, $heading), $matches);

    return array_values(array_unique($matches[0]));
}

function markdownSection(string $path, string $heading): string
{
    $content = file_get_contents(dirname(base_path()).'/'.$path);
    $start = strpos($content, "## $heading");

    if ($start === false) {
        return '';
    }

    $section = substr($content, $start);
    $next = strpos($section, "\n## ", 4);

    return $next === false ? $section : substr($section, 0, $next);
}

function cloudflareCacheRuleExpression(): string
{
    preg_match(
        '/```text\n(?P<rule>.*?)\n```/s',
        markdownSection('docs/runbooks/performance-capacity.md', 'Cloudflare cache rule'),
        $matches
    );

    expect($matches['rule'] ?? null)->not->toBeNull();

    return trim($matches['rule']);
}

function publicCachedResponseEndpoints(): array
{
    return collect(Route::getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true))
        ->map(fn ($route) => '/'.$route->uri())
        ->filter(fn (string $uri) => str_starts_with($uri, '/api/public/'))
        ->filter(fn (string $uri) => str_contains(get($uri)->headers->get('Cache-Control') ?? '', 's-maxage='))
        ->values()
        ->all();
}

function publicCacheForbiddenSmokeUris(): array
{
    return [
        '/api/public/penerima',
        '/api/auth/me',
        '/api/penerima/cek-status',
        '/api/staff/dashboard',
    ];
}

function assertNoPublicCache(string $uri): void
{
    $header = get($uri)->headers->get('Cache-Control') ?? '';

    expect($header)->toContain('no-store')
        ->toContain('private')
        ->not->toContain('public')
        ->not->toContain('s-maxage')
        ->not->toContain('stale-while-revalidate');
}

function capacityRouteMiddlewareFor(string $uri): string
{
    $route = collect(Route::getRoutes())->first(fn ($route) => $route->uri() === $uri);

    expect($route)->not->toBeNull();

    return implode('|', $route->gatherMiddleware());
}

function capacityRouteMiddlewareStartingWith(string $prefix): array
{
    return collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), $prefix))
        ->mapWithKeys(fn ($route) => [$route->uri() => implode('|', $route->gatherMiddleware())])
        ->all();
}

function aggregateMutationControllerFiles(): array
{
    return [
        'Http/Controllers/Staff/BansosDisbursementController.php',
        'Http/Controllers/Staff/BansosProgramController.php',
        'Http/Controllers/Staff/HouseholdController.php',
        'Http/Controllers/Staff/IndividualController.php',
    ];
}

function appFilesContaining(string $needle): array
{
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));

    return collect($files)
        ->filter(fn (SplFileInfo $file) => $file->isFile() && $file->getExtension() === 'php')
        ->filter(fn (SplFileInfo $file) => str_contains(file_get_contents($file->getPathname()), $needle))
        ->map(fn (SplFileInfo $file) => str_replace(base_path().'/', '', $file->getPathname()))
        ->values()
        ->all();
}

it('keeps postgres hot path indexes registered', function () {
    $indexes = DB::table('pg_indexes')
        ->where('schemaname', DB::raw('current_schema()'))
        ->pluck('indexname')
        ->all();

    expect($indexes)->toContain(
        'bansos_disbursements_disalurkan_individual_idx',
        'bansos_disbursements_disalurkan_nominal_idx',
        'bansos_disbursements_program_periode_id_idx',
        'bansos_disbursements_individual_salur_idx',
        'households_kelurahan_id_id_idx',
        'households_desil_idx',
        'individuals_household_id_id_idx',
        'individuals_difabel_id_idx',
        'disabilities_jenis_idx',
        'recipient_links_user_verified_idx',
        'data_right_requests_user_id_id_idx',
        'data_right_requests_nik_hash_id_idx',
        'data_right_requests_status_type_id_idx',
        'audit_logs_created_id_idx',
        'audit_logs_entity_created_id_idx',
        'audit_logs_action_created_id_idx',
        'audit_logs_actor_created_id_idx',
        'import_rows_import_row_no_idx',
        'import_rows_import_id_id_idx',
    );
});

it('keeps docker runtime on octane frankenphp', function () {
    $dockerfile = file_get_contents(base_path('Dockerfile'));
    $composer = json_decode(file_get_contents(base_path('composer.json')), true);
    $workflow = file_get_contents(dirname(base_path()).'/.github/workflows/ci.yml');

    expect($composer['require'])->toHaveKey('laravel/octane')
        ->and(config('octane.server'))->toBe('frankenphp')
        ->and($dockerfile)->toContain('php8.4-alpine')
        ->and($dockerfile)->toContain('octane:start')
        ->toContain('--server=frankenphp')
        ->toContain('--max-requests=1000')
        ->toContain('pcntl')
        ->toContain('docker-php-ext-enable redis')
        ->toContain('opcache')
        ->toContain('opcache.enable=1')
        ->toContain('opcache.validate_timestamps=0')
        ->not->toContain('artisan", "serve');

    expect($workflow)->toContain('pcntl')
        ->toContain('Backend image boot smoke')
        ->toContain('docker run --rm -d --name dinsos-backend-ci-smoke')
        ->toContain('curl -fsS http://127.0.0.1:18080/up')
        ->toContain('docker logs dinsos-backend-ci-smoke');
});

it('keeps import stage and commit throughput-friendly', function () {
    $stage = file_get_contents(app_path('Actions/Import/StageImport.php'));
    $commit = file_get_contents(app_path('Services/Import/ImportCommitter.php'));

    expect($stage)->toContain('ImportRow::insert')
        ->and($commit)->toContain('chunkById')
        ->and($commit)->not->toContain('rows()->get()');
});

it('keeps local compose processes gated on healthy redis', function () {
    $compose = file_get_contents(dirname(base_path()).'/compose.yml');

    expect($compose)->toContain('redis-cli')
        ->toContain('condition: service_healthy')
        ->toContain('QUEUE_CONNECTION: redis')
        ->toContain('CACHE_STORE: redis')
        ->toContain('SESSION_DRIVER: redis');
});

it('does not register app singletons that can retain request state under octane', function () {
    $providers = collect(glob(app_path('Providers/*.php')))
        ->map(fn (string $file) => file_get_contents($file))
        ->implode("\n");

    expect($providers)->not->toContain('->singleton(')
        ->not->toContain('$this->app->singleton(');
});

it('keeps k6 load test scoped to public aggregate cache endpoints', function () {
    $endpoints = k6PublicCachedEndpoints();

    expect($endpoints)->toEqualCanonicalizing([
        '/api/public/dashboard',
        '/api/public/desil',
        '/api/public/difabel',
        '/api/public/privacy-notice',
        '/api/public/reports/aggregate.pdf',
    ])->toHaveCount(5);

    expect(file_get_contents(dirname(base_path()).'/scripts/k6/public-cached.js'))
        ->toContain('TARGET_RPS')
        ->toContain('DINSOS_CAPACITY_CACHED_P95_MS')
        ->toContain('DINSOS_CAPACITY_ERROR_RATE_MAX')
        ->toContain('REQUIRE_EDGE_HIT')
        ->toContain('CHECK_RATE_THRESHOLD')
        ->toContain('checks:')
        ->toContain('Cf-Ray')
        ->toContain('Set-Cookie')
        ->toContain('response.cookies')
        ->toContain("headerValue(res, 'Vary')")
        ->toContain('headerValue')
        ->toContain('BASE_URL is required for 10K public cached claim')
        ->toContain('HTTPS non-local BASE_URL is required for 10K public cached claim')
        ->toContain("url.protocol === 'https:'")
        ->toContain('isPlaceholderHost(url.hostname)')
        ->toContain('isReservedHost(url.hostname)')
        ->toContain('isLocalHost(url.hostname)')
        ->toContain('isPrivateIpv4(url.hostname)')
        ->toContain('isReservedIpv4(url.hostname)')
        ->toContain('isPrivateIpv6(url.hostname)')
        ->toContain("'.test'")
        ->toContain('100 && parts[1] >= 64')
        ->toContain("normalized.startsWith('fd')")
        ->toContain('/^fe[89ab]/')
        ->toContain("normalized.startsWith('2001:db8')")
        ->toContain("'::ffff:'")
        ->toContain('REQUIRE_EDGE_HIT=true is required for 10K public cached claim')
        ->toContain('DINSOS_CAPACITY_CACHED_P95_MS is required for 10K public cached claim')
        ->toContain('DINSOS_CAPACITY_ERROR_RATE_MAX is required for 10K public cached claim');
});

it('keeps capacity endpoint inventory synced with runtime cache headers', function () {
    $cached = publicCachedResponseEndpoints();

    expect($cached)->toEqualCanonicalizing(k6PublicCachedEndpoints())
        ->and(capacityDocEndpoints('docs/runbooks/performance-capacity.md', 'Endpoint cache-safe'))
        ->toEqualCanonicalizing($cached)
        ->and(capacityDocEndpoints('docs/tdd/09-performance-capacity.md', 'Endpoint cache-safe'))
        ->toEqualCanonicalizing($cached);

    expect(capacityDocEndpoints('docs/runbooks/performance-capacity.md', 'Dilarang cache public'))
        ->not->toContain(...$cached);
});

it('keeps public cache headers off forbidden smoke surfaces', function () {
    foreach (publicCacheForbiddenSmokeUris() as $uri) {
        assertNoPublicCache($uri);
    }
});

it('keeps private api surfaces behind no-store middleware', function () {
    foreach (['api/auth', 'api/penerima', 'api/staff'] as $prefix) {
        foreach (capacityRouteMiddlewareStartingWith($prefix) as $uri => $middleware) {
            expect($middleware, $uri)->toContain('no-store');
        }
    }

    expect(capacityRouteMiddlewareFor('api/public/penerima'))->toContain('no-store');
});

it('keeps cached public aggregate responses cookie-free for edge caching', function () {
    foreach (k6PublicCachedEndpoints() as $uri) {
        $headers = get($uri)->headers;

        expect($headers->has('Set-Cookie'))->toBeFalse()
            ->and($headers->get('Vary') ?? '')->not->toContain('Cookie');
    }
});

it('keeps cached aggregate exception responses no-store', function () {
    $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
    foreach (k6PublicCachedEndpoints() as $uri) {
        expect($bootstrap)->toContain(ltrim($uri, '/'));
    }

    $this->withExceptionHandling();
    app()->bind(AggregationService::class, fn () => new class extends AggregationService
    {
        public function summary(): array
        {
            throw new RuntimeException('aggregate failed');
        }
    });

    $header = get('/api/public/dashboard')->headers->get('Cache-Control') ?? '';
    expect($header)->toContain('no-store')->not->toContain('s-maxage');
});

it('keeps cache control writes confined to aggregate controllers', function () {
    expect(appFilesContaining('Cache-Control'))->toEqualCanonicalizing([
        'app/Http/Controllers/Public/PublicController.php',
        'app/Http/Controllers/ReportController.php',
    ]);
});

it('keeps staff aggregate mutations invalidating public aggregate cache', function () {
    foreach (aggregateMutationControllerFiles() as $file) {
        $source = file_get_contents(app_path($file));

        expect($source)->toContain('PublicAggregateCache')
            ->and(substr_count($source, 'forgetAll()'))->toBeGreaterThanOrEqual(3);
    }
});

it('documents cloudflare cache rule as exact allowlist only', function () {
    $runbook = markdownSection('docs/runbooks/performance-capacity.md', 'Cloudflare cache rule');
    $rule = cloudflareCacheRuleExpression();

    preg_match_all('/http\.request\.uri\.path eq "([^"]+)"/', $rule, $matches);

    expect($matches[1])->toEqualCanonicalizing(k6PublicCachedEndpoints())
        ->toHaveCount(5)
        ->and($rule)->not->toContain('*')
        ->not->toContain('/api/public/penerima')
        ->not->toContain('/api/auth')
        ->not->toContain('/api/penerima')
        ->not->toContain('/api/staff')
        ->and($runbook)->toContain('Jangan pakai wildcard `/api/public/*`');
});

it('keeps phase09 evidence template anchored to verifiable cache signals', function () {
    $template = file_get_contents(dirname(base_path()).'/docs/evidence-templates/phase09-performance-capacity.md');

    expect($template)
        ->toContain('checks')
        ->toContain('Cf-Cache-Status')
        ->toContain('CF-Ray')
        ->toContain('Set-Cookie')
        ->toContain('Vary: Cookie')
        ->toContain('no-store, private')
        ->toContain('EXPLAIN (ANALYZE, BUFFERS)')
        ->not->toContain('Raw response')
        ->not->toContain('Raw log');
});
