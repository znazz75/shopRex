<?php

namespace ShopRex\Core;

/**
 * The only place headers get sent / body gets echoed at the top level.
 * Controllers return a Response instead of echoing directly; Core\App calls
 * ->send() once, at the very end.
 *
 * In plain terms: this is an envelope for "what to send back to the
 * browser" - a body (HTML/JSON/nothing), an HTTP status code (200 OK, 404
 * Not Found, etc.), and any headers (like where to redirect to). Building
 * this envelope in a controller and only actually sending it at the very
 * end (in the front controller) means nothing gets written to the browser
 * before all the logic has finished, which avoids bugs like "headers
 * already sent" errors and makes controllers easy to test/reason about.
 */
final class Response
{
    /** HTTP response headers to send, keyed by header name (e.g. 'Content-Type' => 'text/html; charset=UTF-8'). */
    /** @var array<string, string> */
    private array $headers = [];

    /**
     * Constructor is private - callers must use one of the named factory methods below (html(),
     * json(), redirect(), ...) so it's always clear what kind of response is being built.
     *
     * @param string $body   The content
     * @param int    $status HTTP status, e.g. 200 or 404
     */
    private function __construct(
        private string $body,
        /** @var int */
        private int $status = 200,
    ) {
    }

    /** @var bool */
    private bool $isError = false;

    /**
     * A page that shows what was wrong with the form, see Controller::render().
     *
     * @var bool
     */
    public bool $hasErrors = false;

    /**
     * Sent instead of $body, piece by piece: a download may be bigger than the memory.
     *
     * @var string|null
     */
    private ?string $file = null;

    /**
     * An answer that sends a file from the disk. It is not read into memory here,
     * so it may be of any size.
     *
     * @param string $path Path of the file
     * @param string $name Name the visitor sees for the file
     * @return self
     */
    public static function download(string $path, string $name): self
    {
        $response = new self('');
        $response->file = $path;
        $plain = preg_replace('/[^A-Za-z0-9._ -]+/', '-', $name); // for browsers that don't know filename*
        $response->headers = [
            'Content-Type' => 'application/octet-stream', 'Content-Length' => (string)filesize($path), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="' . $plain . "\"; filename*=UTF-8''" . rawurlencode($name),
        ];
        return $response;
    }

    /**
     * A short message instead of a page; App turns it into a readable page (ErrorPage), the command
     * line prints it as it is.
     *
     * @param string $message Text for the visitor
     * @param int    $status  HTTP status, e.g. 200 or 404
     * @return self
     */
    public static function error(string $message, int $status): self
    {
        $response = self::html($message, $status);
        $response->isError = true;
        return $response;
    }

    /**
     * True if this stands for an error that Core\ErrorPage still has to turn into a page.
     *
     * @return bool
     */
    public function isError(): bool
    {
        return $this->isError;
    }

    /**
     * Builds a normal HTML page response - this is what nearly every storefront/admin page uses.
     *
     * @param string $body   The content
     * @param int    $status HTTP status, e.g. 200 or 404
     * @return self
     */
    public static function html(string $body, int $status = 200): self
    {
        $response = new self($body, $status);
        $response->headers['Content-Type'] = 'text/html; charset=UTF-8';
        return $response;
    }

    /**
     * Builds a JSON response (used by AJAX/API-style endpoints) - encodes $data to a JSON string and
     * sets the matching Content-Type header.
     *
     * @param mixed $data   What to send, usually an array
     * @param int   $status HTTP status, e.g. 200 or 404
     * @return self
     */
    public static function json(mixed $data, int $status = 200): self
    {
        $response = new self((string)json_encode($data), $status);
        $response->headers['Content-Type'] = 'application/json; charset=UTF-8';
        return $response;
    }

    /**
     * Builds a "go to a different URL" response with an empty body and a Location header - status 302
     * (temporary) by default, but callers can pass e.g. 301 for a permanent redirect.
     *
     * @param string $url    Address to go to
     * @param int    $status HTTP status, e.g. 200 or 404
     * @return self
     */
    public static function redirect(string $url, int $status = 302): self
    {
        $response = new self('', $status);
        $response->headers['Location'] = $url;
        return $response;
    }

    /**
     * Shortcut for a 404 "page doesn't exist" HTML response.
     *
     * @param string $body The content
     * @return self
     */
    public static function notFound(string $body = '404 Not Found'): self
    {
        return self::error($body, 404);
    }

    /**
     * Shortcut for a 405 response - used when a URL matched a route's path but not its allowed HTTP
     * method (e.g. a GET-only page requested via POST).
     *
     * @param string $body The content
     * @return self
     */
    public static function methodNotAllowed(string $body = '405 Method Not Allowed'): self
    {
        return self::error($body, 405);
    }

    /**
     * Adds/overwrites one header and returns $this, so calls can be chained (e.g.
     * Response::html($body)->withHeader(...)).
     *
     * @param string $name  Name of the header
     * @param string $value Content of the header
     * @return self
     */
    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    /**
     * The response body - read by the command line (src/Cli), e.g. to save a PDF.
     *
     * @return string
     */
    public function body(): string
    {
        return $this->file !== null ? (string)file_get_contents($this->file) : $this->body;
    }

    /**
     * One of the headers, or null if it isn't set.
     *
     * @param string $name Name of the header
     * @return string|null
     */
    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    /**
     * The HTTP status code: 200 = fine, 302 = go to another address, 404 = not
     * found, 500 = error on the server.
     *
     * @return int
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Actually writes the response to the browser: sets the HTTP status line, emits every header, then
     * echoes the body. Must only be called once, at the very end of the request (see Core\App).
     *
     * @return void
     */
    public function send(): void
    {
        // First the status and the headers; they have to leave before any content.
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        // A normal page: send its text, done.
        if ($this->file === null) {
            echo $this->body;
            return;
        }
        // The session stays locked until it is closed, and with it every other page of this visitor.
        session_write_close();
        // A file goes out directly, without being collected in memory first.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        // HEAD only asks about the file and doesn't want its content. A large download may take
        // longer than a script is normally allowed to run.
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
            set_time_limit(0);
            readfile($this->file);
        }
    }
}
