<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person's Codex accounts, for conversations on OpenAI's command line. A
 * subscription is a sign-in to the unmodified `codex` with their ChatGPT plan,
 * in a folder of their home on the server (~/.codex for the first,
 * ~/.codex-<slug> for the others): Studio holds nothing of it, only the name,
 * the folder, and whether the CLI last said it was signed in. An API key is
 * the person's own OpenAI key, stored encrypted like an Anthropic one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('codex_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 16);
            $table->text('token')->nullable();
            $table->string('dir', 60);
            $table->boolean('signed_in')->default(false);
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'name']);
            $table->unique(['user_id', 'dir']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codex_accounts');
    }
};
