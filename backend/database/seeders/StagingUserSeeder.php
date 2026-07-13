<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Dummy staff logins for STAGING/local only. Idempotent (updateOrCreate) and
 * NOT wired into DatabaseSeeder, so it never runs on a plain `migrate --seed`.
 * Run explicitly:
 *   php artisan db:seed --class="Database\\Seeders\\StagingUserSeeder"
 */
class StagingUserSeeder extends Seeder
{
    private const PASSWORD = 'password';

    public function run(): void
    {
        if (app()->environment('production') && ! config('dinsos.seed_staging_users')) {
            $this->command->warn('StagingUserSeeder skipped in production. Set DINSOS_SEED_STAGING_USERS=true (staging only) to force.');

            return;
        }

        $this->staffUser('admin@dinsos.test', 'Admin Staging', UserRole::admin);
        $this->staffUser('operator@dinsos.test', 'Operator Staging', UserRole::operator);
        $this->staffUser('viewer@dinsos.test', 'Viewer Staging', UserRole::viewer);

        // A kelurahan-scoped operator to exercise tenant isolation (if geography is seeded).
        $kelurahan = Kelurahan::query()->orderBy('id')->first();
        if ($kelurahan !== null) {
            $this->staffUser(
                'operator.kelurahan@dinsos.test',
                'Operator '.$kelurahan->nama,
                UserRole::operator,
                $kelurahan->id,
            );
        }

        $this->command->info('Seeded staging staff users (password: "'.self::PASSWORD.'").');
    }

    private function staffUser(string $email, string $nama, UserRole $role, ?int $kelurahanScopeId = null): void
    {
        User::updateOrCreate(
            ['email' => $email],
            [
                'nama' => $nama,
                'role' => $role,
                'password' => self::PASSWORD, // 'hashed' cast auto-hashes on assignment
                'aktif' => true,
                'is_break_glass' => false,
                'kelurahan_scope_id' => $kelurahanScopeId,
            ],
        );
    }
}
