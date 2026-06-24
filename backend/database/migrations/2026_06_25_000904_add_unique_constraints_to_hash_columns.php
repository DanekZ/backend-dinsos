<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('individuals', function (Blueprint $table): void {
            $table->dropIndex('individuals_nik_hash_index');
            $table->unique('nik_hash');
        });

        Schema::table('households', function (Blueprint $table): void {
            $table->dropIndex('households_no_kk_hash_index');
            $table->unique('no_kk_hash');
        });
    }

    public function down(): void
    {
        Schema::table('individuals', function (Blueprint $table): void {
            $table->dropUnique(['nik_hash']);
            $table->index('nik_hash');
        });

        Schema::table('households', function (Blueprint $table): void {
            $table->dropUnique(['no_kk_hash']);
            $table->index('no_kk_hash');
        });
    }
};
