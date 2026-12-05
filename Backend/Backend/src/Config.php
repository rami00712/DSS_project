<?php
namespace DSS;

/**
 * Configuration loader — exposes the values from `config/config.php` as a
 * flat static accessor. Caches the config for the request lifecycle.
 */
final class Config
{
    private static ?array $cache = null;

    public static function load(string $file): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        if (!is_file($file)) {
            throw new \RuntimeException("Configuration file not found: {$file}");
        }
        $cfg = require $file;
        if (!is_array($cfg)) {
            throw new \RuntimeException("Configuration file must return an array.");
        }
        self::$cache = $cfg;
        return $cfg;
    }

    public static function get(string $key, $default = null)
    {
        $cfg = self::$cache ?? [];
        $parts = explode('.', $key);
        $cursor = $cfg;
        foreach ($parts as $p) {
            if (!is_array($cursor) || !array_key_exists($p, $cursor)) {
                return $default;
            }
            $cursor = $cursor[$p];
        }
        return $cursor;
    }

    public static function all(): array
    {
        return self::$cache ?? [];
    }
}
