<?php

namespace ShopRex\Support;

/**
 * The colour schemes to choose from under Admin -> Settings. A new one is one
 * more line here. They only recolour the layout in use; a different layout is
 * a theme package (Core\ThemeManager).
 */
final class ColorThemes
{
    /** key => name, Bootstrap's light/dark mode, accent colour and colour of the navigation bar */
    public const ALL = [
        'default' => ['label' => 'Default (Light)', 'bs_theme' => 'light', 'accent' => '#0d6efd', 'navbar_bg' => '#212529'],
        'dark'    => ['label' => 'Midnight (Dark)', 'bs_theme' => 'dark', 'accent' => '#6ea8fe', 'navbar_bg' => '#000000'],
        'ocean'   => ['label' => 'Ocean (Teal)', 'bs_theme' => 'light', 'accent' => '#0d9488', 'navbar_bg' => '#0f766e'],
    ];

    /** The chosen scheme; the default one if that no longer exists. */
    public static function get(string $key): array
    {
        return self::ALL[$key] ?? self::ALL['default'];
    }
}
