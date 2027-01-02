<?php
/**
 * For web.php, catalog.php and accessibility.php: a throwaway shop with demo
 * data behind a web server, a Mailpit, stand-ins for PayPal and Stripe, and a
 * browser to use them. Sets $base (the shop's address), $pdo, $tmp and $shop.
 */
require __DIR__ . '/shop.php';

$mailpit = trim((string)shell_exec('command -v mailpit'));
if ($mailpit === '') {
    fwrite(STDERR, "mailpit was not found in the PATH.\n");
    exit(2);
}

// ---------------------------------------------------------------- servers
/**
 * Finds a port on this computer that nobody uses, so that several test runs don't get in each
 * other's way. It is below the range that the system hands out for connections (from 32768 on),
 * because those come and go all the time, and random, because other runs look for one as well.
 *
 * @return int
 */
function freePort(): int
{
    do {
        $port = random_int(20000, 32000);
        $socket = @stream_socket_server("tcp://127.0.0.1:$port");
    } while (!$socket);
    fclose($socket);
    return $port;
}

/**
 * Starts a program in the background and waits until its port answers, 10 seconds at most.
 *
 * @param string[]              $command The program and its arguments
 * @param int                   $port    Port to wait for
 * @param array<string, string> $env     Additional environment variables
 * @return void
 */
function serve(array $command, int $port, array $env = []): void
{
    global $servers, $tmp;
    $servers[] = proc_open($command, [['file', '/dev/null', 'r'], ['file', "$tmp/server.log", 'a'], ['file', "$tmp/server.log", 'a']], $pipes, $tmp, $env + getenv());
    for ($i = 0; $i < 100; $i++) {
        if ($connection = @fsockopen('127.0.0.1', $port)) {
            fclose($connection);
            return;
        }
        usleep(50000);
    }
    exit("No server on port $port: " . file_get_contents("$tmp/server.log"));
}

[$shopPort, $payPort, $smtpPort, $mailPort] = [freePort(), freePort(), freePort(), freePort()];
$sendmail = "$mailpit sendmail -S 127.0.0.1:$smtpPort";
serve([$mailpit, '--listen', "127.0.0.1:$mailPort", '--smtp', "127.0.0.1:$smtpPort", '--database', "$tmp/mailpit.db", '--disable-version-check', '--smtp-auth-accept-any', '--smtp-auth-allow-insecure'], $mailPort);

// PayPal and Stripe: payments are kept in a file the test can change
file_put_contents("$tmp/pay.php", <<<'PHP'
<?php
$file = __DIR__ . '/payments.json';
$all = json_decode((string)@file_get_contents($file), true) ?: [];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$paypal = fn ($p) => ['id' => $p['id'], 'status' => $p['status'], 'links' => [['rel' => 'approve', 'href' => 'http://pay.example/' . $p['id']]],
    'purchase_units' => [['amount' => ['value' => $p['asked'], 'currency_code' => $p['currency']]] + ($p['status'] === 'COMPLETED' ? ['payments' => ['captures' => [['id' => 'CAP' . $p['id'], 'status' => 'COMPLETED', 'amount' => ['value' => $p['paid'] ?? $p['asked'], 'currency_code' => $p['currency']]]]]] : [])]];
$stripe = fn ($p) => ['id' => $p['id'], 'url' => 'http://pay.example/' . $p['id'], 'status' => $p['status'], 'payment_status' => $p['status'] === 'complete' && !isset($p['intent']) ? 'paid' : 'unpaid', 'amount_total' => $p['paid'] ?? $p['asked'], 'currency' => $p['currency'], 'payment_intent' => isset($p['intent']) ? ['id' => 'pi_' . $p['id'], 'status' => $p['intent']] : ($p['status'] === 'complete' ? 'pi_' . $p['id'] : null)];
$answer = null;
if ($path === '/v1/oauth2/token') {
    $answer = ['access_token' => 'token'];
} elseif ($path === '/v2/checkout/orders' && $post) {
    $order = json_decode(file_get_contents('php://input'), true);
    $amount = $order['purchase_units'][0]['amount'];
    $p = ['id' => 'PP' . (count($all) + 1), 'status' => 'CREATED', 'asked' => $amount['value'], 'currency' => $amount['currency_code'], 'request' => $order];
    $answer = $paypal($all[$p['id']] = $p);
} elseif (preg_match('~^/v2/checkout/orders/(\w+)(/capture)?$~', $path, $m) && isset($all[$m[1]])) {
    if (isset($m[2])) {
        $all[$m[1]]['status'] = 'COMPLETED';
        $all[$m[1]]['captures'] = ($all[$m[1]]['captures'] ?? 0) + 1;
    }
    $answer = $paypal($all[$m[1]]);
} elseif ($path === '/v1/checkout/sessions' && $post) {
    $sum = array_sum(array_map(fn ($l) => $l['price_data']['unit_amount'] * $l['quantity'], $_POST['line_items']));
    $p = ['id' => 'cs_' . (count($all) + 1), 'status' => 'open', 'asked' => $sum, 'currency' => $_POST['line_items'][0]['price_data']['currency'], 'request' => $_POST];
    $answer = $stripe($all[$p['id']] = $p);
} elseif (preg_match('~^/v1/checkout/sessions/(\w+)$~', $path, $m) && isset($all[$m[1]])) {
    $answer = $stripe($all[$m[1]]);
} elseif (preg_match('~^/v1/checkout/sessions/(\w+)/expire$~', $path, $m) && ($all[$m[1]]['status'] ?? '') === 'open') {
    $all[$m[1]]['status'] = 'expired';
    $answer = $stripe($all[$m[1]]);
} elseif ($path === '/v1/refunds' || preg_match('~^/v2/payments/captures/CAP(\w+)/refund$~', $path, $m)) {
    $amount = $path === '/v1/refunds' ? $_POST['amount'] / 100 : json_decode(file_get_contents('php://input'), true)['amount']['value'];
    $id = $m[1] ?? substr($_POST['payment_intent'], 3);
    $key = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? $_SERVER['HTTP_PAYPAL_REQUEST_ID'];
    $mode = $all[$id]['refund_mode'] ?? '';
    if ($mode !== 'refuse') {
        $all[$id]['refunds'][$key] = (float)$amount;
        $answer = ['id' => 'R' . count($all[$id]['refunds']), 'status' => isset($m[1]) ? 'COMPLETED' : 'succeeded'];
    }
    if ($mode === 'lost') {
        file_put_contents($file, json_encode($all));
        http_response_code(500);
        exit('{}');
    }
}
file_put_contents($file, json_encode($all));
http_response_code($answer ? 200 : 404);
echo json_encode($answer ?? ['message' => 'unknown']);
PHP);
serve([PHP_BINARY, '-S', "127.0.0.1:$payPort", "$tmp/pay.php"], $payPort);
putenv("SHOPREX_PAYPAL_API_BASE=http://127.0.0.1:$payPort");
putenv("SHOPREX_STRIPE_API_BASE=http://127.0.0.1:$payPort");

file_put_contents("$tmp/router.php", <<<'PHP'
<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$root = $_SERVER['DOCUMENT_ROOT'];
if (preg_match('~^/(assets|uploads)/~', $path) && is_file($root . $path)) {
    return false;
}
if ($path === '/install.php') {
    chdir($root);
    require "$root/install.php";
    return;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
chdir($root);
require "$root/index.php";
PHP);

$base = "http://127.0.0.1:$shopPort";
$result = run(['install', '--db-host=' . $db['host'], '--db-port=' . $db['port'], '--db-name=' . $db['name'], '--db-user=' . $db['user'], "--url=$base", '--admin-user=boss', '--admin-email=boss@example.com', '--demo'], env: ['SHOPREX_INSTALL_DB_PASS' => $db['pass'], 'SHOPREX_INSTALL_ADMIN_PASS' => 'first-password']);
check('install', $result[0] === 0, $result);
if ($result[0] !== 0) {
    exit(1);
}
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
$shopServer = fn (int $port, string $mailer) => serve([PHP_BINARY, '-d', "sendmail_path=$mailer", '-d', "error_log=$tmp/php.log", '-d', 'log_errors=1', '-S', "127.0.0.1:$port", '-t', $shop, "$tmp/router.php"], $port);
$shopServer($shopPort, $sendmail);

// ---------------------------------------------------------------- helpers
/** One browser: keeps its cookies and the page it saw last. */
final class Browser
{
    /** @var int */
    public int $status = 0;
    /** @var string */
    public string $body = '';
    /** @var string */
    public string $headers = '';
    /** @var CurlHandle */
    private CurlHandle $curl;

    /**
     * Prepares a visitor with a memory for cookies of their own, like a fresh browser. Two of them
     * can be two different customers.
     *
     * @param string $base    Address of the shop
     * @param string $address IP address to come from
     */
    public function __construct(private string $base, private string $address = '')
    {
        $this->curl = curl_init();
        curl_setopt($this->curl, CURLOPT_COOKIEFILE, '');
    }

    /**
     * Opens a page. Returns itself, so that calls can be chained: $b->get('/cart')->has('Total').
     *
     * @param string            $path    Path of the page, e.g. "/cart"
     * @param array<int, mixed> $options Options for cURL
     * @return self
     */
    public function get(string $path, array $options = []): self
    {
        return $this->request($path, $options + [CURLOPT_NOBODY => false, CURLOPT_HTTPGET => true, CURLOPT_CUSTOMREQUEST => 'GET']);
    }

    /**
     * Sends the token of the page seen last, unless $data brings its own.
     *
     * @param string               $path    Path of the page, e.g. "/cart"
     * @param array<string, mixed> $data    Form fields with their values
     * @param array<int, mixed>    $options Options for cURL
     * @return self
     */
    public function post(string $path, array $data = [], array $options = []): self
    {
        $data += ['csrf_token' => $this->token()];
        $file = (bool)array_filter($data, fn ($v) => $v instanceof CURLFile);
        return $this->request($path, [CURLOPT_NOBODY => false, CURLOPT_POST => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => $file ? $data : http_build_query($data)] + $options);
    }

    /**
     * Posts a body as it is, without a form token.
     *
     * @param string $path Path of the page, e.g. "/cart"
     * @param string $body Content to send
     * @return self
     */
    public function send(string $path, string $body): self
    {
        return $this->request($path, [CURLOPT_NOBODY => false, CURLOPT_POST => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => $body]);
    }

    /**
     * Follows redirects inside the shop.
     *
     * @return self
     */
    public function follow(): self
    {
        for ($i = 0; $i < 5 && ($to = $this->location()) !== ''; $i++) {
            $this->get(str_starts_with($to, $this->base) ? substr($to, strlen($this->base)) : $to);
        }
        return $this;
    }

    /**
     * Where the last answer redirects to, or "".
     *
     * @return string
     */
    public function location(): string
    {
        return preg_match('/^Location: *(\S+)/mi', $this->headers, $m) ? $m[1] : '';
    }

    /**
     * The CSRF token of the last page, which every form has to send back.
     *
     * @return string
     */
    public function token(): string
    {
        return preg_match('/name="csrf_token" value="([^"]+)"/', $this->body, $m) ? $m[1] : '';
    }

    /**
     * Does the last page contain this text?
     *
     * @param string $text The text to look for
     * @return bool
     */
    public function has(string $text): bool
    {
        return str_contains($this->body, $text);
    }

    /**
     * The session cookie, to send more requests as the same person.
     *
     * @return string
     */
    public function session(): string
    {
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $cookie) {
            $parts = explode("\t", $cookie);
            if (str_starts_with($parts[5], 'shoprex_')) {
                return $parts[5] . '=' . $parts[6];
            }
        }
        return '';
    }

    /**
     * Like post(), but only prepared, to send several at the same moment.
     *
     * @param string               $path Path of the page, e.g. "/cart"
     * @param array<string, mixed> $data Form fields with their values
     * @return CurlHandle
     */
    public function prepare(string $path, array $data): CurlHandle
    {
        $this->options($path, [CURLOPT_NOBODY => false, CURLOPT_POST => true, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => http_build_query($data + ['csrf_token' => $this->token()])]);
        return $this->curl;
    }

    /**
     * Sets what all requests have in common.
     *
     * @param string            $path    Path of the page, e.g. "/cart"
     * @param array<int, mixed> $options Options for cURL
     * @return void
     */
    private function options(string $path, array $options): void
    {
        curl_setopt_array($this->curl, $options + [CURLOPT_URL => $this->base . $path, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => [], CURLOPT_REFERER => '']);
    }

    /**
     * Sends a request and keeps status, headers and content for the checks.
     *
     * @param string            $path    Path of the page, e.g. "/cart"
     * @param array<int, mixed> $options Options for cURL
     * @return self
     */
    private function request(string $path, array $options): self
    {
        $this->options($path, $options);
        $answer = (string)curl_exec($this->curl);
        $size = curl_getinfo($this->curl, CURLINFO_HEADER_SIZE);
        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->headers = str_replace("\r", '', substr($answer, 0, $size));
        $this->body = substr($answer, $size);
        return $this;
    }
}

/**
 * A new visitor with cookies of their own.
 *
 * @return Browser
 */
function browser(): Browser
{
    return new Browser($GLOBALS['base']);
}

/**
 * Asks Mailpit, the program that catches all emails during the test.
 *
 * @param string $path   Path of Mailpit's interface, e.g. "messages"
 * @param string $method "GET" or "DELETE"
 * @return array<string, mixed>|null
 */
function mailApi(string $path, string $method = 'GET'): ?array
{
    $answer = file_get_contents("http://127.0.0.1:{$GLOBALS['mailPort']}/api/v1/$path", false, stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true]]));
    return json_decode((string)$answer, true);
}

/**
 * Emails that arrived in Mailpit since the last call, oldest first; each is checked for what every
 * email must have.
 *
 * @return array<int, array<string, mixed>>
 */
function mails(): array
{
    // "static" keeps the value between calls: the emails that were looked at before.
    static $seen = [];
    $mails = [];
    foreach (array_reverse(mailApi('messages?limit=500')['messages'] ?? []) as $summary) {
        if (isset($seen[$summary['ID']])) {
            continue;
        }
        $seen[$summary['ID']] = true;
        $mail = mailApi('message/' . $summary['ID']);
        $mail['HeaderList'] = mailApi('message/' . $summary['ID'] . '/headers');
        $mails[] = $mail;
        // Set this variable to a folder to keep all emails for looking at them.
        if ($folder = getenv('SHOPREX_TEST_MAILS')) {
            $name = sprintf('%s/%03d-%s', $folder, count($seen), preg_replace('/[^a-z]+/', '-', strtolower($mail['To'][0]['Address'])));
            file_put_contents("$name.html", $mail['HTML']);
            file_put_contents("$name.txt", $mail['Subject'] . "\n\n" . $mail['Text']);
            foreach ($mail['Attachments'] as $part) {
                copy("http://127.0.0.1:{$GLOBALS['mailPort']}/api/v1/message/{$mail['ID']}/part/{$part['PartID']}", "$name.pdf");
            }
        }
        // What every email must fulfil, whatever it is about
        $what = 'email "' . $mail['Subject'] . '": ';
        $all = $mail['Subject'] . $mail['HTML'] . $mail['Text'];
        check($what . 'has a text and an HTML version', trim($mail['Text']) !== '' && str_contains($mail['HTML'], '<html'));
        // What a customer typed stays as it is, even if it looks like one
        check($what . 'no placeholder left', !preg_match('/\{\{(?!email\}\}|shop_name\}\})/', $all));
        check($what . 'valid characters', mb_check_encoding($all, 'UTF-8') && !preg_match('/Ã.|�/u', $all));
        check($what . 'no tags or entities in the text version', !preg_match('~</?(p|a|h2|td|div|strong|br)\b|&(amp|lt|quot|#0?39|euro|nbsp);~', $mail['Text']), $mail['Text']);
        check($what . 'no entities in the subject', !preg_match('/&(amp|lt|gt|quot|#0?39);/', $mail['Subject']));
        // shops.php has several: address of the shop => its name and email address
        $senders = $GLOBALS['senders'] ?? ['' => ['Müller & Söhne, "Laden"', 'laden@example.com']];
        $from = [$mail['From']['Name'], $mail['From']['Address']];
        $home = (string)array_search($from, $senders, true);
        check($what . 'sender', in_array($from, $senders, true), $from);
        check($what . 'date and message id', isset($mail['HeaderList']['Date'], $mail['HeaderList']['Message-Id']));
        preg_match_all('/href="([^"]*)"/', $mail['HTML'], $links);
        same($what . 'links lead to the shop', [], array_values(array_filter($links[1], fn ($l) => !preg_match($home !== '' ? '~^' . preg_quote($home) . '/(?!outlet)|^' . preg_quote(array_key_first($senders)) . '/admin/~' : '~^http://127\.0\.0\.1:\d+/~', $l) && !str_starts_with($l, 'https://www.dhl.de/'))));
    }
    return $mails;
}

/**
 * The only email that arrived; checks recipient and subject.
 *
 * @param string $address Address the email went to
 * @param string $subject Words its subject contains
 * @param array<int, array<string, mixed>>|null $mails Emails to search, null for those that arrived meanwhile
 * @return array<string, mixed>
 */
function mailTo(string $address, string $subject, ?array $mails = null): array
{
    $mails ??= mails();
    $found = array_values(array_filter($mails, fn ($m) => $m['To'][0]['Address'] === $address));
    same("one email to $address: $subject", 1, count($found));
    $mail = $found[0] ?? ['Subject' => '', 'HTML' => '', 'Text' => '', 'Attachments' => [], 'ReplyTo' => []];
    check("subject for $address", str_contains($mail['Subject'], $subject), $mail['Subject']);
    return $mail;
}

/**
 * Reads or changes a payment at the stand-in for PayPal and Stripe.
 *
 * @param string               $id     The provider's id of the payment
 * @param array<string, mixed> $change Values to change, none just to read it
 * @return array<string, mixed>
 */
function payment(string $id, array $change = []): array
{
    global $tmp;
    $all = json_decode((string)file_get_contents("$tmp/payments.json"), true);
    if ($change) {
        $all[$id] = array_merge($all[$id], $change);
        file_put_contents("$tmp/payments.json", json_encode($all));
    }
    return $all[$id] ?? [];
}

/**
 * The newest order.
 *
 * @return array<string, mixed>
 */
function lastOrder(): array
{
    return row('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
}

/**
 * The present stock of a product.
 *
 * @param int $product Id of the product
 * @return int
 */
function stock(int $product): int
{
    return (int)row("SELECT stock_quantity s FROM products WHERE id = $product")['s'];
}

/**
 * Opens a page and returns what the browser would send with the form that has this field, hidden ones included.
 *
 * @param Browser $browser The browser to use
 * @param string  $path    Path of the page
 * @param string  $field   Name of a field of the form
 * @return array<string, string>
 */
function form(Browser $browser, string $path, string $field): array
{
    // Look for the form that contains the field and go through all its fields.
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="utf-8">' . $browser->get($path)->body);
    $data = [];
    foreach ((new DOMXPath($document))->query("(//form[.//*[@name='$field']])[1]//*[@name]") as $element) {
        // A browser leaves out files, buttons and boxes that are not ticked.
        $type = $element->getAttribute('type');
        if (in_array($type, ['file', 'submit'], true) || $element->tagName === 'button' || (in_array($type, ['checkbox', 'radio'], true) && !$element->hasAttribute('checked'))) {
            continue;
        }
        // A text area has its value inside, a choice has it in the selected (or else the first)
        // entry.
        $value = $element->tagName === 'textarea' ? $element->textContent : $element->getAttribute('value');
        if ($element->tagName === 'select') {
            $value = null;
            foreach ($element->getElementsByTagName('option') as $option) {
                if ($value === null || $option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                }
            }
        }
        // "x[]" becomes "x[0]", "x[1]" ..., because an array can't contain the same name twice.
        $name = $element->getAttribute('name');
        if (str_ends_with($name, '[]')) {
            $name = substr($name, 0, -2) . '[' . count(array_filter(array_keys($data), fn ($key) => str_starts_with($key, substr($name, 0, -1)))) . ']';
        }
        $data[$name] = (string)$value;
    }
    return $data;
}
