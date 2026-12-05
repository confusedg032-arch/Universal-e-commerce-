<?php
declare(strict_types=1);

namespace App\Auth;

final class Permissions
{
    private static ?array $map = null;

    private static function map(): array
    {
        // The map lives in permissions_map.php: a permissions.php beside Permissions.php is
        // one capital letter apart, and case-insensitive filesystems (Windows, some unzip
        // tools) then merge the two files and the class disappears.
        return self::$map ??= require __DIR__ . '/permissions_map.php';
    }

    /** @return string[] */
    public static function all(): array
    {
        return self::map()['permissions'];
    }

    /** @return string[] */
    public static function neverForStaff(): array
    {
        return self::map()['never_for_staff'];
    }

    public static function isKnown(string $permission): bool
    {
        return in_array($permission, self::all(), true);
    }

    /** @return string[] permission names granted to a role (unknown role: none) */
    public static function forRole(string $role): array
    {
        $roles = self::map()['roles'];
        if (!isset($roles[$role])) {
            return [];
        }
        return $roles[$role] === ['*'] ? self::all() : $roles[$role];
    }

    public static function roleHas(string $role, string $permission): bool
    {
        if (!self::isKnown($permission)) {
            // A typo in a route definition must fail loudly, not silently allow or deny.
            throw new \LogicException('Unknown permission name: ' . $permission);
        }
        return in_array($permission, self::forRole($role), true);
    }
}
