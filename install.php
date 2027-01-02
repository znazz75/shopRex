<?php
/**
 * shopRex installer.
 *
 * First-run setup wizard: checks server requirements, collects database
 * connection details (creating the database + importing the schema),
 * then creates the first Super Admin account. Once an admin account
 * exists, this script permanently refuses to run again - re-installing
 * over a live shop would wipe/duplicate data.
 *
 * Important constraint for anyone editing this file: it deliberately runs
 * OUTSIDE the normal src/ application stack (Core\Router/App/Container,
 * the ShopRex\ autoloader, etc.) because its whole job - creating
 * config/installed.php and the database those depend on - has to work
 * *before* any of that machinery has anything to connect to. That's why
 * this file has its own small copies of e()/redirect()/the CSRF helpers
 * (elsewhere those live on Core\Csrf and the view-helpers.php shim). The one
 * class it does use, Services\Installer, is written to work before
 * installation too and is shared with `bin/shoprex install` and
 * Admin -> Settings. This is also why this single file mixes PHP
 * request-handling logic with its own inline HTML template at the bottom
 * rather than using Core\Renderer/a Views file (again: those depend on the
 * app already being installed).
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/Core/Shop.php'; // checks the address
require_once __DIR__ . '/src/Services/Installer.php';
startSession('install');
require_once __DIR__ . '/src/Services/DefaultLanguage.php'; // the installer uses it
require_once __DIR__ . '/src/error-list.php';

use ShopRex\Services\Installer;

/**
 * HTML-escapes $value for safe output in this file's inline template (prevents XSS from any value
 * that ultimately came from user input) - null-safe, so `e($maybeNullValue)` never warns.
 *
 * @param string|null $value Text that may contain anything
 * @return string
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * A text of this wizard in the visitor's language: `code` and **bold** become HTML, everything else is escaped.
 *
 * @param string $key Key of the text, e.g. "title"
 * @return string
 */
function text(string $key): string
{
    return preg_replace(['/`(.+?)`/', '/\*\*(.+?)\*\*/'], ['<code>$1</code>', '<strong>$1</strong>'], e(Installer::text($key)));
}

/**
 * Used by this file only - every other page redirects via Core\Response::redirect().
 *
 * @param string $path Address to go to
 * @return void
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

// ---------------------------------------------------------------
// CSRF protection - this file only (every other page's CSRF handling goes
// through Core\Csrf, a separate, unrelated implementation bound to the
// same $_SESSION['csrf_token'] key so a token from one still verifies
// against the other during the brief window this installer can still run).
// ---------------------------------------------------------------

/**
 * Returns the current session's CSRF token, generating and storing a fresh
 * cryptographically-random one the first time it's needed.
 *
 * @return string
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Renders the hidden form field this file's <form>s embed so their POST submission carries the
 * CSRF token back for verifyCsrf()/requireCsrf() to check.
 *
 * @return string
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * True if the current POST request's csrf_token field matches this session's expected token - this
 * file's guard against cross-site request forgery on its setup forms.
 *
 * @return bool
 */
function verifyCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    // Both sides must be a non-empty string before comparing - hash_equals('', '')
    // returns true, which would let a forged request with no token field pass
    // whenever the victim's session happens not to have generated one yet.
    // hash_equals() itself (rather than ===) is used for a timing-safe
    // comparison, so an attacker can't guess the token one byte at a time
    // by measuring how long the comparison takes to fail.
    return is_string($token) && $token !== '' && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

/**
 * Enforces verifyCsrf(), immediately halting the request with a 403 response if the check fails -
 * call this at the top of any POST handler below.
 *
 * @return void
 */
function requireCsrf(): void
{
    if (!verifyCsrf()) {
        http_response_code(403);
        die(e(Installer::text('csrf')));
    }
}


/**
 * True once config/installed.php exists AND at least one admin account
 * has been created - i.e. setup fully completed.
 *
 * @return bool
 */
function installationIsComplete(): bool
{
    // IS_INSTALLED (set in config/config.php) is true only once
    // config/installed.php exists - without that file there's no DB to
    // even check, so bail out immediately rather than trying to connect.
    if (!IS_INSTALLED) {
        return false;
    }
    try {
        // Only required here (not at the top of the file) because it's
        // only safe to include once config/installed.php - which it
        // depends on - is confirmed to exist via the IS_INSTALLED check above.
        require_once __DIR__ . '/src/Core/Database.php';
        $count = \ShopRex\Core\Database::getConnection()->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
        return (int)$count > 0;
    } catch (Throwable $e) {
        return false; // DB unreachable or table missing - treat as not installed
    }
}

// Language: chosen with ?lang= (kept in the session, where the shop itself
// looks for it too), else the first one the browser asks for that we have.
$languages = Installer::languages();
if (is_string($_GET['lang'] ?? null) && isset($languages[$_GET['lang']])) {
    $_SESSION['language'] = $_GET['lang'];
}
preg_match_all('/(?:^|,)\s*([a-z]{2})/i', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', $wanted);
$wanted = array_filter([$_SESSION['language'] ?? '', ...array_map('strtolower', $wanted[1]), 'en'], fn ($code) => isset($languages[$code]));
Installer::$language = reset($wanted) ?: 'en';

// $locked gates the whole rest of the page: once true, only the 'locked'
// (and 'done', see below) views are reachable - re-running the wizard
// against an already-set-up shop is refused everywhere.
$locked = installationIsComplete();
// Which page of the wizard the visitor asked for via ?step=... - defaults
// to the very first screen.
$requestedStep = $_GET['step'] ?? 'welcome';
// 'done' stays reachable even once $locked is true - otherwise the
// redirect from the admin-creation step (to install.php?step=done) landed
// on this same request with installation now complete, so the ternary
// below would immediately override it back to 'locked' and the one-time
// "Setup complete!" confirmation was never actually seen. 'done' has no
// POST handler and reveals nothing sensitive, so it's fine to stay
// reachable indefinitely - equivalent to the 'locked' view either way.
$step = ($locked && $requestedStep !== 'done') ? 'locked' : $requestedStep;
$errors = [];
$old = [];

// ---------------------------------------------------------------
// Step: database (POST handling)
// ---------------------------------------------------------------
if ($step === 'database' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Halts the request with a 403 if the submitted csrf_token doesn't
    // match this session's - see requireCsrf() above.
    requireCsrf();

    $host = trim($_POST['db_host'] ?? '');
    $port = trim($_POST['db_port'] ?? '3306');
    $name = trim($_POST['db_name'] ?? '');
    $user = trim($_POST['db_user'] ?? '');
    $pass = $_POST['db_pass'] ?? '';
    $siteUrl = rtrim(trim($_POST['site_url'] ?? ''), '/');
    $installDemo = !empty($_POST['install_demo']);
    // Only offered after a shop was found in the database (see the form)
    $keepData = !empty($_POST['keep_data']);
    // Remembered so the form below can re-fill these fields with what the
    // visitor typed if validation fails, instead of clearing the form.
    // Deliberately excludes $pass - never echo a submitted password back
    // into the page, even the visitor's own.
    $language = isset($languages[$_POST['language'] ?? '']) ? $_POST['language'] : 'en';
    $old = compact('host', 'port', 'name', 'user', 'siteUrl', 'language');

    $errors = Installer::setUpDatabase($host, $port, $name, $user, $pass, $siteUrl, $installDemo, $keepData, $language);
    if (!$errors) {
        // A redirect (not just changing $step) so a page refresh on the next
        // step doesn't resubmit this database setup form.
        redirect($keepData ? 'install.php?step=done&kept=1' : 'install.php?step=admin');
    }
}

// ---------------------------------------------------------------
// Step: admin account (POST handling)
// ---------------------------------------------------------------
if ($step === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    // Can't create an admin account without a database to put it in - if
    // somehow reached before the database step completed, bounce back to
    // the start of the wizard rather than fataling.
    if (!IS_INSTALLED) {
        redirect('install.php');
    }
    require_once __DIR__ . '/src/Core/Database.php';
    $pdo = \ShopRex\Core\Database::getConnection();

    // Defense-in-depth against double-submission (e.g. two browser tabs,
    // or a page reload after this already succeeded once) - refuse to
    // create a second Super Admin account.
    if ((int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() > 0) {
        redirect('install.php'); // already completed elsewhere - don't create a second one
    }

    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';
    // Remembered for re-filling the form on validation failure. Passwords
    // are deliberately excluded, same reasoning as the database step above.
    $old = ['username' => $username, 'email' => $_POST['email'] ?? ''];

    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = Installer::text('err_passwords');
    } else {
        $errors = Installer::createFirstAdmin($pdo, $username, $email, $password);
    }
    if (!$errors) {
        redirect('install.php?step=done');
    }
}

// Requirement checks shown on the welcome step.
$requirements = Installer::requirements();
// array_column(..., 'ok') pulls out just the true/false values from every
// requirement row; overall requirements are only satisfied if none of them
// is false.
$requirementsOk = !in_array(false, array_column($requirements, 'ok'), true);
?>
<!doctype html>
<html lang="<?= e(Installer::$language) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= text('title') ?> - <?= e(SITE_NAME) ?></title>
  <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body data-texts="<?= e(json_encode(['error' => Installer::text('error')])) ?>" style="--required-note: '* <?= text('required') ?>';">
<main class="login-wrap">
  <div class="login-box" style="max-width:560px;">
    <p style="margin:0 0 12px;text-align:right;font-size:0.8125rem;">
      <?php foreach ($languages as $code => $label): ?>
        <?php if ($code === Installer::$language): ?><strong><?= e($label) ?></strong><?php else: ?><a href="install.php?<?= e(http_build_query(['step' => $requestedStep, 'lang' => $code] + array_intersect_key($_GET, ['kept' => 1]))) ?>" hreflang="<?= e($code) ?>" lang="<?= e($code) ?>"><?= e($label) ?></a><?php endif; ?>&nbsp;
      <?php endforeach; ?>
    </p>
    <h1 style="margin-top:0;font-size:1.5em;"><?= e(SITE_NAME) ?> <?= text('heading') ?></h1>

    <?= errorList($errors) ?>

    <?php /* One of five wizard screens is rendered below based on $step
             (computed near the top of this file from ?step= and whether
             the site is already $locked): 'locked' (already installed),
             'database' (step 2 form), 'admin' (step 3 form), 'done'
             (final confirmation), or the 'welcome'/default requirements
             checklist (step 1). */ ?>
    <?php if ($step === 'locked'): ?>

      <div class="flash flash-info"><?= text('locked') ?></div>
      <p><?= text('locked_hint') ?></p>
      <p style="margin-top:20px;">
        <a class="btn" href="admin/login"><?= text('to_admin') ?></a>
        <a class="btn btn-secondary" href="./"><?= text('to_shop') ?></a>
      </p>

    <?php elseif ($step === 'database'): ?>

      <p style="color:var(--color-muted);"><?= text('step_database') ?></p>
      <form method="post" action="install.php?step=database">
        <?= csrfField() ?>
        <div class="form-group">
          <label for="site_url"><?= text('site_url') ?></label>
          <?php /* Re-show whatever the visitor already typed if this form
                   was redisplayed after a validation error, otherwise
                   auto-detect it from the current request (detectSiteUrl(),
                   defined in config/config.php) as a starting guess. */ ?>
          <input type="text" id="site_url" name="site_url" required value="<?= e($old['siteUrl'] ?? detectSiteUrl()) ?>">
          <small style="color:var(--color-muted);">
            <?= text('site_url_hint') ?>
          </small>
        </div>
        <div class="form-grid">
          <div class="form-group"><label for="db_host"><?= text('db_host') ?></label><input type="text" id="db_host" name="db_host" required value="<?= e($old['host'] ?? '127.0.0.1') ?>"></div>
          <div class="form-group"><label for="db_port"><?= text('db_port') ?></label><input type="text" id="db_port" name="db_port" value="<?= e($old['port'] ?? '3306') ?>"></div>
        </div>
        <div class="form-group"><label for="db_name"><?= text('db_name') ?></label><input type="text" id="db_name" name="db_name" required value="<?= e($old['name'] ?? 'shoprex') ?>"></div>
        <div class="form-grid">
          <div class="form-group"><label for="db_user"><?= text('db_user') ?></label><input type="text" id="db_user" name="db_user" required value="<?= e($old['user'] ?? 'root') ?>"></div>
          <div class="form-group"><label for="db_pass"><?= text('db_pass') ?></label><input type="password" id="db_pass" name="db_pass"></div>
        </div>
        <div class="form-group">
          <label for="language"><?= text('language') ?></label>
          <select id="language" name="language">
            <?php foreach ($languages as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $code === ($old['language'] ?? Installer::$language) ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <small style="color:var(--color-muted);"><?= text('language_hint') ?></small>
        </div>
        <div class="form-group">
          <label><input type="checkbox" name="install_demo" value="1" style="width:auto;" checked> <?= text('demo') ?></label>
        </div>
        <?php if (Installer::$foundShop || !empty($keepData)): ?>
          <div class="form-group">
            <label><input type="checkbox" name="keep_data" value="1" style="width:auto;"> <?= text('keep') ?></label>
            <small style="color:var(--color-muted);">
              <?= text('keep_hint') ?>
            </small>
          </div>
        <?php endif; ?>
        <p style="font-size:0.8125rem;color:var(--color-muted);">
          <?= text('db_hint') ?>
        </p>
        <button class="btn btn-block" type="submit"><?= text('db_submit') ?></button>
      </form>

    <?php elseif ($step === 'admin'): ?>

      <p style="color:var(--color-muted);"><?= text('step_admin') ?></p>
      <form method="post" action="install.php?step=admin">
        <?= csrfField() ?>
        <div class="form-group"><label for="username"><?= text('username') ?></label><input type="text" id="username" name="username" autocomplete="username" required value="<?= e($old['username'] ?? '') ?>"></div>
        <div class="form-group"><label for="email"><?= text('email') ?></label><input type="email" id="email" name="email" autocomplete="email" required value="<?= e($old['email'] ?? '') ?>"></div>
        <div class="form-grid">
          <div class="form-group"><label for="password"><?= text('password') ?></label><input type="password" id="password" name="password" autocomplete="new-password" minlength="8" required></div>
          <div class="form-group"><label for="password_confirm"><?= text('password_confirm') ?></label><input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" minlength="8" required></div>
        </div>
        <p style="font-size:0.8125rem;color:var(--color-muted);"><?= text('admin_hint') ?></p>
        <button class="btn btn-block" type="submit"><?= text('admin_submit') ?></button>
      </form>

    <?php elseif ($step === 'done'): ?>

      <div class="flash flash-success"><?= text('done') ?></div>
      <?php if (isset($_GET['kept'])): ?>
        <p><?= text('done_kept') ?></p>
        <p><?= text('done_uploads') ?></p>
      <?php else: ?>
        <p><?= text('done_new') ?></p>
      <?php endif; ?>
      <p style="margin-top:20px;">
        <a class="btn" href="admin/login"><?= text('to_admin') ?></a>
        <a class="btn btn-secondary" href="./"><?= text('to_shop') ?></a>
      </p>
      <p style="font-size:0.8125rem;color:var(--color-muted);margin-top:20px;">
        <?= text('done_hint') ?>
      </p>

    <?php else /* welcome */: ?>

      <p style="color:var(--color-muted);"><?= text('step_requirements') ?></p>
      <div class="table-scroll"><table class="data-table" aria-label="<?= text('step_requirements') ?>" style="margin-bottom:20px;">
        <tbody>
        <?php foreach ($requirements as $req): ?>
          <tr>
            <td><span role="img" aria-label="<?= text($req['ok'] ? 'met' : 'not_met') ?>"><?= $req['ok'] ? '&#9989;' : '&#10060;' ?></span> <?= e($req['label']) ?></td>
            <td style="color:var(--color-muted);font-size:0.8125rem;overflow-wrap:anywhere;"><?= e($req['detail']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if (!$requirementsOk): ?>
        <div class="flash flash-error"><?= text('fix_requirements') ?></div>
      <?php endif; ?>
      <a class="btn btn-block" href="install.php?step=database"><?= text('to_database') ?></a>

    <?php endif; ?>
  </div>
</main>
<script src="assets/js/accessibility.js"></script>
</body>
</html>
