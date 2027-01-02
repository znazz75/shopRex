<?php

namespace ShopRex\Support;

use ShopRex\Services\I18n;

/**
 * The colour schemes to choose from under Admin -> Settings. A new one is one
 * more line here. They only recolour the layout in use; a different layout is
 * a theme package (Core\ThemeManager).
 */
final class ColorThemes
{
    /** key => name per language (English is enough), Bootstrap's light/dark mode, accent colour and colour of the navigation bar */
    public const ALL = [
        'default' => ['label' => ['en' => 'Default (light)', 'de' => 'Standard (hell)', 'fr' => 'Standard (clair)', 'es' => 'Estándar (claro)', 'nl' => 'Standaard (licht)', 'pl' => 'Standardowy (jasny)'], 'bs_theme' => 'light', 'accent' => '#0d6efd', 'navbar_bg' => '#212529'],
        'dark'    => ['label' => ['en' => 'Midnight (dark)', 'de' => 'Mitternacht (dunkel)', 'fr' => 'Minuit (sombre)', 'es' => 'Medianoche (oscuro)', 'nl' => 'Middernacht (donker)', 'pl' => 'Północ (ciemny)'], 'bs_theme' => 'dark', 'accent' => '#6ea8fe', 'navbar_bg' => '#000000'],
        'ocean'   => ['label' => ['en' => 'Ocean (teal)', 'de' => 'Ozean (blaugrün)', 'fr' => 'Océan (bleu-vert)', 'es' => 'Océano (verde azulado)', 'nl' => 'Oceaan (blauwgroen)', 'pl' => 'Ocean (morski)'], 'bs_theme' => 'light', 'accent' => '#0f766e', 'navbar_bg' => '#0f766e'],
    ];

    /**
     * The chosen scheme; the default one if that no longer exists.
     *
     * @param string $key Name of the color scheme
     * @return array{label: array<string, string>, bs_theme: string, accent: string, navbar_bg: string}
     */
    public static function get(string $key): array
    {
        return self::ALL[$key] ?? self::ALL['default'];
    }

    /**
     * All colour schemes with their name in the present language, for the choice in the settings.
     *
     * @return array<string, array{label: string, bs_theme: string, accent: string, navbar_bg: string}> All of
     *     them, 'label' in the language of the reader
     */
    public static function named(): array
    {
        return array_map(fn ($theme) => ['label' => $theme['label'][I18n::current()] ?? $theme['label']['en']] + $theme, self::ALL);
    }
}
