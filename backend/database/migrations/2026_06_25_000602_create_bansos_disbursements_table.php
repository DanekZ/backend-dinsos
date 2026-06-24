<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bansos_disbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('bansos_programs')->cascadeOnDelete();
            $table->foreignId('individual_id')->nullable()->constrained('individuals')->nullOnDelete();
            $table->foreignId('household_id')->nullable()->constrained('households')->nullOnDelete();
            $table->string('periode');
            $table->bigInteger('nominal');
            $table->string('status');
            $table->date('tanggal_salur')->nullable();
            $table->string('metode')->nullable();
            $table->unsignedBigInteger('source_import_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bansos_disbursements');
    }
};
