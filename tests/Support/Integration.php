<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Support;

final class Integration
{
    public static function enabled(): bool
    {
        return self::bool('RUN_AI_INTEGRATION', false);
    }

    public static function env(
        string $name
    ): ?string {
        $value = $_ENV[$name]
            ?? $_SERVER[$name]
            ?? getenv($name);

        if (
            $value === false
            || $value === null
            || trim((string)$value) === ''
        ) {
            return null;
        }

        return trim((string)$value);
    }

    public static function int(
        string $name,
        int $default
    ): int {
        $value = self::env($name);

        return $value === null
            ? $default
            : (int)$value;
    }

    public static function float(
        string $name,
        float $default
    ): float {
        $value = self::env($name);

        return $value === null
            ? $default
            : (float)$value;
    }

    public static function bool(
        string $name,
        bool $default = false
    ): bool {
        $value = self::env($name);

        if ($value === null) {
            return $default;
        }

        return match (strtolower($value)) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    private function __construct()
    {
    }
}
