<?php

use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;

function openApiOperations(string $spec): array
{
    $operations = [];
    $path = null;

    foreach (explode("\n", $spec) as $line) {
        if (preg_match('/^  (\/api\/[^:]+):$/', $line, $match)) {
            $path = $match[1];
            $operations[$path] = [];
        } elseif ($path && preg_match('/^    (get|post|put|patch|delete):$/', $line, $match)) {
            $operations[$path][] = strtoupper($match[1]);
        }
    }

    return $operations;
}

function apiRouteOperations(): array
{
    $operations = [];

    collect(Route::getRoutes())
        ->reject(fn ($route) => ! str_starts_with($route->uri(), 'api/'))
        ->each(function ($route) use (&$operations) {
            $path = '/'.$route->uri();
            $operations[$path] = array_merge($operations[$path] ?? [], array_diff($route->methods(), ['HEAD']));
        });

    ksort($operations);

    return $operations;
}

function authApiRouteOperations(): array
{
    $operations = [];

    collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'))
        ->filter(fn ($route) => str_contains(implode('|', $route->gatherMiddleware()), 'sanctum'))
        ->each(function ($route) use (&$operations) {
            $path = '/'.$route->uri();
            $operations[$path] = array_merge($operations[$path] ?? [], array_diff($route->methods(), ['HEAD']));
        });

    ksort($operations);

    return $operations;
}

function openApiOperationBlock(string $spec, string $path, string $method): string
{
    preg_match('/^  '.preg_quote($path, '/').":\n(.*?)(?=^  \/api\/|^components:|\z)/ms", $spec, $pathMatch);
    preg_match('/^    '.strtolower($method).":\n(.*?)(?=^    (get|post|put|patch|delete):|^  \/api\/|^components:|\z)/ms", $pathMatch[1] ?? '', $methodMatch);

    return $methodMatch[1] ?? '';
}

function openApiPublicCacheHeaderPaths(string $spec): array
{
    $paths = [];

    foreach (openApiOperations($spec) as $path => $methods) {
        foreach ($methods as $method) {
            if (str_contains(openApiOperationBlock($spec, $path, $method), 'PublicAggregateCacheControl')) {
                $paths[] = $path;
            }
        }
    }

    return array_values(array_unique($paths));
}

function schemaBlock(string $spec, string $schema, string $nextSchema): string
{
    return explode("    $nextSchema:", explode("    $schema:", $spec)[1])[0];
}

function openApiRefs(string $spec): array
{
    preg_match_all('/\\$ref:\s*["\']?(#[^"\' }\],]+)/', $spec, $matches);

    return array_map(fn (string $ref) => explode('/', ltrim($ref, '#/')), $matches[1]);
}

function routePathParams(string $path): array
{
    preg_match_all('/\{([^}]+)\}/', $path, $matches);

    return $matches[1];
}

function openApiParameter(string $spec, string $name): string
{
    preg_match('/^    '.preg_quote($name, '/').': (?<line>.+)$/m', $spec, $match);

    return $match['line'] ?? '';
}

function openApiPathParams(string $spec, string $block): array
{
    preg_match_all('/name: ([A-Za-z0-9_]+), in: path/', $block, $inline);
    preg_match_all("/\\\$ref: '#\\/components\\/parameters\\/([^']+)'/", $block, $refs);

    $names = $inline[1];
    foreach ($refs[1] as $ref) {
        preg_match('/name: ([A-Za-z0-9_]+), in: path/', openApiParameter($spec, $ref), $match);
        $names = array_merge($names, array_filter([$match[1] ?? null]));
    }

    return array_values(array_unique($names));
}

function componentBlock(string $spec, string $section): string
{
    $components = explode("components:\n", $spec, 2)[1] ?? '';
    $tail = explode("  $section:", $components, 2)[1] ?? '';

    return preg_split('/\n  [A-Za-z]+:/', $tail, 2)[0];
}

function schemaBlocksByPrefix(string $spec, string $prefix): array
{
    $schemas = "\n".(explode("  schemas:\n", $spec, 2)[1] ?? '');
    preg_match_all('/\n    ('.preg_quote($prefix, '/').'[A-Za-z0-9_]*):(?<body>.*?)(?=\n    [A-Za-z0-9_]+:|\z)/s', $schemas, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match) => strtolower($match['body']), $matches);
}

function componentResponseSchemaRef(string $spec, string $name): ?string
{
    $responses = "\n".componentBlock($spec, 'responses');
    preg_match('/\n    '.preg_quote($name, '/').':.*?#\/components\/schemas\/([^\'"}]+)/s', $responses, $match);

    return $match[1] ?? null;
}

function successJsonSchemaRefs(string $spec, string $block): array
{
    preg_match_all("/'(2\d\d)': .*application\/json: \{schema: \{\\\$ref: '#\/components\/schemas\/([^']+)'/", $block, $inline);
    preg_match_all("/'(2\d\d)': \{\\\$ref: '#\/components\/responses\/([^']+)'/", $block, $components);
    $refs = $inline[2];
    foreach ($components[2] as $response) {
        $refs[] = componentResponseSchemaRef($spec, $response);
    }

    return array_values(array_unique(array_filter($refs)));
}

function errorResponseRefs(string $block): array
{
    preg_match_all("/'([45]\d\d)': \{\\\$ref: '#\/components\/responses\/([^']+)'/", $block, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match) => [$match[1], $match[2]], $matches);
}

function requestBodyComponent(string $spec, string $name): string
{
    preg_match('/^    '.preg_quote($name, '/').': (?<body>.+)$/m', componentBlock($spec, 'requestBodies'), $match);

    return $match['body'] ?? '';
}

function requestBodyBlock(string $spec, string $block): string
{
    preg_match("/requestBody: \{\\\$ref: '#\/components\/requestBodies\/([^']+)'/", $block, $ref);
    preg_match('/requestBody: (?<body>\{.*\})/', $block, $inline);

    return $ref ? requestBodyComponent($spec, $ref[1]) : ($inline['body'] ?? '');
}

function schemaHasExample(string $spec, string $schema): bool
{
    return str_contains(schemaBlockByName($spec, $schema), 'example:');
}

function schemaHasRequired(string $spec, string $schema): bool
{
    return str_contains(schemaBlockByName($spec, $schema), 'required:');
}

function schemaBlockByName(string $spec, string $schema): string
{
    $schemas = "\n".(explode("  schemas:\n", $spec, 2)[1] ?? '');
    preg_match('/\n    '.preg_quote($schema, '/').':(?<body>.*?)(?=\n    [A-Za-z0-9_]+:|\z)/s', $schemas, $match);

    return $match['body'] ?? '';
}

function successContractError(string $block): ?string
{
    if (! preg_match("/'(2\d\d|3\d\d)':/", $block)) {
        return 'missing success response';
    }

    if (preg_match("/'(204|302)':/", $block) && ! preg_match("/'(200|201|202)':/", $block)) {
        return null;
    }

    if (str_contains($block, 'schema:') || str_contains($block, "#/components/responses/Message")) {
        return null;
    }

    return 'missing JSON schema';
}

it('serves Swagger UI and the OpenAPI spec', function () {
    get('/api-docs')->assertOk();
    get('/openapi.yaml')->assertOk();

    expect(file_get_contents(public_path('api-docs.html')))->toContain('/openapi.yaml');
    expect(file_get_contents(public_path('openapi.yaml')))->toContain('openapi: 3.0.3');
});

it('documents every API route operation', function () {
    $operations = openApiOperations(file_get_contents(public_path('openapi.yaml')));
    $routes = apiRouteOperations();

    expect(array_keys($operations))->toEqualCanonicalizing(array_keys($routes));

    foreach ($routes as $path => $methods) {
        expect($operations[$path])->toEqualCanonicalizing($methods);
    }
});

it('keeps OpenAPI component references resolvable', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (openApiRefs($spec) as [$root, $section, $name]) {
        expect($root)->toBe('components', "#/$root/$section/$name");
        expect(componentBlock($spec, $section))->toContain("    $name:");
    }
});

it('documents every operation success response as an explicit contract', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (openApiOperations($spec) as $path => $methods) {
        foreach ($methods as $method) {
            $block = openApiOperationBlock($spec, $path, $method);
            expect(successContractError($block))->toBeNull("$method $path");
        }
    }
});

it('documents success JSON response schemas with synthetic examples', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (openApiOperations($spec) as $path => $methods) {
        foreach ($methods as $method) {
            foreach (successJsonSchemaRefs($spec, openApiOperationBlock($spec, $path, $method)) as $schema) {
                expect(schemaHasExample($spec, $schema))->toBeTrue("$method $path -> $schema");
            }
        }
    }
});

it('documents success JSON response schemas with required fields', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (openApiOperations($spec) as $path => $methods) {
        foreach ($methods as $method) {
            foreach (successJsonSchemaRefs($spec, openApiOperationBlock($spec, $path, $method)) as $schema) {
                expect(schemaHasRequired($spec, $schema))->toBeTrue("$method $path -> $schema");
            }
        }
    }
});

it('documents error JSON responses with error envelope schemas', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (openApiOperations($spec) as $path => $methods) {
        foreach ($methods as $method) {
            foreach (errorResponseRefs(openApiOperationBlock($spec, $path, $method)) as [$status, $response]) {
                expect(componentResponseSchemaRef($spec, $response))
                    ->toBeIn(['Error', 'ValidationError'], "$method $path $status $response");
            }
        }
    }
});

it('documents JSON request body requiredness explicitly', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (openApiOperations($spec) as $path => $methods) {
        foreach (array_intersect($methods, ['POST', 'PUT', 'PATCH']) as $method) {
            $body = requestBodyBlock($spec, openApiOperationBlock($spec, $path, $method));
            if ($body === '' || ! str_contains($body, 'application/json')) {
                continue;
            }
            expect($body)->toMatch('/required: (true|false)/', "$method $path");
        }
    }
});

it('documents route path parameters as OpenAPI path parameters', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    foreach (apiRouteOperations() as $path => $methods) {
        foreach ($methods as $method) {
            $block = openApiOperationBlock($spec, $path, $method);
            expect(openApiPathParams($spec, $block))->toEqualCanonicalizing(routePathParams($path), "$method $path");
        }
    }
});

it('documents authenticated API routes as bearer protected', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));
    $routes = authApiRouteOperations();

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $path => $methods) {
        foreach ($methods as $method) {
            expect(openApiOperationBlock($spec, $path, $method))->toContain('security: [{sanctum: []}]');
        }
    }
});

it('documents public cache headers only for aggregate-safe public routes', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    expect(componentBlock($spec, 'headers'))->toContain('PublicAggregateCacheControl')
        ->and(openApiPublicCacheHeaderPaths($spec))->toEqualCanonicalizing([
            '/api/public/dashboard',
            '/api/public/desil',
            '/api/public/difabel',
            '/api/public/privacy-notice',
            '/api/public/reports/aggregate.pdf',
        ]);
});

it('keeps public docs free from sensitive recipient fields', function () {
    $publicSpecs = schemaBlocksByPrefix(file_get_contents(public_path('openapi.yaml')), 'Public');

    expect($publicSpecs)->not->toBeEmpty();

    foreach ($publicSpecs as $publicSpec) {
        expect($publicSpec)->not->toContain('nik')
            ->not->toContain('no_kk')
            ->not->toContain('alamat')
            ->not->toContain('token');
    }
});

it('documents import upload as CSV or TXT only', function () {
    $spec = file_get_contents(public_path('openapi.yaml'));

    expect($spec)->toContain('description: CSV/TXT only')
        ->toContain('contentType: text/csv,text/plain');
});

it('does not document internal hashes in data-right responses', function () {
    $schema = schemaBlock(file_get_contents(public_path('openapi.yaml')), 'DataRightRequest', 'DataRightRequestEnvelope');

    expect($schema)->not->toContain('nik_hash');
});

it('does not document internal actor ids in data-right responses', function () {
    $schema = schemaBlock(file_get_contents(public_path('openapi.yaml')), 'DataRightRequest', 'DataRightRequestEnvelope');

    expect($schema)
        ->not->toContain('user_id')
        ->not->toContain('resolved_by');
});
