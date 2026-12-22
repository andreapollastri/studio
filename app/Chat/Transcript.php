<?php

namespace App\Chat;

use App\Models\Conversation;
use App\Models\Message;

/**
 * A conversation as a Markdown file, to keep or to hand to someone: what was
 * said on both sides, and a line for each thing the agent did.
 */
final class Transcript
{
    /** Print it, a chunk of messages at a time: a long conversation is not held in memory. */
    public static function write(Conversation $conversation): void
    {
        echo '# '.$conversation->displayTitle()."\n\n";
        echo $conversation->workspace->project->name.' · '.$conversation->runsOn()->label().' · '.$conversation->created_at?->isoFormat('LLL')."\n";

        $speaker = null;

        foreach ($conversation->messages()->whereIn('kind', [Message::KIND_TEXT, Message::KIND_TOOL_USE, Message::KIND_NOTICE])->lazyById(200) as $message) {
            if (filled($message->payload['parent_tool_use_id'] ?? null)) {
                continue;
            }

            $by = $message->isFromUser() ? $conversation->user->name : $conversation->runsOn()->label();

            if ($message->kind !== Message::KIND_NOTICE && $by !== $speaker) {
                echo "\n## {$by}\n";
                $speaker = $by;
            }

            echo self::entry($message, $conversation->root());
        }
    }

    private static function entry(Message $message, ?string $root): string
    {
        if ($message->kind === Message::KIND_TEXT) {
            $files = array_map(fn (array $file) => "\n- 📎 ".$file['name'], $message->attachments());

            return "\n".trim((string) $message->content)."\n".($files === [] ? '' : implode('', $files)."\n");
        }

        if ($message->kind === Message::KIND_NOTICE) {
            return "\n> ".str_replace("\n", "\n> ", trim((string) $message->content))."\n";
        }

        $call = ToolCall::of($message, null, $root);
        $subject = $call->isAgent() ? (string) ($call->input['description'] ?? '') : $call->subject();

        return "\n- **".$call->label().'**'.($subject !== '' ? ' `'.str_replace('`', "'", $subject).'`' : '')."\n".($call->plan() !== '' ? "\n".$call->plan()."\n" : '');
    }
}
