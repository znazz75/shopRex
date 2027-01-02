<?php

namespace ShopRex\Services;

/**
 * The countries of the world: their names, and which of them belong to the EU.
 * Which ones the shop delivers to is a matter of Services\Market.
 */
final class Countries
{
    /** Members of the European Union, whose companies can buy without tax. */
    private const EU = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];

    /** Names by code and language, read from the file once. @var array<string, array<string, string>>|null */
    private static ?array $names = null;

    /**
     * All countries with their names in one language, in alphabetical order.
     *
     * @param string|null $lang Language code, null for the visitor's
     * @return array<string, string> Code => name
     */
    public static function all(?string $lang = null): array
    {
        $names = array_map(fn ($name) => $name[$lang ?? I18n::current()] ?? $name['en'], self::names());
        // Österreich belongs to O and not behind Z.
        $plain = fn (string $name): string => strtr($name, ['Ä' => 'A', 'Å' => 'A', 'É' => 'E', 'Ê' => 'E', 'Î' => 'I', 'Ö' => 'O', 'Ü' => 'U']);
        uasort($names, fn ($a, $b) => strcasecmp($plain($a), $plain($b)));
        return $names;
    }

    /**
     * The name of a country.
     *
     * @param string      $code Two letters, e.g. "AT"
     * @param string|null $lang Language code, null for the visitor's
     * @return string The code itself if it is unknown
     */
    public static function name(string $code, ?string $lang = null): string
    {
        $names = self::names()[$code] ?? [];
        return $names[$lang ?? I18n::current()] ?? $names['en'] ?? $code;
    }

    /**
     * Finds the code for what somebody typed: a code, or a name in any of the shop's languages.
     * Addresses contain the country as text, because people write it themselves.
     *
     * @param string|null $text E.g. "Österreich", "Austria" or "at"
     * @return string|null Null if it can't be told
     */
    public static function codeOf(?string $text): ?string
    {
        $text = mb_strtolower(trim((string)$text));
        if (isset(self::names()[strtoupper($text)])) {
            return strtoupper($text);
        }
        foreach ($text === '' ? [] : self::names() as $code => $names) {
            if (in_array($text, array_map(mb_strtolower(...), $names), true)) {
                return $code;
            }
        }
        return null;
    }

    /**
     * Whether a country belongs to the European Union.
     *
     * @param string $code Two letters, e.g. "AT"
     * @return bool
     */
    public static function isEu(string $code): bool
    {
        return in_array($code, self::EU, true);
    }

    /**
     * The names from the file.
     *
     * @return array<string, array<string, string>>
     */
    private static function names(): array
    {
        return self::$names ??= require dirname(__DIR__) . '/data/countries.php';
    }
}
