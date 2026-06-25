<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade recipient_links.nik_hash from a plain index to a UNIQUE index.
 *
 * This enforces one binding per Individual at the DB level, making the
 * QueryException race-catch in RecipientLinkController real and effective.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipient_links', function (Blueprint $table) {
            // Drop the existing plain index before adding the unique one.
            $table->dropIndex(['nik_hash']);

            $table->unique('nik_hash');
        });
    }

    public function down(): void
    {
        Schema::table('recipient_links', function (Blueprint $table) {
            $table->dropUnique(['nik_hash']);

            $table->index('nik_hash');
        });
    }
};
