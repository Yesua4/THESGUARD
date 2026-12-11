<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Email verification for self-registered accounts (a single-use, expiring
// link) and an expiry for system-generated temporary passwords.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // sha256 of the token in the emailed link; cleared once used.
            $table->string('email_verification_token', 64)->nullable();
            $table->timestamp('email_verification_expires_at')->nullable();
            // Set when the system emails a temporary password; signing in
            // with it after this time is refused. Cleared when the person
            // chooses their own password.
            $table->timestamp('temp_password_expires_at')->nullable();
        });

        // Everyone who already has an account keeps full access: only
        // accounts made from now on have to verify their email.
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_verification_token', 'email_verification_expires_at', 'temp_password_expires_at']);
        });
    }
};
