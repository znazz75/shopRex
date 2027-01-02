<?php

namespace ShopRex\Cli;

use ShopRex\Core\Response;

/** Outcome of one internal request: the response plus what a visitor would have seen on the page (view data, flash messages). */
final class Result
{
    /**
     * Keeps what came back from a page: the answer itself, the page's data and its messages.
     *
     * @param Response $response The answer of the shop
     * @param array<string, mixed> $data The values the page gave its view
     * @param array<int, array{type: string, message: string}> $flashes Messages of the page
     */
    public function __construct(
        public readonly Response $response,
        public readonly array $data,
        private readonly array $flashes,
    ) {
    }

    /**
     * The messages the page would have shown to a visitor, e.g. "Product saved".
     *
     * @param string|null $type Only these, e.g. "error"; null for all
     * @return string[]
     */
    public function messages(?string $type = null): array
    {
        $flashes = $type === null ? $this->flashes : array_filter($this->flashes, fn ($f) => $f['type'] === $type);
        return array_values(array_column($flashes, 'message'));
    }

    /**
     * Stops with the page's error messages if there are any. Returns itself
     * otherwise, so that calls can be chained: $k->submit(...)->orFail().
     *
     * @return self
     * @throws CliError
     */
    public function orFail(): self
    {
        // Forms hand their errors to the view as "errors", a few pages as "error" or
        // "siteUrlError". Collect them all.
        $errors = array_merge(
            array_values((array)($this->data['errors'] ?? [])),
            array_filter([$this->data['siteUrlError'] ?? null, $this->data['error'] ?? null])
        );
        // An error next to a success is only a note, e.g. "quantity limited to 5".
        if (!$this->messages('success')) {
            $errors = array_merge($errors, $this->messages('error'));
        }
        // No message, but an error code such as 404: take the text of the error page.
        if (!$errors && $this->response->status() >= 400) {
            $json = json_decode($this->response->body(), true);
            $errors[] = $json['error'] ?? (trim(strip_tags($this->response->body())) ?: 'HTTP ' . $this->response->status());
        }
        if ($errors) {
            throw new CliError(implode("\n", $errors));
        }
        return $this;
    }

    /**
     * Answer for the terminal: the page's own messages plus extra fields such as the new id.
     *
     * @param array<string, mixed> $extra Further fields for the answer
     * @return array<string, mixed>
     */
    public function report(array $extra = []): array
    {
        return ['messages' => $this->messages() ?: ['Done.']] + $extra;
    }
}
