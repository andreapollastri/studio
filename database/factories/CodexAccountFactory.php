<?php

namespace Database\Factories;

use App\Models\CodexAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CodexAccount>
 */
class CodexAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'ChatGPT '.fake()->unique()->numberBetween(1, 99999),
            'kind' => CodexAccount::SUBSCRIPTION,
            'token' => null,
            'dir' => CodexAccount::DEFAULT_DIR,
            'signed_in' => true,
            'checked_at' => now(),
        ];
    }

    /** A subscription that still has to sign in, in the given folder. */
    public function unsigned(string $dir = CodexAccount::DEFAULT_DIR): static
    {
        return $this->state(fn () => [
            'dir' => $dir,
            'signed_in' => false,
            'checked_at' => null,
        ]);
    }

    /** The person's own OpenAI API key. */
    public function apiKey(string $dir = CodexAccount::DEFAULT_DIR): static
    {
        return $this->state(fn () => [
            'name' => 'Key '.fake()->unique()->numberBetween(1, 99999),
            'kind' => CodexAccount::API_KEY,
            'token' => 'sk-proj-'.fake()->regexify('[a-zA-Z0-9]{32}'),
            'dir' => $dir,
            'signed_in' => false,
            'checked_at' => null,
        ]);
    }
}
