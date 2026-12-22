<?php

namespace App\Chat;

use App\Enums\PermissionStatus;
use App\Models\Message;
use App\Models\PermissionRequest;
use Illuminate\Support\Str;

/**
 * A tool the agent used, in the words and the shape the chat gives it: an edit
 * is its diff, a command its terminal, a search its files. The agents name
 * their tools each in its own way (Claude Code's Read, Cursor's read, Codex's
 * commands): here they are one list. A tool nobody listed (an MCP server's)
 * keeps its name and shows what went in and what came out.
 */
final class ToolCall
{
    public const RUNNING = 'running';

    /** It waits for the person: a permission, a question, a plan. */
    public const ASKING = 'asking';

    public const DONE = 'done';

    public const FAILED = 'failed';

    /** The turn was stopped while it ran, or before it could. */
    public const STOPPED = 'stopped';

    /** The person said no. */
    public const DECLINED = 'declined';

    /** The same tool under another agent's name for it. */
    private const ALIASES = [
        'shell' => 'Bash', 'terminal' => 'Bash', 'PowerShell' => 'Bash', 'read' => 'Read', 'readFile' => 'Read', 'NotebookRead' => 'Read',
        'edit' => 'Edit', 'editFile' => 'Edit', 'MultiEdit' => 'Edit', 'write' => 'Write', 'writeFile' => 'Write', 'delete' => 'Delete', 'deleteFile' => 'Delete',
        'grep' => 'Grep', 'glob' => 'Glob', 'ls' => 'LS', 'webSearch' => 'WebSearch', 'webFetch' => 'WebFetch', 'fetch' => 'WebFetch',
        'updateTodos' => 'TodoWrite', 'todoWrite' => 'TodoWrite', 'todo' => 'TodoWrite', 'BashOutput' => 'TaskOutput', 'KillShell' => 'TaskStop', 'KillBash' => 'TaskStop',
    ];

    /** Only looking: several in a row fold into one line. */
    private const LOOKING = ['Read', 'Grep', 'Glob', 'LS', 'ToolSearch', 'TaskList', 'TaskGet'];

    /** The commands of a terminal that only look. */
    private const LOOKING_COMMANDS = '/^(?:cd|ls|cat|head|tail|wc|grep|rg|egrep|fgrep|tree|pwd|file|stat|du|which|echo|sort|uniq|cut|nl|jq|sed -n|find(?!.*\s-(?:delete|exec|execdir|ok|fprint\w*)\b)|git(?: -C \S+)? (?:status|log|diff|show|blame|ls-files|rev-parse|branch(?: -[avr]+)?$))(?:\s|$)/';

    private const BODY_LINES = 400;

    public readonly string $tool;

    /**
     * @param  array<string, mixed>  $input
     */
    private function __construct(
        public readonly string $name,
        public readonly array $input,
        private readonly ?string $root,
        private readonly ?Message $call = null,
        private readonly ?Message $result = null,
        private readonly ?PermissionRequest $decision = null,
        private readonly bool $working = false,
    ) {
        $this->tool = self::ALIASES[$name] ?? $name;
    }

    /**
     * @param  string|null  $root  the folder the conversation works in: paths are shown from there
     * @param  bool  $working  the turn it belongs to still runs
     */
    public static function of(Message $call, ?Message $result = null, ?string $root = null, bool $working = false, ?PermissionRequest $decision = null): self
    {
        return new self((string) $call->content, (array) ($call->payload['input'] ?? []), $root, $call, $result, $decision, $working);
    }

    /**
     * A call that has not run: one the agent is writing, or asks for.
     *
     * @param  array<string, mixed>  $input
     */
    public static function about(string $name, array $input, ?string $root = null): self
    {
        return new self($name, $input, $root);
    }

    /** It only reads: a file, a search, or a command made of commands that read. */
    public function looks(): bool
    {
        if ($this->tool !== 'Bash') {
            return in_array($this->tool, self::LOOKING, true);
        }

        // errors thrown away or put with the rest write nothing; any other redirection, or a command inside another, may
        $command = trim((string) preg_replace('~\s*2>\s*(?:/dev/null|&1)~', '', $this->text('command')));

        if ($command === '' || preg_match('/[<>`]|\$\(/', $command)) {
            return false;
        }

        foreach (preg_split('/\s*(?:&&|\|\||[;|\n])\s*/', $command, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (! preg_match(self::LOOKING_COMMANDS, $part)) {
                return false;
            }
        }

        return true;
    }

    public function state(): string
    {
        $denied = $this->decision?->status === PermissionStatus::Denied;

        if ($this->result === null) {
            return match (true) {
                $denied => self::DECLINED,
                $this->working && $this->decision?->status === PermissionStatus::Pending => self::ASKING,
                $this->working => self::RUNNING,
                default => self::STOPPED,
            };
        }

        if ((bool) ($this->result->payload['interrupted'] ?? false)) {
            return self::STOPPED;
        }

        if (! (bool) ($this->result->payload['is_error'] ?? false)) {
            return self::DONE;
        }

        return match (true) {
            $denied => self::DECLINED,
            // what Claude Code tells the model when the turn is stopped before the tool ran
            str_contains((string) $this->result->content, "The user doesn't want to") => self::STOPPED,
            default => self::FAILED,
        };
    }

    public function icon(): string
    {
        return match ($this->tool) {
            'Bash' => 'command-line',
            'Read' => 'document-text',
            'Edit', 'NotebookEdit' => 'pencil-square',
            'Write' => 'document-plus',
            'Delete' => 'trash',
            'Grep', 'ToolSearch' => 'magnifying-glass',
            'Glob', 'LS' => 'folder-open',
            'WebFetch', 'WebSearch' => 'globe-alt',
            'TodoWrite', 'TaskCreate', 'TaskUpdate', 'TaskList', 'TaskGet' => 'list-bullet',
            'Task', 'Agent', 'TaskOutput', 'TaskStop' => 'cpu-chip',
            'Skill', 'SlashCommand' => 'sparkles',
            'AskUserQuestion' => 'chat-bubble-left-ellipsis',
            'ExitPlanMode', 'EnterPlanMode' => 'map',
            default => $this->isBrowser() ? 'globe-alt' : 'puzzle-piece',
        };
    }

    /** What it does, in a word or two: "Edit", "Run", or an MCP tool as "server · tool". */
    public function label(): string
    {
        return match ($this->tool) {
            'Bash' => __('Run'),
            'Read' => __('Read'),
            'Edit' => __('Edit'),
            'NotebookEdit' => __('Edit the notebook'),
            'Write' => ($this->result?->payload['patch'] ?? null) !== null && ! $this->created() ? __('Rewrite') : __('Write'),
            'Delete' => __('Delete'),
            'Grep' => __('Search'),
            'Glob' => __('Find files'),
            'LS' => __('List'),
            'WebFetch' => __('Open the page'),
            'WebSearch' => __('Search the web'),
            'TodoWrite', 'TaskCreate', 'TaskUpdate', 'TaskList', 'TaskGet' => __('To-dos'),
            'TaskOutput' => __('Read the background task'),
            'TaskStop' => __('Stop the background task'),
            'ToolSearch' => __('Look for a tool'),
            'Skill', 'SlashCommand' => __('Skill'),
            'AskUserQuestion' => __('Questions for you'),
            'ExitPlanMode' => __('Plan'),
            'EnterPlanMode' => __('Plan first'),
            'Task', 'Agent' => __('Subagent'),
            default => $this->remote() ?? $this->name,
        };
    }

    /** The same while the agent is still writing it, or it runs. */
    public function doing(): string
    {
        return match ($this->tool) {
            'Bash' => __('Running'),
            'Read' => __('Reading'),
            'Edit', 'NotebookEdit' => __('Editing'),
            'Write' => __('Writing'),
            'Delete' => __('Deleting'),
            'Grep', 'Glob', 'LS' => __('Searching'),
            'WebFetch' => __('Opening the page'),
            'WebSearch' => __('Searching the web'),
            'TodoWrite', 'TaskCreate', 'TaskUpdate' => __('Updating the to-dos'),
            'Task', 'Agent' => __('Starting a subagent'),
            'Skill', 'SlashCommand' => __('Opening the skill'),
            'AskUserQuestion' => __('Writing a question for you'),
            'ExitPlanMode' => __('Writing the plan'),
            default => $this->label(),
        };
    }

    /** What it is about: the file, the command, the pattern, the page. */
    public function subject(): string
    {
        $subject = match ($this->tool) {
            'Bash' => $this->text('command'),
            'Read', 'Edit', 'Write', 'Delete', 'LS', 'NotebookEdit' => $this->path(),
            'Grep' => $this->text('pattern').(($where = $this->relative($this->text('path'))) !== '' ? ' '.__('in :path', ['path' => $where]) : ($this->text('glob') !== '' ? ' '.__('in :path', ['path' => $this->text('glob')]) : '')),
            'Glob' => $this->text('pattern', 'glob_pattern', 'globPattern').(($where = $this->relative($this->text('path'))) !== '' ? ' '.__('in :path', ['path' => $where]) : ''),
            'WebFetch' => $this->text('url'),
            'WebSearch', 'ToolSearch' => $this->text('query'),
            'Skill' => $this->text('skill', 'command'),
            'SlashCommand' => $this->text('command'),
            'TodoWrite' => $this->progress(),
            'TaskCreate' => $this->text('subject'),
            'TaskUpdate' => implode(' · ', array_filter([$this->text('subject') ?: ($this->text('taskId') !== '' ? '#'.$this->text('taskId') : ''), $this->text('status')])),
            'AskUserQuestion' => implode(' · ', array_filter(array_column((array) ($this->input['questions'] ?? []), 'header'))),
            'ExitPlanMode' => (string) Str::of($this->text('plan'))->match('/^#+\s*(.+)$/m'),
            'EnterPlanMode' => '',
            'Task', 'Agent' => trim($this->text('description').($this->text('subagent_type') !== '' ? ' · '.$this->text('subagent_type') : '')),
            default => $this->isBrowser() ? $this->text('url', 'element', 'text', 'filename') : $this->arguments(),
        };

        // a command of several lines says its first in the row; the whole of it is in the body
        return Str::limit(trim((string) strtok(trim($subject), "\n")), 300);
    }

    /** A file the Files tab can open. */
    public function file(): ?string
    {
        $path = in_array($this->tool, ['Read', 'Edit', 'Write', 'NotebookEdit'], true) ? $this->path() : '';

        return $path === '' || str_starts_with($path, '/') || str_starts_with($path, '~') || str_contains($path, ', ') ? null : $path;
    }

    /**
     * The files of the repository an edit touched.
     *
     * @return list<string>
     */
    public function changedFiles(): array
    {
        if (! in_array($this->tool, ['Edit', 'Write', 'NotebookEdit', 'Delete'], true)) {
            return [];
        }

        $files = [];

        // Codex says every file of a change at once
        foreach ((array) ($this->input['changes'] ?? []) as $change) {
            if (is_array($change) && is_string($change['path'] ?? null)) {
                $files[] = $this->relative($change['path']);
            }
        }

        if ($files === [] && $this->path() !== '') {
            $files[] = $this->path();
        }

        return array_values(array_filter($files, fn (string $file) => ! str_starts_with($file, '/') && ! str_starts_with($file, '~')));
    }

    /**
     * How many lines the edit added and took away, as the agent counted them.
     *
     * @return array{added: int, removed: int}
     */
    public function changedLines(): array
    {
        $lines = (array) ($this->result?->payload['lines'] ?? []);

        // a file that was not there is all added: its lines come with the call
        if ($lines === [] && $this->created()) {
            $lines['added'] = substr_count(rtrim($this->text('content', 'contents', 'fileText'), "\n"), "\n") + 1;
        }

        return ['added' => (int) ($lines['added'] ?? 0), 'removed' => (int) ($lines['removed'] ?? 0)];
    }

    /** What came of it, short: lines read, results found, how long it took. */
    public function outcome(): string
    {
        if ($this->result === null || $this->state() !== self::DONE) {
            return '';
        }

        $output = $this->output();

        return match ($this->tool) {
            'Read' => $output === '' ? '' : trans_choice(':count line|:count lines', substr_count($output, "\n") + 1),
            'Grep', 'Glob' => ($found = count($this->found())) > 0 ? trans_choice(':count result|:count results', $found) : __('nothing found'),
            'Bash' => $this->took(),
            default => $this->remote() !== null ? $this->took() : '',
        };
    }

    /** What went in and what came out, as the thing it is; null when the row says it all. */
    public function diff(): ?Diff
    {
        $patch = $this->result?->payload['patch'] ?? null;

        if (is_array($patch) && $patch !== []) {
            return Diff::fromPatch($patch, $this->result->payload['lines'] ?? null, (bool) ($this->result->payload['patch_cut'] ?? false));
        }

        $changes = match ($this->tool) {
            'Write' => $this->text('content', 'contents', 'fileText') !== '' ? [['', $this->text('content', 'contents', 'fileText')]] : [],
            'Edit' => is_array($this->input['edits'] ?? null)
                ? array_map(fn ($edit) => [(string) ($edit['old_string'] ?? ''), (string) ($edit['new_string'] ?? '')], array_values(array_filter($this->input['edits'], 'is_array')))
                : [[$this->text('old_string', 'oldString'), $this->text('new_string', 'newString')]],
            'NotebookEdit' => [['', $this->text('new_source')]],
            default => [],
        };
        $changes = array_values(array_filter($changes, fn (array $change) => $change !== ['', '']));

        return $changes === [] ? null : Diff::between($changes);
    }

    /** The whole command, as a terminal shows it. */
    public function command(): ?string
    {
        return $this->tool === 'Bash' ? $this->text('command') : null;
    }

    /** What the agent said the command is for. */
    public function purpose(): string
    {
        return $this->tool === 'Bash' ? $this->text('description') : '';
    }

    /** What the tool answered, without what was meant for the model alone. */
    public function output(): string
    {
        $output = (string) $this->result?->content;
        $output = (string) preg_replace('~<system-reminder>.*?</system-reminder>~s', '', $output);
        $output = (string) preg_replace('~</?tool_use_error>~', '', $output);

        // a command's colours, and the lines a progress bar wrote over
        $output = (string) preg_replace('/\e\[[0-9;?]*[ -\/]*[@-~]/', '', $output);

        return rtrim(ltrim($output, "\n"));
    }

    /** The output, cut where the chat stops being the place to read it. */
    public function shownOutput(): string
    {
        $lines = explode("\n", $this->output());

        if (count($lines) <= self::BODY_LINES) {
            return implode("\n", $lines);
        }

        // the end of a long output is what the command came to
        $head = array_slice($lines, 0, intdiv(self::BODY_LINES, 4));
        $tail = array_slice($lines, -intdiv(self::BODY_LINES * 3, 4));

        return implode("\n", [...$head, '', '… '.__(':count lines not shown', ['count' => count($lines) - count($head) - count($tail)]).' …', '', ...$tail]);
    }

    /**
     * The lines of a file that was read, with their numbers.
     *
     * @return list<array{0: string, 1: string}>|null
     */
    public function lines(): ?array
    {
        if ($this->tool !== 'Read' || $this->result === null) {
            return null;
        }

        $lines = [];

        foreach (array_slice(explode("\n", $this->output()), 0, self::BODY_LINES) as $line) {
            // "   12→text", or with a tab: the number is Claude Code's, not the file's
            $lines[] = preg_match('/^\s*(\d+)(?:→|\t)(.*)$/su', $line, $m) ? [$m[1], $m[2]] : ['', $line];
        }

        return $lines;
    }

    /** @return list<string> the files, or the lines, a search found */
    public function found(): array
    {
        if (! in_array($this->tool, ['Grep', 'Glob'], true)) {
            return [];
        }

        $lines = array_filter(explode("\n", $this->output()), fn (string $line) => trim($line) !== '' && ! preg_match('/^(Found \d+|No (files|matches) found|\(Results are truncated|\[Showing results)/', $line));

        return array_values(array_map(fn (string $line) => $this->relative($line), $lines));
    }

    /**
     * @return list<array{content: string, status: string}>
     */
    public function todos(): array
    {
        return TaskBoard::items($this->tool === 'TodoWrite' ? $this->input : []);
    }

    /** The plan the agent wrote, for the person to approve. */
    public function plan(): string
    {
        return $this->tool === 'ExitPlanMode' ? $this->text('plan') : '';
    }

    /**
     * The questions the agent asked, with what the person answered.
     *
     * @return list<array{question: string, answer: ?string}>
     */
    public function questions(): array
    {
        $answers = (array) ($this->decision?->input['answers'] ?? []);

        return array_values(array_map(
            fn ($question) => ['question' => (string) $question['question'], 'answer' => isset($answers[$question['question']]) ? (string) $answers[$question['question']] : null],
            array_filter((array) ($this->input['questions'] ?? []), fn ($question) => is_array($question) && is_string($question['question'] ?? null)),
        ));
    }

    /** Why the person said no, when they said it. */
    public function refusedBecause(): string
    {
        return (string) ($this->decision?->input['refused_because'] ?? '');
    }

    /** What went in, for a tool with no shape of its own here. */
    public function arguments(): string
    {
        $arguments = array_filter($this->input, fn ($value) => $value !== null && $value !== '' && $value !== []);

        return $arguments === [] ? '' : implode(' · ', array_map(
            fn ($key, $value) => $key.': '.Str::limit(is_scalar($value) ? (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value) : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 80),
            array_keys(array_slice($arguments, 0, 4)),
            array_slice($arguments, 0, 4),
        ));
    }

    public function json(): string
    {
        return $this->input === [] ? '' : (string) json_encode($this->input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Something to open under the row. */
    public function hasBody(): bool
    {
        return match ($this->tool) {
            'EnterPlanMode' => false,
            'TodoWrite' => $this->todos() !== [],
            'Read', 'Grep', 'Glob', 'LS' => $this->output() !== '',
            default => $this->output() !== '' || $this->input !== [],
        };
    }

    public function isAgent(): bool
    {
        return in_array($this->tool, ['Task', 'Agent'], true);
    }

    public function isBrowser(): bool
    {
        return str_starts_with($this->name, 'mcp__browser__');
    }

    public function created(): bool
    {
        return (bool) ($this->result?->payload['created'] ?? false);
    }

    /** A path as the repository knows it. */
    public function relative(string $path): string
    {
        if ($this->root === null || $this->root === '') {
            return $path;
        }

        $root = rtrim($this->root, '/');

        return match (true) {
            $path === $root => '.',
            str_starts_with($path, $root.'/') => substr($path, strlen($root) + 1),
            // the agent's own folder, wherever the server keeps the person's home: its plans, its skills
            preg_match('~^/.+?(/\.(?:claude|codex|cursor)/.+)$~', $path, $m) === 1 => '~'.$m[1],
            default => $path,
        };
    }

    private function path(): string
    {
        return $this->relative($this->text('file_path', 'path', 'notebook_path', 'filePath', 'target_file'));
    }

    /** "server · tool" of an MCP tool; the agent's browser as "browser · take screenshot". */
    private function remote(): ?string
    {
        if (! preg_match('/^mcp__(.+?)__(.+)$/', $this->name, $m)) {
            return null;
        }

        $tool = $m[1] === 'browser' ? (string) preg_replace('/^browser_/', '', $m[2]) : $m[2];

        return $m[1].' · '.str_replace('_', ' ', $tool);
    }

    private function progress(): string
    {
        $todos = $this->todos();
        $done = count(array_filter($todos, fn (array $todo) => $todo['status'] === 'completed'));

        return $todos === [] ? '' : __(':done of :total done', ['done' => $done, 'total' => count($todos)]);
    }

    /** How long it ran, when long enough to matter. */
    private function took(): string
    {
        $seconds = $this->call?->created_at !== null && $this->result?->created_at !== null
            ? (int) round($this->call->created_at->diffInSeconds($this->result->created_at))
            : 0;

        return $seconds < 2 ? '' : self::duration($seconds);
    }

    public static function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => $seconds.'s',
            $seconds < 3600 => intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s',
            default => intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m',
        };
    }

    /** The first of these the call has. */
    private function text(string ...$keys): string
    {
        foreach ($keys as $key) {
            if (is_scalar($this->input[$key] ?? null) && (string) $this->input[$key] !== '') {
                return (string) $this->input[$key];
            }
        }

        return '';
    }
}
