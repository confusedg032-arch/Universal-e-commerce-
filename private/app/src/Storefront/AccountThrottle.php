<?php
declare(strict_types=1);

namespace App\Storefront;

use App\Auth\Throttle;
use App\Core\App;

/** Customer sign-in failures, counted in the database by phone number and by client address. */
final class AccountThrottle
{
    public const PHONE_MAX = 5;
    public const IP_MAX = 30;

    public static function lockedFor(string $phone, string $ip): int
    {
        $now = time();
        $db = App::db();
        $byPhone = $db->prepare('SELECT created_at FROM customer_login_attempts WHERE phone = ? AND success = 0 ORDER BY id DESC LIMIT ' . self::PHONE_MAX);
        $byPhone->execute([$phone]);
        $st = $db->prepare('SELECT created_at FROM customer_login_attempts WHERE ip_address = ? AND success = 0 ORDER BY id DESC LIMIT ' . self::IP_MAX);
        $st->execute([$ip]);

        return max(Throttle::lockRemaining(self::times($byPhone->fetchAll(\PDO::FETCH_COLUMN)), self::PHONE_MAX, $now),
            Throttle::lockRemaining(self::times($st->fetchAll(\PDO::FETCH_COLUMN)), self::IP_MAX, $now));
    }

    public static function record(string $phone, string $ip, bool $success): void
    {
        $now = gmdate('Y-m-d H:i:s');
        App::db()->prepare('INSERT INTO customer_login_attempts (phone, ip_address, success, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$phone, substr($ip, 0, 45), $success ? 1 : 0, $now]);
    }

    private static function times(array $rows): array
    {
        $out = [];
        foreach ($rows as $s) {
            $d = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $s, new \DateTimeZone('UTC'));
            if ($d !== false) {
                $out[] = $d->getTimestamp();
            }
        }
        return $out;
    }
}
