<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\ProductionBatch;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_data_is_four_months_of_balanced_books(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertGreaterThan(100, Sale::where('type', 'invoice')->count());
        $this->assertGreaterThan(30, ProductionBatch::count());
        $this->assertSame(10, Account::ofType('customer')->count());
        $this->assertSame('CUS001', Account::ofType('customer')->orderBy('id')->value('party_code'));
        // every entry balances in the main currency
        $this->assertSame(0, (int) JournalLine::where('is_void', false)->groupBy('journal_entry_id')
            ->havingRaw('ROUND(SUM(base_debit) - SUM(base_credit), 2) <> 0')->select('journal_entry_id')->get()->count());
        // never less than nothing in a store
        $this->assertSame(0, DB::table('stock_movements')->selectRaw('item_id, warehouse_id, SUM(qty_in - qty_out) s')
            ->groupBy('item_id', 'warehouse_id')->havingRaw('s < -0.0001')->get()->count());
        // the last sale is recent: the data always ends about today
        $this->assertTrue(Sale::max('date') >= now()->subDays(3)->toDateString());

        // running it again changes nothing
        $sales = Sale::count();
        $this->seed(DemoSeeder::class);
        $this->assertSame($sales, Sale::count());

        // the screens open on it
        $this->actingAs(User::where('email', UserSeeder::EMAIL)->first());
        foreach (['dashboard', 'sales.index', 'production.index', 'reports.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_the_demo_login_is_filled_in_and_cannot_be_changed(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', UserSeeder::EMAIL)->firstOrFail();

        // a normal site: an empty sign-in form, and the password can be changed
        $this->get(route('login'))->assertOk()->assertDontSee('admin@123');
        $this->artisan('demo:reset')->assertFailed();

        config(['demo.enabled' => true]);
        $this->get(route('login'))->assertOk()->assertSee('value="admin@gmail.com"', false)->assertSee('value="admin@123"', false);
        $this->post(route('login.store'), ['email' => 'admin@gmail.com', 'password' => 'admin@123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('every 24 hours');

        $this->put(route('users.update', ['id' => $admin->id]), ['name' => 'Hacked', 'email' => 'x@x.com', 'password' => 'new-password-1', 'is_active' => 0])
            ->assertSessionHas('danger');
        $admin->refresh();
        $this->assertSame('Administrator', $admin->name);
        $this->assertTrue(auth()->attempt(['email' => 'admin@gmail.com', 'password' => 'admin@123']));
        $this->delete(route('users.destroy', ['id' => $admin->id]))->assertSessionHas('danger');
        $this->assertNotNull(User::find($admin->id));
        $adminRole = Role::where('name', User::ADMIN_ROLE)->first();
        $this->delete(route('roles.destroy', ['id' => $adminRole->id]))->assertSessionHas('danger');
        $this->assertNotNull(Role::find($adminRole->id));
        $this->put(route('company.update'), ['company_name' => 'Hacked'])->assertSessionHas('danger');

        // other users can still be made and changed: that is part of the demo
        $this->post(route('users.store'), ['name' => 'Visitor', 'email' => 'visitor@example.com', 'password' => 'visitor-123', 'role' => 'Accountant', 'calendar' => 'gregorian', 'is_active' => 1]);
        $this->assertTrue(User::where('email', 'visitor@example.com')->exists());
    }
}
