<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project may be Laravel with Larapilot, as all of them were until now, or Symfony with
 * Partitura. The server helper says which at every deploy, and whether the site serves the
 * toolkit's dashboard: a Symfony site with no staging environment runs as prod, without it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('framework', 16)->default('laravel')->after('php_version');
            $table->boolean('has_dashboard')->default(true)->after('framework');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['framework', 'has_dashboard']);
        });
    }
};
