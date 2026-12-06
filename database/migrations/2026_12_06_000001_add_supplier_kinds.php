<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Suppliers are internal or external (accounts.supplier_kind). The suppliers already there are internal.
 * Who sees which kind: the permissions supplier.internal and supplier.external. Every role and every user
 * with their own permissions gets both, so nobody sees less than before; the administrator then takes away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('supplier_kind', 12)->nullable()->after('party_code')->index();
        });
        DB::table('accounts')->whereIn('account_type_id', DB::table('account_types')->where('key', 'supplier')->select('id'))
            ->whereNull('system_key')->update(['supplier_kind' => 'internal']);

        if (! Schema::hasTable('permissions')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permissions::sync();
        foreach (Role::all() as $role) {
            $role->givePermissionTo(['supplier.internal', 'supplier.external']);
        }
        foreach (\App\Models\User::has('permissions')->get() as $user) {
            $user->givePermissionTo(['supplier.internal', 'supplier.external']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropIndex(['supplier_kind']);
            $table->dropColumn('supplier_kind');
        });
    }
};
