<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('individuals', function (Blueprint $table) {
            $table->id();
            $table->text('nik');
            $table->string('nik_hash')->index();
            $table->string('nama');
            $table->date('tgl_lahir')->nullable();
            $table->char('jenis_kelamin', 1)->nullable();
            $table->foreignId('household_id')->constrained('households');
            $table->string('hubungan_keluarga')->nullable();
            $table->boolean('is_difabel')->default(false);
            $table->unsignedBigInteger('source_import_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('individuals');
    }
};
