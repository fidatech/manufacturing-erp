<?php

namespace Tests\Feature;

use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** The whole business in one Excel file, with linked sheets and only what the person may see. */
class EnterpriseReportTest extends TestCase
{
    use RefreshDatabase;

    private function sheets(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        @unlink($path);

        return $files;
    }

    public function test_the_enterprise_report_has_every_sheet_linked_to_the_overview(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->admin();
        $customer = $this->account('customer', 'Shaheer', 'USD');
        $cash = $this->cash('USD');
        $warehouse = \App\Models\Warehouse::create(['name' => 'Main warehouse']);
        $mango = \App\Models\Item::create(['type' => 'raw', 'name' => 'Mango KC9012', 'unit_id' => \App\Models\Unit::where('name', 'Kilogram')->value('id')]);
        $supplier = $this->account('supplier', 'Javed', 'USD');
        $this->post(route('purchases.store'), ['type' => 'invoice', 'date' => today_iso(), 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'received' => '1',
            'lines' => [['item_id' => $mango->id, 'qty' => '50', 'price' => '40']]])->assertRedirect();
        $this->post(route('sales.store'), ['type' => 'invoice', 'date' => today_iso(), 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'received' => '100', 'received_in_id' => $cash->id, 'lines' => [['item_id' => $mango->id, 'qty' => '10', 'price' => '65']]])->assertRedirect();
        $this->assertSame(1, Sale::count());

        // a button on the reports page and on every report
        $this->get(route('reports.index'))->assertOk()->assertSee(route('reports.enterprise'))->assertSee('Enterprise report (Excel)');
        foreach (['reports.profit', 'reports.balance', 'reports.trial', 'reports.cash', 'reports.sales', 'reports.purchases', 'reports.balances', 'reports.transactions'] as $report) {
            $r = $this->get(route($report)); $this->assertSame(200, $r->status(), $report.' '.$r->headers->get('Location').' '.json_encode(session('errors')?->all()));
            $r->assertSee(route('reports.enterprise'), false);
        }

        $response = $this->get(route('reports.enterprise', ['from' => now()->startOfYear()->toDateString(), 'to' => today_iso()]))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('attachment; filename=', $response->headers->get('Content-Disposition'));
        $files = $this->sheets($response->getContent());
        $book = $files['xl/workbook.xml'];
        foreach (['Overview', 'Profit and loss', 'Balance sheet', 'Trial balance', 'Cash flow', 'Sales', 'Purchases', 'Who owes whom', 'Stock', 'Production', 'Transactions'] as $sheet) {
            $this->assertStringContainsString('name="'.$sheet.'"', $book);
        }
        // statements of every kind of account that has something: customers, suppliers, cash ...
        foreach (['Customer statements', 'Supplier statements', 'Cash box statements'] as $sheet) {
            $this->assertStringContainsString('name="'.$sheet.'"', $book);
        }
        $this->assertGreaterThanOrEqual(14, substr_count($book, '<sheet '));
        $customerSheet = null;
        foreach ($files as $file => $xml) {
            if (str_contains($xml, 'Customer statements') && str_contains($file, 'worksheets/')) {
                $customerSheet = str_replace('&apos;', "'", $xml);
            }
        }
        $this->assertNotNull($customerSheet);
        $this->assertStringContainsString('Shaheer', $customerSheet);
        // the summary name opens the statement; the statement goes back to the summary; the balance is a running formula
        $this->assertMatchesRegularExpression('/location="\'Customer statements\'!A\d+"/', $customerSheet);
        $this->assertStringContainsString('location="\'Customer statements\'!A5"', $customerSheet);
        $this->assertMatchesRegularExpression('/<f>H\d+\+F\d+-G\d+<\/f>/', $customerSheet);
        $this->assertStringContainsString('<v>550.00</v>', $customerSheet);   // 650 sold - 100 received

        $overview = str_replace('&apos;', "'", $files['xl/worksheets/sheet1.xml']);
        // key figures are formulas pointing at their sheets; the contents link to every sheet
        $this->assertStringContainsString("<f>'Profit and loss'!B", $overview);
        $this->assertStringContainsString("<f>'Sales'!D", $overview);
        $this->assertStringContainsString('location="\'Balance sheet\'!A1"', $overview);
        $this->assertStringContainsString('location="\'Transactions\'!A1"', $overview);
        // every other sheet links back to the overview and has live totals
        for ($n = 2; $n <= substr_count($book, '<sheet '); $n++) {
            $this->assertStringContainsString('location="\'Overview\'!A1"', str_replace('&apos;', "'", $files["xl/worksheets/sheet$n.xml"]), "sheet $n");
        }
        $sales = $files['xl/worksheets/sheet6.xml'];
        $this->assertStringContainsString('Mango KC9012', $sales);
        $this->assertStringContainsString('<v>650.00</v>', $sales);
        $this->assertStringContainsString('SUM(D', $sales);
        $this->assertStringContainsString('dataBar', $sales);
        $this->assertStringContainsString('Balanced', $files['xl/worksheets/sheet3.xml']);
    }

    public function test_a_person_only_gets_the_sheets_they_may_see(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->userWith(['report_sales.view', 'stock.view']);
        $this->get(route('reports.index'))->assertOk()->assertSee('Enterprise report (Excel)');
        $files = $this->sheets($this->get(route('reports.enterprise'))->assertOk()->getContent());
        $book = $files['xl/workbook.xml'];
        $this->assertSame(3, substr_count($book, '<sheet '));
        $this->assertStringContainsString('name="Sales"', $book);
        $this->assertStringContainsString('name="Stock"', $book);
        $this->assertStringNotContainsString('Profit and loss', $book);
        // no stock value without its switch
        $this->assertStringNotContainsString('Worth', $files['xl/worksheets/sheet3.xml']);

        $this->userWith(['customer.view']);
        $this->get(route('reports.enterprise'))->assertForbidden();
    }
}
