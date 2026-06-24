<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sso_sub')->nullable()->unique()->after('id');
            $table->string('nama')->after('sso_sub');
            $table->string('role')->default('viewer')->after('password');
            $table->foreignId('kelurahan_scope_id')
                ->nullable()
                ->after('role')
                ->constrained('kelurahan')
                ->nullOnDelete();
            $table->boolean('is_break_glass')->default(false)->after('kelurahan_scope_id');
            $table->boolean('aktif')->default(true)->after('is_break_glass');
            $table->string('password')->nullable()->change();
            $table->string('name')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kelurahan_scope_id');
            $table->dropColumn(['sso_sub', 'nama', 'role', 'is_break_glass', 'aktif']);
        });
    }
};
