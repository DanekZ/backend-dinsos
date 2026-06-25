<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alter recipient_links to:
 *  - add nullable user_id FK (penerima User principals that authenticate via NIK+PIN)
 *  - make sso_sub nullable (PIN-only penerima have no SSO sub)
 *  - drop the unique constraint on sso_sub and re-add it as a nullable-unique index
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipient_links', function (Blueprint $table) {
            // Drop existing unique index on sso_sub so we can make it nullable.
            $table->dropUnique(['sso_sub']);

            // Make sso_sub nullable.
            $table->string('sso_sub')->nullable()->change();

            // Re-add unique constraint on sso_sub (nulls excluded by default in PG).
            $table->unique('sso_sub');

            // Add nullable user_id FK.
            $table->unsignedBigInteger('user_id')->nullable()->after('id');
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recipient_links', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');

            $table->dropUnique(['sso_sub']);
            $table->string('sso_sub')->nullable(false)->change();
            $table->unique('sso_sub');
        });
    }
};
