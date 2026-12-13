<?php

/**
 * kwtSMS WHMCS Module: what each admin role may do inside the add-on.
 *
 * WHMCS Access Control decides who sees the add-on at all. Inside it, two role lists decide the rest:
 *   send   (access_send_roles):   test SMS and pay link SMS
 *   change (access_change_roles): gateway login and logout, sender ID, settings, templates,
 *                                 notifications, role lists, clearing logs
 * Both default to role 1 (Full Administrator in a standard WHMCS). Every other role sees read-only pages.
 * Every mutating AJAX endpoint checks these lists on the server; the page only mirrors them.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

use WHMCS\Database\Capsule;

final class Access
{
    public const SEND = 'send';
    public const CHANGE = 'change';

    /** Full Administrator in a standard WHMCS install. */
    public const DEFAULT_ROLES = [1];

    /** tbladdonmodules setting that holds a list ("1,5"). */
    public static function settingKey(string $kind): string
    {
        return $kind === self::SEND ? 'access_send_roles' : 'access_change_roles';
    }

    /**
     * Role ids from a stored or posted value: positive integers, sorted, no duplicates.
     * Empty or nothing valid gives the default, so a list can never become empty.
     *
     * @return list<int>
     */
    public static function parse(string $value): array
    {
        $ids = [];
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part) && (int) $part > 0) {
                $ids[(int) $part] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids);
        return $ids === [] ? self::DEFAULT_ROLES : $ids;
    }

    /** @return list<int> */
    public static function roles(string $kind): array
    {
        return self::parse(GatewayManager::get(self::settingKey($kind)));
    }

    /** Role id of an admin (tbladmins.roleid), 0 when unknown. */
    public static function roleOf(int $adminId): int
    {
        if ($adminId <= 0) {
            return 0;
        }
        return (int) (Capsule::table('tbladmins')->where('id', $adminId)->value('roleid') ?? 0);
    }

    /** The logged-in admin, 0 outside an admin session. */
    public static function currentAdminId(): int
    {
        return (int) ($_SESSION['adminid'] ?? 0);
    }

    /** True when the admin's role is in the list of this kind. */
    public static function can(string $kind, ?int $adminId = null): bool
    {
        $role = self::roleOf($adminId ?? self::currentAdminId());
        if ($role <= 0) {
            return false;
        }
        if (in_array($role, self::roles($kind), true)) {
            return true;
        }
        // Never saved and role 1 deleted from this WHMCS: nobody could unlock the add-on, so keep the old open behaviour.
        return GatewayManager::get(self::settingKey($kind)) === ''
            && Capsule::table('tbladminroles')->where('id', 1)->value('id') === null;
    }

    /**
     * Save a list from posted role ids. The change list always keeps the saving admin's own role,
     * so nobody locks themselves out.
     *
     * @param array<int|string, mixed> $posted
     * @return list<int> the saved list
     */
    public static function save(string $kind, array $posted, int $adminId): array
    {
        $values = array_map(static fn($v): string => is_scalar($v) ? (string) $v : '', $posted);
        $ids = self::parse(implode(',', $values));
        if ($kind === self::CHANGE) {
            $own = self::roleOf($adminId);
            if ($own > 0 && !in_array($own, $ids, true)) {
                $ids[] = $own;
                sort($ids);
            }
        }
        GatewayManager::set(self::settingKey($kind), implode(',', $ids));
        return $ids;
    }

    /** JSON answer for a refused action. */
    public static function refused(): array
    {
        return ['success' => false, 'error' => 'Your admin role is not allowed to do this. Ask a Full Administrator.'];
    }
}
