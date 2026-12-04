<?php

namespace App\Support;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class Permissions
{
    /** @return array<int, string> every permission name, screen by screen: customer.view, sale_invoice.print ... */
    public static function all(): array
    {
        return Access::all();
    }

    /** The screen permissions for old module switches: ['sales' => 'manage', 'reports' => 'view'] or ['sales.manage', ...]. */
    public static function fromModules(array $modules): array
    {
        $names = [];
        foreach ($modules as $module => $level) {
            if (is_int($module)) {
                [$module, $level] = explode('.', $level);
            }
            $names = array_merge($names, Access::fromModule($module, $level));
            if ($level === 'manage') {
                $names = array_merge($names, Access::fromModule($module, 'view'));
            }
        }

        return array_values(array_unique($names));
    }

    /** Make sure the database knows every permission and the Administrator role exists. */
    public static function sync(): void
    {
        foreach (self::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::findOrCreate(User::ADMIN_ROLE, 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
