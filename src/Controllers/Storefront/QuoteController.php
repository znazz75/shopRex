<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Cart;
use ShopRex\Services\Market;
use ShopRex\Services\Quotes;

/** Asking for a quote with the cart, and the customer's quotes at /account/quotes. */
final class QuoteController extends Controller
{
    /**
     * POST /cart/quote: asks for a quote for what is in the cart.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function request(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $cart = $this->container->make(Cart::class);
        $items = $cart->getItems()['items'];
        $customer = CustomerAuth::current();
        $message = trim((string)$request->post('message', ''));
        if (!$items || $cart->quoteId() !== null || !$this->quotes()->mayRequest($customer) || mb_strlen($message) > 2000) {
            $this->flash('error', __(mb_strlen($message) > 2000 ? 'validation.input_too_long' : 'quote.not_possible'));
            return $this->redirect('/cart');
        }
        $id = $this->quotes()->request($customer, $items, $message, $this->container->make(Market::class)->exchangeRate());
        $cart->clear();
        $this->flash('success', __('quote.requested', ['number' => Quotes::number($id)]));
        return $this->redirect("/account/quotes/$id");
    }

    /**
     * Lists the customer's quotes.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        return $this->requireCustomerLogin() ?? $this->render('quotes/index', [
            'quotes' => $this->quotes()->all((int)CustomerAuth::current()['id']), 'pageTitle' => __('quote.list'), 'noIndex' => true,
        ]);
    }

    /**
     * Shows one quote.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin()) {
            return $stop;
        }
        $id = (int)$request->routeParam('id', 0);
        $quote = $this->quotes()->find($id, (int)CustomerAuth::current()['id']);
        if (!$quote) {
            $this->flash('error', __('quote.not_found'));
            return $this->redirect('/account/quotes');
        }
        return $this->render('quotes/show', ['quote' => $quote, 'items' => $this->quotes()->items($id), 'pageTitle' => __('quote.title', ['number' => Quotes::number($id)]), 'noIndex' => true]);
    }

    /**
     * The customer accepts (and goes to the checkout at the offered prices) or declines.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function answer(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin() ?? $this->requireCsrf()) {
            return $stop;
        }
        $id = (int)$request->routeParam('id', 0);
        $quote = $this->quotes()->find($id, (int)CustomerAuth::current()['id']);
        if ($quote && $request->post('action') === 'decline') {
            $this->quotes()->decline($id);
            $this->flash('success', __('quote.declined'));
            return $this->redirect("/account/quotes/$id");
        }
        if (empty($quote['is_open'])) {
            $this->flash('error', __('quote.not_open'));
            return $this->redirect('/account/quotes');
        }
        $this->container->make(Cart::class)->useQuote($id);
        return $this->redirect('/checkout');
    }

    /**
     * The service behind these pages.
     *
     * @return Quotes
     */
    private function quotes(): Quotes
    {
        return $this->container->make(Quotes::class);
    }
}
