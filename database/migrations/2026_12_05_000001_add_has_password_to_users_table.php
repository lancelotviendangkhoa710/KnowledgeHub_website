<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** AUTH-09: false = Google-only account (its password is random and unknown to anyone). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('has_password')->default(true);
        });

        // One-time backfill: until now only Google sign-up set email_verified_at while creating the account.
        DB::statement(
            'UPDATE users SET has_password = false
             WHERE email_verified_at IS NOT NULL AND created_at IS NOT NULL
               AND abs(extract(epoch FROM (email_verified_at - created_at))) <= 1'
        );
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('has_password');
        });
    }
};
