<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Core\Auth\AdminShops;
use ShopRex\Core\Shop;
use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;

/** Pages, menus, legal documents and email templates. */
final class ContentCommands
{
    /** Options of the commands that write a newsletter */
    private const NEWSLETTER = ['subject=' => 'Subject', 'content=' => 'The text, as HTML', 'language=' => 'Only for subscribers of this language ("" = all)'];

    /**
     * The commands for pages, menus, legal documents and emails.
     *
     * Each entry names the command, its arguments and its options, followed by a function that does
     * the work. That function usually submits the same form as the page in the back office. Nothing
     * is carried out here: the list is only read by Application.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        // Options that creating and changing have in common
        $page = ['title=' => 'Title', 'content=' => 'HTML text, e.g. --content=@page.html', 'slug=' => 'Address of the page (default: from the title)', 'terms-accept' => 'Only for the terms: customers with an account must agree again', 'terms-notify' => 'Only for the terms: email all customers about the change'];
        $menu = ['label=' => 'Text of the link', 'link=' => 'Target: "page:about-us", "category:shoes" or an address like "/contact"', 'parent=' => 'Id of the parent item ("" = top level)', 'new-tab' => 'Open in a new tab', 'active' => 'Visible (--no-active hides it)', 'lang=' => 'Language of --label (default: the shop\'s)'];
        return [
            // Pages. A page with the same slug in another language is its translation.
            new Command('page:list', 'List pages', [], ['lang=' => 'Only this language'], fn (Input $in, Kernel $k) => $k->rows('SELECT id, slug, language, title, is_system FROM pages WHERE shop_id = ' . Shop::id() . ($in->has('lang') ? ' AND language = ?' : '') . ' ORDER BY slug, language', $in->has('lang') ? [$in->get('lang')] : [])),
            new Command('page:show', 'Show a page', ['page'], ['lang=' => 'Language, if <page> is a slug'], fn (Input $in, Kernel $k) => self::page($in, $k), help: '<page> is an id or slug, here and in page:update/page:delete.'),
            new Command('page:create', 'Create a page, or a translation of one (same --slug)', [], $page + ['lang=' => 'Language (default: the shop\'s)'], function (Input $in, Kernel $k) {
                $lang = $k->checkLanguage((string)$in->get('lang', $k->defaultLanguage()));
                $fields = $in->apply(['language' => $lang], ['title' => 'title', 'content' => 'content', 'slug' => 'slug', 'terms-accept' => 'terms_must_accept', 'terms-notify' => 'terms_notify']);
                return $k->submit('/admin/pages', $fields)->report(['id' => $k->lastId('pages')]);
            }),
            new Command('page:update', 'Change a page - only what you pass', ['page'], $page + ['lang=' => 'Language, if <page> is a slug'], function (Input $in, Kernel $k) {
                $page = self::page($in, $k);
                return $k->submit('/admin/pages', $in->apply(['id' => $page['id'], 'language' => $page['language'], 'title' => $page['title'], 'slug' => $page['slug'], 'content' => $page['content']], ['title' => 'title', 'content' => 'content', 'slug' => 'slug', 'terms-accept' => 'terms_must_accept', 'terms-notify' => 'terms_notify']))->report();
            }),
            new Command('page:delete', 'Delete a page (system pages are protected)', ['page'], ['lang=' => 'Language, if <page> is a slug'], fn (Input $in, Kernel $k) => $k->submit('/admin/pages', ['delete_id' => self::page($in, $k)['id']])->report(), 'Delete this page'),

            new Command('terms:list', 'List the versions of the terms with the customers and orders they belong to', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/terms')['versions']),
            new Command('terms:show', 'Show the text of a version', ['version'], [], fn (Input $in, Kernel $k) => $k->get('/admin/terms', ['version' => $in->arg('version')])['shown'] ?? throw new CliError('There is no such version. See: bin/shoprex terms:list')),

            // Menus
            new Command('menu:list', 'List menu items as a tree', [], ['location=main|footer' => 'Only this menu'], function (Input $in, Kernel $k) {
                $rows = [];
                foreach ($in->has('location') ? [$in->get('location')] : ['main', 'footer'] as $location) {
                    foreach ($k->get('/admin/menus', ['location' => $location])['menuTreeFlat'] as $item) {
                        $rows[] = ['id' => $item['id'], 'menu' => $location, 'label' => str_repeat('  ', (int)($item['depth'] ?? 0)) . $item['label'], 'link' => $item['link_type'] . ':' . $item['link_value'], 'parent_id' => $item['parent_id'], 'active' => (bool)$item['is_active']];
                    }
                }
                return $rows;
            }),
            new Command('menu:create', 'Add a menu item', [], ['location=main|footer' => 'Menu (default: main)'] + $menu, fn (Input $in, Kernel $k) => self::saveMenu($in, $k, null)),
            new Command('menu:update', 'Change a menu item - only what you pass', ['item'], ['location=main|footer' => 'Move to this menu'] + $menu, fn (Input $in, Kernel $k) => self::saveMenu($in, $k, $k->find('menu_items', $in->arg('item')))),
            new Command('menu:sort', 'Set the order of menu items', ['items...'], [], function (Input $in, Kernel $k) {
                $first = $k->find('menu_items', $in->rest()[0] ?? throw CliError::usage('Pass the ids in the order you want.'));
                // Only the items next to it: the same menu and the same parent
                $siblings = $k->rows('SELECT id FROM menu_items WHERE shop_id = ? AND location = ? AND parent_id <=> ? ORDER BY sort_order, id', [$first['shop_id'], $first['location'], $first['parent_id']]);
                $k->submit('/admin/menus/reorder', ['location' => $first['location'], 'ids' => CatalogCommands::completeOrder($in->rest(), array_column($siblings, 'id'))]);
                return 'Order saved.';
            }, help: 'All items must be on the same level. Those you leave out keep their order after the ones you list.'),
            new Command('menu:delete', 'Delete a menu item', ['item'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/menus', ['delete_id' => $k->find('menu_items', $in->arg('item'))['id']])->report(), 'Delete this menu item'),

            // Legal documents. The PDF is either uploaded or made from a text.
            new Command('newsletter:list', 'List the newsletters', [], [], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/newsletter')['newsletters'], ['id', 'subject', 'language', 'sent_at', 'recipients', 'waiting'])),
            new Command('newsletter:create', 'Write a newsletter; it is only sent with newsletter:send', [], self::NEWSLETTER, fn (Input $in, Kernel $k) => self::saveNewsletter($in, $k, null)),
            new Command('newsletter:update', 'Change a newsletter that has not been sent - only what you pass', ['id'], self::NEWSLETTER, fn (Input $in, Kernel $k) => self::saveNewsletter($in, $k, $k->find('newsletters', $in->arg('id')))),
            new Command('newsletter:test', 'Send a newsletter to one address only, to look at it', ['id', 'email'], [], fn (Input $in, Kernel $k) => self::saveNewsletter($in, $k, $k->find('newsletters', $in->arg('id')), 'test', $in->arg('email'))),
            new Command('newsletter:send', 'Send a newsletter to all subscribers; cron:mails delivers it', ['id'], [], fn (Input $in, Kernel $k) => self::saveNewsletter($in, $k, $k->find('newsletters', $in->arg('id')), 'send'), 'Send this newsletter to all subscribers'),
            new Command('newsletter:delete', 'Delete a newsletter; emails still waiting are not sent', ['id'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/newsletter', ['delete_id' => $k->find('newsletters', $in->arg('id'))['id']])->report(), 'Delete this newsletter'),
            new Command('newsletter:subscribers', 'How many people get the newsletter, per language', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/newsletter')['counts']),
            new Command('newsletter:unsubscribe', 'Take an address off the newsletter', ['email'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/newsletter', ['remove_email' => $in->arg('email')])->report()),
            new Command('legal:list', 'List legal documents', [], [], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/legal-documents')['documents'], ['id', 'type', 'language', 'title', 'source_mode', 'file_path', 'generated_pdf_path'])),
            new Command('legal:show', 'Show a legal document', ['document'], [], fn (Input $in, Kernel $k) => $k->find('legal_documents', $in->arg('document'))),
            new Command('legal:save', 'Create or replace a legal document (PDF)', ['type'], ['title=' => 'Title', 'text=' => 'Text to make a PDF from, e.g. --text=@terms.txt', 'file=' => 'Or: finished PDF file', 'lang=' => 'Language (default: the shop\'s)'], function (Input $in, Kernel $k) {
                if ($in->has('text') && $in->has('file')) {
                    throw CliError::usage('Pass either --text or --file.');
                }
                $lang = $k->checkLanguage((string)$in->get('lang', $k->defaultLanguage()));
                $current = $k->rows('SELECT * FROM legal_documents WHERE shop_id = ? AND type = ? AND language = ?', [Shop::id(), $in->arg('type'), $lang])[0] ?? null;
                $fields = ['type' => $in->arg('type'), 'language' => $lang, 'title' => $in->get('title', $current['title'] ?? '')];
                if ($in->has('text') || (!$in->has('file') && ($current['source_mode'] ?? '') === 'generated')) {
                    $fields += ['generate_pdf' => '1', 'generated_text' => $in->get('text', $current['generated_text'] ?? '')];
                }
                $result = $k->submit('/admin/legal-documents', $fields, $in->has('file') ? ['document' => Kernel::file($in->get('file'))] : []);
                return $result->report(['id' => (int)$k->rows('SELECT id FROM legal_documents WHERE shop_id = ? AND type = ? AND language = ?', [Shop::id(), $in->arg('type'), $lang])[0]['id']]);
            }, help: '<type> is part of the address /legal/<type>, e.g. terms or privacy.'),
            new Command('legal:delete', 'Delete a legal document', ['document'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/legal-documents/delete', ['delete_id' => $k->find('legal_documents', $in->arg('document'))['id']])->report(), 'Delete this document'),

            // Emails: templates, log and a test
            new Command('email:templates', 'List email templates and their placeholders', [], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/email-templates');
                $rows = [];
                foreach ($data['templateKeys'] as $key => $meta) {
                    $rows[] = ['key' => $key, 'label' => $meta['label'], 'languages' => implode(', ', array_keys($data['existing'][$key] ?? [])), 'placeholders' => implode(', ', $meta['tokens'])];
                }
                return $rows;
            }),
            new Command('email:template', 'Show an email template', ['key'], ['lang=' => 'Language (default: the shop\'s)'], function (Input $in, Kernel $k) {
                $lang = $k->checkLanguage((string)$in->get('lang', $k->defaultLanguage()));
                return $k->get('/admin/email-templates', ['key' => $in->arg('key'), 'lang' => $lang])['current'];
            }),
            new Command('email:template-save', 'Change an email template - only what you pass', ['key'], ['subject=' => 'Subject', 'body=' => 'HTML text, e.g. --body=@mail.html', 'lang=' => 'Language (default: the shop\'s)'], function (Input $in, Kernel $k) {
                if (!$in->anyOf('subject', 'body')) {
                    throw CliError::usage('Pass --subject and/or --body.');
                }
                $lang = $k->checkLanguage((string)$in->get('lang', $k->defaultLanguage()));
                $current = $k->get('/admin/email-templates', ['key' => $in->arg('key'), 'lang' => $lang])['current'];
                if (!$in->has('body') && $current['body_html'] === '') {
                    throw CliError::usage("There is no \"$lang\" version yet, so --body is required.");
                }
                return $k->submit('/admin/email-templates', $in->apply(['template_key' => $in->arg('key'), 'language' => $lang, 'subject' => (string)$current['subject'], 'body_html' => $current['body_html']], ['subject' => 'subject', 'body' => 'body_html']))->report();
            }),
            new Command('email:log', 'Latest sent and failed emails', [], ['failed' => 'Only failed ones', 'limit=' => 'Number of entries (default: 50)'], fn (Input $in, Kernel $k) => $k->rows('SELECT * FROM email_log WHERE (shop_id IS NULL OR ' . AdminShops::sql() . ')' . ($in->get('failed') ? " AND status = 'failed'" : '') . ' ORDER BY id DESC LIMIT ' . max(1, (int)$in->get('limit', 50)))),
            // Goes straight to the mail system, without a page of the back office
            new Command('email:test', 'Send a test email', ['address'], [], function (Input $in) {
                if (!filter_var($in->arg('address'), FILTER_VALIDATE_EMAIL)) {
                    throw CliError::usage('This is not a valid email address.');
                }
                if (!\ShopRex\Services\Mailer::send($in->arg('address'), SITE_NAME . ' test', \ShopRex\Services\Mailer::page('<p>This test email was sent with bin/shoprex email:test.</p>'), 'test')) {
                    throw new CliError('The email could not be sent - see bin/shoprex email:log --failed.');
                }
                return 'Handed over to the mail system. Whether it arrives is up to the mail servers.';
            }),
        ];
    }

    /**
     * Saves a newsletter with the form of the back office, and tests or sends it if asked to.
     *
     * @param Input                     $in         Arguments and options of the command
     * @param Kernel                    $k          Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $newsletter Row from the newsletters table, null for a new one
     * @param string                    $action     "test", "send" or empty for just saving
     * @param string                    $testEmail  Where the test goes
     * @return array<string, mixed>
     */
    private static function saveNewsletter(Input $in, Kernel $k, ?array $newsletter, string $action = '', string $testEmail = ''): array
    {
        $fields = $newsletter ? ['id' => $newsletter['id'], 'subject' => $newsletter['subject'], 'content' => $newsletter['content'], 'language' => (string)$newsletter['language']] : [];
        $fields = $in->apply($fields, ['subject' => 'subject', 'content' => 'content', 'language' => 'language']);
        return $k->submit('/admin/newsletter', $fields + ['action' => $action, 'test_email' => $testEmail])->report(['id' => (int)($newsletter['id'] ?? $k->lastId('newsletters'))]);
    }

    /**
     * The page with this id, or with this slug in the language of --lang.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<string, mixed>
     * @throws CliError
     */
    private static function page(Input $in, Kernel $k): array
    {
        $value = (string)$in->arg('page');
        if (ctype_digit($value)) {
            return $k->find('pages', $value);
        }
        $lang = (string)$in->get('lang', $k->defaultLanguage());
        return $k->rows('SELECT * FROM pages WHERE shop_id = ? AND slug = ? AND language = ?', [Shop::id(), $value, $lang])[0]
            ?? throw new CliError("There is no page \"$value\" in language \"$lang\".");
    }

    /**
     * Fills in and submits the form of a menu item; $item is null for a new one.
     *
     * @param Input                     $in   Arguments and options of the command
     * @param Kernel                    $k    Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $item Row from the menu_items table, null for a new one
     * @return array{messages: string[], id: int}
     * @throws CliError
     */
    private static function saveMenu(Input $in, Kernel $k, ?array $item): array
    {
        // A new item starts in the shop's own language; other languages are translations of it.
        $default = $k->defaultLanguage();
        $lang = $k->checkLanguage((string)$in->get('lang', $default));
        if (!$item && $lang !== $default) {
            throw CliError::usage("Create the item in the shop's default language ($default) first.");
        }
        $fields = ['language' => $lang, 'location' => 'main', 'is_active' => '1'];
        // The form always saves all fields, so start with the present values.
        if ($item) {
            $fields = [
                'id' => $item['id'], 'language' => $lang, 'location' => $item['location'], 'parent_id' => (string)$item['parent_id'],
                'label' => $k->get('/admin/menus', ['edit' => $item['id'], 'lang' => $lang])['labelForLang'],
                'link_type' => $item['link_type'], 'link_value' => $item['link_value'],
                'open_new_tab' => $item['open_new_tab'] ? '1' : '', 'is_active' => $item['is_active'] ? '1' : '',
            ];
        }
        $fields = $in->apply($fields, ['location' => 'location', 'label' => 'label', 'parent' => 'parent_id', 'new-tab' => 'open_new_tab', 'active' => 'is_active']);
        // --link takes "page:about-us", "category:shoes" or an address. The first two are checked,
        // so that no link leads nowhere.
        if ($in->has('link')) {
            [$type, $value] = array_pad(explode(':', (string)$in->get('link'), 2), 2, '');
            if ($type === 'page') {
                $k->rows('SELECT id FROM pages WHERE shop_id = ? AND slug = ?', [Shop::id(), $value]) || throw new CliError("There is no page \"$value\".");
            } elseif ($type === 'category') {
                $value = (string)$k->find('categories', $value, ['slug'])['id'];
            } else {
                // Anything else is an address, and may contain ":" itself (https://...), so it is
                // used as a whole.
                [$type, $value] = ['custom', (string)$in->get('link')];
            }
            $fields['link_type'] = $type;
            $fields['link_value'] = $value;
        }
        $result = $k->submit('/admin/menus', $fields);
        return $result->report(['id' => (int)($item['id'] ?? $k->lastId('menu_items'))]);
    }
}
