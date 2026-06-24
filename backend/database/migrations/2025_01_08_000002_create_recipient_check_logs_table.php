<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recipient_check_logs', function (Blueprint $table) {
            $table->id();
            $table->string('nik_hash')->nullable();
            $table->string('sso_sub')->nullable();
            $table->string('ip')->nullable();
            $table->boolean('success')->default(false);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipient_check_logs');
    }
};
