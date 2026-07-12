<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bansos_disbursements', function (Blueprint $table): void {
            // Maker-checker (F-006): created_by is the staff user who made the
            // record; approver_id is the distinct user who moved it into
            // 'disalurkan'. Both nullable — import / pre-existing rows have no
            // known creator, so the controller enforces maker≠checker only when
            // created_by is set (best-effort otherwise).
            $table->foreignId('created_by')->nullable()->after('source_import_id')->constrained('users')->nullOnDelete();
            $table->foreignId('approver_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bansos_disbursements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approver_id');
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
