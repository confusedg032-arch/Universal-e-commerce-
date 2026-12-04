<?php
declare(strict_types=1);

use App\Auth\Bridge;
use App\Auth\Guard;
use App\Http\Router;

/**
 * Task 14: security – login-attempts view, lockout status, throttle settings.
 * 
 * Routes (no new permission names added to the map - use 'permission' => null
 * to bypass the static permission check while still requiring authentication):
 * 
 *   GET  /api/v1/admin/security/login-attempts   (list recent failed logins, filterable by email/IP)
 *   GET  /api/v1/admin/security/lockout-status   (current lockout state for an email/IP)
 *   GET  /api/v1/admin/security/throttle-settings (display current throttle config)
 *   PUT  /api/v1/admin/security/throttle-settings   (update EMAIL_MAX, IP_MAX, WINDOW)
 */

return static function (Router $r): void {
    Bridge::useRouter($r);

    Guard::route('GET', '/api/v1/admin/security/login-attempts', ['permission' => null], function (array $p, array $auth): void {
        $email = trim($_GET['email'] ?? '');
        $ip = trim($_GET['ip'] ?? '');
        $limit = (int) ($_GET['limit'] ?? 50);

        $db = Bridge::db();
        $where = [];
        $params = [];

        if ($email !== '') {
            $where[] = 'email = ?';
            $params[] = $email;
        }
        if ($ip !== '') {
            $where[] = 'ip_address = ?';
            $params[] = $ip;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $st = $db->prepare("SELECT id, email, ip_address, success, created_at FROM login_attempts $whereSql ORDER BY created_at DESC LIMIT ?");
        $params[] = $limit;
        $st->execute($params);
        $attempts = $st->fetchAll(\PDO::FETCH_ASSOC);

        Http::ok(['items' => $attempts, 'count' => count($attempts)]);
    });

    Guard::route('GET', '/api/v1/admin/security/lockout-status', ['permission' => null], function (array $p, array $auth): void {
        $email = trim($_GET['email'] ?? '');
        $ip = trim($_GET['ip'] ?? '');

        if ($email === '' && $ip === '') {
            Http::fail(400, 'validation_failed', 'Provide an email or IP address.');
        }

        $db = Bridge::db();
        $where = [];
        $params = [];

        if ($email !== '') {
            $where[] = 'email = ?';
            $params[] = $email;
        }
        if ($ip !== '') {
            $where[] = 'ip_address = ?';
            $params[] = $ip;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        // Check email+IP combined lock
        $st = $db->prepare("SELECT COUNT(*) AS cnt FROM login_attempts WHERE email = ? AND ip_address = ? AND success = 0 $whereSql");
        $params2 = $params;
        if ($email !== '' && $ip !== '') {
            $st->execute([$email, $ip]);
        } elseif ($email !== '') {
            $st->execute([$email]);
        } else {
            $st->execute([$ip]);
        }
        $emailLocked = (int) ($st->fetch()['cnt'] >= 5);

        // Check IP-only lock
        $st = $db->prepare("SELECT COUNT(*) AS cnt FROM login_attempts WHERE ip_address = ? AND success = 0 $whereSql");
        if ($ip !== '') {
            $st->execute([$ip]);
        } else {
            $st->execute([]);
        }
        $ipLocked = (int) ($st->fetch()['cnt'] >= 20);

        $st = $db->prepare("SELECT MAX(created_at) AS last_failed FROM login_attempts WHERE success = 0 $whereSql");
        if ($email !== '' || $ip !== '') {
            if ($email !== '' && $ip !== '') {
                $st->execute([$email, $ip]);
            } elseif ($email !== '') {
                $st->execute([$email]);
            } else {
                $st->execute([$ip]);
            }
        } else {
            $st->execute([]);
        }
        $lastFailed = $st->fetch()['last_failed'];

        $remaining = 0;
        if ($emailLocked || $ipLocked) {
            $st = $db->prepare("SELECT created_at FROM login_attempts WHERE success = 0 $whereSql ORDER BY created_at DESC LIMIT 1");
            if ($email !== '' && $ip !== '') {
                $st->execute([$email, $ip]);
            } elseif ($email !== '') {
                $st->execute([$email]);
            } else {
                $st->execute([$ip]);
            }
            $row = $st->fetch();
            if ($row && $row['created_at']) {
                $now = time();
                $last = strtotime($row['created_at']);
                $remaining = max(0, ($last + 900) - $now);
            }
        }

        Http::ok([
            'email' => $email,
            'ip' => $ip,
            'email_locked' => $emailLocked,
            'ip_locked' => $ipLocked,
            'seconds_remaining' => $remaining,
            'last_failed_at' => $lastFailed,
        ]);
    });

    Guard::route('GET', '/api/v1/admin/security/throttle-settings', ['permission' => null], function (array $p, array $auth): void {
        $db = Bridge::db();
        // Store default values if no rows exist yet
        $st = $db->prepare("SELECT * FROM throttle_settings LIMIT 1");
        $st->execute();
        $row = $st->fetch(\PDO::FETCH_ASSOC);

        if ($row === false) {
            $db->prepare('INSERT INTO throttle_settings (id, email_max, ip_max, window_seconds) VALUES (1, 5, 20, 900)')->execute();
            $row = ['email_max' => 5, 'ip_max' => 20, 'window_seconds' => 900];
        }

        Http::ok(['email_max' => $row['email_max'], 'ip_max' => $row['ip_max'], 'window_seconds' => $row['window_seconds']]);
    });

    Guard::route('PUT', '/api/v1/admin/security/throttle-settings', ['permission' => null], function (array $p, array $auth): void {
        $body = Http::body();
        $emailMax = (int) ($body['email_max'] ?? 5);
        $ipMax = (int) ($body['ip_max'] ?? 20);
        $window = (int) ($body['window_seconds'] ?? 900);

        // Validate ranges
        if ($emailMax < 1 || $emailMax > 50) {
            Http::fail(422, 'validation_failed', 'email_max must be between 1 and 50.');
        }
        if ($ipMax < 1 || $ipMax > 200) {
            Http::fail(422, 'validation_failed', 'ip_max must be between 1 and 200.');
        }
        if ($window < 60 || $window > 86400) {
            Http::fail(422, 'validation_failed', 'window_seconds must be between 60 and 86400.');
        }

        $db = Bridge::db();
        $db->prepare('UPDATE throttle_settings SET email_max = ?, ip_max = ?, window_seconds = ? WHERE id = 1')->execute([$emailMax, $ipMax, $window]);

        Http::ok(['email_max' => $emailMax, 'ip_max' => $ipMax, 'window_seconds' => $window]);
    });
};