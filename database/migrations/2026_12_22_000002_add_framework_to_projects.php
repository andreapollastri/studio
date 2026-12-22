<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // laravel, symfony, wordpress or php; null until the server has read it from the repository
            $table->string('framework', 20)->nullable()->after('default_branch');
            // the folder served, when it is not the one that kind of app has
            $table->string('public_dir', 120)->nullable()->after('framework');
            // WordPress: the password of the administrator Studio installed it with, encrypted
            $table->text('admin_password')->nullable()->after('larapilot_api_token');
        });

        // until now a project could only be a Laravel application
        DB::table('projects')->update(['framework' => 'laravel']);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['framework', 'public_dir', 'admin_password']);
        });
    }
};
