<?php

namespace App\Actions\Studio;

use App\Agents\Agent;
use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;
use App\Models\Workspace;

final class StartConversation
{
    public function handle(Workspace $workspace, User $user, ?string $title = null): Conversation
    {
        return $workspace->conversations()->create([
            'user_id' => $user->id,
            'title' => $title,
            'status' => ConversationStatus::Idle,
            'permission_mode' => ($user->roleIn($workspace->project) ?? $user->role)->permissionMode(),
            // the agent the person chose, or the first that can run when that one cannot
            'agent' => Agent::startingFor($user)->value,
        ]);
    }
}
