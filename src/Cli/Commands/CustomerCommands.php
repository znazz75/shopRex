<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;

/** Customers, contact messages and back-office accounts. */
final class CustomerCommands
{
    /**
     * The commands for customers, their addresses, contact messages and back-office accounts.
     *
     * Each entry names the command, its arguments and its options, followed by a function that does
     * the work. That function usually submits the same form as a visitor or an administrator would.
     * Nothing is carried out here: the list is only read by Application.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        // Options that creating and changing a back-office account have in common
        $admin = ['username=' => 'User name', 'email=' => 'Email address', 'role=super_admin|manager|support' => 'Role (default: manager)', 'status=active|disabled' => 'A disabled account cannot sign in', 'password=' => 'Password; "-" reads it from standard input', 'shops=' => 'Shops a manager or support account works for, separated by commas, or "all" (default: all)'];
        $group = ['name=' => 'Name', 'discount=' => 'Per cent off the usual prices', 'net' => 'Sees prices without tax', 'min-order=' => 'Minimum value of an order ("" = none)'];
        return [
            // Customers
            new Command('customer:list', 'List customers', [], ['search=' => 'Part of the name or email address'], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/customers', ['q' => (string)$in->get('search', '')])['customers'], ['id', 'customer_number', 'first_name', 'last_name', 'email', 'status', 'order_count', 'lifetime_value', 'can_pay_on_invoice', 'is_test_account'])),
            new Command('customer:show', 'Show a customer and their orders', ['customer'], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/customers/' . self::customer($k, $in->arg('customer'))['id']);
                return $data['customer'] + ['orders' => CatalogCommands::pick($data['orders'], ['id', 'order_number', 'created_at', 'total', 'payment_status', 'status'])];
            }, help: '<customer> is an id or email address, here and in all other commands.'),
            new Command('customer:create', 'Create a customer account', [], ['first-name=' => 'First name', 'last-name=' => 'Last name', 'email=' => 'Email address', 'password=' => 'Password; "-" reads it from standard input (default: a random one nobody knows)', 'test' => 'Test account: orders cost nothing, change no stock and are left out of finance'], function (Input $in, Kernel $k) {
                // Without --password the account gets a random one that nobody knows.
                // customer:reset-password then lets the customer choose one.
                $fields = $in->apply(['password' => bin2hex(random_bytes(16))], ['first-name' => 'first_name', 'last-name' => 'last_name', 'email' => 'email', 'password' => 'password']);
                if ($in->get('test')) {
                    $result = $k->submit('/admin/customers/create-test-user', $fields);
                } else {
                    $k->actAsCustomer(null);
                    $result = $k->submit('/register', $fields);
                }
                return ['messages' => ['Customer created.'], 'id' => (int)$k->find('customers', trim($in->need('email')), ['email'])['id']];
            }, help: "Without --test this is a normal registration including the welcome email.\ncustomer:reset-password sends the customer a link to choose a password."),
            new Command('customer:update', 'Change details, block a customer, allow purchase on invoice, set a password', ['customer'], ['first-name=' => 'First name', 'company=' => 'Name of the company', 'vat-id=' => 'VAT ID', 'reference=' => 'Reference for invoices, e.g. a Leitweg-ID', 'company-status=none|pending|approved|rejected' => 'Approve or reject a company; the customer gets an email', 'vat-checked' => 'Somebody made sure that the VAT ID is right', 'group=' => 'Customer group, id or name ("" = none)', 'last-name=' => 'Last name', 'phone=' => 'Phone number', 'email=' => 'Email address (takes effect at once, no confirmation email)', 'status=active|blocked' => 'A blocked customer cannot sign in', 'invoice' => 'Allow purchase on invoice', 'password=' => 'New password; "-" reads it from standard input'], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                $id = $customer['id'];
                if (!$in->anyOf('company', 'vat-id', 'reference', 'company-status', 'vat-checked', 'group', 'status', 'invoice', 'password', 'first-name', 'last-name', 'phone', 'email')) {
                    throw CliError::usage('Nothing to change.');
                }
                // Only the customer can change these on the website, so act as that customer for a
                // moment.
                if ($in->anyOf('first-name', 'last-name', 'phone')) {
                    $k->actAsCustomer((int)$id);
                    $k->submit('/account/profile', $in->apply(['first_name' => $customer['first_name'], 'last_name' => $customer['last_name'], 'phone' => (string)$customer['phone']], ['first-name' => 'first_name', 'last-name' => 'last_name', 'phone' => 'phone']));
                }
                // On the website a new address has to be confirmed by a link. The command line sets
                // it directly, so it has to check it itself.
                if ($in->has('email')) {
                    if (!filter_var($in->get('email'), FILTER_VALIDATE_EMAIL) || strlen((string)$in->get('email')) > 190) {
                        throw new CliError(__('validation.valid_email_required'));
                    }
                    if ($k->rows('SELECT id FROM customers WHERE email = ? AND id <> ? AND shop_id = (SELECT shop_id FROM customers WHERE id = ?)', [$in->get('email'), $id, $id])) {
                        throw new CliError(__('validation.email_already_exists'));
                    }
                    $k->pdo()->prepare('UPDATE customers SET email = ?, pending_email = NULL, pending_email_token = NULL WHERE id = ?')->execute([$in->get('email'), $id]);
                }
                if ($in->has('password')) {
                    if (strlen((string)$in->get('password')) < 8) {
                        throw new CliError(__('validation.password_min_length'));
                    }
                    $k->pdo()->prepare('UPDATE customers SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?')
                        ->execute([password_hash((string)$in->get('password'), PASSWORD_DEFAULT), $id]);
                }
                if ($in->anyOf('company', 'vat-id', 'reference', 'company-status', 'vat-checked', 'group')) {
                    // The form always saves everything, so start with the present values.
                    $fields = ['company' => (string)$customer['company'], 'vat_id' => (string)$customer['vat_id'], 'buyer_reference' => (string)$customer['buyer_reference'], 'company_status' => $customer['company_status'], 'vat_id_checked' => $customer['vat_id_checked_at'] ? '1' : '', 'customer_group_id' => (string)$customer['customer_group_id']];
                    $fields = $in->apply($fields, ['company' => 'company', 'vat-id' => 'vat_id', 'reference' => 'buyer_reference', 'company-status' => 'company_status', 'vat-checked' => 'vat_id_checked']);
                    if ($in->has('group')) {
                        $fields['customer_group_id'] = $in->get('group') === '' ? '' : $k->find('customer_groups', $in->get('group'), ['name'])['id'];
                    }
                    $k->submit("/admin/customers/$id/company", $fields);
                }
                if ($in->has('status')) {
                    $k->submit("/admin/customers/$id/status", ['status' => $in->get('status')]);
                }
                if ($in->has('invoice')) {
                    $k->submit("/admin/customers/$id/payment", $in->get('invoice') ? ['can_pay_on_invoice' => '1'] : []);
                }
                return 'Customer updated.';
            }),
            // Customer groups
            new Command('group:list', 'List the customer groups', [], [], fn (Input $in, Kernel $k) => $k->get('/admin/customer-groups')['groups']),
            new Command('group:create', 'Create a customer group', [], $group, fn (Input $in, Kernel $k) => self::saveGroup($in, $k, null)),
            new Command('group:update', 'Change a customer group - only what you pass', ['group'], $group, fn (Input $in, Kernel $k) => self::saveGroup($in, $k, $k->find('customer_groups', $in->arg('group'), ['name'])), help: '<group> is an id or name.'),
            new Command('group:delete', 'Delete a customer group; its customers stay', ['group'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/customer-groups', ['delete_id' => $k->find('customer_groups', $in->arg('group'), ['name'])['id']])->report(), 'Delete this customer group'),
            // Saved delivery addresses. They belong to the customer's own pages, so these commands
            // act as the customer too.
            new Command('address:list', 'Saved delivery addresses of a customer', ['customer'], [], function (Input $in, Kernel $k) {
                $k->actAsCustomer((int)self::customer($k, $in->arg('customer'))['id']);
                return CatalogCommands::pick($k->get('/account/profile')['addresses'], ['id', 'full_name', 'address_line1', 'address_line2', 'postal_code', 'city', 'country', 'is_default']);
            }),
            new Command('address:save', 'Add a delivery address, or change one with --id', ['customer'], ['id=' => 'Address to change', 'name=' => 'Full name', 'address1=' => 'Street and number', 'address2=' => 'Second line', 'postal-code=' => 'Postal code', 'city=' => 'City', 'country=' => 'Country', 'default' => 'Make it the default address'], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                $k->actAsCustomer((int)$customer['id']);
                $current = $in->has('id') ? self::address($k, $customer, $in->need('id')) : [];
                return $k->submit('/account/address', $in->apply($current, ['name' => 'full_name', 'address1' => 'address_line1', 'address2' => 'address_line2', 'postal-code' => 'postal_code', 'city' => 'city', 'country' => 'country', 'default' => 'is_default']))->report();
            }),
            new Command('address:delete', 'Delete a saved delivery address', ['customer', 'address'], [], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                $k->actAsCustomer((int)$customer['id']);
                return $k->submit('/account/address/delete', ['id' => self::address($k, $customer, $in->arg('address'))['id']])->report();
            }, 'Delete this address'),
            new Command('customer:reset-password', 'Email the customer a link to choose a new password', ['customer'], [], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                $k->actAsCustomer(null);
                $k->submit('/forgot-password', ['email' => $customer['email']]);
                // The form never says whether it worked, so nobody can probe for accounts - here that would only hide a problem.
                $token = $k->rows('SELECT password_reset_token AS token FROM customers WHERE id = ?', [$customer['id']])[0]['token'];
                return $token !== $customer['password_reset_token'] ? "Link sent to {$customer['email']}." : throw new CliError('Not sent: the customer is blocked, or too many links were requested recently.');
            }),
            new Command('customer:export', 'All data stored about a customer, as JSON (GDPR)', ['customer'], ['output=' => 'File name (default: print it)'], function (Input $in, Kernel $k) {
                // The file the customer would get, as JSON. Without --output it is turned back into
                // data and printed.
                $json = $k->request('GET', '/admin/customers/' . self::customer($k, $in->arg('customer'))['id'] . '/export')->orFail()->response->body();
                return $in->has('output') ? SystemCommands::save($json, $in->get('output')) : json_decode($json, true);
            }),
            new Command('customer:delete', 'Delete a customer (GDPR: orders are kept without personal data)', ['customer'], [], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                return $k->submit("/admin/customers/{$customer['id']}/" . ($customer['is_test_account'] ? 'delete-test-account' : 'gdpr-delete'))->report();
            }, 'Delete this customer for good'),

            // Messages from the contact form
            new Command('contact:list', 'List contact messages', [], ['status=new|read|replied|closed' => 'Only this status'], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/contact-messages', ['status' => (string)$in->get('status', '')])['messages'], ['id', 'created_at', 'name', 'email', 'subject', 'order_number', 'status'])),
            new Command('contact:show', 'Show a contact message (marks a new one as read)', ['message'], [], fn (Input $in, Kernel $k) => $k->get('/admin/contact-messages/' . $k->find('contact_messages', $in->arg('message'))['id'])['message']),
            new Command('contact:update', 'Change status or notes of a contact message', ['message'], ['status=new|read|replied|closed' => 'New status', 'notes=' => 'Internal notes'], function (Input $in, Kernel $k) {
                $message = $k->find('contact_messages', $in->arg('message'));
                return $k->submit('/admin/contact-messages/' . $message['id'], $in->apply(['status' => $message['status'], 'admin_notes' => (string)$message['admin_notes']], ['status' => 'status', 'notes' => 'admin_notes']))->report();
            }),
            new Command('contact:create', 'Send a message through the contact form', [], ['name=' => 'Name', 'email=' => 'Email address', 'subject=' => 'Subject', 'message=' => 'Text', 'order=' => 'Order number'], function (Input $in, Kernel $k) {
                $k->actAsCustomer(null);
                $k->submit('/contact', $in->apply([], ['name' => 'name', 'email' => 'email', 'subject' => 'subject', 'message' => 'message', 'order' => 'order_number']));
                return ['messages' => ['Message sent.'], 'id' => $k->lastId('contact_messages')];
            }),

            // Accounts for the back office
            new Command('admin:list', 'List back-office accounts', [], [], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/admins')['admins'], ['id', 'username', 'email', 'role', 'status', 'all_shops', 'shops', 'last_login', 'created_at'])),
            new Command('admin:create', 'Create a back-office account', [], $admin, function (Input $in, Kernel $k) {
                $fields = $in->apply(['role' => 'manager', 'status' => 'active'], ['username' => 'username', 'email' => 'email', 'role' => 'role', 'status' => 'status', 'password' => 'password']);
                $fields = self::applyShops($in, $k, $fields, null);
                return $k->submit('/admin/admins', $fields)->report(['id' => $k->lastId('admin_users')]);
            }),
            new Command('admin:update', 'Change a back-office account, e.g. a forgotten password', ['admin'], $admin + ['reset-two-factor' => 'Turn off two-factor sign-in (lost phone)'], function (Input $in, Kernel $k) {
                $account = self::admin($k, $in->arg('admin'));
                $fields = $in->apply(['id' => $account['id'], 'username' => $account['username'], 'email' => $account['email'], 'role' => $account['role'], 'status' => $account['status']], ['username' => 'username', 'email' => 'email', 'role' => 'role', 'status' => 'status', 'password' => 'password', 'reset-two-factor' => 'reset_two_factor']);
                return $k->submit('/admin/admins', self::applyShops($in, $k, $fields, $account))->report();
            }, help: '<admin> is an id, user name or email address.'),
            new Command('admin:delete', 'Delete a back-office account', ['admin'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/admins', ['delete_id' => self::admin($k, $in->arg('admin'))['id']])->report(), 'Delete this account'),
        ];
    }

    /**
     * Creates or changes a customer group with the form of the back office.
     *
     * @param Input                     $in    Arguments and options of the command
     * @param Kernel                    $k     Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>|null $group Row from the customer_groups table, null for a new one
     * @return array{messages: string[], id: int}
     */
    private static function saveGroup(Input $in, Kernel $k, ?array $group): array
    {
        $fields = $group ? ['id' => $group['id'], 'name' => $group['name'], 'discount_percent' => $group['discount_percent'], 'shows_net' => $group['shows_net'] ? '1' : '', 'min_order_value' => (string)$group['min_order_value']] : [];
        $fields = $in->apply($fields, ['name' => 'name', 'discount' => 'discount_percent', 'net' => 'shows_net', 'min-order' => 'min_order_value']);
        return $k->submit('/admin/customer-groups', $fields)->report(['id' => (int)($group['id'] ?? $k->lastId('customer_groups'))]);
    }

    /**
     * The customer with this id, email address or customer number; stops with an error if there is none.
     *
     * @param Kernel $k     Runs requests against the shop, see Cli\Kernel
     * @param string $value What was typed in to name it
     * @return array<string, mixed>
     */
    public static function customer(Kernel $k, string $value): array
    {
        return $k->find('customers', $value, ['email', 'customer_number']);
    }

    /**
     * One of the customer's saved addresses. Asking for the customer's id as well
     * makes sure it isn't somebody else's.
     *
     * @param Kernel               $k        Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed> $customer Row from the customers table
     * @param string               $id       Id of the address
     * @return array<string, mixed>
     * @throws CliError
     */
    private static function address(Kernel $k, array $customer, string $id): array
    {
        return $k->rows('SELECT * FROM customer_addresses WHERE customer_id = ? AND id = ?', [$customer['id'], $id])[0]
            ?? throw new CliError("This customer has no address $id.");
    }

    /**
     * Adds for which shops an account works. Unlike other options the present ones have to be sent
     * along, because the form takes missing ones as "all shops".
     *
     * @param Input                     $in      Arguments and options of the command
     * @param Kernel                    $k       Runs requests against the shop, see Cli\Kernel
     * @param array<string, mixed>      $fields  Form fields with their values
     * @param array<string, mixed>|null $account Row from admin_users, null for a new one
     * @return array<string, mixed>
     */
    private static function applyShops(Input $in, Kernel $k, array $fields, ?array $account): array
    {
        $fields['shops_sent'] = '1';
        if ($in->has('shops')) {
            $isAll = $in->get('shops') === 'all';
            return ['all_shops' => $isAll ? '1' : ''] + ($isAll ? [] : CatalogCommands::applyShops($in, $k, [])) + $fields;
        }
        $fields['all_shops'] = $account['all_shops'] ?? 1 ? '1' : '';
        $fields['shops'] = $account ? array_column($k->rows('SELECT shop_id FROM admin_user_shops WHERE admin_id = ?', [$account['id']]), 'shop_id') : [];
        return $fields;
    }

    /**
     * The back-office account with this id, username or email address.
     *
     * @param Kernel $k     Runs requests against the shop, see Cli\Kernel
     * @param string $value What was typed in to name it
     * @return array<string, mixed>
     */
    private static function admin(Kernel $k, string $value): array
    {
        return $k->find('admin_users', $value, ['username', 'email']);
    }
}
