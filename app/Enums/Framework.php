<?php

namespace App\Enums;

/**
 * What a project's repository is written with, and with it the toolkit whose skills, commands
 * and dashboard its chats work on: Laravel with Larapilot, Symfony with Partitura. The server
 * helper recognises it from the files (bin/console and no artisan: Symfony) every time it
 * creates or deploys the site; the administrator chooses it only for a new repository.
 */
enum Framework: string
{
    case Laravel = 'laravel';
    case Symfony = 'symfony';

    public function label(): string
    {
        return match ($this) {
            self::Laravel => 'Laravel',
            self::Symfony => 'Symfony',
        };
    }

    /** The toolkit: its skills are in the chats, its dashboard on the project's site. */
    public function toolkit(): string
    {
        return match ($this) {
            self::Laravel => 'Larapilot',
            self::Symfony => 'Partitura',
        };
    }

    /** What a new repository is filled with, as the form and the toast say it. */
    public function stack(): string
    {
        return match ($this) {
            self::Laravel => 'Laravel, Laravel Boost and Larapilot',
            self::Symfony => 'Symfony, Symfony AI Mate and Partitura',
        };
    }

    /** Where the toolkit's dashboard answers, on the site and on every preview. */
    public function dashboardPath(): string
    {
        return match ($this) {
            self::Laravel => '/larapilot',
            self::Symfony => '/partitura',
        };
    }

    /** The folder of the skills the project writes for itself, in its repository. */
    public function skillsFolder(): string
    {
        return match ($this) {
            self::Laravel => '.larapilot/skills',
            self::Symfony => '.partitura/skills',
        };
    }

    /** The file with the settings of one checkout, out of git: Symfony commits its .env. */
    public function envFile(): string
    {
        return match ($this) {
            self::Laravel => '.env',
            self::Symfony => '.env.local',
        };
    }

    /**
     * The shortcuts of the Terminal tab.
     *
     * @return list<array{label: string, command: string}>
     */
    public function terminalShortcuts(): array
    {
        return array_values((array) config('studio.terminal.'.$this->value, []));
    }
}
