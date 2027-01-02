<?php

/**
 * Storefront route table. Registering a new page is one line here - see
 * Core\Router's docblock. Clean URLs only.
 *
 * In plain terms: this file is the complete list of every public-facing
 * (non-admin) URL the app responds to, and which controller method handles
 * each one. It's required and run once per request, from index.php - see
 * that file for how the returned closure gets called.
 */

use ShopRex\Controllers\Storefront\AccountController;
use ShopRex\Controllers\Storefront\AuthController;
use ShopRex\Controllers\Storefront\CartController;
use ShopRex\Controllers\Storefront\CatalogController;
use ShopRex\Controllers\Storefront\CheckoutController;
use ShopRex\Controllers\Storefront\ContactController;
use ShopRex\Controllers\Storefront\FileController;
use ShopRex\Controllers\Storefront\DownloadController;
use ShopRex\Controllers\Storefront\LegalDocumentController;
use ShopRex\Controllers\Storefront\OrderController;
use ShopRex\Controllers\Storefront\PageController;
use ShopRex\Controllers\Storefront\ProductController;
use ShopRex\Controllers\Storefront\ProfileController;
use ShopRex\Controllers\Storefront\NewsletterController;
use ShopRex\Controllers\Storefront\QuoteController;
use ShopRex\Controllers\Storefront\RegionController;
use ShopRex\Controllers\Storefront\RmaController;
use ShopRex\Controllers\Storefront\SearchController;
use ShopRex\Controllers\Storefront\TermsController;
use ShopRex\Controllers\Storefront\WebhookController;
use ShopRex\Controllers\Storefront\WishlistController;
use ShopRex\Controllers\Storefront\WithdrawalController;
use ShopRex\Core\Router;
use ShopRex\Core\Container;
use ShopRex\Services\Maintenance;

// This file returns a closure (rather than running code directly at the
// top level) so index.php can require it and then call the result with its
// own already-built $router/$container - keeps this file a pure "data"
// declaration of routes with no side effects of its own. $container is
// accepted here (even though none of today's routes use it directly) so a
// future route could reach into the container - e.g. a Closure-based route
// that needs a service - without changing this file's signature.
return function (Router $router, Container $container): void {
    // Maintenance (Admin -> Maintenance): every page is closed unless it has
    // ->duringMaintenance(). Open are signing in, looking after existing
    // orders, contact and legal pages - nothing that shows or sells goods,
    // creates accounts or can't be undone.

    // Homepage and category browsing.
    $router->get('/', [CatalogController::class, 'home']);
    $router->get('/category/{slug}', [CatalogController::class, 'category']);

    $router->get('/product/{slug}', [ProductController::class, 'show']);
    $router->post('/product/{slug}/review', [ProductController::class, 'review']);

    $router->get('/uploads/products/thumbs/{width:\d+}/{file}', [FileController::class, 'thumbnail'])->duringMaintenance(Maintenance::OPEN_ALWAYS);
    $router->get('/sitemap.xml', [FileController::class, 'sitemap']);
    $router->get('/robots.txt', [FileController::class, 'robots']);

    $router->get('/search', [SearchController::class, 'index']);

    // CMS pages (Admin -> Pages) - content is rendered as trusted, unescaped
    // HTML, see claude_architecture.md's security posture section.
    $router->get('/page/{slug}', [PageController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);

    $router->post('/newsletter', [NewsletterController::class, 'subscribe']);
    $router->get('/newsletter/{token}', [NewsletterController::class, 'show'])->duringMaintenance(Maintenance::OPEN_ALWAYS);
    $router->post('/newsletter/{token}', [NewsletterController::class, 'answer'])->duringMaintenance(Maintenance::OPEN_ALWAYS);
    $router->post('/region', [RegionController::class, 'choose']);
    $router->get('/cart', [CartController::class, 'index']);
    // Single POST endpoint, action=add|update|remove.
    $router->post('/cart/add', [CartController::class, 'handleAction']);
    $router->post('/cart/update', [CartController::class, 'handleAction']);
    $router->post('/cart/remove', [CartController::class, 'handleAction']);
    $router->post('/cart/quote', [QuoteController::class, 'request']);
    $router->post('/cart/coupon', [CartController::class, 'coupon']);
    $router->post('/order/{orderNumber}/again', [CartController::class, 'again']);

    $router->get('/checkout', [CheckoutController::class, 'index']);
    $router->post('/checkout', [CheckoutController::class, 'process']);
    // PayPal/CreditCard gateways' own return_url/success_url point here.
    // Never closed: whoever comes back from there may already have paid.
    $router->post('/webhooks/stripe', [WebhookController::class, 'stripe'])->duringMaintenance(Maintenance::OPEN_ALWAYS);
    $router->post('/webhooks/paypal', [WebhookController::class, 'paypal'])->duringMaintenance(Maintenance::OPEN_ALWAYS);
    $router->get('/checkout/capture', [CheckoutController::class, 'capture'])->duringMaintenance(Maintenance::OPEN_ALWAYS);

    $router->get('/order/{orderNumber}', [OrderController::class, 'confirmation'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/order/{orderNumber}/pay', [CheckoutController::class, 'pay'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/download/{token}', [DownloadController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/download/{token}/{item}/{file}', [DownloadController::class, 'file'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/order/{orderNumber}/invoice', [OrderController::class, 'downloadInvoice'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/order/{orderNumber}/invoice.xml', [OrderController::class, 'downloadInvoice'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);

    // Customer authentication (registration/login/password reset) - none of
    // these are capability-gated since they're public by nature; storefront
    // controllers instead guard *individual actions* with
    // Controller::requireCustomerLogin() where needed (e.g. /account below).
    $router->get('/login', [AuthController::class, 'showLogin'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/login', [AuthController::class, 'login'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register']);
    $router->get('/logout', [AuthController::class, 'logout'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/forgot-password', [AuthController::class, 'showForgotPassword'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/forgot-password', [AuthController::class, 'forgotPassword'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/reset-password', [AuthController::class, 'showResetPassword'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/reset-password', [AuthController::class, 'resetPassword'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);

    // Logged-in customer's account area (order history, GDPR data export/
    // account deletion).
    $router->get('/account', [AccountController::class, 'index'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/terms', [TermsController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/terms', [TermsController::class, 'accept'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/profile', [ProfileController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/profile', [ProfileController::class, 'save'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/password', [ProfileController::class, 'password'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/email', [ProfileController::class, 'requestEmail'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/email/confirm', [ProfileController::class, 'confirmEmail'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/email/confirm', [ProfileController::class, 'changeEmail'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/company', [ProfileController::class, 'saveCompany'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/newsletter', [NewsletterController::class, 'saveAccount'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/quotes', [QuoteController::class, 'index'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/quotes/{id}', [QuoteController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/quotes/{id}', [QuoteController::class, 'answer']);
    $router->get('/account/address', [ProfileController::class, 'address'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/address', [ProfileController::class, 'saveAddress'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/address/delete', [ProfileController::class, 'deleteAddress'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/wishlist', [WishlistController::class, 'index']);
    $router->post('/account/wishlist', [WishlistController::class, 'save']);
    $router->get('/account/export', [AccountController::class, 'export'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/delete', [AccountController::class, 'confirmDelete']);
    $router->post('/account/delete', [AccountController::class, 'delete']);

    $router->get('/contact', [ContactController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/contact', [ContactController::class, 'submit'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);

    // Legal/compliance domain: a customer requesting to withdraw an
    // order (right of withdrawal / "Widerrufsrecht") or open a warranty
    // (RMA) ticket for one of their orders.
    $router->get('/withdrawal', [WithdrawalController::class, 'lookup'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/withdrawal', [WithdrawalController::class, 'find'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/withdrawal/{orderNumber}', [WithdrawalController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/withdrawal/{orderNumber}', [WithdrawalController::class, 'submit'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->get('/account/orders/{orderNumber}/rma', [RmaController::class, 'show'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
    $router->post('/account/orders/{orderNumber}/rma', [RmaController::class, 'submit'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);

    // Downloads one admin-managed legal document (privacy policy, terms,
    // ...) by its type key - see Models\LegalDocument.
    $router->get('/legal/{type}', [LegalDocumentController::class, 'download'])->duringMaintenance(Maintenance::OPEN_WITH_ACCOUNTS);
};
