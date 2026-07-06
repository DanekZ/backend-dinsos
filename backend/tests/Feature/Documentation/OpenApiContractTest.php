<?php

use Illuminate\Support\Facades\Route;

function openApiPaths(): array
{
    preg_match_all('/^  (\/api\/[^:]+):$/m', file_get_contents(base_path('public/openapi.yaml')), $matches);

    return $matches[1];
}

function apiStabilizationTddGuide(): string
{
    return file_get_contents(dirname(base_path()).'/docs/tdd/08-api-stabilization.md');
}

it('documents every Laravel API path in OpenAPI', function () {
    $routes = collect(Route::getRoutes())
        ->map(fn ($route) => '/'.$route->uri())
        ->filter(fn (string $uri) => str_starts_with($uri, '/api/'))
        ->unique()
        ->values()
        ->all();

    expect(array_values(array_diff($routes, openApiPaths())))->toBe([]);
});

it('keeps OpenAPI under the file LOC ceiling', function () {
    expect(count(file(base_path('public/openapi.yaml'))))->toBeLessThanOrEqual(500);
});

it('keeps API stabilization TDD commands wired to hardening tests', function () {
    foreach ([
        'tests/Feature/Auth/RoleMatrixTest.php',
        'tests/Feature/OpenApiDocsTest.php',
        'tests/Feature/Documentation/OpenApiContractTest.php',
        'tests/Feature/Public/PublicTransparencyTest.php',
        'tests/Feature/Security/PublicApiSmokeCommandTest.php',
        'tests/Feature/Security/RuntimeResponseContractTest.php',
        'tests/Feature/Security/AuditCoverageTest.php',
        'tests/Feature/Import/ImportCommitterTest.php',
    ] as $testFile) {
        expect(apiStabilizationTddGuide())->toContain($testFile);
    }
});
