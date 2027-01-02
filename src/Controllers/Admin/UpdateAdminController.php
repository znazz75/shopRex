<?php

namespace ShopRex\Controllers\Admin;

use ShopRex\Core\AdminController;
use ShopRex\Core\Container;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Services\Migrator;

/** Admin -> Database update, see Services\Migrator. */
final class UpdateAdminController extends AdminController
{
    private readonly Migrator $migrator;

    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->migrator = $container->make(Migrator::class);
    }

    /** Shows which version the database has and what is waiting. */
    public function index(Request $request): Response
    {
        return $this->page([]);
    }

    /**
     * Carries out the waiting changes. set_time_limit(0) lifts PHP's time limit,
     * since changing a large table can take a while.
     */
    public function run(Request $request): Response
    {
        if ($csrfFailure = $this->requireCsrf()) {
            return $csrfFailure;
        }
        @set_time_limit(0);
        $result = $this->migrator->run();
        if ($result['errors']) {
            return $this->page($result['errors']);
        }
        $this->flash('success', __('admin.update.done', ['version' => $this->migrator->current()]));
        return $this->redirect('/admin/update');
    }

    /** Shows the page, with errors if something went wrong. */
    private function page(array $errors): Response
    {
        return $this->render('update/index', [
            'current' => $this->migrator->current(), 'supported' => $this->migrator->supported(), 'pending' => $this->migrator->pending(),
            'errors' => $errors, 'pageTitle' => __('admin.update'),
        ]);
    }
}
