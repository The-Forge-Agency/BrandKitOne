<?php

namespace App\Support;

class Color
{
    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public static function hexToRgb(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (! ctype_xdigit($hex) || strlen($hex) !== 6) {
            return [99, 102, 241];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    public static function rgbToHex(int $r, int $g, int $b): string
    {
        return sprintf('#%02x%02x%02x', self::clamp($r), self::clamp($g), self::clamp($b));
    }

    public static function isValidHex(string $hex): bool
    {
        return (bool) preg_match('/^#?[0-9A-Fa-f]{6}$/', trim($hex));
    }

    /**
     * Éclaircit une couleur en la mélangeant vers le blanc.
     * $amount = 0 (inchangé) → 100 (blanc).
     */
    public static function lighten(string $hex, int $amount): string
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $ratio = self::clamp($amount, 0, 100) / 100;

        return self::rgbToHex(
            (int) round($r + (255 - $r) * $ratio),
            (int) round($g + (255 - $g) * $ratio),
            (int) round($b + (255 - $b) * $ratio),
        );
    }

    /**
     * Assombrit une couleur en la mélangeant vers le noir.
     * $amount = 0 (inchangé) → 100 (noir).
     */
    public static function darken(string $hex, int $amount): string
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $ratio = 1 - self::clamp($amount, 0, 100) / 100;

        return self::rgbToHex(
            (int) round($r * $ratio),
            (int) round($g * $ratio),
            (int) round($b * $ratio),
        );
    }

    /**
     * Distance euclidienne entre deux couleurs dans l'espace RGB.
     */
    public static function distance(string $a, string $b): float
    {
        [$r1, $g1, $b1] = self::hexToRgb($a);
        [$r2, $g2, $b2] = self::hexToRgb($b);

        return sqrt(($r1 - $r2) ** 2 + ($g1 - $g2) ** 2 + ($b1 - $b2) ** 2);
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::hexToRgb($hex);

        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }

    /**
     * Retourne #1a1a2e ou #ffffff selon le meilleur contraste sur $hex.
     */
    public static function contrastText(string $hex): string
    {
        return self::luminance($hex) > 140 ? '#1a1a2e' : '#ffffff';
    }

    public static function isNearWhite(string $hex, int $tolerance = 12): bool
    {
        [$r, $g, $b] = self::hexToRgb($hex);

        return $r >= 255 - $tolerance && $g >= 255 - $tolerance && $b >= 255 - $tolerance;
    }

    public static function isNearBlack(string $hex, int $tolerance = 12): bool
    {
        [$r, $g, $b] = self::hexToRgb($hex);

        return $r <= $tolerance && $g <= $tolerance && $b <= $tolerance;
    }

    private static function clamp(int $value, int $min = 0, int $max = 255): int
    {
        return max($min, min($max, $value));
    }
}
