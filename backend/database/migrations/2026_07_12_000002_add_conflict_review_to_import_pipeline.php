<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_rows', function (Blueprint $table): void {
            // A staged row whose NIK/No.KK already exists as a master record, or
            // whose target kelurahan is outside the uploader's scope: surfaced
            // for review instead of silently overwriting. `conflict` holds the
            // before/after snapshot for the reviewer.
            $table->boolean('is_conflict')->default(false)->after('is_valid');
            $table->jsonb('conflict')->nullable()->after('is_conflict');
        });

        Schema::table('imports', function (Blueprint $table): void {
            // Explicit reviewer opt-in to overwrite existing master records that
            // a prior commit surfaced as conflicts. Default false = never
            // overwrite silently.
            $table->boolean('confirm_update')->default(false)->after('error_report');
        });
    }

    public function down(): void
    {
        Schema::table('import_rows', function (Blueprint $table): void {
            $table->dropColumn(['is_conflict', 'conflict']);
        });

        Schema::table('imports', function (Blueprint $table): void {
            $table->dropColumn('confirm_update');
        });
    }
};
