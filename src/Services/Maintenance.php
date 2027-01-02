<?php

namespace ShopRex\Services;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Renderer;
use ShopRex\Core\Response;
use ShopRex\Core\Route;

/**
 * Takes the storefront offline (Admin -> Maintenance), in one of two ways:
 *
 * - FULL: visitors only see the maintenance page.
 * - ACCOUNTS: nothing can be bought, but customers can sign in and use the
 *   pages marked in src/routes/web.php.
 *
 * Every storefront route is closed unless it says otherwise there
 * (Route::duringMaintenance()), so a new page can't be forgotten. The back
 * office and the command line have their own way in and are never affected.
 */
final class Maintenance
{
    public const OFF = 'off';
    public const ACCOUNTS = 'accounts';
    public const FULL = 'full';
    public const MODES = [self::OFF, self::ACCOUNTS, self::FULL];

    /** Longest title/text that can be saved, in characters. */
    public const MAX_LENGTH = ['title' => 200, 'text' => 5000];

    // For Route::duringMaintenance(): who may open the page, and when.
    /** Visitors while customer accounts are open. */
    public const OPEN_WITH_ACCOUNTS = 'accounts';
    /** The same, and signed-in order staff always (the back office links to it). */
    public const OPEN_FOR_STAFF = 'staff';
    /** Everyone, always. */
    public const OPEN_ALWAYS = 'always';

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param SettingsRepository $settings The shop's settings
     * @param Migrator           $migrator Knows which database updates are still to be run
     */
    public function __construct(private readonly SettingsRepository $settings, private readonly Migrator $migrator)
    {
    }

    /**
     * Is the shop open, closed, or only open for existing customers? Anything unknown counts as open.
     *
     * @return string
     */
    public function mode(): string
    {
        $mode = (string)$this->settings->get('maintenance_mode', self::OFF);
        return in_array($mode, self::MODES, true) ? $mode : self::OFF;
    }

    /**
     * Name of the setting that holds this text. Each combination of mode, field and language has
     * its own.
     *
     * @param string $mode  Kind of maintenance, see the constants
     * @param string $field title|text
     * @param string $lang  Language code, e.g. "de"
     * @return string
     */
    public static function textKey(string $mode, string $field, string $lang): string
    {
        return "maintenance_{$mode}_{$field}_$lang";
    }

    /**
     * The standard text for visitors, in English if the language has none.
     *
     * @param string $mode  Kind of maintenance, see the constants
     * @param string $field "title" or "text"
     * @param string $lang  Language code, e.g. "de"
     * @return string
     */
    public static function defaultText(string $mode, string $field, string $lang): string
    {
        $key = "maintenance.{$mode}_$field";
        return I18n::loadStrings($lang)[$key] ?? I18n::loadStrings('en')[$key] ?? '';
    }

    /**
     * What visitors read: the shop's own text, or the built-in one while there is none.
     *
     * @param string      $mode  Kind of maintenance, see the constants
     * @param string      $field "title" or "text"
     * @param string|null $lang  Language code, e.g. "de"
     * @return string
     */
    public function text(string $mode, string $field, ?string $lang = null): string
    {
        $lang ??= I18n::current();
        $own = (string)$this->settings->get(self::textKey($mode, $field, $lang), '');
        return $own !== '' ? $own : self::defaultText($mode, $field, $lang);
    }

    /**
     * An empty text, or one equal to the built-in text, goes back to the built-in one.
     *
     * @param string $mode  Kind of maintenance, see the constants
     * @param string $field "title" or "text"
     * @param string $lang  Language code, e.g. "de"
     * @param string $value The text
     * @return void
     */
    public function saveText(string $mode, string $field, string $lang, string $value): void
    {
        $value = self::clean($value);
        $this->settings->upsert(self::textKey($mode, $field, $lang), $value === self::defaultText($mode, $field, $lang) ? '' : $value);
    }

    /**
     * Brings line breaks into one form: Windows sends \r\n, others \n.
     *
     * @param string $value The text
     * @return string
     */
    public static function clean(string $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    /**
     * Opens or closes the shop.
     *
     * @param string $mode Kind of maintenance, see the constants
     * @return void
     */
    public function saveMode(string $mode): void
    {
        $this->settings->upsert('maintenance_mode', $mode);
    }

    /**
     * Asked by the Router before a storefront page runs; null for $route
     * means the address doesn't exist.
     *
     * @param Route|null $route The route, null if there is none for the address
     * @param Renderer   $view  Renders the page
     * @return Response|null the maintenance page, or null if the request may go on
     */
    public function guard(?Route $route, Renderer $view): ?Response
    {
        // New files, old database: nothing may run until Admin -> Database update is done
        $mode = $this->migrator->ready() ? $this->mode() : self::FULL;
        $open = $route?->maintenance;
        if ($mode === self::OFF || $open === self::OPEN_ALWAYS || ($open === self::OPEN_FOR_STAFF && AdminAuth::can('orders_view'))) {
            return null;
        }
        // An unknown address stays "not found" as long as part of the shop is open
        if ($mode === self::ACCOUNTS && ($open !== null || $route === null)) {
            return null;
        }

        $data = ['title' => $this->text($mode, 'title'), 'text' => $this->text($mode, 'text')];
        $html = $mode === self::ACCOUNTS
            ? $view->render('maintenance/accounts', $data + ['pageTitle' => $data['title'], 'signedIn' => CustomerAuth::check()])
            : $view->renderStandalone('maintenance/full', $data);
        // 503 tells search engines to come back later instead of dropping the pages
        return Response::html($html, 503)->withHeader('Retry-After', '3600')->withHeader('Cache-Control', 'no-store');
    }
}
