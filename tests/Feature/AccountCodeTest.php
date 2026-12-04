<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_account_gets_a_chart_of_accounts_code(): void
    {
        $this->admin();
        $afn = $this->currency('AFN')->id;
        $usd = $this->currency('USD')->id;

        // the accounts of the system have fixed codes
        $this->assertSame('4000', Account::system('sales')->code);
        $this->assertSame('1310', Account::system('inventory')->code);
        $this->assertSame('1100-001-USD', Account::where('name', 'Cash USD')->value('code'));

        // one customer in two currencies: one number, the currency at the end
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Haji Sharif', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1'], $usd => ['on' => '1']]])->assertRedirect();
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Junaid', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1']]])->assertRedirect();
        $this->assertSame('1200-001-AFN', Account::where('name', 'Haji Sharif')->where('currency_id', $afn)->value('code'));
        $this->assertSame('1200-001-USD', Account::where('name', 'Haji Sharif')->where('currency_id', $usd)->value('code'));
        $this->assertSame('1200-002-AFN', Account::where('name', 'Junaid')->value('code'));

        // a currency added later to the same customer keeps his number
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Junaid', 'is_active' => '1', 'currencies' => [$usd => ['on' => '1']]])->assertRedirect();
        $this->assertSame('1200-002-USD', Account::where('name', 'Junaid')->where('currency_id', $usd)->value('code'));

        // suppliers and expense categories have numbers of their own
        $supplier = $this->account('supplier', 'Zahir Plastic', 'AFN');
        $this->assertSame('2100-001-AFN', $supplier->code);
        $this->assertSame('5100-001', $this->account('expense', 'Rent', 'USD')->code);

        // the codes are shown and can be searched
        $this->get(route('chart'))->assertOk()->assertSee('1200-001-AFN')->assertSee('4000');
        $this->get(route('accounts.index', ['type' => 'customer', 'q' => '1200-002']))->assertOk()->assertSee('Junaid')->assertDontSee('Haji Sharif');
        $this->get(route('statement', ['id' => $supplier->id]))->assertOk()->assertSee('2100-001-AFN');
    }

    public function test_a_customer_code_is_typed_or_given_by_the_system(): void
    {
        $this->admin();
        $afn = $this->currency('AFN')->id;
        $usd = $this->currency('USD')->id;
        $code = fn (string $name, ?int $currency = null) => Account::where('name', $name)->when($currency, fn ($q) => $q->where('currency_id', $currency))->value('party_code');

        // left empty: the next code; several currencies at once share one code
        $this->get(route('accounts.create', ['type' => 'customer']))->assertOk()->assertSee('Customer code')->assertSee('CUS001');
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Haji Sharif', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1'], $usd => ['on' => '1']]])->assertRedirect();
        $this->assertSame('CUS001', $code('Haji Sharif', $afn));
        $this->assertSame('CUS001', $code('Haji Sharif', $usd));

        // typed by the user (kept in capitals)
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Junaid', 'party_code' => ' kbl-77 ', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1']]])->assertRedirect();
        $this->assertSame('KBL-77', $code('Junaid'));

        // the next given code follows the highest CUS number
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Shaheer', 'party_code' => 'CUS010', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1']]])->assertRedirect();
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Corner Shop', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1']]])->assertRedirect();
        $this->assertSame('CUS011', $code('Corner Shop'));

        // a code of another customer is refused; the same customer in a new currency keeps his code
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Someone Else', 'party_code' => 'cus001', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1']]])
            ->assertSessionHasErrors('party_code');
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Junaid', 'is_active' => '1', 'currencies' => [$usd => ['on' => '1']]])->assertRedirect();
        $this->assertSame('KBL-77', $code('Junaid', $usd));

        // changing the code changes it in every currency of that customer; emptying it gives a new one
        $haji = Account::where('name', 'Haji Sharif')->where('currency_id', $afn)->firstOrFail();
        $this->put(route('accounts.update', ['type' => 'customer', 'id' => $haji->id]), ['name' => 'Haji Sharif', 'party_code' => 'VIP-1', 'currency_id' => $afn, 'is_active' => '1'])->assertRedirect();
        $this->assertSame('VIP-1', $code('Haji Sharif', $usd));
        $corner = Account::where('name', 'Corner Shop')->firstOrFail();
        $this->put(route('accounts.update', ['type' => 'customer', 'id' => $corner->id]), ['name' => 'Corner Shop', 'party_code' => '', 'currency_id' => $afn, 'is_active' => '1'])->assertRedirect();
        $this->assertSame('CUS012', $code('Corner Shop'));

        // a customer made anywhere else (quick add, client data, a test helper) gets a code too; other kinds do not
        $this->assertMatchesRegularExpression('/^CUS\d{3}$/', $this->account('customer', 'Made Elsewhere', 'USD')->party_code);
        $this->assertNull($this->account('supplier', 'Zahir Plastic', 'AFN')->party_code);

        // listed, searched and shown when choosing the customer of a sale
        $this->get(route('accounts.index', ['type' => 'customer']))->assertOk()->assertSee('Customer code')->assertSee('KBL-77');
        $this->get(route('accounts.index', ['type' => 'customer', 'q' => 'kbl-77']))->assertOk()->assertSee('Junaid')->assertDontSee('Haji Sharif');
        $this->get(route('sales.create', ['type' => 'invoice']))->assertOk()->assertSee('KBL-77 · Junaid');
    }

    public function test_customers_have_categories(): void
    {
        $this->admin();
        $afn = $this->currency('AFN')->id;

        $this->post(route('lookups.store', ['type' => 'customer_category']), ['name' => 'Wholesaler'])->assertRedirect();
        $this->get(route('accounts.create', ['type' => 'customer']))->assertOk()->assertSee('Customer category')->assertSee('Wholesaler');
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Haji Sharif', 'is_active' => '1', 'category' => 'Wholesaler', 'currencies' => [$afn => ['on' => '1']]])->assertRedirect();
        $this->post(route('accounts.store', ['type' => 'customer']), ['name' => 'Corner Shop', 'is_active' => '1', 'currencies' => [$afn => ['on' => '1']]])->assertRedirect();
        $this->assertSame('Wholesaler', Account::where('name', 'Haji Sharif')->firstOrFail()->metaValue('category'));

        $this->get(route('accounts.index', ['type' => 'customer']))->assertOk()->assertSee('All categories')->assertSee('Corner Shop');
        $this->get(route('accounts.index', ['type' => 'customer', 'category' => 'Wholesaler']))->assertOk()->assertSee('Haji Sharif')->assertDontSee('Corner Shop');

        // the menu has the list of categories, and no "Sales Collections" any more
        $this->get(route('lookups.index', ['type' => 'customer_category']))->assertOk()->assertSee('Customer Categories')->assertSee('Wholesaler');
        $this->get(route('dashboard'))->assertDontSee('Sales Collections');
    }
}
