<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Quotes;

/** Admin -> Quotes: customers ask for a price, the shop names one or refuses. */
final class QuoteAdminController extends AdminCrudController
{
    /**
     * Lists all quotes.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        return $this->render('quotes/index', ['quotes' => $this->quotes()->all(), 'pageTitle' => __('admin.quotes')]);
    }

    /**
     * Shows one quote with the form for the prices.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        return $this->page((int)$request->routeParam('id', 0), []);
    }

    /**
     * Sends the customer an offer, or a refusal.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $id = (int)$request->routeParam('id', 0);
        $quote = $this->quotes()->find($id);
        if (!$quote) {
            return $this->page($id, []);
        }
        if ($quote['status'] === 'accepted') {
            return $this->page($id, [__('admin.quotes.already_ordered')]);
        }
        $answer = trim((string)$request->post('answer', ''));
        if ($request->post('action') === 'rejected') {
            $this->quotes()->reject($quote, $answer);
            $this->flash('success', __('admin.quotes.rejected'));
            return $this->redirect("/admin/quotes/$id");
        }
        // An offer needs a price for every line.
        $errors = $this->outdated('quote', $id);
        $prices = [];
        foreach ($this->quotes()->items($id) as $item) {
            $price = str_replace(',', '.', trim((string)(((array)$request->post('price', []))[$item['id']] ?? '')));
            if (!is_numeric($price) || $price < 0 || $price > 99999999) {
                $errors['price_' . $item['id']] = __('admin.quotes.price_required', ['name' => $item['product_name']]);
            } else {
                $prices[(int)$item['id']] = round((float)$price, 4);
            }
        }
        $until = (string)$request->post('valid_until', '');
        if ($until !== '' && (!\DateTime::createFromFormat('!Y-m-d', $until) || $until < date('Y-m-d'))) {
            $errors['valid_until'] = __('admin.quotes.date_passed');
        }
        if ($errors) {
            return $this->page($id, $errors);
        }
        $this->quotes()->offer($quote, $prices, $until ?: null, $answer);
        $this->flash('success', __('admin.quotes.offered'));
        return $this->redirect("/admin/quotes/$id");
    }

    /**
     * The page of one quote. After an error it shows again what was entered.
     *
     * @param int                       $id     Id of the quote
     * @param array<int|string, string> $errors Messages to show
     * @return Response
     */
    private function page(int $id, array $errors): Response
    {
        $quote = $this->quotes()->find($id);
        if (!$quote) {
            $this->flash('error', __('quote.not_found'));
            return $this->redirect('/admin/quotes');
        }
        $entered = $errors ? ['price' => (array)$this->request->post('price', []), 'valid_until' => (string)$this->request->post('valid_until', ''), 'answer' => (string)$this->request->post('answer', '')] : [];
        return $this->render('quotes/show', [
            'quote' => $quote, 'items' => $this->quotes()->items($id), 'errors' => $errors, 'entered' => $entered, 'pageTitle' => __('quote.title', ['number' => Quotes::number($id)]),
        ]);
    }

    /**
     * The service behind this page.
     *
     * @return Quotes
     */
    private function quotes(): Quotes
    {
        return $this->container->make(Quotes::class);
    }
}
