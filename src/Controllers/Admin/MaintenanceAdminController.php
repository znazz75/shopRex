<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\I18n;
use ShopRex\Services\Maintenance;

/**
 * Admin -> Maintenance: closes the shop for visitors, in one of two ways,
 * and edits what they read meanwhile. What each way means is decided in
 * Services\Maintenance and src/routes/web.php.
 */
final class MaintenanceAdminController extends AdminCrudController
{
    /** @var Maintenance */
    private readonly Maintenance $maintenance;

    /**
     * Gets what the actions of this page work with: the maintenance mode. The container hands it
     * out, so that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->maintenance = $container->make(Maintenance::class);
    }

    /**
     * Shows whether the shop is open, and the texts visitors get while it isn't.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        $texts = [];
        foreach ([Maintenance::ACCOUNTS, Maintenance::FULL] as $mode) {
            foreach (array_keys(I18n::enabledLanguages()) as $lang) {
                foreach (array_keys(Maintenance::MAX_LENGTH) as $field) {
                    $texts[$mode][$lang][$field] = $this->maintenance->text($mode, $field, $lang);
                }
            }
        }
        return $this->form($this->maintenance->mode(), $texts, []);
    }

    /**
     * Opens or closes the shop and saves the texts.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function save(Request $request): Response
    {
        // Stop if the form does not come from a page of this shop, see Core\Csrf.
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        $mode = (string)$request->post('mode', '');
        $submitted = (array)$request->post('texts', []);
        $errors = in_array($mode, Maintenance::MODES, true) ? [] : [__('admin.maintenance.choose_mode')];

        // Two kinds of closed shop, several languages and two texts each: collect and check them
        // all before anything is saved.
        $texts = [];
        foreach ([Maintenance::ACCOUNTS, Maintenance::FULL] as $textMode) {
            foreach (I18n::enabledLanguages() as $lang => $label) {
                foreach (Maintenance::MAX_LENGTH as $field => $max) {
                    $value = $submitted[$textMode][$lang][$field] ?? null;
                    // A field that wasn't sent keeps its text, an empty one goes back to the built-in text
                    $value = is_string($value) ? Maintenance::clean($value) : $this->maintenance->text($textMode, $field, $lang);
                    if (mb_strlen($value) > $max) {
                        $errors[] = __('admin.maintenance.too_long', ['field' => __("admin.maintenance.$field") . " ($label)", 'max' => $max]);
                    }
                    $texts[$textMode][$lang][$field] = $value;
                }
            }
        }
        // Show the form again, with what was entered.
        if ($errors) {
            return $this->form(in_array($mode, Maintenance::MODES, true) ? $mode : $this->maintenance->mode(), $texts, $errors);
        }

        // Texts first, so nobody sees the old ones once the shop is closed
        foreach ($texts as $textMode => $languages) {
            foreach ($languages as $lang => $fields) {
                foreach ($fields as $field => $value) {
                    $this->maintenance->saveText($textMode, $field, $lang, $value);
                }
            }
        }
        $this->maintenance->saveMode($mode);
        $this->flash('success', __("admin.maintenance.saved_$mode"));
        return $this->redirect('/admin/maintenance');
    }

    /**
     * Shows the form, either with what is saved or with what was entered when something was wrong.
     *
     * @param string $mode Kind of maintenance, see the constants
     * @param array<string, array<string, array{title: string, text: string}>> $texts Texts by mode, language and field
     * @param string[] $errors Messages to show
     * @return Response
     */
    private function form(string $mode, array $texts, array $errors): Response
    {
        return $this->render('maintenance/index', [
            'mode' => $mode, 'texts' => $texts, 'errors' => $errors, 'languages' => I18n::enabledLanguages(),
            'pageTitle' => __('admin.maintenance'),
        ]);
    }
}
