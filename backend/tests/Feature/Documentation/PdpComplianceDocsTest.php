<?php

function repoDoc(string $path): string
{
    return file_get_contents(dirname(base_path()).'/'.$path);
}

it('documents mandatory PDP operational controls', function () {
    $doc = repoDoc('docs/12-pdp-operational-controls.md');

    expect($doc)->toContain('Pemberitahuan privasi')
        ->toContain('Retensi data')
        ->toContain('Audit akses berkala')
        ->toContain('Secret/pepper policy')
        ->toContain('TBD_DINSOS_DPO_CONTACT');
});

it('keeps retention values as explicit DinSos decisions', function () {
    $doc = repoDoc('docs/12-pdp-operational-controls.md');

    expect($doc)->toContain('TBD_RETENSI_MASTER_PENERIMA')
        ->toContain('TBD_RETENSI_PENYALURAN')
        ->toContain('TBD_RETENSI_IMPORT')
        ->toContain('TBD_RETENSI_AUDIT')
        ->toContain('TBD_RETENSI_BACKUP');
});

it('keeps unresolved PDP legal blockers explicit', function () {
    $doc = repoDoc('docs/12-pdp-operational-controls.md');

    foreach ([
        'TBD_AUDIT_ACCESS_INTERVAL',
        'Dasar pemrosesan final',
        'Secret store production',
        'SLA alur akses/koreksi/keberatan warga',
        'Bukti region Indonesia/PDN',
    ] as $blocker) {
        expect($doc)->toContain($blocker);
    }
});

it('links Phase 06 to PDP controls and TDD guide', function () {
    $phase = repoDoc('docs/phases/06-uu-pdp-compliance.md');

    expect($phase)->toContain('../12-pdp-operational-controls.md')
        ->toContain('../tdd/07-pdp-compliance.md')
        ->toContain('KEPUTUSAN DIBUTUHKAN');
});

it('requires PDP preflight checks in go-live runbook', function () {
    $runbook = repoDoc('docs/phases/07-go-live-runbook.md');

    expect($runbook)->toContain('dinsos:prod-config-check')
        ->toContain('dinsos:retention:dry-run')
        ->toContain('dinsos:audit-access:review')
        ->toContain('/api/public/privacy-notice');
});
