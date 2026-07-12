<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bansos_disbursements', function (Blueprint $table): void {
            // F-014: soft deletes retain the ledger row + FK history when a
            // non-terminal disbursement is removed (destroy() now soft-deletes
            // instead of physically removing). 'disalurkan' rows are blocked
            // from deletion entirely by the controller state guard.
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('bansos_disbursements', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
