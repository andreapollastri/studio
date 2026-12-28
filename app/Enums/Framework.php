<?php

namespace App\Enums;

/**
 * What a project is made with. It decides what the server helper does with it (where the
 * site is served from, which file holds its settings, how its database, queues and
 * scheduler run) and what Studio shows of it. Null on a project is "read it from the
 * repository": the helper answers with what it found.
 */
enum Framework: string
{
    case Laravel = 'laravel';
    case Symfony = 'symfony';
    case WordPress = 'wordpress';
    /** Any other application that answers in PHP: another framework, or none. */
    case Php = 'php';

    public function label(): string
    {
        return match ($this) {
            self::Laravel => 'Laravel',
            self::Symfony => 'Symfony with Partitura',
            self::WordPress => 'WordPress',
            self::Php => __('PHP'),
        };
    }

    /** What Studio puts in a repository it creates. */
    public function starter(): string
    {
        return match ($this) {
            self::Laravel => __('The latest Laravel, with Laravel Boost and Larapilot.'),
            self::Symfony => __('Symfony, Symfony AI Mate and Partitura, with the webapp pack.'),
            self::WordPress => __('Bedrock: WordPress, its plugins and its themes as Composer packages, the settings in .env.'),
            self::Php => __('A small PHP app with no framework: public/index.php, a class in src/, a PHPUnit test, Composer.'),
        };
    }

    /** The packages of the starter, for a sentence: "Laravel, Boost and Larapilot are being installed". */
    public function starterName(): string
    {
        return match ($this) {
            self::Laravel => __('Laravel, Boost and Larapilot'),
            self::Symfony => 'Symfony and Partitura',
            self::WordPress => 'WordPress',
            self::Php => __('A PHP app'),
        };
    }

    /** The folder the web server answers from when the project does not say; "." is the repository itself. */
    public function publicDir(): string
    {
        return $this === self::Laravel || $this === self::Symfony ? 'public' : '.';
    }

    /** The file that holds one copy's own settings, never committed. */
    public function envFile(): string
    {
        return $this === self::Symfony ? '.env.local' : '.env';
    }

    /** The toolkit whose skills and dashboard belong to the project. */
    public function toolkit(): ?string
    {
        return match ($this) {
            self::Laravel => 'Larapilot',
            self::Symfony => 'Partitura',
            default => null,
        };
    }

    /** Where the toolkit's dashboard answers on a site or preview. */
    public function dashboardPath(): ?string
    {
        return match ($this) {
            self::Laravel => '/larapilot',
            self::Symfony => '/partitura',
            default => null,
        };
    }

    /** The folder of project-specific skills in the repository. */
    public function skillsFolder(): ?string
    {
        return match ($this) {
            self::Laravel => '.larapilot/skills',
            self::Symfony => '.partitura/skills',
            default => null,
        };
    }

    /** WordPress speaks to MySQL alone. */
    public function takesDatabase(string $engine): bool
    {
        return $this !== self::WordPress || $engine === 'mariadb';
    }

    /** Larapilot is a Laravel package: its dashboard, its commands and its skills are only there. */
    public function hasLarapilot(): bool
    {
        return $this === self::Laravel;
    }

    public function hasToolkit(): bool
    {
        return $this === self::Laravel || $this === self::Symfony;
    }
}
