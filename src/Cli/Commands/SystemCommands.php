<?php

namespace ShopRex\Cli\Commands;

use ShopRex\Cli\CliError;
use ShopRex\Cli\Command;
use ShopRex\Cli\Input;
use ShopRex\Cli\Kernel;
use ShopRex\Services\AuditLogService;
use ShopRex\Services\GdprService;
use ShopRex\Services\Installer;
use ShopRex\Services\MailQueue;
use ShopRex\Services\PaymentReminderService;

/** Installation, health check, dashboard, audit log, scheduled jobs and direct access to every route. */
final class SystemCommands
{
    /**
     * The commands for installing, updating and checking the shop, for its regular tasks, and
     * "route:call" for every page without a command of its own.
     *
     * Each entry names the command, its arguments and its options, followed by a function that does
     * the work. Nothing is carried out here: the list is only read by Application.
     *
     * @return Command[]
     */
    public static function all(): array
    {
        return [
            // These work without an installed shop ("standalone").
            new Command('version', 'Print the version', [], [], fn () => ['shopRex' => SHOPREX_VERSION, 'PHP' => PHP_VERSION], standalone: true),
            new Command('install', 'Set up a new shop: database, configuration, first administrator', [], [
                'db-name=' => 'Database, created if it does not exist', 'db-user=' => 'Database user', 'db-pass=' => 'Database password; "-" reads it from standard input',
                'db-host=' => 'Database server (default: 127.0.0.1)', 'db-port=' => 'Port (default: 3306)',
                'url=' => 'Address of the shop, e.g. https://shop.example.com', 'demo' => 'Import sample products',
                'language=' => 'Default language of the shop: ' . implode(', ', self::languages()) . ' (default: en)',
                'keep-data' => 'Reinstall: use the shop already in this database, unchanged (without --demo, --language and --admin-*)',
                'admin-user=' => 'User name of the administrator', 'admin-email=' => 'Their email address', 'admin-pass=' => 'Their password (at least 8 characters)',
            ], self::install(...), standalone: true, help: "Afterwards the web server must be able to read config/installed.php and to write to uploads/.\nThe environment variables SHOPREX_INSTALL_DB_PASS and SHOPREX_INSTALL_ADMIN_PASS can be used\ninstead of --db-pass and --admin-pass, so no password shows up in the process list."),
            new Command('doctor', 'Check requirements, folders and database', [], [], self::doctor(...), standalone: true),
            // The database and its updates
            new Command('db:status', 'Version of the database and waiting updates', [], [], function (Input $in, Kernel $k) {
                $migrator = $k->container()->make(\ShopRex\Services\Migrator::class);
                return ['files' => SHOPREX_VERSION, 'database' => $migrator->current(), 'waiting' => $migrator->pending()];
            }, standalone: true),
            new Command('db:update', 'Update the database after new program files were copied (back it up first)', [], [], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/update');
                if (!$data['supported']) {
                    throw new CliError(__('admin.update.too_old'));
                }
                return $data['pending'] ? $k->submit('/admin/update')->messages() : ['messages' => [__('admin.update.current', ['version' => $data['current']])]];
            }, standalone: true),
            // An overview, and the log of what the staff has done
            new Command('dashboard', 'Key figures, low stock and recent orders', [], [], function (Input $in, Kernel $k) {
                $data = array_diff_key($k->get('/admin'), ['pageTitle' => 1, 'isSuperAdmin' => 1]);
                $data['recentOrders'] = CatalogCommands::pick($data['recentOrders'], ['id', 'order_number', 'created_at', 'customer_email', 'total', 'payment_status', 'status']);
                return $data;
            }),
            new Command('audit:list', 'Who changed what (back office and command line)', [], ['admin=' => 'Only this user name', 'section=' => 'Only this area, e.g. orders', 'result=' => 'ok, failed or denied', 'from=' => 'From this day (YYYY-MM-DD)', 'to=' => 'Until this day', 'page=' => 'Page (default: 1)'], function (Input $in, Kernel $k) {
                $data = $k->get('/admin/audit-log', array_map(strval(...), ['admin' => $in->get('admin', ''), 'section' => $in->get('section', ''), 'result' => $in->get('result', ''), 'from' => $in->get('from', ''), 'to' => $in->get('to', ''), 'page' => $in->get('page', 1)]));
                return CatalogCommands::pick($data['entries'], ['id', 'created_at', 'username', 'role', 'section', 'action', 'record_id', 'subject', 'result']);
            }),
            // What went wrong, to send to whoever repairs the shop
            new Command('error:list', 'Errors of the last days, without personal data', [], [], fn (Input $in, Kernel $k) => CatalogCommands::pick($k->get('/admin/error-log')['groups'], ['last', 'count', 'message', 'place'])),
            new Command('error:report', 'The error report as a text file, to be sent to whoever repairs the shop', [], ['output=' => 'File name (default: print it)'], fn (Input $in, Kernel $k) => self::save($k->request('GET', '/admin/error-log/download')->orFail()->response->body(), (string)$in->get('output', '-'))),
            new Command('error:clear', 'Empty the error log', [], [], fn (Input $in, Kernel $k) => $k->submit('/admin/error-log')->report(), 'Empty the error log'),
            // For a daily job (cron) on the server
            new Command('cron:gdpr', 'Warn and delete inactive customers, delete old entries of the logs and unconfirmed newsletter addresses (daily job)', [], [], fn (Input $in, Kernel $k) => $k->container()->make(GdprService::class)->runInactivityCleanup() + ['log_entries_deleted' => $k->container()->make(AuditLogService::class)->purge(), 'errors_deleted_from_log' => \ShopRex\Support\ErrorLog::purge(), 'emails_deleted_from_log' => \ShopRex\Services\Mailer::purgeLog(), 'newsletter_addresses_deleted' => $k->container()->make(\ShopRex\Services\Newsletter::class)->deleteUnconfirmed()]),
            new Command('cron:reminders', 'Send due payment reminders, if enabled (daily job)', [], [], fn (Input $in, Kernel $k) => $k->container()->make(PaymentReminderService::class)->runAutomaticReminders()),
            new Command('cron:mails', 'Send the next emails that are waiting, e.g. about new terms (every few minutes)', [], ['limit=' => 'How many at most (default: ' . MailQueue::PORTION . ')'], fn (Input $in, Kernel $k) => $k->container()->make(MailQueue::class)->run(max(1, (int)Input::number((string)$in->get('limit', (string)MailQueue::PORTION), '--limit', true)))),
            // Any page of the shop, also those without a command of their own
            new Command('route:list', 'List every page and form of the shop', [], [], self::routes(...)),
            new Command('route:call', 'Open any page or submit any form directly', ['method', 'path'], ['data=*' => 'Form field or query parameter: "name=value", "ids[]=3"', 'file=*' => 'File for an upload field: "image=photo.jpg"', 'customer=' => 'As this customer (id or email)', 'output=' => 'Save the response (e.g. a PDF) to this file'], self::call(...), help: "For everything that has no command of its own. Prints the data behind the page.\nExample: bin/shoprex route:call GET /search --data q=shirt"),
        ];
    }

    /**
     * Writes a document the user asked for; "-" is standard output.
     *
     * @param string $content The whole content
     * @param string $file    Where to save it; "-" prints it
     * @return array{messages: string[], file: string, bytes: int}|null
     * @throws CliError
     */
    public static function save(string $content, string $file): ?array
    {
        if ($file === '-' || $file === '') {
            fwrite(STDOUT, $content);
            return null;
        }
        if (@file_put_contents($file, $content) === false) {
            throw new CliError("Cannot write to $file");
        }
        return ['messages' => ["Saved: $file"], 'file' => $file, 'bytes' => strlen($content)];
    }

    /**
     * The codes of all languages the shop comes with. Each has a file in lang/. Used before there
     * is a database that could be asked.
     *
     * @return string[]
     */
    private static function languages(): array
    {
        return array_map(fn ($file) => basename($file, '.php'), glob(dirname(__DIR__, 3) . '/lang/*.php') ?: ['en']);
    }

    /**
     * Installs the shop without a browser. Does the same as install.php.
     *
     * @param Input $in Arguments and options of the command
     * @return array{messages: string[], shop: string, back_office: string}
     * @throws CliError
     */
    private static function install(Input $in): array
    {
        // Never overwrite a shop that is already there.
        if (IS_INSTALLED) {
            throw new CliError('shopRex is already installed (config/installed.php exists).');
        }
        // Is everything there that the shop needs (PHP version, extensions, folders)?
        foreach (Installer::requirements() as $requirement) {
            if (!$requirement['ok'] && empty($requirement['optional'])) {
                throw new CliError($requirement['label'] . ': ' . $requirement['detail']);
            }
        }
        // --keep-data uses the tables of an earlier installation, so nothing that changes them
        // makes sense together with it.
        $keep = (bool)$in->get('keep-data');
        if ($keep && $in->anyOf('demo', 'language', 'admin-user', 'admin-email', 'admin-pass')) {
            throw CliError::usage('--keep-data changes nothing in the database; leave out --demo, --language and --admin-*.');
        }
        // Passwords may also come from an environment variable, so that they don't appear in the
        // list of typed commands.
        $adminPass = (string)$in->get('admin-pass', getenv('SHOPREX_INSTALL_ADMIN_PASS') ?: '');
        // Checked first, so a typo here doesn't leave a half-finished installation behind
        if (!$keep && (trim($in->need('admin-user')) === '' || !filter_var($in->need('admin-email'), FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 8)) {
            throw CliError::usage('--admin-user, a valid --admin-email and --admin-pass with at least 8 characters are required.');
        }
        $language = (string)$in->get('language', 'en');
        if (!in_array($language, self::languages(), true)) {
            throw CliError::usage('--language must be one of: ' . implode(', ', self::languages()));
        }
        [$host, $port] = [(string)$in->get('db-host', '127.0.0.1'), (string)$in->get('db-port', '3306')];
        [$name, $user, $pass] = [$in->need('db-name'), $in->need('db-user'), (string)$in->get('db-pass', getenv('SHOPREX_INSTALL_DB_PASS') ?: '')];
        // A function and not a connection, because the database is only ready once setUpDatabase()
        // has worked.
        $connect = fn () => new \PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        // "?:" goes on only if there were no errors: first the database, then the first
        // administrator.
        $errors = Installer::setUpDatabase($host, $port, $name, $user, $pass, rtrim($in->need('url'), '/'), (bool)$in->get('demo'), $keep, $language)
            ?: ($keep ? [] : Installer::createFirstAdmin($connect(), trim($in->need('admin-user')), $in->need('admin-email'), $adminPass));
        if ($errors) {
            throw new CliError(implode("\n", $errors) . (Installer::$foundShop ? "\nTo reinstall and keep the data: --keep-data" : ''));
        }
        return ['messages' => [$keep ? 'shopRex is installed and uses the existing data. Copy the old uploads/ folder too if it is missing.' : 'shopRex is installed.'], 'shop' => rtrim($in->need('url'), '/') . '/', 'back_office' => rtrim($in->need('url'), '/') . '/admin'];
    }

    /**
     * Checks what a working shop needs and lists the result of each check.
     *
     * @param Input       $in Arguments and options of the command
     * @param Kernel|null $k  Runs requests against the shop, see Cli\Kernel
     * @return array<int, array{check: string, result: string, detail: string}>
     * @throws CliError
     */
    private static function doctor(Input $in, ?Kernel $k): array
    {
        // $add notes the result of one check and counts the problems.
        $checks = [];
        $problems = 0;
        $add = function (string $check, bool $ok, string $detail) use (&$checks, &$problems): void {
            $checks[] = ['check' => $check, 'result' => $ok ? 'ok' : 'PROBLEM', 'detail' => $detail];
            $problems += $ok ? 0 : 1;
        };
        foreach (Installer::requirements() as $requirement) {
            // Only the installer has to write to config/
            if (!$k || !str_starts_with($requirement['label'], 'config/')) {
                $add($requirement['label'], (bool)$requirement['ok'], $requirement['detail']);
            }
        }
        $add('Installed', $k !== null, $k ? implode(', ', array_column(\ShopRex\Core\Shop::all(), 'url')) : 'run bin/shoprex install');
        // The remaining checks need a database.
        if ($k) {
            foreach (['invoices', 'legal_documents', 'rma', 'downloads', 'incoming', 'logs'] as $folder) {
                $path = dirname(SHOPREX_INSTALLED_FILE, 2) . '/storage/' . $folder;
                $add("storage/$folder/ folder is writable", is_writable($path), $path);
            }
            $migrator = $k->container()->make(\ShopRex\Services\Migrator::class);
            $add('Database version', $migrator->ready(), $migrator->ready() ? $migrator->current() : ($migrator->supported() ? 'run bin/shoprex db:update' : __('admin.update.too_old')));
            $tables = array_merge(...array_map('array_values', $k->rows('SHOW TABLES')));
            // Compare the tables that exist with those in the file for new shops.
            preg_match_all('/^CREATE TABLE (\w+)/m', (string)file_get_contents(dirname(SHOPREX_INSTALLED_FILE, 2) . '/sql/schema.sql'), $expected);
            $missing = array_diff($expected[1], $tables);
            $add('Database tables', !$missing, $missing ? 'Missing: ' . implode(', ', $missing) : count($expected[1]) . ' found');
            $add('An active administrator exists', (bool)$k->rows("SELECT id FROM admin_users WHERE role = 'super_admin' AND status = 'active' LIMIT 1"), 'see bin/shoprex admin:list');
            $gone = $missing ? [] : $k->container()->make(\ShopRex\Services\Downloads::class)->missing();
            $add('Files of digital products', !$gone, $gone ? 'Missing in storage/downloads/: ' . implode(', ', $gone) : 'all there');
            $failed = $k->rows("SELECT COUNT(*) AS n FROM email_log WHERE status = 'failed' AND created_at > NOW() - INTERVAL 7 DAY")[0]['n'];
            $add('Emails of the last 7 days', !$failed, $failed ? "$failed failed - see bin/shoprex email:log --failed" : 'no errors');
        }
        if ($problems) {
            // Shown in full, but with an exit code scripts can check
            (new \ShopRex\Cli\Output((bool)$in->get('json')))->print($checks);
            throw new CliError("$problems problem(s) found.");
        }
        return $checks;
    }

    /**
     * Lists all addresses the shop knows, by loading both route files into a router of its own.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return array<int, array{method: string, path: string, capability: string|null}>
     */
    private static function routes(Input $in, Kernel $k): array
    {
        $rows = [];
        foreach (['web', 'admin'] as $file) {
            $router = new \ShopRex\Core\Router($k->container());
            (require __DIR__ . "/../../routes/$file.php")($router, $k->container());
            foreach ($router->routes() as $route) {
                $rows[] = ['method' => implode('|', $route->methods), 'path' => $route->pattern, 'capability' => (string)$route->capability];
            }
        }
        return $rows;
    }

    /**
     * Opens any page or submits any form, and returns the data its view would have got.
     *
     * @param Input  $in Arguments and options of the command
     * @param Kernel $k  Runs requests against the shop, see Cli\Kernel
     * @return mixed
     */
    private static function call(Input $in, Kernel $k): mixed
    {
        $method = strtoupper((string)$in->arg('method'));
        if (!in_array($method, ['GET', 'POST'], true)) {
            throw CliError::usage('<method> must be GET or POST.');
        }
        // "a[b]=c" has to become nested lists, as in a real form. PHP does that itself if it gets
        // the text of an address.
        $fields = [];
        parse_str(implode('&', array_map(function ($pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            return rawurlencode($name) . '=' . rawurlencode($value);
        }, $in->get('data', []))), $fields);
        // Files to upload, written as "field=path"
        $files = [];
        foreach ($in->get('file', []) as $pair) {
            [$name, $path] = array_pad(explode('=', $pair, 2), 2, '');
            $files[$name] = Kernel::file($path);
        }
        // Some pages only exist for a customer who is signed in.
        if ($in->has('customer')) {
            $k->actAsCustomer((int)CustomerCommands::customer($k, $in->get('customer'))['id']);
        }
        // Send it, and then decide what came back: a file, a form's messages, JSON or a page.
        $result = $k->request($method, (string)$in->arg('path'), $fields, $files)->orFail();
        $body = $result->response->body();
        if ($in->has('output')) {
            return self::save($body, $in->get('output'));
        }
        if ($method === 'POST' || $result->response->header('Location') !== null) {
            return $result->report(array_filter(['location' => $result->response->header('Location')]));
        }
        if ($body !== '' && str_contains((string)$result->response->header('Content-Type'), 'json')) {
            return json_decode($body, true);
        }
        if ($body !== '') {
            throw CliError::usage('This is a file - pass --output=<file>.');
        }
        return $result->data;
    }
}
