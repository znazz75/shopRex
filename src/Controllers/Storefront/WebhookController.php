<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\CheckoutService;

/**
 * POST /webhooks/{stripe,paypal}: the provider tells the shop that something
 * happened to a payment. Anyone can send such a message, so it is only a
 * hint which payment to look at: the shop then asks the provider itself
 * (CheckoutService::checkPayment()), and nothing in the message is trusted.
 * That is also why no signing secret has to be configured.
 */
final class WebhookController extends Controller
{
    public function stripe(Request $request): Response
    {
        $object = self::message()['data']['object'] ?? [];
        return $this->check('credit_card', $object['id'] ?? null);
    }

    public function paypal(Request $request): Response
    {
        $resource = self::message()['resource'] ?? [];
        return $this->check('paypal', $resource['supplementary_data']['related_ids']['order_id'] ?? $resource['id'] ?? null);
    }

    private static function message(): array
    {
        $data = json_decode((string)file_get_contents('php://input', length: 1_000_000), true);
        return is_array($data) ? $data : [];
    }

    private function check(string $method, mixed $identifier): Response
    {
        $known = is_string($identifier) && $identifier !== '' ? $this->container->make(CheckoutService::class)->paymentReported($method, $identifier) : true;
        // An error makes the provider send the message again later
        return Response::html($known ? 'ok' : 'try again', $known ? 200 : 503)->withHeader('Content-Type', 'text/plain');
    }
}
