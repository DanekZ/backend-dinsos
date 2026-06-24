<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('import_rows', function (Blueprint $table) {
            $table->boolean('is_valid')->default(true)->after('errors');
        });

        DB::statement("UPDATE import_rows SET is_valid = (errors IS NULL OR errors::text = '[]' OR errors::text = 'null')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_rows', function (Blueprint $table) {
            $table->dropColumn('is_valid');
        });
    }
};
