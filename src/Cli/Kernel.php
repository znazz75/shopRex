<?php

namespace ShopRex\Cli;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\FlashBag;
use ShopRex\Core\Renderer;
use ShopRex\Core\Request;
use ShopRex\Core\Router;
use ShopRex\Core\Session;
use ShopRex\Core\Shop;
use ShopRex\Core\ThemeManager;
use ShopRex\Services\I18n;
use ShopRex\Services\SettingsRepository;

/**
 * Runs shopRex's own routes inside this process. Every command that reads
 * or changes shop data goes through request()/submit(), so the CLI has the
 * same validation, stock handling, emails and audit log as the web pages -
 * one implementation of each rule, not two.
 */
final class Kernel
{
    /** Each request gets a fresh container, exactly like a web request. @var \Closure(bool): Container */
    private readonly \Closure $makeContainer;
    /** @var Container */
    private Container $container;

    /** Id of the shop pages for customers are opened in, null for the main shop. @var int|null */
    private ?int $shopId = null;

    /**
     * Prepares the shop for the command line. Whoever may run programs on the server may also do
     * everything in the shop, so the command line counts as an administrator.
     *
     * @param \Closure(bool): Container $makeContainer Builds a fresh container
     */
    public function __construct(\Closure $makeContainer)
    {
        $this->makeContainer = $makeContainer;
        AdminAuth::actAsCli();
        $this->container = $makeContainer(true);
    }

    /**
     * The database connection, shared by everything that runs in this command.
     *
     * @return \PDO
     */
    public function pdo(): \PDO
    {
        return $this->container->make(\PDO::class);
    }

    /**
     * The box with all services, see Core\Container.
     *
     * @return Container
     */
    public function container(): Container
    {
        return $this->container;
    }

    /**
     * A setting of the shop as text.
     *
     * @param string $key     Name of the setting
     * @param string $default Used if there is no such value
     * @return string
     */
    public function setting(string $key, string $default = ''): string
    {
        return (string)$this->container->make(SettingsRepository::class)->get($key, $default);
    }

    /**
     * Language of messages, and of orders/customers created by this run.
     *
     * @param string $lang Language code, e.g. "de"
     * @return void
     */
    public function useLanguage(string $lang): void
    {
        $this->checkLanguage($lang);
        $_SESSION['language'] = $lang;
    }

    /**
     * The shop's own language, in which names and descriptions are stored first.
     *
     * @return string
     */
    public function defaultLanguage(): string
    {
        return $this->setting('default_language', 'en');
    }

    /**
     * Controllers silently fall back to English for an unknown language - from the CLI that would
     * overwrite the wrong text.
     *
     * @param string $lang Language code, e.g. "de"
     * @return string
     */
    public function checkLanguage(string $lang): string
    {
        $enabled = array_keys(I18n::enabledLanguages());
        if (!in_array($lang, $enabled, true)) {
            throw CliError::usage("Language \"$lang\" is not enabled. Available: " . implode(', ', $enabled));
        }
        return $lang;
    }

    /**
     * Works for one shop from now on, like choosing it at the top of the back office (--shop).
     *
     * @param string $value Its id, name or address
     * @return void
     */
    public function useShop(string $value): void
    {
        $id = (int)$this->shop($value)['id'];
        $_SESSION['admin_shop'] = $id;
        $this->visitIn($id);
    }

    /**
     * Finds a shop.
     *
     * @param string $value Its id, name or address
     * @return array<string, mixed> Row from the table shops
     */
    public function shop(string $value): array
    {
        foreach (Shop::all() as $id => $shop) {
            if ($value === (string)$id || mb_strtolower($value) === mb_strtolower($shop['name']) || rtrim($value, '/') === $shop['url']) {
                return $shop;
            }
        }
        throw new CliError("There is no shop \"$value\". See: bin/shoprex shop:list");
    }

    /**
     * Sets in which shop pages for customers are opened.
     *
     * @param int $shopId Id of the shop
     * @return void
     */
    private function visitIn(int $shopId): void
    {
        $this->shopId = $shopId;
        Shop::useForRequest(Shop::all()[$shopId]);
    }

    /**
     * Acts as this customer in the storefront (null = as a guest).
     *
     * @param int|null $customerId Id of the customer
     * @return void
     */
    public function actAsCustomer(?int $customerId): void
    {
        unset($_SESSION['cart']);
        CustomerAuth::logout();
        if ($customerId !== null) {
            $customer = $this->rows('SELECT id, shop_id, password_hash FROM customers WHERE id = ?', [$customerId])[0];
            $this->visitIn((int)$customer['shop_id']); // customers belong to one shop
            CustomerAuth::login($customer);
        }
    }

    /**
     * Opens a page or submits a form of the shop, without a browser and without a web server.
     *
     * The command line uses this for everything it does: "product:create", for
     * example, submits the same form as the page Admin -> Products. That way the
     * same controller runs, with the same checks and messages, and no rule of the
     * shop has to be written a second time for the command line.
     *
     * A controller expects what a web server normally prepares: $_GET, $_POST,
     * $_FILES and $_SERVER. So this function fills them itself, lets the router
     * find and run the controller, and then cleans up for the next call.
     *
     * @param string $method "GET" or "POST"
     * @param string $path Path of the page, e.g. "/admin/products"
     * @param array<string, mixed> $input Query for GET, form fields for POST.
     * @param array<string, array<string, mixed>> $files Files to upload, in the form of $_FILES
     * @return Result
     */
    public function request(string $method, string $path, array $input = [], array $files = []): Result
    {
        // 1. Take the address apart: "admin/products?page=2" becomes the path
        //    "/admin/products" and the query ['page' => '2'].
        $method = strtoupper($method);
        $path = '/' . ltrim($path, '/');
        $query = [];
        parse_str((string)parse_url($path, PHP_URL_QUERY), $query);
        $path = (string)strtok($path, '?');
        // The back office has its own routes and templates, see steps 3 and 4.
        $isAdmin = $path === '/admin' || str_starts_with($path, '/admin/');

        // 2. Fill in what a web server would have prepared for a real visit.
        //    Every form must contain the secret token from the session (protection
        //    against forged forms, "CSRF"). A browser gets it with the page; here
        //    it is created if needed and added to the fields below.
        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
        $_SERVER['REQUEST_METHOD'] = $method;
        // The back office has the address of the main shop.
        Shop::useForRequest($isAdmin ? Shop::main() : Shop::all()[$this->shopId ?? Shop::main()['id']]);
        // The shop may be in a subfolder (https://example.com/shop), and the router
        // expects the full path including that folder.
        $_SERVER['REQUEST_URI'] = rtrim((string)parse_url(Shop::url(), PHP_URL_PATH), '/') . $path;
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        // With GET, $input belongs to the address; with POST, it is the form.
        // "+" joins two arrays; if both have the same key, the left one wins.
        $_GET = $method === 'GET' ? $input + $query : $query;
        $_POST = $method === 'GET' ? [] : $input + ['csrf_token' => $_SESSION['csrf_token']];
        $_FILES = $files;
        // ?lang= on a page selects the language being edited, but I18n also
        // remembers it as the interface language - not wanted here.
        $language = $_SESSION['language'] ?? null;

        // 3. Build the shop's objects. Each call gets a new container (it creates
        //    and keeps the services), so nothing is left over from the call before.
        $container = $this->container = ($this->makeContainer)($isAdmin);
        if ($isAdmin) {
            AdminShops::start();
        }
        // Pages are not turned into HTML here: the DataRenderer takes the place of
        // the normal Renderer and only keeps the data the page would have shown.
        $view = new DataRenderer('', $container->make(ThemeManager::class));
        $container->singleton(Renderer::class, fn () => $view);
        // 4. Load the list of addresses. It tells the router which controller
        //    belongs to which path.
        $router = new Router($container);
        (require __DIR__ . '/../routes/' . ($isAdmin ? 'admin' : 'web') . '.php')($router, $container);

        // 5. Find the controller for the path and run it.
        try {
            $response = $router->dispatch(new Request($container->make(Session::class)));
        } finally {
            // 6. Clean up, even if the controller failed ("finally" always runs):
            //    restore the language and empty the form, so that the next call
            //    does not see the input of this one.
            unset($_SESSION['language']);
            if ($language !== null) {
                $_SESSION['language'] = $language;
            }
            $_GET = $_POST = $_FILES = [];
        }
        // 7. The answer, the page's data and the messages a visitor would have seen,
        //    like "Product saved". pull() also removes them from the session.
        return new Result($response, $view->data, $container->make(FlashBag::class)->pull());
    }

    /**
     * Data of a page; fails if the page reports an error (like "not found").
     *
     * @param string               $path  Path of the page, e.g. "/admin/products"
     * @param array<string, mixed> $query Parameters of the address, by name
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query)->orFail()->data;
    }

    /**
     * Submits a form; fails with the form's own error messages.
     *
     * @param string $path Path of the page, e.g. "/admin/products"
     * @param array<string, mixed> $fields Form fields with their values
     * @param array<string, array<string, mixed>> $files Files to upload, in the form of $_FILES
     * @return Result
     */
    public function submit(string $path, array $fields = [], array $files = []): Result
    {
        return $this->request('POST', $path, $fields, $files)->orFail();
    }

    /**
     * A $_FILES entry for a local file. The original stays where it is - see Support\Upload::move().
     *
     * @param string $path Path of a file on this computer
     * @return array{name: string, tmp_name: string, size: int, error: int, type: string}
     * @throws CliError
     */
    public static function file(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new CliError("Cannot read file: $path");
        }
        return ['name' => basename($path), 'tmp_name' => $path, 'size' => (int)filesize($path), 'error' => UPLOAD_ERR_OK, 'type' => ''];
    }

    /**
     * All rows of a query. Values always go into $params, never into the SQL text itself.
     *
     * @param string            $sql    SQL with ? in place of the values
     * @param array<int, mixed> $params Values for the ? in $sql, in the same order
     * @return array<int, array<string, mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Finds a row by id, or by one of its other unique names (SKU, email,
     * order number, ...). Also protects against typos: many web actions
     * silently do nothing for an id that doesn't exist.
     *
     * @param string   $table   Name of the table
     * @param string   $value   Id or other unique name
     * @param string[] $columns Columns besides the id that name a record
     * @return array<string, mixed>
     * @throws CliError
     */
    public function find(string $table, string $value, array $columns = []): array
    {
        if (ctype_digit($value)) {
            $rows = $this->rows("SELECT * FROM $table WHERE id = ?", [$value]);
            if ($rows) {
                return $rows[0];
            }
        }
        // Names are unique within a shop only. Pages and the like are looked for in one shop, customers
        // and orders in all of them, unless --shop was given.
        $scope = match (true) {
            in_array($table, ['shipping_methods', 'coupons', 'pages', 'menu_items'], true) => 'shop_id = ' . Shop::id(),
            in_array($table, ['customers', 'orders'], true) => AdminShops::sql(),
            default => '',
        };
        foreach ($columns as $column) {
            $rows = $this->rows("SELECT * FROM $table WHERE $column = ?" . ($scope ? " AND $scope" : '') . ' ORDER BY id', [$value]);
            if (count($rows) > 1) {
                throw new CliError("\"$value\" is not unique in $table - use one of these ids: " . implode(', ', array_column($rows, 'id')));
            }
            if ($rows) {
                return $rows[0];
            }
        }
        throw new CliError("Nothing found in $table for \"$value\"" . ($columns ? ' (id, ' . implode(', ', $columns) . ')' : ' (id)') . '.');
    }

    /**
     * The newest id in a table. $table only ever comes from the code, because a
     * table name can't be a parameter of a prepared statement.
     *
     * @param string $table Name of the table
     * @return int
     */
    public function lastId(string $table): int
    {
        return (int)$this->rows("SELECT MAX(id) AS id FROM $table")[0]['id'];
    }
}
