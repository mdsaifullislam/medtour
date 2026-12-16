<?php
/**
 * Minimal environment loader
 * MedTour Services
 *
 * Configuration comes from real environment variables first (web-server /
 * hosting-panel settings). For local development a `.env` file in the
 * project root is read as a fallback; set MEDTOUR_ENV_FILE to point at a
 * file outside the web root instead where possible. Values from the file
 * never override variables already set in the real environment.
 *
 * The parser intentionally supports only simple KEY=VALUE lines (optional
 * `export ` prefix, optional surrounding quotes, `#` comments). There is
 * no variable interpolation.
 */

/**
 * Returns the value of an environment variable, or null when it is not
 * set anywhere. An explicitly empty value (`DB_PASS=`) returns ''.
 */
function medtour_env(string $key): ?string
{
    static $fileValues = null;

    if ($fileValues === null) {
        $fileValues = medtour_load_env_file();
    }

    $value = getenv($key);
    if ($value !== false) {
        return $value;
    }
    if (isset($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
        return $_SERVER[$key];
    }

    return $fileValues[$key] ?? null;
}

/**
 * Parses the .env file (if any) and mirrors its values into the process
 * environment for keys that are not already set, so getenv() callers
 * elsewhere in the codebase see the same configuration.
 *
 * @return array<string, string>
 */
function medtour_load_env_file(): array
{
    $path = getenv('MEDTOUR_ENV_FILE') ?: dirname(__DIR__) . '/.env';
    if (!is_readable($path)) {
        return [];
    }

    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
            continue;
        }
        $value = trim(substr($line, $pos + 1));
        if (strlen($value) >= 2
            && (($value[0] === '"' && str_ends_with($value, '"'))
                || ($value[0] === "'" && str_ends_with($value, "'")))
        ) {
            $value = substr($value, 1, -1);
        }
        $values[$key] = $value;
    }

    foreach ($values as $key => $value) {
        if (getenv($key) === false && !isset($_ENV[$key])) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }

    return $values;
}
