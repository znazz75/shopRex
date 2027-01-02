<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;

/** The shops that share this program and its database. */
final class ShopCommands
{
    /**
     * Every command of this group.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        $help = '<shop> is an id, name or address.';
        return [
            // A new shop is a copy of another one; the form for that is Admin -> Shops
            new Command('shop:list', 'List the shops with their addresses', [], [], function (Input $in, Kernel $k) {
                $page = $k->get('/admin/shops');
                return array_values(array_map(fn ($shop) => CatalogCommands::pick([$shop], ['id', 'name', 'url', 'is_main', 'is_active'])[0] + CatalogCommands::pick([$page['counts'][$shop['id']]], ['products', 'customers', 'orders'])[0], $page['shops']));
            }),
            new Command('shop:create', 'Add a shop: a copy of the settings, pages, menus, emails and shipping methods of another one', ['name', 'url'], ['from=' => 'Shop to copy (default: the main shop)', 'products' => 'Offer the same products and categories (--no-products: start empty)'], function (Input $in, Kernel $k) {
                $from = $in->has('from') ? $k->shop((string)$in->get('from'))['id'] : '';
                return $k->submit('/admin/shops', ['name' => $in->arg('name'), 'url' => $in->arg('url'), 'copy_from' => $from, 'with_range' => $in->get('products', true) ? '1' : ''])->report(['id' => $k->lastId('shops')]);
            }),
            // The form replaces everything, so an update starts with the present values
            new Command('shop:update', 'Change a shop - only what you pass', ['shop'], ['name=' => 'Name in the back office', 'url=' => 'Address, e.g. https://example.com/outlet', 'active' => 'Visitors can open it (--no-active switches it off)', 'main' => 'Make it the main shop: the back office moves to its address'], function (Input $in, Kernel $k) {
                $shop = $k->shop((string)$in->arg('shop'));
                if ($shop['is_main'] && $in->get('active') === false) {
                    throw new CliError('The main shop can\'t be switched off.');
                }
                $fields = ['id' => $shop['id'], 'name' => $shop['name'], 'url' => $shop['url'], 'is_active' => $shop['is_active'] ? '1' : ''];
                return $k->submit('/admin/shops', $in->apply($fields, ['name' => 'name', 'url' => 'url', 'active' => 'is_active', 'main' => 'is_main']))->report();
            }, help: $help),
            new Command('shop:delete', 'Delete a shop without customers and orders; its products stay', ['shop'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/shops', ['delete_id' => $k->shop((string)$in->arg('shop'))['id']])->report(), 'Delete this shop', help: $help),
        ];
    }
}
