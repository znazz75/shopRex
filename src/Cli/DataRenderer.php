<?php

namespace ShopRex\Cli;

use ShopRex\Core\Renderer;

/**
 * Renderer for the command line: instead of producing HTML it keeps the
 * data a controller handed to its view. That is what lets the CLI reuse
 * every controller - including validation errors, which controllers pass
 * to the view as $errors - without parsing any markup.
 */
final class DataRenderer extends Renderer
{
    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * Remembers the data instead of turning it into HTML.
     *
     * @param string               $view Path of the view within its folder, without ".php", e.g. "cart/index"
     * @param array<string, mixed> $data Values for the view, by variable name
     * @return string
     */
    public function render(string $view, array $data = []): string
    {
        $this->data = $data;
        return '';
    }

    /**
     * Same for pages without header and footer.
     *
     * @param string               $view Path of the view within its folder, without ".php", e.g. "cart/index"
     * @param array<string, mixed> $data Values for the view, by variable name
     * @return string
     */
    public function renderStandalone(string $view, array $data = []): string
    {
        return $this->render($view, $data);
    }

    /**
     * Same for parts that a theme may replace.
     *
     * @param string               $slot Name of the part a theme may replace, e.g. "home"
     * @param array<string, mixed> $data Values for the view, by variable name
     * @return string
     */
    public function renderSlot(string $slot, array $data = []): string
    {
        return $this->render($slot, $data);
    }
}
