<?php

namespace Database\Seeders;

use App\Enums\ConversationStatus;
use App\Models\CodexAccount;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;

/**
 * The demo agency with local inference switched on, for the screenshots of the docs
 * (tools/screenshots/run.sh runs it on a copy of the DemoSeeder's database, so the other
 * screenshots keep an installation without it): the models an Ollama would list come from
 * tools/screenshots/fake-apis.php, a Codex account of Maria's, and a conversation of hers
 * that ran on the local model. With DEMO_INFERENCE_REMOTE the models are on a server elsewhere.
 */
class LocalInferenceDemoSeeder extends Seeder
{
    public function run(): void
    {
        // the key App\Inference\Inference keeps its settings under
        Setting::put('inference', [
            'enabled' => true,
            'first' => false,
            'model' => 'qwen3-coder:30b',
            'completion_model' => 'qwen2.5-coder:1.5b',
        ]);

        // DEMO_INFERENCE_REMOTE=https://gpu.agency.test:11434: the same agency with its models on a server elsewhere
        if (is_string($remote = getenv('DEMO_INFERENCE_REMOTE')) && $remote !== '') {
            Setting::put('inference.remote', ['url' => $remote, 'token' => Crypt::encryptString('demo-token')]);
        }

        $maria = User::query()->where('email', 'maria@agency.test')->firstOrFail();

        CodexAccount::query()->updateOrCreate(['user_id' => $maria->id, 'name' => 'Agency plan'], [
            'kind' => 'subscription',
            'dir' => 'demo-codex-'.$maria->id,
            'signed_in' => true,
            'checked_at' => now()->subMinutes(12),
        ]);

        $workspace = Workspace::query()
            ->where('user_id', $maria->id)
            ->whereHas('project', fn ($project) => $project->where('slug', 'shop-acme'))
            ->firstOrFail();

        $conversation = Conversation::query()->updateOrCreate(
            ['workspace_id' => $workspace->id, 'user_id' => $maria->id, 'title' => 'Refund amount on the returns form'],
            ['agent' => 'local', 'status' => ConversationStatus::Idle, 'permission_mode' => 'acceptEdits', 'model' => 'qwen3-coder:30b',
                'last_activity_at' => now()->subSeconds(20), 'last_result' => ['duration_ms' => 48200, 'num_turns' => 4]],
        );
        $conversation->messages()->delete();

        $say = fn (string $role, string $kind, ?string $content, array $payload = [], ?string $toolId = null) => $conversation->messages()->create([
            'role' => $role, 'kind' => $kind, 'content' => $content, 'payload' => $payload ?: null, 'tool_use_id' => $toolId,
        ]);

        $say(Message::ROLE_USER, Message::KIND_TEXT, 'The returns form accepts a refund higher than what the customer paid. Cap it at the order total and add a test.');
        $say(Message::ROLE_ASSISTANT, Message::KIND_TEXT, 'I will read the form request and the order model first, then add the rule and a test for it.');
        $say(Message::ROLE_ASSISTANT, Message::KIND_TOOL_USE, 'Bash', ['name' => 'Bash', 'input' => ['command' => 'sed -n 1,60p app/Http/Requests/StoreReturnRequest.php']], 'call_local_1');
        $say(Message::ROLE_TOOL, Message::KIND_TOOL_RESULT, "public function rules(): array\n{\n    return [\n        'order_id' => ['required', 'exists:orders,id'],\n        'refund_amount' => ['required', 'numeric', 'min:0.01'],\n        'reason' => ['required', 'string', 'max:500'],\n    ];\n}", ['is_error' => false], 'call_local_1');
        $say(Message::ROLE_ASSISTANT, Message::KIND_TOOL_USE, 'Edit', ['name' => 'Edit', 'input' => ['file_path' => 'app/Http/Requests/StoreReturnRequest.php']], 'call_local_2');
        $say(Message::ROLE_TOOL, Message::KIND_TOOL_RESULT, 'The file app/Http/Requests/StoreReturnRequest.php has been updated.', ['is_error' => false], 'call_local_2');
        $say(Message::ROLE_ASSISTANT, Message::KIND_TOOL_USE, 'Write', ['name' => 'Write', 'input' => ['file_path' => 'tests/Feature/Returns/RefundAmountTest.php']], 'call_local_3');
        $say(Message::ROLE_TOOL, Message::KIND_TOOL_RESULT, 'The file tests/Feature/Returns/RefundAmountTest.php has been created.', ['is_error' => false], 'call_local_3');
        $say(Message::ROLE_ASSISTANT, Message::KIND_TOOL_USE, 'Bash', ['name' => 'Bash', 'input' => ['command' => 'php artisan test --compact --filter=RefundAmountTest']], 'call_local_4');
        $say(Message::ROLE_TOOL, Message::KIND_TOOL_RESULT, "  ..\n\n  Tests:    2 passed (5 assertions)\n  Duration: 0.84s", ['is_error' => false], 'call_local_4');
        $say(Message::ROLE_ASSISTANT, Message::KIND_TEXT, "Done, on branch `feature/US-015-returns`.\n\n- `StoreReturnRequest` now caps `refund_amount` at the total of the order it belongs to, with a message the back office shows under the field.\n- `RefundAmountTest` covers both sides: a refund up to the total passes, one cent more is refused.\n\nBoth tests pass. Nothing of the project left this server: the model that wrote this runs on it.");
    }
}
