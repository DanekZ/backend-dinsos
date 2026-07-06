<?php

namespace App\Services\Hardening;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DeploymentSmoke
{
    public function report(string $baseUrl, ?string $disk): array
    {
        $failures = $this->inputFailures($baseUrl);

        if ($failures !== []) {
            return $this->payload(false, [], $failures);
        }

        $checks = [$this->health($baseUrl), $this->database(), $this->queue(), $this->scheduler(), $this->storage($disk)];
        $failures = array_values(array_filter(array_column($checks, 'failure')));

        return $this->payload($failures === [], $checks, $failures);
    }

    private function health(string $baseUrl): array
    {
        try {
            $response = Http::timeout(5)->get(rtrim($baseUrl, '/').'/up');

            return $this->check('health', $response->successful(), 'HEALTH_UP');
        } catch (Throwable) {
            return $this->check('health', false, 'HEALTH_UP');
        }
    }

    private function database(): array
    {
        try {
            DB::select('select 1');

            return $this->check('database', true, null);
        } catch (Throwable) {
            return $this->check('database', false, 'DATABASE_CONNECTION');
        }
    }

    private function queue(): array
    {
        $connection = (string) config('queue.default');
        $driver = (string) config("queue.connections.$connection.driver");

        if ($driver !== 'database') {
            return $this->check('queue', ! in_array($driver, ['sync', 'null'], true), 'QUEUE_CONNECTION');
        }

        return $this->databaseQueue($connection);
    }

    private function databaseQueue(string $connection): array
    {
        try {
            $table = (string) config("queue.connections.$connection.table", 'jobs');
            $database = config("queue.connections.$connection.connection") ?: config('database.default');
            $ok = Schema::connection($database)->hasTable($table);

            return $this->check('queue', $ok, 'QUEUE_TABLE');
        } catch (Throwable) {
            return $this->check('queue', false, 'QUEUE_TABLE');
        }
    }

    private function scheduler(): array
    {
        try {
            $events = app(Schedule::class)->events();

            return $this->check('scheduler', $events !== [], 'SCHEDULER_TASKS');
        } catch (Throwable) {
            return $this->check('scheduler', false, 'SCHEDULER_TASKS');
        }
    }

    private function storage(?string $disk): array
    {
        $disk = $disk ?: (string) config('dinsos.import_disk');
        $path = 'smoke/dinsos-'.Str::uuid().'.txt';

        try {
            Storage::disk($disk)->put($path, 'ok');
            $ok = Storage::disk($disk)->get($path) === 'ok';
            Storage::disk($disk)->delete($path);

            return $this->check('storage', $ok, 'STORAGE_WRITE');
        } catch (Throwable) {
            return $this->check('storage', false, 'STORAGE_WRITE');
        }
    }

    private function inputFailures(string $baseUrl): array
    {
        return filter_var($baseUrl, FILTER_VALIDATE_URL) === false ? ['SMOKE_BASE_URL'] : [];
    }

    private function check(string $name, bool $ok, ?string $failure): array
    {
        return ['name' => $name, 'ok' => $ok, 'failure' => $ok ? null : $failure];
    }

    private function payload(bool $ready, array $checks, array $failures): array
    {
        return ['ready' => $ready, 'scope' => 'current_app_runtime', 'checks' => $checks, 'failures' => $failures];
    }
}
