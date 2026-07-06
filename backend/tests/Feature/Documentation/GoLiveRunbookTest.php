<?php

function goLiveRunbook(): string
{
    return file_get_contents(dirname(base_path()).'/docs/phases/07-go-live-runbook.md');
}

function infraHardeningTddDoc(): string
{
    return file_get_contents(dirname(base_path()).'/docs/tdd/05-infra-hardening.md');
}

it('keeps final release gates in go-live runbook', function () {
    $runbook = goLiveRunbook();

    foreach ([
        'DINSOS_RUN_RELEASE_GATES=true',
        'DINSOS_STAGING_BASE_URL',
        'dinsos:deployment:check',
        'dinsos:prod-config-check --force',
        'dinsos:backup:restore-check',
        'dinsos:monitoring:check',
        'dinsos:waf:check',
        'dinsos:security-review:check',
        'dinsos:sso:check',
        'dinsos:public-api:smoke',
        'dinsos:go-live:check',
        '../runbooks/ci-release-gates.md',
        '../evidence-templates/phase07-go-live.md',
    ] as $gate) {
        expect($runbook)->toContain($gate);
    }
});

it('keeps go-live readiness covered by infra TDD docs', function () {
    $doc = infraHardeningTddDoc();

    foreach ([
        'dinsos:go-live:check',
        'DINSOS_CUTOVER_EVIDENCE',
        'DINSOS_ROLLBACK_EVIDENCE',
        'DINSOS_PROD_SMOKE_EVIDENCE',
        'DINSOS_DATA_ONBOARDING_EVIDENCE',
    ] as $gate) {
        expect($doc)->toContain($gate);
    }
});
