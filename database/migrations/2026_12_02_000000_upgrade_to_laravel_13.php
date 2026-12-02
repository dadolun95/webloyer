<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bring a Webloyer 1.x (Laravel 8) database in line with Laravel 13:
 *
 * - API tokens are stored as SHA-256 hashes (existing tokens keep working)
 * - the legacy "reserved" column is removed from the jobs table
 * - tables used by the database session/cache drivers and password resets
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('api_token', 64)->nullable()->change();
        });

        DB::table('users')
            ->whereNotNull('api_token')
            ->orderBy('id')
            ->select(['id', 'api_token'])
            ->each(function ($user) {
                // Plain tokens were 60 random characters; hashes are 64 hex chars.
                if (strlen($user->api_token) !== 64) {
                    DB::table('users')->where('id', $user->id)->update([
                        'api_token' => hash('sha256', $user->api_token),
                    ]);
                }
            });

        if (Schema::hasColumn('jobs', 'reserved')) {
            Schema::table('jobs', function (Blueprint $table) {
                $table->dropColumn('reserved');
            });
        }
        if (! Schema::hasIndex('jobs', ['queue'])) {
            Schema::table('jobs', function (Blueprint $table) {
                $table->index('queue');
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }
        Schema::dropIfExists('password_resets');

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (! Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            });
        }

        if (! Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration')->index();
            });
        }

        // Laravel Sanctum is not used anymore.
        Schema::dropIfExists('personal_access_tokens');
    }

    public function down(): void
    {
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
    }
};
