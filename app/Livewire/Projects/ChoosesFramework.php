<?php

namespace App\Livewire\Projects;

use App\Enums\Framework;
use Illuminate\Validation\Rule;

/**
 * What a project is made with, in the forms that ask it: New project and the project's
 * General settings. An empty kind is read from the repository by the server.
 */
trait ChoosesFramework
{
    /** laravel | symfony | wordpress | php; '' = the server reads it from the repository */
    public string $framework = '';

    /** The folder served; '' = the one the server finds */
    public string $public_dir = '';

    /** WordPress speaks to MySQL alone: the other engine goes with the choice. */
    public function updatedFramework(): void
    {
        if (Framework::tryFrom($this->framework)?->takesDatabase($this->db_engine) === false) {
            $this->db_engine = 'mariadb';
        }
    }

    /** @return array<string, list<mixed>> */
    private function frameworkRules(bool $mayDetect = true): array
    {
        return [
            'framework' => [$mayDetect ? 'nullable' : 'required', Rule::enum(Framework::class)],
            'public_dir' => ['nullable', 'string', 'max:120', 'regex:#^(\.|[A-Za-z0-9_][A-Za-z0-9._-]*(/[A-Za-z0-9_][A-Za-z0-9._-]*)*)$#'],
            'db_engine' => ['required', Rule::in(['mariadb', 'pgsql']), function (string $attribute, mixed $value, \Closure $fail): void {
                if (Framework::tryFrom($this->framework)?->takesDatabase((string) $value) === false) {
                    $fail(__('WordPress runs on MariaDB.'));
                }
            }],
        ];
    }

    /** @return array<string, string> */
    private function frameworkMessages(): array
    {
        return [
            'framework.required' => __('Choose what the new repository starts from.'),
            'public_dir.regex' => __('A folder of the repository, like public or web/app, or a dot for the repository itself.'),
        ];
    }

    /** "public/", "/web" and " public " are all the same folder. */
    private function tidyPublicDir(): void
    {
        $dir = trim($this->public_dir);
        $this->public_dir = in_array($dir, ['.', './', '/'], true) ? '.' : trim((string) preg_replace('#^\./#', '', $dir), '/');
    }
}
