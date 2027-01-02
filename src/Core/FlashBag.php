<?php

namespace ShopRex\Core;

/**
 *
 *
 * In plain terms: a "flash message" is the little banner you see after an
 * action like "Product saved successfully" - it's set right before a
 * redirect, survives exactly one page load, and then disappears even if the
 * user refreshes. This class exists separately from Session so that
 * "temporary one-shot notices" has one clear, purpose-built API instead of
 * every controller reinventing its own $_SESSION['flash'] handling.
 */
final class FlashBag
{
    /** @var string[] Types of the messages added during this request */
    private array $added = [];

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
     * Queues a new flash message of a given $type (e.g. 'success', 'error') to be shown on the next page render.
     *
     * @param string $type    "success" or "error"
     * @param string $message Text to show, already translated
     * @return void
     */
    public function add(string $type, string $message): void
    {
        // Read the existing queue (defaulting to empty), append the new
        // message, and write the whole queue back - this lets multiple
        // flash messages stack up before a single redirect (e.g. one
        // success + one warning).
        $flashes = $this->session->get('flash', []);
        $flashes[] = ['type' => $type, 'message' => $message];
        $this->session->set('flash', $flashes);
        $this->added[] = $type;
    }

    /**
     * Whether this request reported an error and no success - an error next to a success is only a note.
     *
     * @return bool
     */
    public function reportedFailure(): bool
    {
        return in_array('error', $this->added, true) && !in_array('success', $this->added, true);
    }

    /**
     * Returns every queued flash message and clears the queue in the same
     * step (via Session::pull()), so the templates that call this to render
     * the messages automatically consume them - a page refresh afterwards
     * won't show them again.
     *
     * @return array<int, array{type: string, message: string}>
     */
    public function pull(): array
    {
        return $this->session->pull('flash', []);
    }
}
