<?php

/*
 * A project's .env in the environment, for the apps that do not read it by themselves (a PHP app with
 * no framework, a WordPress whose wp-config.php asks getenv). Laravel, Symfony and Bedrock read their
 * own and never get here.
 *
 *   - before every page: the host's Caddy file names this as auto_prepend_file and the app in STUDIO_APP
 *   - from a shell: php app-env.php FILE prints the variables, NUL-separated, for app-run and wp
 *   - from the wp-config.php Studio writes: (require …)($file)
 *
 * The syntax is phpdotenv's, what people already write: KEY=value, quotes, comments, ${OTHER}. A
 * variable the environment has already is left alone. It must not leave anything in the page: no
 * global variable, no output, no error for a file that is not there.
 */

return (static function (): Closure {
    $parse = static function (string $file): array {
        $text = is_file($file) && is_readable($file) ? (string) file_get_contents($file) : '';
        $found = [];
        preg_match_all('/^[ \t]*(?:export[ \t]+)?([A-Za-z_][A-Za-z0-9_]*)[ \t]*=[ \t]*(?:"((?:[^"\\\\]|\\\\.)*)"|\'([^\']*)\'|([^\r\n]*))/m', $text, $lines, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($lines as $line) {
            if ($line[3] !== null) {
                $found[$line[1]] = $line[3];

                continue;
            }

            // bare: up to a comment, which needs a space before it (a password may hold a #)
            $value = $line[2] !== null
                ? strtr($line[2], ['\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\"' => '"', '\\$' => "\0", '\\\\' => '\\'])
                : rtrim((string) preg_replace('/(^|[ \t]+)#.*$/', '', (string) $line[4]));
            $value = (string) preg_replace_callback('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', static fn (array $m): string => $found[$m[1]] ?? (string) getenv($m[1]), $value);
            $found[$line[1]] = str_replace("\0", '$', $value);
        }

        return $found;
    };

    $load = static function (string $file) use ($parse): void {
        foreach ($parse($file) as $name => $value) {
            if (getenv($name) !== false || isset($_SERVER[$name])) {
                continue;
            }

            putenv("{$name}={$value}");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    };

    if (PHP_SAPI === 'cli') {
        if (isset($_SERVER['argv'][1]) && realpath((string) $_SERVER['argv'][0]) === __FILE__) {
            foreach ($parse((string) $_SERVER['argv'][1]) as $name => $value) {
                echo $name, '=', $value, "\0";
            }
        }
    } elseif (is_string($_SERVER['STUDIO_APP'] ?? null)) {
        $load($_SERVER['STUDIO_APP'].'/.env');

        // a WordPress sets its own, whatever is said here
        if (in_array(getenv('APP_TIMEZONE'), DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set((string) getenv('APP_TIMEZONE'));
        }
    }

    return $load;
})();
