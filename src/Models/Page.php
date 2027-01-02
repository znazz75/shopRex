<?php

namespace ShopRex\Models;

use ShopRex\Core\Shop;
use ShopRex\Core\Model;
use ShopRex\Services\SettingsRepository;

/**
 * CMS page (Admin -> Pages). Content is rendered as trusted, unescaped
 * HTML by design - see page.php's original comment, preserved on
 * Controllers\Storefront\PageController::show().  
 */
class Page extends Model
{
    /** @var string */
    protected static string $table = 'pages';

    /**
     * The URL-friendly identifier shared across every language's copy of
     * this page (e.g. "about-us") - what appears in /page/{slug}.
     *
     * @var string
     */
    public string $slug = '';
    // Which language this specific row's content is written in - CMS pages
    // use "one whole row per (slug, language)" rather than the
    // TranslationOverlay pattern other content uses (see claude_architecture.md).
    /** @var string */
    public string $language = '';
    /** @var string */
    public string $title = '';
    /**
     * Raw HTML, rendered unescaped/trusted by design - see class docblock.
     *
     * @var string
     */
    public string $content = '';
    // True for built-in pages the app relies on existing (e.g. legal pages
    // wired into checkout) - typically protected from deletion in the admin UI.
    /** @var bool */
    public bool $isSystem = false;
    /** @var string|null */
    public ?string $createdAt = null;
    /** @var string|null */
    public ?string $updatedAt = null;

    /**
     * Looks up one page by slug in the visitor's language, with a graceful fallback chain so a page
     * that hasn't been translated yet still renders instead of 404ing.
     *
     * @param string             $slug     The last part of the page's address
     * @param string             $lang     Language code, e.g. "de"
     * @param SettingsRepository $settings The shop's settings
     * @return self|null
     */
    public static function findForSlugAndLanguage(string $slug, string $lang, SettingsRepository $settings): ?self
    {
        // First choice: an exact match for this slug in the visitor's
        // current language.
        $stmt = static::pdo()->prepare('SELECT * FROM pages WHERE shop_id = ' . Shop::id() . ' AND slug = ? AND language = ?');
        $stmt->execute([$slug, $lang]);
        $row = $stmt->fetch();

        if (!$row) {
            // Second choice: the same slug in the site's configured default
            // language (skipped if that's the same language already tried above).
            $defaultLang = $settings->get('default_language', 'en');
            if ($defaultLang !== $lang) {
                $stmt->execute([$slug, $defaultLang]);
                $row = $stmt->fetch();
            }
        }
        if (!$row) {
            // Last resort: any row at all for this slug, in whatever
            // language it happens to exist - better to show something than
            // a 404 for a page an admin clearly created.
            $stmt = static::pdo()->prepare('SELECT * FROM pages WHERE shop_id = ' . Shop::id() . ' AND slug = ? LIMIT 1');
            $stmt->execute([$slug]);
            $row = $stmt->fetch();
        }

        return $row ? (new self())->fill($row) : null;
    }
}
