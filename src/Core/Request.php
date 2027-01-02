<?php

namespace ShopRex\Core;

/**
 * Wraps $_GET/$_POST/$_SERVER/$_COOKIE/$_FILES for one request, plus the
 * route parameters the Router extracted from the URL path.
 *
 * In plain terms: this object represents "everything about the HTTP request
 * currently being handled" - what URL was visited, what method (GET/POST),
 * what form fields/query parameters were submitted, what files were
 * uploaded, and (once the Router has matched a route) what values were
 * captured from {placeholder} segments in the URL. Wrapping the raw PHP
 * superglobals in one object means controllers don't touch $_GET/$_POST
 * directly, which makes it much easier to see everywhere a piece of user
 * input is actually read.
 */
final class Request
{
    /** The {placeholder} values extracted from the matched route's URL pattern (e.g. ['slug' => 'classic-t-shirt']) - empty until Router::dispatch() calls withRouteParams() after a successful match. */
    /** @var array<string, string> */
    private array $routeParams = [];

    /**
     * Stores what it is given, for the functions below. PHP does that by itself for parameters
     * marked "private" or "public", so there is nothing left to do here.
     *
     * @param Session $session The visitor's session
     */
    public function __construct(private readonly Session $session)
    {
    }

    /**
     * The visitor's session: data the server remembers from one page to the next.
     *
     * @return Session
     */
    public function session(): Session
    {
        return $this->session;
    }

    /**
     * Returns the HTTP method of this request (GET, POST, ...), always uppercase.
     *
     * @return string
     */
    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * True if a form was sent (POST), false if a page was only opened (GET).
     *
     * @return bool
     */
    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    /**
     * Path as the routes know it: without query string, install folder (from SITE_URL) and trailing slash.
     *
     * @return string
     */
    public function path(): string
    {
        return self::currentPath();
    }

    /**
     * The same as path(), for code that runs before there is a Request object.
     *
     * @return string
     */
    public static function currentPath(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $basePath = defined('SITE_URL') ? rtrim((string)parse_url(SITE_URL, PHP_URL_PATH), '/') : '';
        // Only whole folders: "/shop" is not the start of "/shop2".
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
        }
        return rtrim($path, '/') ?: '/';
    }

    /**
     * Reads one query-string ($_GET) value, or $default if it wasn't sent.
     *
     * @param string $key     Name of the field
     * @param mixed  $default Used if there is no such value
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return self::clean($_GET[$key] ?? $default, $default);
    }

    /**
     * Whoever sends a request decides whether a field is a text or a list
     * ("email" or "email[]"). A caller that names a plain default expects a
     * plain value, so a list is treated like a missing field there instead
     * of crashing the page. Lists are read with an array (or no) default.
     * NUL bytes and broken UTF-8, which neither password_hash() nor MySQL
     * accept, are removed from texts.
     *
     * @param mixed $value   What was sent
     * @param mixed $default Decides what is accepted: an array, or a text
     * @return mixed
     */
    private static function clean(mixed $value, mixed $default): mixed
    {
        if (is_array($value)) {
            if ($default !== null && !is_array($default)) {
                return $default;
            }
            return array_map(fn ($v) => self::clean($v, null), $value);
        }
        if (!is_string($value)) {
            return $value;
        }
        $value = str_replace("\0", '', $value);
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_scrub($value, 'UTF-8');
    }

    /**
     * Reads one submitted form ($_POST) value, or $default if it wasn't sent.
     *
     * @param string $key     Name of the field
     * @param mixed  $default Used if there is no such value
     * @return mixed
     */
    public function post(string $key, mixed $default = null): mixed
    {
        return self::clean($_POST[$key] ?? $default, $default);
    }

    /**
     * POST value if present, else GET - convenient for handlers reachable via either verb.
     *
     * @param string $key     Name of the field
     * @param mixed  $default Used if there is no such value
     * @return mixed
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return self::clean($_POST[$key] ?? $_GET[$key] ?? $default, $default);
    }

    /**
     * Returns the whole input array for this request's method - $_POST for a POST request, $_GET otherwise.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return self::clean($this->method() === 'POST' ? $_POST : $_GET, null);
    }

    /**
     * Returns the raw $_FILES entry for one uploaded file field, or null if nothing was uploaded under that name.
     *
     * @param string $key Name of the field
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        return $_FILES[$key] ?? null;
    }

    /**
     * Same as file(), but for a multi-file upload field (name="photos[]") - returns an empty array
     * instead of null when nothing was uploaded, since callers typically loop over the result.
     *
     * @param string $key Name of the field
     * @return array<string, mixed>
     */
    public function files(string $key): array
    {
        return $_FILES[$key] ?? [];
    }

    /**
     * Returns the visitor's IP address as reported by the web server - used for rate limiting (see
     * Services\RateLimiter) and logging.
     *
     * @return string
     */
    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * The page the visitor came from. Browsers may leave it out or change it, so
     * never rely on it for security.
     *
     * @return string|null
     */
    public function referer(): ?string
    {
        return $_SERVER['HTTP_REFERER'] ?? null;
    }

    /**
     * Reads one HTTP request header by its normal dashed name (e.g. "X-Requested-With") - translates
     * it to the "HTTP_X_REQUESTED_WITH" form PHP actually stores headers under in $_SERVER.
     *
     * @param string $name Name of the header, e.g. "X-Requested-With"
     * @return string|null
     */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$key] ?? null;
    }

    /**
     * Stores the {placeholder} values a matched Route extracted from the URL - called once by
     * Route::invoke(), not meant to be called from application code.
     *
     * @param array<string, string> $params Name of the placeholder => value from the address
     * @return static
     */
    public function withRouteParams(array $params): static
    {
        $this->routeParams = $params;
        return $this;
    }

    /**
     * Reads one value captured from the URL by the matched route's {placeholder} (e.g.
     * routeParam('slug') for a route registered as "/product/{slug}").
     *
     * @param string $key     Name of the placeholder in the route, e.g. "slug"
     * @param mixed  $default Used if there is no such value
     * @return mixed
     */
    public function routeParam(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }
}
