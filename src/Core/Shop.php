<?php

namespace ShopRex\Core;

/**
 * Answers "which shop is this about?". One installation runs any number of shops with the same files
 * and the same database; each has its own address (table shops).
 *
 * A visitor's shop follows from the address in the browser. The back office works for all shops, so
 * there the shop changes with what is being edited: opening an order of the second shop makes the
 * second shop the current one, and with it its settings, its email texts and its address.
 */
final class Shop
{
    /**
     * Every row of the table shops by id, the main shop first; null until they are needed.
     *
     * @var array<int, array<string, mixed>>|null
     */
    private static ?array $all = null;
    /** Id of the current shop, null until it is known. @var int|null */
    private static ?int $current = null;
    /**
     * Folder of the address that was requested, e.g. "/outlet"; stays the same when the current shop changes.
     *
     * @var string
     */
    private static string $requestBase = '';

    /**
     * Every shop, also those that are switched off. Read from the database once per request.
     *
     * @return array<int, array<string, mixed>> Rows of the table shops by id, the main shop first
     */
    public static function all(): array
    {
        if (self::$all === null) {
            $rows = Database::getConnection()->query('SELECT * FROM shops ORDER BY is_main DESC, name, id')->fetchAll();
            self::$all = array_column($rows, null, 'id');
        }
        return self::$all;
    }

    /**
     * Forgets what was read, for after a shop was added, changed or deleted.
     *
     * @return void
     */
    public static function forget(): void
    {
        self::$all = null;
    }

    /**
     * The shop whose address also leads to the back office.
     *
     * @return array<string, mixed> Row of the table shops
     */
    public static function main(): array
    {
        $all = self::all();
        return reset($all) ?: throw new \RuntimeException('The table shops is empty.');
    }

    /**
     * Id of the current shop, for every query on a table with the column shop_id.
     *
     * @return int
     */
    public static function id(): int
    {
        return self::$current ?? (int)self::main()['id'];
    }

    /**
     * The current shop.
     *
     * @return array<string, mixed> Row of the table shops
     */
    public static function current(): array
    {
        return self::all()[self::id()] ?? self::main();
    }

    /**
     * Address of a shop without a slash at the end, to build links with.
     *
     * @param int|null $id Another shop than the current one
     * @return string
     */
    public static function url(?int $id = null): string
    {
        return rtrim((string)(self::all()[$id ?? self::id()] ?? self::main())['url'], '/');
    }

    /**
     * Name of a shop as the staff knows it, for lists of the back office.
     *
     * @param int|null $id Id of the shop
     * @return string
     */
    public static function name(?int $id): string
    {
        return (string)(self::all()[$id]['name'] ?? '');
    }

    /**
     * Whether there is more than one shop. With a single one the back office shows nothing about shops.
     *
     * @return bool
     */
    public static function several(): bool
    {
        return count(self::all()) > 1;
    }

    /** Makes another shop the current one until the end of the request. */
    public static function use(int $id): void
    {
        if (!isset(self::all()[$id])) {
            throw new \RuntimeException("There is no shop with the id $id.");
        }
        self::$current = $id;
    }

    /**
     * Does something for another shop and then returns to the current one, e.g. sends an email with
     * the name, texts and address of the shop an order was placed in.
     *
     * @template T
     * @param callable(): T $work
     * @param int $id Id of the shop
     * @return T What $work returns
     */
    public static function during(int $id, callable $work): mixed
    {
        $before = self::$current;
        self::use($id);
        try {
            return $work();
        } finally {
            self::$current = $before;
        }
    }

    /**
     * Finds the shop for the address in the browser. Of several shops on the same domain the one with
     * the longest matching folder wins, so "example.com/outlet" is found before "example.com".
     *
     * @param string $host Domain, with the port unless it is the usual one
     * @param string $path Path of the requested page
     * @return array<string, mixed>|null Row of the table shops
     */
    public static function at(string $host, string $path): ?array
    {
        $found = null;
        $length = -1;
        foreach (self::all() as $shop) {
            [$shopHost, $folder] = self::parts($shop['url']);
            $inside = $folder === '' || $path === $folder || str_starts_with($path, $folder . '/');
            if (self::plainHost($host) === $shopHost && $inside && strlen($folder) > $length) {
                [$found, $length] = [$shop, strlen($folder)];
            }
        }
        return $found;
    }

    /**
     * Sets the current shop from the request. Called once by src/bootstrap.php, before the session
     * starts, because every shop has its own session.
     *
     * @return string|null Address to send the browser to when it asked for "www." or without, '' when
     *                     there is no shop at this address, null when the shop was found
     */
    public static function boot(): ?string
    {
        if (PHP_SAPI === 'cli') {
            self::useForRequest(self::main());
            return null;
        }
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?: '/');
        // Smaller copies of images are made by the program when a browser first asks for them, and lie
        // in its own folder. That may be outside of every shop: any shop on this domain will do.
        $folder = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        if (str_starts_with($path, "$folder/uploads/")) {
            foreach (self::all() as $shop) {
                if ($shop['is_active'] && self::plainHost($host) === self::parts($shop['url'])[0]) {
                    self::$current = (int)$shop['id'];
                    self::$requestBase = $folder;
                    return null;
                }
            }
        }
        $shop = self::at($host, $path);
        if (!$shop && !self::several()) {
            $shop = self::main(); // a single shop answers at every address that leads here
        }
        if ($shop) {
            self::useForRequest($shop);
            return null;
        }
        $other = str_starts_with($host, 'www.') ? substr($host, 4) : "www.$host";
        $shop = self::at($other, $path);
        return $shop ? self::origin($shop['url']) . '/' . ltrim($uri, '/') : '';
    }

    /**
     * Makes a shop the current one and remembers its folder as the start of all paths.
     *
     * @param array<string, mixed> $shop Row of the table shops
     * @return void
     */
    public static function useForRequest(array $shop): void
    {
        self::$current = (int)$shop['id'];
        self::$requestBase = self::parts($shop['url'])[1];
    }

    /**
     * Folder of the requested address, '' for a shop that has a domain to itself.
     *
     * @return string
     */
    public static function requestBase(): string
    {
        return self::$requestBase;
    }

    /**
     * Protocol and domain of an address: "https://example.com/outlet" gives "https://example.com".
     *
     * @param string $url Address of a shop
     * @return string
     */
    public static function origin(string $url): string
    {
        return (string)preg_replace('~^(https?://[^/]+).*$~i', '$1', $url);
    }

    /**
     * Checks and tidies an address somebody typed in for a shop.
     *
     * @param string $url Address of a shop
     * @return string|null The address as it is stored, null if it can't be one
     */
    public static function cleanUrl(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        if (!preg_match('~^(https?)://([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:]+\])(:\d{1,5})?((?:/[\w.\~-]+)*)$~i', $url, $part)) {
            return null;
        }
        // The back office and the files are in these folders, a shop there could never be reached.
        if (preg_match('~/(admin|assets|themes|uploads|storage|config|src)$~i', $part[4])) {
            return null;
        }
        return strtolower($part[1] . '://') . self::plainHost($part[2] . $part[3]) . $part[4];
    }

    /**
     * Splits an address into what is compared with the request.
     *
     * @param string $url Address of a shop
     * @return array{0: string, 1: string} Domain and folder
     */
    private static function parts(string $url): array
    {
        $port = parse_url($url, PHP_URL_PORT);
        return [self::plainHost(parse_url($url, PHP_URL_HOST) . ($port ? ":$port" : '')), rtrim((string)parse_url($url, PHP_URL_PATH), '/')];
    }

    /**
     * A domain in small letters and without the ports browsers leave out.
     *
     * @param string $host Name of the server
     * @return string
     */
    private static function plainHost(string $host): string
    {
        return (string)preg_replace('/:(80|443)$/', '', strtolower($host));
    }
}
