<?php

namespace ShopRex\Services;

use ShopRex\Core\Shop;

/**
 * Static, booted once per request from
 * src/container.php right after SettingsRepository exists - same "ambient
 * singleton" pattern as Core\Auth\AdminAuth/CustomerAuth, and necessary
 * here specifically because the global __() function (src/view-helpers.php)
 * has to keep working inside every view template,
 * with no request object in scope to thread a service through.
 */
final class I18n
{
    /**
     * Kept as a static so the global __() helper (src/view-helpers.php) can call
     * I18n::t() from anywhere without a service being threaded through - see
     * class docblock for why this ambient-singleton pattern is used here.
     *
     * @var SettingsRepository|null
     */
    private static ?SettingsRepository $settings = null;
    /** Whether this request belongs to the back office. @var bool */
    private static bool $isAdmin = false;
    /**
     * Filesystem folder holding one PHP file per language (lang/),
     * always stored with a trailing slash so callers can just concatenate.
     *
     * @var string
     */
    private static string $langDir = '';
    /**
     * Memoizes availableLanguages() for the rest of the request; null means
     * "not computed yet" (distinct from an empty-but-computed array).
     *
     * @var array<string, string>|null
     */
    private static ?array $availableCache = null;
    /**
     * Memoizes loadStrings() per language code so re-reading the same
     * language's strings later in the request doesn't re-include the file.
     *
     * @var array<string, array<string, string>>
     */
    private static array $stringsCache = [];

    /**
     * Wires this static class up to a real SettingsRepository and the on-disk language folder, and
     * clears any caches left over from a previous boot (relevant in long-running contexts, e.g. tests,
     * where the class isn't freshly loaded each time).
     *
     * @param SettingsRepository $settings The shop's settings
     * @param string             $langDir  Folder with the language files
     * @param bool               $isAdmin  Whether this request belongs to the back office
     * @return void
     */
    public static function boot(SettingsRepository $settings, string $langDir, bool $isAdmin = false): void
    {
        self::$isAdmin = $isAdmin;
        self::$settings = $settings;
        self::$langDir = rtrim($langDir, '/\\') . '/';
        self::$availableCache = null;
        self::$stringsCache = [];
    }

    /**
     * All languages the shop has texts for: code => name, e.g. "de" => "Deutsch". Which of them
     * visitors can choose is a setting, see enabledLanguages().
     *
     * @return array<string, string> code => display name, from every lang/*.php file on disk.
     */
    public static function availableLanguages(): array
    {
        if (self::$availableCache !== null) {
            return self::$availableCache;
        }
        $languages = [];
        // Every *.php file under lang/ counts as an available
        // language - this is the auto-discovery mechanism claude_architecture.md
        // describes (same pattern as theme packages).
        foreach (glob(self::$langDir . '*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            $strings = include $file;
            // Each lang file can declare its own human-readable display name
            // via a special '_meta_name' key; falls back to the uppercased
            // code (e.g. "DE") if it doesn't.
            $languages[$code] = $strings['_meta_name'] ?? strtoupper($code);
        }
        // Guards against a misconfigured/empty lang directory leaving the
        // whole site with no language at all.
        if (!$languages) {
            $languages = ['en' => 'English'];
        }
        ksort($languages);
        return self::$availableCache = $languages;
    }

    /**
     * The languages that can be chosen. In a shop these are the ones switched on in its settings. The
     * back office works with those of all shops together, because products and categories are
     * written once for all of them.
     *
     * @return array<string, string> Code => name, e.g. ['en' => 'English']
     */
    public static function enabledLanguages(): array
    {
        if (!self::$isAdmin) {
            return self::shopLanguages();
        }
        $languages = [];
        foreach (array_keys(Shop::all()) as $id) {
            $languages += Shop::during((int)$id, self::shopLanguages(...));
        }
        ksort($languages);
        return $languages;
    }

    /**
     * The languages visitors of the current shop can choose. Nothing chosen in the settings means
     * all; at least one always stays.
     *
     * @return array<string, string> Code => name
     */
    public static function shopLanguages(): array
    {
        $available = self::availableLanguages();
        $raw = self::$settings?->get('enabled_languages');
        // No setting saved yet (fresh install) - treat every available
        // language as enabled rather than showing none.
        if ($raw === null || trim($raw) === '') {
            return $available;
        }

        // 'enabled_languages' is stored as a comma-separated list of codes;
        // array_intersect_key + array_flip turns that into "only the
        // available languages whose code appears in the enabled list".
        $codes = array_filter(array_map('trim', explode(',', $raw)));
        $enabled = array_intersect_key($available, array_flip($codes));
        if ($enabled) {
            return $enabled;
        }

        // The enabled list pointed at codes that don't actually exist on disk
        // (e.g. a language file was deleted after being enabled) - fall back
        // to just the configured default language...
        $defaultLang = self::$settings?->get('default_language', 'en');
        if ($defaultLang !== null && isset($available[$defaultLang])) {
            return [$defaultLang => $available[$defaultLang]];
        }
        // ...and if even that isn't available, fall back to every available
        // language, or finally to a hardcoded English so the site never ends
        // up with zero usable languages.
        return $available ?: ['en' => 'English'];
    }

    /**
     * Language set by withLanguage(), null otherwise.
     *
     * @var string|null
     */
    private static ?string $forced = null;

    /**
     * Runs $work with another language than the visitor's - e.g. to write an email in the language its
     * order was placed in while an admin with a different one is signed in.
     *
     * @param string            $lang Language code, e.g. "de"
     * @param callable(): mixed $work Does the work
     * @return mixed
     */
    public static function withLanguage(string $lang, callable $work): mixed
    {
        $before = self::$forced;
        self::$forced = isset(self::availableLanguages()[$lang]) ? $lang : 'en';
        try {
            return $work();
        } finally {
            self::$forced = $before;
        }
    }

    /**
     * Decides which language this specific request should render in, honoring an explicit ?lang=
     * switch (remembered in the session for later requests) and otherwise falling back through the
     * session's remembered choice, then the site default.
     *
     * @return string
     */
    public static function current(): string
    {
        if (self::$forced !== null) {
            return self::$forced;
        }
        $available = array_keys(self::enabledLanguages());

        // Only accept ?lang= if it's actually one of the currently-enabled
        // languages - otherwise a crafted ?lang= value could silently pick a
        // disabled/nonexistent language.
        if (isset($_GET['lang']) && in_array($_GET['lang'], $available, true)) {
            $_SESSION['language'] = $_GET['lang'];
        }

        $lang = $_SESSION['language'] ?? self::startLanguage();
        // Re-validates the final choice too, in case a language that used to
        // be enabled (and got remembered in the session) was disabled since.
        return in_array($lang, $available, true) ? $lang : ($available[0] ?? 'en');
    }

    /**
     * The language for somebody who hasn't chosen one: in a shop its own start language if it has
     * one, otherwise the default language all products are written in.
     *
     * @return string Language code
     */
    private static function startLanguage(): string
    {
        $own = self::$isAdmin ? '' : (string)self::$settings?->get('start_language', '');
        return $own !== '' ? $own : (self::$settings?->get('default_language', 'en') ?? 'en');
    }

    /**
     * Returns the raw 'namespace.key' => 'string' array for one language file, reading the file only
     * once per request no matter how many times it's requested.
     *
     * @param string $lang Language code, e.g. "de"
     * @return array<string, string>
     */
    public static function loadStrings(string $lang): array
    {
        if (!isset(self::$stringsCache[$lang])) {
            $file = self::$langDir . $lang . '.php';
            self::$stringsCache[$lang] = is_file($file) ? include $file : [];
        }
        return self::$stringsCache[$lang];
    }

    /**
     * The actual translation lookup behind the global __() helper: finds $key in the current language,
     * falls back to English if missing there too, and finally falls back to the raw key itself so a
     * missing translation is visible/debuggable rather than blank. $vars fills in {token} placeholders
     * inside the string.
     *
     * @param string               $key  Key of the text, e.g. "cart.title"
     * @param array<string, mixed> $vars Values for the placeholders in the text, by name
     * @param string|null          $lang Language code, null for the visitor's
     * @return string
     */
    public static function t(string $key, array $vars = [], ?string $lang = null): string
    {
        $lang ??= self::current();
        $strings = self::loadStrings($lang);
        $value = $strings[$key] ?? self::loadStrings('en')[$key] ?? $key;

        // Simple {name} placeholder substitution, e.g. __('withdrawal.deadline_note', ['date' => '1 May']).
        foreach ($vars as $name => $val) {
            $value = str_replace('{' . $name . '}', (string)$val, $value);
        }
        return $value;
    }

    /**
     * Readable name of an internal code (order status, claim type, payment
     * method, ...) in $lang, or the current language if omitted. Emails must
     * pass the order's language, since current() may be the admin's own.
     * Unknown codes are shown as "Some code" rather than failing.
     *
     * @param string      $code The internal code, e.g. "shipped"
     * @param string|null $lang Language code, null for the visitor's
     * @return string
     */
    public static function label(string $code, ?string $lang = null): string
    {
        $key = 'code.' . $code;
        return self::loadStrings($lang ?? self::current())[$key]
            ?? self::loadStrings('en')[$key]
            ?? ucfirst(str_replace('_', ' ', $code));
    }

    /**
     * Builds a link that switches the language while keeping every other current query parameter (e.g.
     * staying on the same search/filter page, just in a different language).
     *
     * @param string $code Code of the language to switch to
     * @return string
     */
    public static function switchUrl(string $code): string
    {
        $params = $_GET;
        $params['lang'] = $code;
        return '?' . http_build_query($params);
    }

    /**
     * 1.234,56 in German, Spanish and Dutch, 1,234.56 in English, 1 234,56 in French and Polish.
     *
     * @param float       $number   The number
     * @param int         $decimals Number of digits after the decimal point
     * @param string|null $lang     Language code, null for the visitor's
     * @return string
     */
    public static function formatNumber(float $number, int $decimals = 2, ?string $lang = null): string
    {
        [$point, $thousands] = match ($lang ?? self::current()) {
            'de', 'es', 'nl' => [',', '.'],
            'fr', 'pl' => [',', "\u{A0}"],
            default => ['.', ','],
        };
        return number_format($number, $decimals, $point, $thousands);
    }

    /**
     * "7,5 %" in German, French and Spanish, "7,5%" in Dutch and Polish, "7.5%" in English.
     *
     * @param float       $percent Percentage, e.g. 19.0
     * @param string|null $lang    Language code, null for the visitor's
     * @return string
     */
    public static function formatPercent(float $percent, ?string $lang = null): string
    {
        $lang ??= self::current();
        $number = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
        if ($lang !== 'en') {
            $number = str_replace('.', ',', $number);
        }
        return $number . (in_array($lang, ['de', 'fr', 'es'], true) ? "\u{A0}%" : '%');
    }

    /**
     * French puts a space before the colon.
     *
     * @param string      $label The text in front of the colon
     * @param string|null $lang  Language code, null for the visitor's
     * @return string
     */
    public static function withColon(string $label, ?string $lang = null): string
    {
        return $label . (($lang ?? self::current()) === 'fr' ? "\u{A0}:" : ':');
    }

    /**
     * "1,67 €" in German, French, Spanish and Polish, "€ 1,67" in Dutch, "€1.67" in English. The space never becomes a line break.
     *
     * @param float       $amount The amount
     * @param string      $symbol The sign, e.g. "€"
     * @param string|null $lang   Language code, null for the visitor's
     * @return string
     */
    public static function formatPrice(float $amount, string $symbol, ?string $lang = null): string
    {
        $lang ??= self::current();
        $number = self::formatNumber(abs($amount), 2, $lang);
        $letters = $lang === 'nl' || preg_match('/\p{L}$/u', $symbol) ? "\u{A0}" : ''; // CHF 5.95
        return (round($amount, 2) < 0 ? '-' : '') . (in_array($lang, ['de', 'fr', 'es', 'pl'], true) ? "$number\u{A0}$symbol" : $symbol . $letters . $number);
    }

    /**
     * Formats a MySQL datetime string the way a human in the given language expects to read it, since
     * PHP's date() has no built-in locale awareness - German and Polish use numeric d.m.Y, Spanish d/m/Y, Dutch d-m-Y, French spells the
     * month name out, everything else uses an English-style "M j, Y".
     *
     * @param string      $datetime Date and time as MySQL stores them
     * @param bool        $withTime Whether to add the time of day
     * @param string|null $lang     Language code, null for the visitor's
     * @return string
     */
    public static function formatLocalDate(string $datetime, bool $withTime = false, ?string $lang = null): string
    {
        $ts = strtotime($datetime);
        // strtotime() returns false for an unparseable string - return the
        // original text unchanged rather than showing a bogus date.
        if (!$ts) {
            return $datetime;
        }
        $lang = $lang ?? self::current();

        $numeric = ['de' => 'd.m.Y', 'pl' => 'd.m.Y', 'es' => 'd/m/Y', 'nl' => 'd-m-Y'][$lang] ?? null;
        if ($numeric !== null) {
            return date($withTime ? "$numeric H:i" : $numeric, $ts);
        }

        if ($lang === 'fr') {
            // Hand-spelled French month names, since PHP's date() only knows
            // English month names regardless of server locale (see claude_architecture.md).
            static $frenchMonths = [
                'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
                'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
            ];
            // date('n', $ts) is the 1-based month number; -1 turns it into a
            // 0-based index into $frenchMonths.
            $datePart = (int)date('j', $ts) . ' ' . $frenchMonths[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
            return $withTime ? $datePart . ' ' . date('H:i', $ts) : $datePart;
        }

        return date($withTime ? 'M j, Y H:i' : 'M j, Y', $ts);
    }
}
