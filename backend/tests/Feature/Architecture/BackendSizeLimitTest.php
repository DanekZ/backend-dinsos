<?php

function backendPhpFiles(array $roots): array
{
    $files = [];
    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);

    return $files;
}

function backendRelativePath(string $file): string
{
    return str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
}

function nextBraceIndex(array $tokens, int $start): ?int
{
    for ($index = $start, $count = count($tokens); $index < $count; $index++) {
        if ($tokens[$index]->text === ';') {
            return null;
        }
        if ($tokens[$index]->text === '{') {
            return $index;
        }
    }

    return null;
}

function blockEndToken(array $tokens, int $open): PhpToken
{
    $depth = 0;
    foreach (array_slice($tokens, $open) as $token) {
        $depth += $token->text === '{' ? 1 : 0;
        if ($token->text !== '}') {
            continue;
        }
        $depth--;
        if ($depth === 0) {
            return $token;
        }
    }

    throw new RuntimeException('Unclosed function block.');
}

function phpFunctionSpans(string $file): array
{
    $spans = [];
    $tokens = PhpToken::tokenize(file_get_contents($file));
    foreach ($tokens as $index => $token) {
        if (! $token->is(T_FUNCTION)) {
            continue;
        }
        $open = nextBraceIndex($tokens, $index);
        if ($open === null) {
            continue;
        }
        $endLine = blockEndToken($tokens, $open)->line;
        $spans[] = ['line' => $token->line, 'loc' => $endLine - $token->line + 1];
    }

    return $spans;
}

it('keeps backend PHP files within the 500 LOC cap', function () {
    $tooLarge = collect(backendPhpFiles(['app', 'routes', 'tests']))
        ->mapWithKeys(fn (string $file) => [backendRelativePath($file) => count(file($file))])
        ->filter(fn (int $lines) => $lines > 500)
        ->all();

    expect($tooLarge)->toBe([]);
});

it('keeps backend app and route functions within the 20 LOC cap', function () {
    $violations = [];
    foreach (backendPhpFiles(['app', 'routes']) as $file) {
        foreach (phpFunctionSpans($file) as $span) {
            if ($span['loc'] > 20) {
                $violations[] = backendRelativePath($file).":{$span['line']} ({$span['loc']} LOC)";
            }
        }
    }

    expect($violations)->toBe([]);
});
