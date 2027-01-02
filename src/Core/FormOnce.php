<?php

namespace ShopRex\Core;

/**
 * A form sent twice (double click, impatient reload) does its work once: the
 * second request gets the answer of the first. Recognized by the field
 * "once", which is different each time a page is shown, together with
 * everything else that was sent - so going back, changing something and
 * sending the form again still works.
 *
 * Requests of one browser wait for each other (session lock), so the first
 * answer is known by then. In the back office csrfField() includes the field;
 * in the shop, forms that need it call onceField().
 */
final class FormOnce
{
    private const KEY = 'forms_sent';
    private const KEEP = 30;
    /** @var string|null */
    private ?string $value = null;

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
     * The hidden field that marks this copy of the form. All forms of one page share the same value.
     *
     * @return string
     */
    public function field(): string
    {
        $this->value ??= bin2hex(random_bytes(8));
        return '<input type="hidden" name="once" value="' . $this->value . '">';
    }

    /**
     * The answer that the same form got before, or null if this is the first time it is sent.
     *
     * @param Request $request The request being answered
     * @return Response|null
     */
    public function earlierAnswer(Request $request): ?Response
    {
        $location = ($key = self::key($request)) ? ((array)$this->session->get(self::KEY, []))[$key] ?? null : null;
        return $location !== null ? Response::redirect($location) : null;
    }

    /**
     * Only answers that lead to another page: a form shown again (errors) has a new "once" anyway.
     *
     * @param Request  $request  The request being answered
     * @param Response $response The answer of the shop
     * @return void
     */
    public function remember(Request $request, Response $response): void
    {
        $location = $response->header('Location');
        if ($location !== null && ($key = self::key($request))) {
            $this->session->set(self::KEY, array_slice((array)$this->session->get(self::KEY, []) + [$key => $location], -self::KEEP, null, true));
        }
    }

    /**
     * A fingerprint of everything that was sent: equal only if the address, all
     * fields and the names and sizes of the files are. Null for requests that
     * don't send such a form.
     *
     * @param Request $request The request being answered
     * @return string|null
     */
    private static function key(Request $request): ?string
    {
        if ($request->method() !== 'POST' || !is_string($request->post('once')) || $request->post('once') === '') {
            return null;
        }
        $files = array_map(fn ($file) => [$file['name'] ?? null, $file['size'] ?? null], $_FILES);
        return hash('sha256', serialize([$request->path(), $_POST, $files]));
    }
}
