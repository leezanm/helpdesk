<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token for the login-free "Lihat Aduan" preview linked from every aduan email.
 *
 * It replaces the signed URL (?expires=...&signature=...). The signature was
 * valid and the route accepted it locally, but both public hostnames resolve to
 * the ministry WAF, which drops or 403s requests carrying a 64-character hex
 * query parameter — so the link never reached the application. A token in the
 * path has no query string at all.
 *
 * Only the SHA-256 of the token is stored, like a password reset token: the
 * plaintext lives in the email, so a database copy grants nobody access. Expiry
 * is a column rather than part of the link, which also makes a link revocable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->string('preview_token', 64)->nullable()->unique()->after('bp_tel_no');
            $table->timestamp('preview_token_expires_at')->nullable()->after('preview_token');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropUnique(['preview_token']);
            $table->dropColumn(['preview_token', 'preview_token_expires_at']);
        });
    }
};
