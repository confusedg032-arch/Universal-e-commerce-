<?php
declare(strict_types=1);

/**
 * One-click setup. The database details, web address and owner account are already
 * filled in (private/install-config.php), so the usual installer questions are skipped.
 *
 * Open https://your-domain/setup.php once, press "Install now", then delete this file.
 */

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function page(string $title, string $body, int $status = 200): never
{
    http_response_code($status);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . h($title) . ' - Shop setup</title><style>'
        . 'body{font:16px/1.5 system-ui,sans-serif;margin:0;background:#f4f5f7;color:#1a1d21}'
        . 'main{max-width:620px;margin:0 auto;padding:16px}'
        . '.card{background:#fff;border:1px solid #d5d9de;border-radius:8px;padding:16px 20px;margin-bottom:16px}'
        . 'h1{font-size:1.4rem;margin:8px 0 12px}h2{font-size:1.1rem;margin:0 0 8px}'
        . 'label{display:block;font-weight:600;margin:14px 0 4px}'
        . 'input{width:100%;box-sizing:border-box;min-height:44px;padding:8px 10px;font:inherit;border:1px solid #6b7280;border-radius:6px;background:#fff;color:inherit}'
        . 'input:focus,button:focus{outline:3px solid #1d4ed8;outline-offset:2px}'
        . 'button{display:inline-block;min-height:44px;padding:10px 22px;margin-top:18px;font:inherit;font-weight:600;background:#1d4ed8;color:#fff;border:0;border-radius:6px;cursor:pointer}'
        . '.hint{color:#4b5563;font-size:.9rem;margin:4px 0 0}'
        . '.err{color:#991b1b;font-weight:600;margin:4px 0 0}'
        . '.box-err{background:#fef2f2;border:1px solid #991b1b;color:#7f1d1d;padding:10px 14px;border-radius:6px;margin-bottom:12px}'
        . '.box-ok{background:#f0fdf4;border:1px solid #166534;color:#14532d;padding:10px 14px;border-radius:6px;margin-bottom:12px}'
        . '.creds{background:#f8fafc;border:1px dashed #6b7280;padding:10px 14px;border-radius:6px;font-family:ui-monospace,monospace}'
        . 'details{margin-top:18px}summary{cursor:pointer;font-weight:600;color:#1d4ed8}'
        . '</style></head><body><main><h1>Shop setup</h1>' . $body . '</main></body></html>';
    exit;
}

// ---- find the private folder ----
$private = null;
foreach ([__DIR__ . '/private', dirname(__DIR__) . '/private'] as $dir) {
    if (is_file($dir . '/app/bootstrap.php')) {
        $private = $dir;
        break;
    }
}
if ($private === null) {
    page('Problem', '<div class="card"><div class="box-err">The <strong>private</strong> folder was not found next to <strong>public_html</strong>. '
        . 'Upload the whole package so that both folders sit together, then reload this page.</div></div>', 500);
}
require $private . '/app/bootstrap.php';

$lockFile = $private . '/storage/installed.lock';
if (is_file($lockFile)) {
    page('Already installed', '<div class="card"><div class="box-ok" role="status">This shop is already installed.</div>'
        . '<p>For safety setup will not run again.</p>'
        . '<p><strong>Delete <code>setup.php</code> and the <code>install</code> folder</strong> from your hosting file manager now.</p>'
        . '<p><a href="/admin/">Go to the admin panel</a> &middot; <a href="/">Go to the shop</a></p></div>', 403);
}

// ---- storage folders ----
foreach (['logs', 'sessions', 'cache'] as $sub) {
    $dir = $private . '/storage/' . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// ---- baked settings ----
$cfgFile = $private . '/install-config.php';
$cfg = is_file($cfgFile) ? require $cfgFile : [];
if (!is_array($cfg)) {
    $cfg = [];
}
$db = $cfg['db'] ?? [];
$owner = $cfg['owner'] ?? [];
$prefill = [
    'db_host' => (string) ($db['host'] ?? 'localhost'),
    'db_port' => (string) ($db['port'] ?? '3306'),
    'db_name' => (string) ($db['name'] ?? ''),
    'db_user' => (string) ($db['user'] ?? ''),
    'db_password' => (string) ($db['password'] ?? ''),
    'owner_name' => (string) ($owner['name'] ?? ''),
    'owner_email' => (string) ($owner['email'] ?? ''),
    'owner_password' => (string) ($owner['password'] ?? ''),
];

// ---- session for the form token ----
$sessDir = $private . '/storage/sessions';
if (is_dir($sessDir) && is_writable($sessDir)) {
    session_save_path($sessDir);
}
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
session_name('shop_setup');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => $https, 'path' => '/']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post && !hash_equals((string) $_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
    page('Please try again', '<div class="card"><div class="box-err">The page expired. Reload it and try again.</div></div>', 403);
}

$values = $prefill;
$errors = [];
$problems = [];

if ($post) {
    foreach (array_keys($values) as $k) {
        $values[$k] = trim((string) ($_POST[$k] ?? $values[$k]));
    }
    $values['db_password'] = (string) ($_POST['db_password'] ?? $values['db_password']);

    if ($values['db_host'] === '') {
        $errors['db_host'] = 'Enter the database host.';
    }
    if (!ctype_digit($values['db_port']) || (int) $values['db_port'] < 1 || (int) $values['db_port'] > 65535) {
        $errors['db_port'] = 'Enter a number such as 3306.';
    }
    if ($values['db_name'] === '') {
        $errors['db_name'] = 'Enter the database name.';
    }
    if ($values['db_user'] === '') {
        $errors['db_user'] = 'Enter the database user name.';
    }
    if ($values['owner_name'] === '' || mb_strlen($values['owner_name']) > 100) {
        $errors['owner_name'] = 'Enter a name (up to 100 characters).';
    }
    if (filter_var($values['owner_email'], FILTER_VALIDATE_EMAIL) === false || strlen($values['owner_email']) > 190) {
        $errors['owner_email'] = 'Enter a valid email address.';
    }

    if (!$errors) {
        require $private . '/app/Auth/bootstrap.php';
        if (($msg = \App\Auth\Passwords::validate($values['owner_password'], $values['owner_email'])) !== null) {
            $errors['owner_password'] = $msg;
        }
    }

    if (!$errors) {
        $pdo = null;
        try {
            $pdo = \App\Core\Db::connect([
                'host' => $values['db_host'],
                'port' => $values['db_port'],
                'name' => $values['db_name'],
                'user' => $values['db_user'],
                'password' => $values['db_password'],
            ]);
        } catch (PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? $e->getCode());
            $problems[] = match (true) {
                $code === 1045 => 'The database user name or password is wrong (error 1045). Check them in hPanel, then try again.',
                $code === 1049 => 'There is no database with that name (error 1049). Create an empty database in hPanel first.',
                $code === 1044 => 'This database user is not allowed to use that database (error 1044). In hPanel open the database and add the user with ALL PRIVILEGES.',
                $code === 2002, $code === 2003, $code === 2006 => 'Cannot reach the database server (error ' . $code . '). Try host "localhost"; if that fails use the MySQL host shown in hPanel.',
                $code === 1 => 'The PHP "pdo_mysql" extension is not enabled on this hosting.',
                default => 'Could not connect to the database (code ' . $code . '): ' . $e->getMessage(),
            };
        } catch (Throwable $e) {
            $problems[] = get_class($e) . ': ' . $e->getMessage();
        }

        if (!$problems && $pdo !== null) {
            try {
                // Keep the same APP_KEY when this page is run again after a failure.
                $appKey = null;
                $envFile = $private . '/.env';
                if (is_file($envFile)) {
                    $existing = \App\Core\Env::parse((string) file_get_contents($envFile));
                    $decoded = base64_decode((string) ($existing['APP_KEY'] ?? ''), true);
                    if ($decoded !== false && strlen($decoded) === 32) {
                        $appKey = (string) $existing['APP_KEY'];
                    }
                }
                $bakedKey = (string) ($cfg['app_key'] ?? '');
                if ($appKey === null && base64_decode($bakedKey, true) !== false
                    && strlen((string) base64_decode($bakedKey, true)) === 32) {
                    $appKey = $bakedKey;
                }
                $appKey ??= \App\Core\Env::generateAppKey();

                $envText = \App\Core\Env::format([
                    'APP_ENV' => (string) ($cfg['mode'] ?? 'production'),
                    'APP_URL' => rtrim((string) ($cfg['app_url'] ?? ''), '/'),
                    'APP_KEY' => $appKey,
                    'APP_TIMEZONE' => (string) ($cfg['timezone'] ?? 'Asia/Dhaka'),
                    'DB_HOST' => $values['db_host'],
                    'DB_PORT' => $values['db_port'],
                    'DB_NAME' => $values['db_name'],
                    'DB_USER' => $values['db_user'],
                    'DB_PASSWORD' => $values['db_password'],
                ]);
                if (@file_put_contents($envFile, $envText, LOCK_EX) === false) {
                    throw new RuntimeException('Could not write ' . $envFile . '. Make the private folder writable (chmod 755) and try again.');
                }
                @chmod($envFile, 0600);

                (new \App\Core\Migrator($pdo, $private . '/migrations'))->run();

                \App\Core\App::useForTesting($pdo);
                if (!\App\Auth\Users::ownerExists()) {
                    if (!\App\Auth\Users::createFirstOwner($values['owner_name'], $values['owner_email'], $values['owner_password'])) {
                        throw new RuntimeException('The owner account could not be created.');
                    }
                    \App\Auth\Audit::log(\App\Auth\Audit::USER_CREATED, null, 'first owner created by setup.php');
                }

                if (@file_put_contents($lockFile, 'installed ' . gmdate('c') . "\n", LOCK_EX) === false) {
                    throw new RuntimeException('Could not write ' . $lockFile . '. Make private/storage writable and try again.');
                }

                // A one-time note with the login, so the password is never lost.
                $note = "Admin panel: /admin/\nEmail: {$values['owner_email']}\nPassword: {$values['owner_password']}\n"
                    . "Delete this file and setup.php after your first sign-in.\n";
                @file_put_contents($private . '/storage/first-login.txt', $note, LOCK_EX);
                @chmod($private . '/storage/first-login.txt', 0600);

                $_SESSION = [];
                page('Finished', '<div class="card"><div class="box-ok" role="status">Setup is finished. Your shop is live.</div>'
                    . '<p>Sign in here:</p><p><a href="/admin/"><strong>Open the admin panel</strong></a></p>'
                    . '<div class="creds">Email: ' . h($values['owner_email']) . '<br>Password: ' . h($values['owner_password']) . '</div>'
                    . '<p class="hint">These details are also saved in <code>private/storage/first-login.txt</code>.</p>'
                    . '<p><strong>Now delete <code>setup.php</code> and the <code>install</code> folder</strong> from your hosting file manager.</p></div>');
            } catch (Throwable $e) {
                $problems[] = 'Setup stopped: ' . $e->getMessage();
            }
        }
    }
}

$field = static function (string $name, string $label, string $value, string $type = 'text', string $hint = '') use ($errors): string {
    $e = $errors[$name] ?? '';
    return '<label for="' . $name . '">' . h($label) . '</label>'
        . '<input id="' . $name . '" name="' . $name . '" type="' . $type . '" value="' . h($value) . '" autocomplete="off"'
        . ($e ? ' aria-invalid="true"' : '') . '>'
        . ($hint ? '<p class="hint">' . h($hint) . '</p>' : '')
        . ($e ? '<p class="err">' . h($e) . '</p>' : '');
};

$html = '';
if ($problems) {
    $html .= '<div class="box-err" role="alert"><strong>Could not finish setup.</strong><ul>';
    foreach ($problems as $p) {
        $html .= '<li>' . h($p) . '</li>';
    }
    $html .= '</ul></div>';
}
$html .= '<div class="card"><h2>Install this shop</h2>'
    . '<p class="hint">The database details and web address are already filled in. '
    . 'Check the account you want, then press the button. Nothing else to edit.</p>'
    . '<form method="post" action="setup.php" novalidate><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'
    . $field('owner_name', 'Your name', $values['owner_name'])
    . $field('owner_email', 'Admin email (used to sign in)', $values['owner_email'], 'email')
    . $field('owner_password', 'Admin password', $values['owner_password'], 'text', 'At least 10 characters. You can change it after signing in.')
    . '<details><summary>Database details (already filled in)</summary>'
    . $field('db_host', 'Database host', $values['db_host'])
    . $field('db_port', 'Database port', $values['db_port'])
    . $field('db_name', 'Database name', $values['db_name'])
    . $field('db_user', 'Database user', $values['db_user'])
    . $field('db_password', 'Database password', $values['db_password'], 'text')
    . '</details>'
    . '<button type="submit">Install now</button></form></div>';

page('Install', $html);
