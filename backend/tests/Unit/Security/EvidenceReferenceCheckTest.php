<?php

use App\Support\Security\EvidenceReferenceCheck;

it('accepts opaque evidence references', function () {
    $check = new EvidenceReferenceCheck();

    $failures = $check->failures([
        ['deploy-container-boot-2026-06-29', 'DINSOS_CONTAINER_BOOT_EVIDENCE'],
    ]);

    expect($failures)->toBe([]);
});

it('rejects evidence references containing token or PII', function () {
    $check = new EvidenceReferenceCheck();

    $failures = $check->failures([
        ['https://evidence.example.test/run?token=secret-token', 'TOKEN_EVIDENCE'],
        ['review-nik-6472010101010001', 'PII_EVIDENCE'],
    ]);

    expect($failures)->toBe(['TOKEN_EVIDENCE', 'PII_EVIDENCE']);
});

it('rejects urls and pasted evidence content', function () {
    $check = new EvidenceReferenceCheck();

    $failures = $check->failures([
        ['https://private-evidence.example.test/run-123', 'URL_EVIDENCE'],
        ["deployment passed\nfull smoke output pasted here", 'PASTED_EVIDENCE'],
    ]);

    expect($failures)->toBe(['URL_EVIDENCE', 'PASTED_EVIDENCE']);
});
