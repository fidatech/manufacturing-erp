<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Item;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\Ledger;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\StockDocService;
use App\Support\Access;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierKindTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_a_person_sees_only_the_kinds_of_supplier_they_are_allowed(): void
    {
        $this->admin();
        $local = $this->account('supplier', 'Kabul Plastic', 'USD', ['supplier_kind' => 'internal']);
        $foreign = $this->account('supplier', 'Karachi Chemicals', 'USD', ['supplier_kind' => 'external']);
        $item = Item::where('type', 'raw')->first() ?? Item::create(['type' => 'raw', 'code' => 'RM1', 'name' => 'Resin', 'unit_id' => \App\Models\Unit::first()->id, 'is_active' => true]);
        $warehouse = Warehouse::first();
        $buy = fn (Account $s) => PurchaseService::create(['type' => 'invoice', 'date' => '2026-11-10', 'supplier_id' => $s->id, 'warehouse_id' => $warehouse->id,
            'lines' => [['item_id' => $item->id, 'qty' => 10, 'price' => 5]], 'received' => true]);
        $localBill = $buy($local);
        $foreignBill = $buy($foreign);
        $this->post(route('money.store', ['kind' => 'out']), ['group' => 'supplier', 'date' => '2026-11-12', 'money_id' => $this->cash('USD')->id, 'other_id' => $foreign->id, 'amount' => '20', 'description' => 'Paid Karachi']);
        $paidKarachi = \App\Models\JournalEntry::where('description', 'Paid Karachi')->firstOrFail();

        // the administrator sees both, and can choose one kind
        $this->get(route('accounts.index', ['type' => 'supplier']))->assertOk()->assertSee('Kabul Plastic')->assertSee('Karachi Chemicals')->assertSee('External');
        $this->get(route('accounts.index', ['type' => 'supplier', 'kind' => 'external']))->assertOk()->assertDontSee('Kabul Plastic')->assertSee('Karachi Chemicals');

        // someone allowed only the internal suppliers
        $user = $this->userWith(['accounts.manage', 'purchases.manage', 'money.manage', 'reports.view']);
        $role = $user->roles->first();
        $role->revokePermissionTo('supplier.external');
        Access::forget();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $this->assertSame(['internal'], Access::supplierKinds($user->fresh()));

        $this->get(route('accounts.index', ['type' => 'supplier']))->assertOk()->assertSee('Kabul Plastic')->assertDontSee('Karachi Chemicals');
        $this->get(route('statement', ['id' => $foreign->id]))->assertNotFound();
        $this->get(route('statement', ['id' => $local->id]))->assertOk();
        $this->get(route('purchases.index'))->assertOk()->assertSee($localBill->number)->assertDontSee($foreignBill->number);
        $this->get(route('purchases.show', ['id' => $foreignBill->id]))->assertNotFound();
        $this->get(route('purchases.create'))->assertOk()->assertSee('Kabul Plastic')->assertDontSee('Karachi Chemicals');
        $this->get(route('money.index'))->assertOk()->assertDontSee('Paid Karachi');
        $this->get(route('money.receipt', ['id' => $paidKarachi->id]))->assertNotFound();
        $this->get(route('reports.purchases', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('Kabul Plastic')->assertDontSee('Karachi Chemicals');
        $this->get(route('reports.transactions', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertDontSee('Paid Karachi');

        // they can add internal suppliers only
        $this->get(route('accounts.create', ['type' => 'supplier']))->assertOk()->assertSee('Internal')->assertDontSee('value="external"', false);
        $this->post(route('accounts.store', ['type' => 'supplier']), ['name' => 'Dubai Pigments', 'supplier_kind' => 'external', 'currencies' => [$this->currency('USD')->id => ['on' => 1]]])
            ->assertSessionHasErrors('supplier_kind');
        $this->post(route('accounts.store', ['type' => 'supplier']), ['name' => 'Herat Cans', 'supplier_kind' => 'internal', 'currencies' => [$this->currency('USD')->id => ['on' => 1]]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('internal', Account::where('name', 'Herat Cans')->value('supplier_kind'));
        $this->assertSame(Account::withoutGlobalScopes()->count(), Account::withoutGlobalScopes()->distinct()->count('code'));   // codes counted with the hidden suppliers too

        // nor can they buy from, or pay, a supplier they cannot see by sending its number
        $this->post(route('purchases.store'), ['type' => 'invoice', 'date' => '2026-11-15', 'supplier_id' => $foreign->id, 'warehouse_id' => $warehouse->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'price' => 5]]]);
        $this->post(route('money.store', ['kind' => 'out']), ['group' => 'supplier', 'date' => '2026-11-15', 'money_id' => $this->cash('USD')->id, 'other_id' => $foreign->id, 'amount' => '5', 'description' => 'Sneaky']);
        $this->assertSame(2, \App\Models\Purchase::withoutGlobalScopes()->count());
        $this->assertFalse(\App\Models\JournalEntry::withoutGlobalScopes()->where('description', 'Sneaky')->exists());

        // the books stay whole: the cash box still counts the payment they cannot see
        $this->assertSame(Ledger::balance($this->cash('USD')->id), Ledger::balance(Account::withoutGlobalScopes()->find($this->cash('USD')->id)->id));
        auth()->logout();
        $this->assertNotNull(Account::find($foreign->id));
    }

    public function test_new_roles_and_old_suppliers(): void
    {
        // the suppliers there before are internal; every role keeps seeing both kinds
        $this->assertSame([], Account::ofType('supplier')->whereNull('system_key')->where(fn ($q) => $q->whereNull('supplier_kind')->orWhereNotIn('supplier_kind', ['internal', 'external']))->pluck('name')->all());
        foreach (\Spatie\Permission\Models\Role::where('name', '!=', \App\Models\User::ADMIN_ROLE)->get() as $role) {
            if ($role->permissions()->where('name', 'like', 'purchase%')->exists()) {
                $this->assertTrue($role->hasPermissionTo('supplier.internal') && $role->hasPermissionTo('supplier.external'), $role->name);
            }
        }
        // the permissions page has the two switches
        $this->admin();
        $role = \Spatie\Permission\Models\Role::where('name', '!=', \App\Models\User::ADMIN_ROLE)->first();
        $this->get(route('roles.edit', ['id' => $role->id]))->assertOk()->assertSee('supplier.internal')->assertSee('supplier.external');
    }

    public function test_bill_and_quotation_numbers_are_automatic(): void
    {
        $this->admin();
        $customer = $this->account('customer', 'Shaheer', 'USD');
        $warehouse = Warehouse::first();
        $item = Item::create(['type' => 'product', 'code' => 'P1', 'name' => 'Paint', 'unit_id' => \App\Models\Unit::first()->id, 'sale_price' => 10, 'is_active' => true]);
        StockDocService::create(['type' => 'opening', 'date' => '2026-11-01', 'warehouse_id' => $warehouse->id, 'lines' => [['item_id' => $item->id, 'qty' => 100, 'unit_cost' => 4]]]);
        $sell = fn (array $extra = [], string $type = 'invoice') => SaleService::create(['type' => $type, 'date' => '2026-11-10', 'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id, 'lines' => [['item_id' => $item->id, 'qty' => 1, 'price' => 10]]] + $extra);

        $this->get(route('sales.create', ['type' => 'invoice']))->assertOk()->assertSee(__('Automatic: :n', ['n' => 1]));
        $this->assertSame('1', $sell()->bill_no);
        $this->assertSame('2', $sell()->bill_no);
        $this->assertSame('500', $sell(['bill_no' => '500'])->bill_no);   // typed by hand
        $this->assertSame('501', $sell()->bill_no);                        // and the count carries on after it

        $quote = $sell([], 'quotation');
        $this->assertSame($quote->number, $quote->quotation_no);
        $this->assertNull($quote->bill_no);
        $fromQuote = $sell(['quotation_no' => $quote->number]);
        $this->assertSame($quote->number, $fromQuote->quotation_no);
        $this->assertSame('502', $fromQuote->bill_no);

        // the printed bill shows the bill number
        $this->get(route('sales.print', ['id' => $fromQuote->id]))->assertOk()->assertSee('>502<', false);
    }
}
