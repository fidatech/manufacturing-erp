<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions screen by screen (customer.view, sale_invoice.print ...) instead of one switch per module
 * (sales.view, sales.manage). Every role and every user keeps exactly what they could do before:
 * a module switch becomes all the screen permissions it stood for. Then the module switches go.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('permissions')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permissions::sync();
        $old = Permission::whereIn('name', $this->moduleSwitches())->get();
        if ($old->isEmpty()) {
            return;
        }

        foreach (Role::with('permissions')->get() as $role) {
            $had = $role->permissions->pluck('name')->intersect($this->moduleSwitches())->all();
            if ($had) {
                $role->givePermissionTo(Permissions::fromModules($had));
            }
        }
        foreach (\App\Models\User::with('permissions')->get() as $user) {
            $had = $user->permissions->pluck('name')->intersect($this->moduleSwitches())->all();
            if ($had) {
                $user->givePermissionTo(Permissions::fromModules($had));
            }
        }
        Permission::whereIn('name', $this->moduleSwitches())->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // the screen permissions stay: they cover everything the module switches did
    }

    private function moduleSwitches(): array
    {
        $names = [];
        foreach (array_keys(config('permissions')) as $module) {
            $names[] = $module.'.view';
            $names[] = $module.'.manage';
        }

        return $names;
    }
};
