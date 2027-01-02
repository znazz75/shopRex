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
    /** @var Migrator */
    private readonly Migrator $migrator;

    /**
     * Gets what the actions of this page work with: the database update. The container hands it
     * out, so that everything in one request shares the same objects.
     *
     * @param Request   $request   The request being answered
     * @param Container $container Hands out the services, see src/container.php
     */
    public function __construct(Request $request, Container $container)
    {
        parent::__construct($request, $container);
        $this->migrator = $container->make(Migrator::class);
    }

    /**
     * Shows which version the database has and what is waiting.
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function index(Request $request): Response
    {
        return $this->page([]);
    }

    /**
     * Carries out the waiting changes. set_time_limit(0) lifts PHP's time limit,
     * since changing a large table can take a while.
     *
     * @param Request $request The request being answered
     * @return Response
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

    /**
     * Shows the page, with errors if something went wrong.
     *
     * @param string[] $errors Messages to show
     * @return Response
     */
    private function page(array $errors): Response
    {
        return $this->render('update/index', [
            'current' => $this->migrator->current(), 'supported' => $this->migrator->supported(), 'pending' => $this->migrator->pending(),
            'errors' => $errors, 'pageTitle' => __('admin.update'),
        ]);
    }
}
