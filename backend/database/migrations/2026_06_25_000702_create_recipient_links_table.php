<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipient_links', function (Blueprint $table) {
            $table->id();
            $table->string('sso_sub')->unique();
            $table->string('nik_hash')->index();
            $table->string('linked_via');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipient_links');
    }
};
