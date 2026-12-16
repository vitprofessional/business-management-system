<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Modules and menus from config/modules.php, filtered for the logged-in user.
 * Used by the home tiles, module pages, the menu search and the breadcrumb.
 */
class ModuleRegistry
{
    /** Routes shown as "Quick access" tiles on the home page, in this order. */
    private const QUICK = ['closing.index', 'transactionCreation', 'transactionList', 'clientCreation', 'bankTransactionCreation', 'mobile.index', 'mobile.cashCalculator', 'reports.capitalAccount', 'reports.clientTransaction'];

    public static function canOpen($user, ?string $perm): bool
    {
        if (!$user) {
            return false;
        }
        if ($perm === null || $perm === '' || $user->isSuperAdmin()) {
            return true;
        }
        foreach (explode('|', $perm) as $p) {
            if ($user->hasPermission(trim($p))) {
                return true;
            }
        }
        return false;
    }

    public static function modules($user = null): array
    {
        $user ??= auth()->user();
        $modules = [];
        foreach (config('modules', []) as $module) {
            $module['items'] = array_values(array_filter($module['items'], fn ($item) =>
                Route::has($item['route']) && self::canOpen($user, $item['perm'] ?? null)));
            if (!empty($module['items'])) {
                $modules[] = $module;
            }
        }
        return $modules;
    }

    public static function find(string $slug, $user = null): ?array
    {
        foreach (self::modules($user) as $module) {
            if ($module['slug'] === $slug) {
                return $module;
            }
        }
        return null;
    }

    public static function quickAccess($user = null): array
    {
        $items = [];
        foreach (self::modules($user) as $module) {
            foreach ($module['items'] as $item) {
                $items[$item['route']] = $item + ['module' => $module['label']];
            }
        }
        return array_values(array_filter(array_map(fn ($route) => $items[$route] ?? null, self::QUICK)));
    }

    public static function locate(?string $routeName, $user = null): ?array
    {
        if (!$routeName) {
            return null;
        }
        foreach (self::modules($user) as $module) {
            foreach ($module['items'] as $item) {
                if (in_array($routeName, $item['active'] ?? [$item['route']], true)) {
                    return ['module' => $module, 'item' => $item];
                }
            }
        }
        return null;
    }
}
