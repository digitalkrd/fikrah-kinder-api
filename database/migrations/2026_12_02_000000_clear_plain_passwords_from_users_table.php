<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Security: users.plain_password kept every password readable.
 * The application no longer writes or shows it; this wipes the stored copies.
 * Real (hashed) passwords in users.password are untouched, so nobody is logged out
 * and everyone keeps their current password. Admins reset a password when needed.
 *
 * Irreversible by design: down() cannot restore the cleared values.
 * The column itself is kept for now and can be dropped in a later release.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('plain_password')->update(['plain_password' => null]);
    }

    public function down(): void
    {
        // Nothing to restore.
    }
};
