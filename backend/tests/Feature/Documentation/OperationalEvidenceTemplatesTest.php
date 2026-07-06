<?php

function evidenceTemplateDoc(string $path): string
{
    return file_get_contents(dirname(base_path()).'/'.$path);
}

function evidenceTemplateFiles(): array
{
    return glob(dirname(base_path()).'/docs/evidence-templates/*.md');
}

it('documents phase04 hardening evidence templates', function () {
    $doc = evidenceTemplateDoc('docs/evidence-templates/phase04-hardening.md');

    foreach ([
        'Monitoring Evidence',
        'Backup Restore Evidence',
        'Cloudflare WAF Evidence',
        'Security Review Evidence',
        'Jangan tulis NIK, No.KK, alamat, token, secret',
    ] as $text) {
        expect($doc)->toContain($text);
    }
});

it('documents phase03 deployment evidence templates', function () {
    $doc = evidenceTemplateDoc('docs/evidence-templates/phase03-deployment.md');

    foreach ([
        'Container Boot Evidence',
        'Runtime Smoke Evidence',
        'Queue Worker Evidence',
        'Scheduler Evidence',
        'R2 Storage Evidence',
        'Cloudflare Pages Staging Evidence',
        'php artisan dinsos:deployment:check',
        'php artisan dinsos:deployment:smoke',
        'Jangan tulis NIK, No.KK, alamat, token, secret',
    ] as $text) {
        expect($doc)->toContain($text);
    }
});

it('documents phase06 pdp operational evidence templates', function () {
    $doc = evidenceTemplateDoc('docs/evidence-templates/phase06-pdp-operational.md');

    foreach ([
        'DPO Contact Record',
        'Legal Basis Record',
        'Retention Decision Sheet',
        'Access Audit Evidence',
        'Secret/Pepper Policy Record',
        'PDN Residency Evidence',
        'Data Right SLA Record',
    ] as $text) {
        expect($doc)->toContain($text);
    }
});

it('documents phase07 go-live evidence templates', function () {
    $doc = evidenceTemplateDoc('docs/evidence-templates/phase07-go-live.md');

    foreach ([
        'Cutover Evidence',
        'Rollback Evidence',
        'Production Smoke Evidence',
        'Data Onboarding Evidence',
        'Jangan tulis NIK, No.KK, alamat, token, secret',
    ] as $text) {
        expect($doc)->toContain($text);
    }
});

it('documents phase09 performance capacity evidence templates', function () {
    $doc = evidenceTemplateDoc('docs/evidence-templates/phase09-performance-capacity.md');

    foreach ([
        'Capacity Evidence',
        'Public cache rule evidence ID',
        'Load test evidence ID',
        'Origin smoke evidence ID',
        'DB EXPLAIN evidence ID',
        'No PII evidence ID',
        'Redis evidence ID',
        'DB pooler evidence ID',
    ] as $text) {
        expect($doc)->toContain($text);
    }
});

it('documents deployment smoke runtime scope', function () {
    $doc = evidenceTemplateDoc('docs/runbooks/deployment-smoke.md');

    expect($doc)->toContain('current_app_runtime')
        ->toContain('inside API container')
        ->toContain('Jangan jalankan sebagai URL-only CI check')
        ->toContain('league/flysystem-aws-s3-v3')
        ->toContain('AWS_ENDPOINT');
});

it('keeps evidence template fields from requesting raw pii or secrets', function () {
    $sensitive = 'nik|no\.kk|nomor kk|alamat|token|access token|refresh token|id token|'.
        'client secret|api key|app key|cookie|captcha token|secret|pepper|password';
    $blocked = '/^(raw |plaintext |plain text |nilai )?('.$sensitive.')$/i';

    foreach (evidenceTemplateFiles() as $file) {
        foreach (templateFields($file) as $field) {
            expect($field, basename($file))->not->toMatch($blocked);
        }
    }
});

function templateFields(string $file): array
{
    return collect(file($file))
        ->filter(fn (string $line) => str_starts_with(trim($line), '|'))
        ->reject(fn (string $line) => str_contains($line, '---'))
        ->map(fn (string $line) => trim(explode('|', trim($line, "|\n\r "))[0]))
        ->reject(fn (string $field) => in_array($field, ['Field', 'Kategori data'], true))
        ->values()
        ->all();
}
