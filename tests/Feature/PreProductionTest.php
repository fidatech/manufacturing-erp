<?php

namespace Tests\Feature;

use App\Http\Controllers\Setup\CompanyController;
use App\Models\Item;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Services\Ledger;
use App\Services\Stock;
use App\Services\StockDocService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PreProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_bill_for_products_not_made_yet(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->admin();
        $customer = $this->account('customer', 'Shaheer', 'USD');
        $warehouse = Warehouse::first();
        $item = Item::create(['type' => 'product', 'code' => 'P1', 'name' => 'Wall paint', 'unit_id' => \App\Models\Unit::first()->id, 'sale_price' => 30, 'is_active' => true]);
        $free = Item::create(['type' => 'product', 'code' => 'P2', 'name' => 'Sample cup', 'unit_id' => \App\Models\Unit::first()->id, 'is_active' => true]);
        $bill = fn (array $extra = []) => $this->post(route('sales.store'), ['type' => 'invoice', 'date' => '2026-11-10', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'lines' => [['item_id' => $item->id, 'qty' => 10, 'price' => 30], ['item_id' => $free->id, 'qty' => 2, 'price' => 0]]] + $extra);

        // nothing in stock: a normal bill is refused, a pre-production bill is written
        $bill()->assertSessionHas('danger');
        $this->assertSame(0, Sale::count());
        $bill(['made_later' => 1, 'received' => 100, 'received_in_id' => $this->cash('USD')->id])->assertRedirect();
        $sale = Sale::firstOrFail();
        $this->assertTrue($sale->goods_pending);
        $this->assertSame('200.00', Ledger::balance($customer->id));   // 300 billed, 100 received
        $this->assertEquals(0, (float) $sale->cost_base);
        $this->get(route('sales.show', ['id' => $sale->id]))->assertOk()->assertSee('Not made yet')->assertSee('Goods are ready');
        // a price of 0 is 0, on the screen and on the paper
        $this->get(route('sales.show', ['id' => $sale->id]))->assertDontSee('free');
        $this->get(route('sales.print', ['id' => $sale->id]))->assertOk()->assertSee('<span>0</span>', false);
        $this->get(route('sales.create', ['type' => 'invoice']))->assertDontSee('= free');

        // the goods are not made yet: taking them is refused and changes nothing
        $this->post(route('sales.goods', ['id' => $sale->id]), ['date' => '2026-11-20'])->assertSessionHas('danger');
        $this->assertTrue($sale->fresh()->goods_pending);

        // made: 10 cans at 12, 2 cups at 1; marking the bill sent takes them out of the stock
        StockDocService::create(['type' => 'opening', 'date' => '2026-11-15', 'warehouse_id' => $warehouse->id, 'lines' => [
            ['item_id' => $item->id, 'qty' => 15, 'unit_cost' => 12], ['item_id' => $free->id, 'qty' => 5, 'unit_cost' => 1]]]);
        $this->post(route('sales.delivery', ['id' => $sale->id]), ['delivery_status' => 'dispatched', 'date' => '2026-11-20'])->assertSessionHas('success');
        $sale->refresh();
        $this->assertFalse($sale->goods_pending);
        $this->assertEquals(122, (float) $sale->cost_base);
        $this->assertEquals(5, (float) Stock::onHand($item->id, $warehouse->id));
        $this->assertSame('122.00', Ledger::balance(\App\Models\Account::system('cogs')->id));
        $this->assertSame('200.00', Ledger::balance($customer->id));

        // cancelling puts everything back
        $this->post(route('sales.cancel', ['id' => $sale->id]));
        $this->assertEquals(15, (float) Stock::onHand($item->id, $warehouse->id));
        $this->assertSame('0.00', Ledger::balance($customer->id));
    }

    public function test_every_paper_has_the_bill_logo_in_black_and_white(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->admin();
        // a red bill logo
        $image = imagecreatetruecolor(4, 4);
        imagefill($image, 0, 0, imagecolorallocate($image, 220, 20, 20));
        ob_start();
        imagepng($image);
        Storage::disk('local')->put('company/bill-logo.png', ob_get_clean());
        Setting::create(['key' => CompanyController::INVOICE_LOGO, 'value' => 'company/bill-logo.png']);

        $uri = CompanyController::logoDataUri();
        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $grey = imagecreatefromstring(base64_decode(substr($uri, strlen('data:image/png;base64,'))));
        $rgb = imagecolorsforindex($grey, imagecolorat($grey, 1, 1));
        $this->assertSame($rgb['red'], $rgb['green']);
        $this->assertSame($rgb['green'], $rgb['blue']);
        $this->assertSame($uri, CompanyController::invoiceLogoDataUri());
        $this->get(CompanyController::printLogoUrl())->assertOk()->assertHeader('Content-Type', 'image/png');

        // the delivery note and the other papers carry it
        $customer = $this->account('customer', 'Shaheer', 'USD');
        $sale = \App\Services\SaleService::create(['type' => 'quotation', 'date' => '2026-11-10', 'customer_id' => $customer->id, 'warehouse_id' => Warehouse::first()->id,
            'lines' => [['item_id' => Item::create(['type' => 'product', 'code' => 'P1', 'name' => 'Paint', 'unit_id' => \App\Models\Unit::first()->id, 'is_active' => true])->id, 'qty' => 1, 'price' => 5]]]);
        $this->get(route('sales.print', ['id' => $sale->id]))->assertOk()->assertSee($uri, false);
    }
}
