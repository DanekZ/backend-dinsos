<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pin_credentials', function (Blueprint $table): void {
            // Staff-reset temp PIN must be changed by the warga on first login;
            // temp_expires_at bounds how long the reset stays usable.
            $table->boolean('must_change')->default(false)->after('locked_until');
            $table->timestamp('temp_expires_at')->nullable()->after('must_change');
        });
    }

    public function down(): void
    {
        Schema::table('pin_credentials', function (Blueprint $table): void {
            $table->dropColumn(['must_change', 'temp_expires_at']);
        });
    }
};
