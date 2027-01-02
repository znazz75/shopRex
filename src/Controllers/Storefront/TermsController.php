<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Auth\CustomerAuth;
use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Page;
use ShopRex\Services\I18n;
use ShopRex\Services\SettingsRepository;
use ShopRex\Services\Terms;

/**
 * /account/terms: shown after signing in when the shop has new terms and wants
 * its customers to agree to them again. Until then the account pages lead
 * here. Whoever doesn't agree can still sign out, download their data, delete
 * the account, and return goods they have bought.
 */
final class TermsController extends Controller
{
    /**
     * Shows the present terms with a box to tick.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin(needsTerms: false)) {
            return $stop;
        }
        if (!$this->container->make(Terms::class)->isPendingFor(CustomerAuth::current())) {
            return $this->redirect('/account');
        }
        return $this->page(null);
    }

    /**
     * Notes the agreement and goes on to the account.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function accept(Request $request): Response
    {
        if ($stop = $this->requireCustomerLogin(needsTerms: false) ?? $this->requireCsrf()) {
            return $stop;
        }
        if (!$request->post('terms')) {
            return $this->page(__('terms.required'));
        }
        $this->container->make(Terms::class)->accept((int)CustomerAuth::current()['id']);
        $this->flash('success', __('terms.accepted'));
        return $this->redirect('/account');
    }

    /**
     * The page itself.
     *
     * @param string|null $error Message to show, null for none
     * @return Response
     */
    private function page(?string $error): Response
    {
        $page = Page::findForSlugAndLanguage(Terms::SLUG, I18n::current(), $this->container->make(SettingsRepository::class));
        return $this->render('account/terms', ['page' => $page, 'error' => $error, 'pageTitle' => __('terms.changed_title')]);
    }
}
