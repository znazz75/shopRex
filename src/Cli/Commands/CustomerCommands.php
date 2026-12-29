<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;

/** Customers, contact messages and back-office accounts. */
final class CustomerCommands
{
    /** @return Command[] */
    public static function all(): array
    {
        $admin = ['username=' => 'User name', 'email=' => 'Email address', 'role=super_admin|manager' => 'Role (default: manager)', 'status=active|disabled' => 'A disabled account cannot sign in', 'password=' => 'Password; "-" reads it from standard input'];
        return [
            new Command('customer:list', 'List customers', [], ['search=' => 'Part of the name or email address'], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/customers', ['q' => (string)$in->get('search', '')])['customers'], ['id', 'customer_number', 'first_name', 'last_name', 'email', 'status', 'order_count', 'lifetime_value', 'can_pay_on_invoice', 'is_test_account'])),
            new Command('customer:show', 'Show a customer and their orders', ['customer'], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/customers/' . self::customer($k, $in->arg('customer'))['id']);
                return $data['customer'] + ['orders' => CatalogCommands::pick($data['orders'], ['id', 'order_number', 'created_at', 'total', 'payment_status', 'status'])];
            }, help: '<customer> is an id or email address, here and in all other commands.'),
            new Command('customer:create', 'Create a customer account', [], ['first-name=' => 'First name', 'last-name=' => 'Last name', 'email=' => 'Email address', 'password=' => 'Password; "-" reads it from standard input (default: a random one nobody knows)', 'test' => 'Test account: orders cost nothing, change no stock and are left out of finance'], function (Input $in, Kernel $k) {
                $fields = $in->apply(['password' => bin2hex(random_bytes(16))], ['first-name' => 'first_name', 'last-name' => 'last_name', 'email' => 'email', 'password' => 'password']);
                if ($in->get('test')) {
                    $result = $k->submit('/admin/customers/create-test-user', $fields);
                } else {
                    $k->actAsCustomer(null);
                    $result = $k->submit('/register', $fields);
                }
                return ['messages' => ['Customer created.'], 'id' => (int)$k->find('customers', trim($in->need('email')), ['email'])['id']];
            }, help: "Without --test this is a normal registration including the welcome email.\ncustomer:reset-password sends the customer a link to choose a password."),
            new Command('customer:update', 'Block a customer, allow purchase on invoice, set a password', ['customer'], ['status=active|blocked' => 'A blocked customer cannot sign in', 'invoice' => 'Allow purchase on invoice', 'password=' => 'New password; "-" reads it from standard input'], function (Input $in, Kernel $k) {
                $id = self::customer($k, $in->arg('customer'))['id'];
                if (!$in->anyOf('status', 'invoice', 'password')) {
                    throw CliError::usage('Nothing to change.');
                }
                if ($in->has('password')) {
                    if (strlen((string)$in->get('password')) < 8) {
                        throw new CliError(__('validation.password_min_length'));
                    }
                    $k->pdo()->prepare('UPDATE customers SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?')
                        ->execute([password_hash((string)$in->get('password'), PASSWORD_DEFAULT), $id]);
                }
                if ($in->has('status')) {
                    $k->submit("/admin/customers/$id/status", ['status' => $in->get('status')]);
                }
                if ($in->has('invoice')) {
                    $k->submit("/admin/customers/$id/payment", $in->get('invoice') ? ['can_pay_on_invoice' => '1'] : []);
                }
                return 'Customer updated.';
            }),
            new Command('customer:reset-password', 'Email the customer a link to choose a new password', ['customer'], [], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                $k->actAsCustomer(null);
                $k->submit('/forgot-password', ['email' => $customer['email']]);
                // The form never says whether it worked, so nobody can probe for accounts - here that would only hide a problem.
                $token = $k->rows('SELECT password_reset_token AS token FROM customers WHERE id = ?', [$customer['id']])[0]['token'];
                return $token !== $customer['password_reset_token'] ? "Link sent to {$customer['email']}." : throw new CliError('Not sent: the customer is blocked, or too many links were requested recently.');
            }),
            new Command('customer:export', 'All data stored about a customer, as JSON (GDPR)', ['customer'], ['output=' => 'File name (default: print it)'], function (Input $in, Kernel $k) {
                $json = $k->request('GET', '/admin/customers/' . self::customer($k, $in->arg('customer'))['id'] . '/export')->orFail()->response->body();
                return $in->has('output') ? SystemCommands::save($json, $in->get('output')) : json_decode($json, true);
            }),
            new Command('customer:delete', 'Delete a customer (GDPR: orders are kept without personal data)', ['customer'], [], function (Input $in, Kernel $k) {
                $customer = self::customer($k, $in->arg('customer'));
                return $k->submit("/admin/customers/{$customer['id']}/" . ($customer['is_test_account'] ? 'delete-test-account' : 'gdpr-delete'))->report();
            }, 'Delete this customer for good'),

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

            new Command('admin:list', 'List back-office accounts', [], [], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/admins')['admins'], ['id', 'username', 'email', 'role', 'status', 'last_login', 'created_at'])),
            new Command('admin:create', 'Create a back-office account', [], $admin, function (Input $in, Kernel $k) {
                $fields = $in->apply(['role' => 'manager', 'status' => 'active'], ['username' => 'username', 'email' => 'email', 'role' => 'role', 'status' => 'status', 'password' => 'password']);
                return $k->submit('/admin/admins', $fields)->report(['id' => $k->lastId('admin_users')]);
            }),
            new Command('admin:update', 'Change a back-office account, e.g. a forgotten password', ['admin'], $admin, function (Input $in, Kernel $k) {
                $account = self::admin($k, $in->arg('admin'));
                return $k->submit('/admin/admins', $in->apply(['id' => $account['id'], 'username' => $account['username'], 'email' => $account['email'], 'role' => $account['role'], 'status' => $account['status']], ['username' => 'username', 'email' => 'email', 'role' => 'role', 'status' => 'status', 'password' => 'password']))->report();
            }, help: '<admin> is an id, user name or email address.'),
            new Command('admin:delete', 'Delete a back-office account', ['admin'], [], fn (Input $in, Kernel $k) => $k->submit('/admin/admins', ['delete_id' => self::admin($k, $in->arg('admin'))['id']])->report(), 'Delete this account'),
        ];
    }

    public static function customer(Kernel $k, string $value): array
    {
        return $k->find('customers', $value, ['email', 'customer_number']);
    }

    private static function admin(Kernel $k, string $value): array
    {
        return $k->find('admin_users', $value, ['username', 'email']);
    }
}
