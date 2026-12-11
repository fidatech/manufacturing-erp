<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use App\Support\Access;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Permissions screen by screen: pages, buttons, columns, totals, print and Excel. */
class PermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_address_needs_a_permission_that_exists(): void
    {
        Permissions::sync();
        $known = array_flip(Access::all());
        $open = ['login', 'login.store', 'logout', 'preferences.calendar', 'preferences.locale', 'company.logo', 'dashboard', 'reports.index', 'signature.mine', 'signature.mine.update', 'signature.mine.destroy', 'signature.mine.picture', 'signature.mine.toggle', 'papers.pdf.store', 'papers.pdf.file'];
        $samples = ['type' => 'customer', 'kind' => 'in', 'screen' => 'leave', 'group' => 'customers', 'id' => '1'];
        $types = ['items' => 'raw', 'lookups' => 'department', 'stock-docs' => 'transfer', 'assets' => 'depreciation'];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || str_starts_with($name, 'storage.') || in_array($name, $open, true) || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $method = $route->methods()[0];
            $base = explode('.', $name)[0];
            $request = Request::create('/x', $method);
            $route->bind($request);
            foreach ($route->parameterNames() as $parameter) {
                $route->setParameter($parameter, $parameter === 'type' || $parameter === 'kind' ? ($types[$base] ?? $samples[$parameter]) : $samples[$parameter]);
            }
            $need = Access::needs($route, $request);
            $this->assertNotNull($need, "$name has no permission");
            foreach ($need as $permission) {
                $this->assertArrayHasKey($permission, $known, "$name needs $permission, which does not exist");
            }
        }
    }

    public function test_one_switch_at_a_time_decides_what_a_person_sees_and_may_do(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $customer = $this->account('customer', 'Haji Sharif', 'USD', ['phone' => '0700111222']);
        $this->account('supplier', 'Javed', 'USD');
        Permissions::sync();
        $role = Role::create(['name' => 'Counter', 'guard_name' => 'web']);
        $role->syncPermissions(['customer.view']);
        $user = User::factory()->create(['name' => 'Counter Clerk']);
        $user->assignRole($role);
        $this->actingAs($user);

        // only "Customers: View": the list, nothing else on it
        $list = $this->get(route('accounts.index', ['type' => 'customer']))->assertOk()->assertSee('Haji Sharif');
        $list->assertDontSee(route('accounts.create', ['type' => 'customer']))->assertDontSee('>Edit<', false)->assertDontSee(route('accounts.destroy', ['type' => 'customer', 'id' => $customer->id]))
            ->assertDontSee('<th>Balance</th>', false)->assertSee('data-no-print', false)->assertDontSee(route('statement', ['id' => $customer->id]));
        $this->get(route('accounts.index', ['type' => 'customer', 'export' => 'xlsx']))->assertForbidden();
        $this->get(route('accounts.index', ['type' => 'customer', 'print' => 1]))->assertForbidden();
        $this->get(route('accounts.create', ['type' => 'customer']))->assertForbidden();
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'X', 'currencies' => [1 => ['on' => '1']]])->assertForbidden();
        $this->get(route('accounts.edit', ['type' => 'customer', 'id' => $customer->id]))->assertForbidden();
        $this->get(route('statement', ['id' => $customer->id]))->assertForbidden();
        $this->get(route('accounts.index', ['type' => 'supplier']))->assertForbidden();
        $this->get(route('sales.index'))->assertForbidden();
        // the menu shows Customers and not Suppliers; the dashboard shows no money
        $dashboard = $this->get(route('dashboard'))->assertOk();
        $dashboard->assertSee(route('accounts.index', ['type' => 'customer']))->assertDontSee(route('accounts.index', ['type' => 'supplier']))
            ->assertDontSee('Money we have')->assertDontSee('Sales today');

        // more switches, more on the page
        $role->syncPermissions(['customer.view', 'customer.create', 'customer.balance', 'customer.print', 'dashboard.sales']);
        $list = $this->get(route('accounts.index', ['type' => 'customer']))->assertOk();
        $list->assertSee(route('accounts.create', ['type' => 'customer']))->assertSee('Balance')->assertDontSee('data-no-print', false)->assertDontSee('>Edit<', false);
        $this->get(route('accounts.index', ['type' => 'customer', 'export' => 'xlsx']))->assertOk();
        $this->get(route('statement', ['id' => $customer->id]))->assertOk();
        $this->get(route('accounts.create', ['type' => 'customer']))->assertOk();
        $this->get(route('dashboard'))->assertSee('Sales today')->assertDontSee('Money we have');

        // a switch given to this one person on top of the role
        $user->givePermissionTo(['supplier.view', 'supplier.internal']);
        $this->get(route('accounts.index', ['type' => 'supplier']))->assertOk()->assertSee('Javed');
    }

    public function test_the_sale_form_hides_old_balances_without_the_switch(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->account('customer', 'Haji Sharif', 'USD');
        $this->userWith(['sale_invoice.view', 'sale_invoice.create']);
        $form = $this->get(route('sales.create', ['type' => 'invoice']))->assertOk();
        $form->assertDontSee('data-balance=', false)->assertDontSee('Old balance')->assertDontSee('data-quick-add="'.route('accounts.create', ['type' => 'customer']), false);

        $this->userWith(['sale_invoice.view', 'sale_invoice.create', 'customer.balance', 'customer.view', 'customer.create']);
        $this->get(route('sales.create', ['type' => 'invoice']))->assertOk()->assertSee('data-balance=', false)->assertSee('Old balance')
            ->assertSee('data-quick-add="'.route('accounts.create', ['type' => 'customer']), false);
    }

    public function test_roles_are_made_with_the_grid_and_users_get_extra_switches(): void
    {
        $this->admin();
        $this->get(route('roles.create'))->assertOk()->assertSee('Customers')->assertSee('See balances and statements')->assertSee('Copy from a role');
        $this->post(route('roles.store'), ['name' => 'Cashier', 'permissions' => ['money.view', 'money_in.create', 'customer.view']])->assertRedirect(route('roles.index'));
        $this->get(route('permissions'))->assertOk()->assertSee('Cashier')->assertSee('perm-letter on', false);

        $this->post(route('users.store'), ['name' => 'Gul', 'email' => 'gul@example.com', 'password' => 'a-long-password', 'role' => 'Cashier',
            'calendar' => 'gregorian', 'is_active' => '1', 'permissions' => ['supplier.view', 'money_in.create', 'not.a.permission']])->assertRedirect(route('users.index'));
        $gul = User::where('email', 'gul@example.com')->firstOrFail();
        // the role's switches are not kept twice; unknown names are dropped
        $this->assertSame(['supplier.view'], $gul->getDirectPermissions()->pluck('name')->all());
        $this->get(route('users.edit', ['id' => $gul->id]))->assertOk()->assertSee('Extra permissions for this user')->assertSee('disabled', false);

        // unticking everything clears the extras
        $this->put(route('users.update', ['id' => $gul->id]), ['name' => 'Gul', 'email' => 'gul@example.com', 'role' => 'Cashier', 'calendar' => 'gregorian', 'is_active' => '1', 'permissions' => ''])->assertRedirect();
        $this->assertSame([], $gul->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    public function test_old_module_switches_become_the_same_screen_switches(): void
    {
        Permissions::sync();
        $old = Permission::findOrCreate('sales.manage', 'web');
        Permission::findOrCreate('reports.view', 'web');
        $role = Role::create(['name' => 'Old Sales', 'guard_name' => 'web']);
        $role->givePermissionTo([$old, 'reports.view']);

        (require database_path('migrations/2026_12_04_000002_screen_permissions.php'))->up();

        $role = Role::findByName('Old Sales', 'web');
        foreach (['sale_invoice.view', 'sale_invoice.create', 'sale_invoice.delete', 'sale_invoice.print', 'sale_invoice.deliver', 'price_list.edit', 'report_profit.view', 'dashboard.sales'] as $permission) {
            $this->assertTrue($role->hasPermissionTo($permission), $permission);
        }
        $this->assertFalse($role->hasPermissionTo('purchase_invoice.view'));
        $this->assertFalse(Permission::where('name', 'sales.manage')->exists());
    }
}
