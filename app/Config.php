<?php
declare(strict_types=1);
namespace Merchabase;

final class Config
{
    private static array $values = [];

    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', $line, $match)) {
                throw new \RuntimeException('Invalid environment file syntax.');
            }
            $value = trim($match[2]);
            if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            self::$values[$match[1]] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): string
    {
        $value = getenv($key);
        if ($value === false) {
            $value = self::$values[$key] ?? $default;
        }
        if ($value === null || $value === '') {
            throw new \RuntimeException('Required environment configuration is missing.');
        }
        return $value;
    }
}
