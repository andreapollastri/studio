<?php

namespace App\Actions\Studio;

use App\Agents\Agent;
use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;
use App\Models\Workspace;

final class StartConversation
{
    /**
     * $on is the agent asked for this one conversation (the "New" menu): it is taken when the
     * person can run it, and otherwise the conversation starts where their others do.
     */
    public function handle(Workspace $workspace, User $user, ?string $title = null, ?Agent $on = null): Conversation
    {
        return $workspace->conversations()->create([
            'user_id' => $user->id,
            'title' => $title,
            'status' => ConversationStatus::Idle,
            'permission_mode' => ($user->roleIn($workspace->project) ?? $user->role)->permissionMode(),
            // the agent asked for, else the one the person prefers, or the first that can run when that one cannot
            'agent' => ($on !== null && $on->usableBy($user) ? $on : Agent::startingFor($user))->value,
        ]);
    }
}
