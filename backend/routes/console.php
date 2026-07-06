<?php

use App\Services\Privacy\AccessReviewReport;
use App\Services\Hardening\BackupRestoreCheck;
use App\Services\Hardening\CapacityCheck;
use App\Services\Hardening\DeploymentReadinessCheck;
use App\Services\Hardening\DeploymentSmoke;
use App\Services\Hardening\GoLiveReadinessCheck;
use App\Services\Hardening\MonitoringCheck;
use App\Services\Hardening\PublicApiSmoke;
use App\Services\Hardening\SecurityReviewCheck;
use App\Services\Hardening\WafCheck;
use App\Services\Privacy\ProductionConfigCheck;
use App\Services\Privacy\RetentionDryRun;
use App\Services\Sso\SsoProductionCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Console\Command\Command;

Schedule::command('queue:prune-failed --hours=720')->daily()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('dinsos:retention:dry-run {--periode=} {--source-import-id=}', function () {
    $periode = $this->option('periode');
    $sourceImportId = $this->option('source-import-id');
    $retention = app(RetentionDryRun::class);
    $error = $retention->filterError($periode, $sourceImportId);
    if ($error !== null) {
        $this->error($error);

        return Command::FAILURE;
    }
    $report = $retention->report($periode, $sourceImportId ? (int) $sourceImportId : null);
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    return Command::SUCCESS;
})->purpose('Preview retensi data tanpa penghapusan');

Artisan::command('dinsos:audit-access:review {--since=}', function () {
    $since = $this->option('since');
    $review = app(AccessReviewReport::class);
    $error = $review->filterError($since);

    if ($error !== null) {
        $this->error($error);

        return Command::FAILURE;
    }

    $this->line(json_encode($review->report($since), JSON_PRETTY_PRINT));

    return Command::SUCCESS;
})->purpose('Buat laporan tinjauan akses tanpa PII plaintext');

Artisan::command('dinsos:deployment:check', function () {
    $report = app(DeploymentReadinessCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Deployment readiness incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi bukti deployment, staging, worker, scheduler, dan R2');

Artisan::command('dinsos:deployment:smoke {--base-url=} {--storage-disk=}', function () {
    $report = app(DeploymentSmoke::class)->report(
        (string) ($this->option('base-url') ?: config('app.url')),
        $this->option('storage-disk') ? (string) $this->option('storage-disk') : null,
    );
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Deployment smoke failed: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Smoke test /up, DB, queue table, scheduler, dan storage sintetis');

Artisan::command('dinsos:backup:restore-check', function () {
    $report = app(BackupRestoreCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Backup/restore controls incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi bukti backup terenkripsi dan uji restore');

Artisan::command('dinsos:monitoring:check', function () {
    $report = app(MonitoringCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Monitoring controls incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi monitoring, error tracking, uptime, dan alert');

Artisan::command('dinsos:waf:check', function () {
    $report = app(WafCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('WAF controls incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi Cloudflare WAF dan edge rate-limit pra-rilis');

Artisan::command('dinsos:public-api:smoke {--base-url=} {--requests=3} {--max-ms=1000} {--warmups=1}', function () {
    $report = app(PublicApiSmoke::class)->report(
        (string) ($this->option('base-url') ?: config('app.url')),
        (int) $this->option('requests'),
        (int) $this->option('max-ms'),
        (int) $this->option('warmups'),
    );
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Public API smoke failed: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Smoke test ringan endpoint publik production/staging');

Artisan::command('dinsos:capacity:check', function () {
    $report = app(CapacityCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Capacity controls incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi readiness 10K public cached traffic');

Artisan::command('dinsos:security-review:check', function () {
    $report = app(SecurityReviewCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Security review controls incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi security review dan audit dependency pra-rilis');

Artisan::command('dinsos:sso:check', function () {
    $report = app(SsoProductionCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('SSO production coordination incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi koordinasi SSO production pra-rilis');

Artisan::command('dinsos:go-live:check', function () {
    $report = app(GoLiveReadinessCheck::class)->report();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    if ($report['ready']) {
        return Command::SUCCESS;
    }

    $this->error('Go-live evidence incomplete: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi bukti cutover, rollback, smoke, dan onboarding data');

Artisan::command('dinsos:prod-config-check {--force}', function () {
    $report = app(ProductionConfigCheck::class)->report((bool) $this->option('force'));

    if ($report['failures'] === []) {
        $this->info('Production config OK.');

        return Command::SUCCESS;
    }

    $this->error('Missing/invalid production config: '.implode(', ', $report['failures']));

    return Command::FAILURE;
})->purpose('Validasi secret production tanpa menampilkan nilai secret');
