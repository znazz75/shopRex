<?php

namespace ShopRex\Cli;

use ShopRex\Core\Auth\AdminAuth;
use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Container;
use ShopRex\Core\FlashBag;
use ShopRex\Core\Renderer;
use ShopRex\Core\Request;
use ShopRex\Core\Router;
use ShopRex\Core\Session;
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

    /**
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
            CustomerAuth::login($this->rows('SELECT id, password_hash FROM customers WHERE id = ?', [$customerId])[0]);
        }
    }

    /**
     * @param string $method "GET" or "POST"
     * @param string $path Path of the page, e.g. "/admin/products"
     * @param array<string, mixed> $input Query for GET, form fields for POST.
     * @param array<string, array<string, mixed>> $files Files to upload, in the form of $_FILES
     * @return Result
     */
    public function request(string $method, string $path, array $input = [], array $files = []): Result
    {
        $method = strtoupper($method);
        $path = '/' . ltrim($path, '/');
        $query = [];
        parse_str((string)parse_url($path, PHP_URL_QUERY), $query);
        $path = (string)strtok($path, '?');
        $isAdmin = $path === '/admin' || str_starts_with($path, '/admin/');

        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = rtrim((string)parse_url(SITE_URL, PHP_URL_PATH), '/') . $path;
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_GET = $method === 'GET' ? $input + $query : $query;
        $_POST = $method === 'GET' ? [] : $input + ['csrf_token' => $_SESSION['csrf_token']];
        $_FILES = $files;
        // ?lang= on a page selects the language being edited, but I18n also
        // remembers it as the interface language - not wanted here.
        $language = $_SESSION['language'] ?? null;

        $container = $this->container = ($this->makeContainer)($isAdmin);
        $view = new DataRenderer('', $container->make(ThemeManager::class));
        $container->singleton(Renderer::class, fn () => $view);
        $router = new Router($container);
        (require __DIR__ . '/../routes/' . ($isAdmin ? 'admin' : 'web') . '.php')($router, $container);

        try {
            $response = $router->dispatch(new Request($container->make(Session::class)));
        } finally {
            unset($_SESSION['language']);
            if ($language !== null) {
                $_SESSION['language'] = $language;
            }
            $_GET = $_POST = $_FILES = [];
        }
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
        foreach ($columns as $column) {
            $rows = $this->rows("SELECT * FROM $table WHERE $column = ? ORDER BY id", [$value]);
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
