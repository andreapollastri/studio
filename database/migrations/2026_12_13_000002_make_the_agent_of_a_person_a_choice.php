<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agent a person's new conversations start on becomes a choice that can be absent: no
 * choice follows the installation (Claude, or the local model where the administrators put
 * it first). Until now the column defaulted to Claude, so "claude" there says nothing about
 * what the person wanted: it becomes no choice. Whoever chose Cursor keeps Cursor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('agent', 16)->nullable()->default(null)->change();
        });

        DB::table('users')->where('agent', 'claude')->update(['agent' => null]);
    }

    public function down(): void
    {
        DB::table('users')->whereNull('agent')->update(['agent' => 'claude']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('agent', 16)->default('claude')->change();
        });
    }
};
