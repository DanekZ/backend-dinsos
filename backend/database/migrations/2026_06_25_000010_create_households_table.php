<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->text('no_kk');
            $table->foreignId('kelurahan_id')->constrained('kelurahan');
            $table->text('alamat');
            $table->smallInteger('desil')->nullable();
            $table->unsignedBigInteger('source_import_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('households');
    }
};
