<?php

namespace ShopRex\Controllers\Storefront;

use ShopRex\Core\Controller;
use ShopRex\Core\Request;
use ShopRex\Core\Response;
use ShopRex\Models\Order;
use ShopRex\Services\Downloads;

/** Where the link in the download email leads. The token in the address is the only key, see Services\Downloads. */
final class DownloadController extends Controller
{
    /**
     * GET /download/{token}
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function show(Request $request): Response
    {
        if (!$order = Downloads::findOrder((string)$request->routeParam('token', ''))) {
            return Response::error(__('download.unknown'), 404);
        }
        $downloads = $this->container->make(Downloads::class);
        return $this->render('order/downloads', [
            'order' => $order, 'downloadState' => $downloads->state($order), 'downloadFiles' => $downloads->forOrder($order), 'licenseKeys' => $downloads->keysOf($order),
            'pageTitle' => __('download.title'), 'noIndex' => true,
        ])->withHeader('Cache-Control', 'private, no-store');
    }

    /**
     * GET /download/{token}/{item}/{file}
     *
     * @param Request $request The request being answered
     * @return Response
     */
    public function file(Request $request): Response
    {
        $token = (string)$request->routeParam('token', '');
        if (!$order = Downloads::findOrder($token)) {
            return Response::error(__('download.unknown'), 404);
        }
        $file = $this->container->make(Downloads::class)->take($order, (int)$request->routeParam('item', 0), (int)$request->routeParam('file', 0), $request->method() !== 'HEAD');
        if (!$file) {
            $this->flash('error', __('download.not_possible'));
            return $this->redirect('/download/' . $token);
        }
        return Response::download($file['path'], $file['name']);
    }
}
