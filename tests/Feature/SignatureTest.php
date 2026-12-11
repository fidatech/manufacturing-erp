<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SaleService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureTest extends TestCase
{
    use RefreshDatabase;

    private function png(): UploadedFile
    {
        $image = imagecreatetruecolor(40, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 40, 160));
        $file = tempnam(sys_get_temp_dir(), 'sig').'.png';
        imagepng($image, $file);

        return new UploadedFile($file, 'signature.png', 'image/png', null, true);
    }

    public function test_each_paper_carries_the_signature_of_the_person_who_made_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seller = $this->userWith(['sales.manage', 'accounts.view', 'money.manage']);
        $other = $this->userWith(['sales.manage', 'accounts.view']);

        // anyone signs for themselves, from the menu
        $this->actingAs($seller)->get(route('dashboard'))->assertSee(route('signature.mine'));
        $this->get(route('signature.mine'))->assertOk()->assertSee('No signature yet');
        $this->post(route('signature.mine.update'), ['signature' => $this->png()])->assertSessionHas('success');
        $seller->refresh();
        $this->assertNotNull($seller->signature_path);
        Storage::disk('local')->assertExists($seller->signature_path);
        $this->get(route('signature.mine.picture'))->assertOk()->assertHeader('Content-Type', 'image/png');
        // but not for someone else
        $this->get(route('users.signature', ['id' => $other->id]))->assertForbidden();
        $this->post(route('users.signature.update', ['id' => $other->id]), ['signature' => $this->png()])->assertForbidden();
        $this->assertNull($other->fresh()->signature_path);

        $customer = $this->account('customer', 'Shaheer', 'USD');
        $item = Item::create(['type' => 'product', 'code' => 'P1', 'name' => 'Paint', 'unit_id' => \App\Models\Unit::first()->id, 'is_active' => true]);
        $quote = fn () => SaleService::create(['type' => 'quotation', 'date' => '2026-11-10', 'customer_id' => $customer->id, 'warehouse_id' => Warehouse::first()->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'price' => 5]]]);
        $signed = $quote();                       // made by the seller
        $this->actingAs($other);
        $unsigned = $quote();                     // made by someone with no signature

        $picture = $seller->signatureImage();
        $this->assertStringStartsWith('data:image/png;base64,', $picture);
        $this->get(route('sales.print', ['id' => $signed->id]))->assertOk()->assertSee($picture, false);
        $this->get(route('sales.print', ['id' => $unsigned->id]))->assertOk()->assertDontSee('data:image/png;base64,'.substr(base64_encode(Storage::disk('local')->get($seller->signature_path)), 0, 40), false)
            ->assertSee('امضا / مهر');   // the box is there, empty
        // a paper printed straight from its screen (a purchase / GRN): signed in the 'Prepared by' box
        $this->actingAs($seller);
        $supplier = $this->account('supplier', 'Kabul Plastic', 'USD');
        $grn = \App\Services\PurchaseService::create(['type' => 'invoice', 'date' => '2026-11-10', 'supplier_id' => $supplier->id, 'warehouse_id' => Warehouse::first()->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'price' => 2]], 'received' => true]);
        $this->admin();
        $this->get(route('purchases.show', ['id' => $grn->id, 'print' => 1]))->assertOk()->assertSee($picture, false)->assertSee('Signature / Stamp')->assertSee('Received by');

        // the administrator sets or removes anyone's
        $this->admin();
        $this->get(route('users.index'))->assertSee(route('users.signature', ['id' => $other->id]));
        $this->post(route('users.signature.update', ['id' => $other->id]), ['signature' => $this->png()])->assertSessionHas('success');
        $this->assertNotNull($other->fresh()->signature_path);
        $this->get(route('sales.print', ['id' => $unsigned->id]))->assertSee($other->fresh()->signatureImage(), false);
        $old = $seller->signature_path;
        $this->delete(route('users.signature.destroy', ['id' => $seller->id]))->assertSessionHas('success');
        $this->assertNull($seller->fresh()->signature_path);
        Storage::disk('local')->assertMissing($old);

        // a user who does not want to sign turns it off: no picture and no signature label on their papers
        $this->actingAs($other);
        $this->get(route('signature.mine'))->assertOk()->assertSee('Put the signature / stamp on the papers');
        $this->post(route('signature.mine.toggle'), ['signature_enabled' => 0])->assertSessionHas('success');
        $this->assertFalse($other->fresh()->signsPapers());
        $this->assertNull($other->fresh()->signatureImage());
        $this->get(route('sales.print', ['id' => $unsigned->id]))->assertOk()->assertDontSee('Signature / Stamp')->assertDontSee('data:image/png;base64,'.substr(base64_encode(Storage::disk('local')->get($other->fresh()->signature_path)), 0, 40), false);
        $bill = SaleService::create(['type' => 'quotation', 'date' => '2026-11-11', 'customer_id' => $customer->id, 'warehouse_id' => Warehouse::first()->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'price' => 5]], 'made_later' => 0]);
        $this->get(route('sales.print', ['id' => $bill->id]))->assertDontSee('امضا / مهر');
        $this->post(route('signature.mine.toggle'), ['signature_enabled' => 1]);
        $this->get(route('sales.print', ['id' => $unsigned->id]))->assertSee('Signature / Stamp')->assertSee($other->fresh()->signatureImage(), false);
        // the administrator can switch it for anyone
        $this->admin();
        $this->post(route('users.signature.toggle', ['id' => $other->id]), ['signature_enabled' => 0])->assertSessionHas('success');
        $this->assertFalse($other->fresh()->signsPapers());

        // delivery note and GRN: each box on or off in Company settings; off leaves the box and its label off
        \App\Models\Setting::updateOrCreate(['key' => 'paper.dn.received'], ['value' => '0']);
        app()->forgetInstance('erp.settings');
        $sale = SaleService::create(['type' => 'invoice', 'date' => '2026-11-12', 'customer_id' => $customer->id, 'warehouse_id' => Warehouse::first()->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'price' => 5]], 'made_later' => 1]);
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertOk()->assertDontSee('Received by')->assertSee('Signature / Stamp');
        $this->put(route('company.update'), ['company_name' => 'Kanozay', 'paper_dn_signature' => '0', 'paper_dn_received' => '1', 'paper_grn_signature' => '1', 'paper_grn_received' => '0']);
        // the signature / stamp off on the delivery note: 'received by' goes too
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertDontSee('Received by')->assertDontSee('Signature / Stamp');
        // ... also when the person who made it turned their signature off
        $this->put(route('company.update'), ['company_name' => 'Kanozay', 'paper_dn_signature' => '1', 'paper_dn_received' => '1', 'paper_grn_signature' => '1', 'paper_grn_received' => '0']);
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertSee('Received by')->assertSee('Signature / Stamp');
        \App\Models\User::find($sale->created_by)->forceFill(['signature_enabled' => false])->save();
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertDontSee('Received by')->assertDontSee('Signature / Stamp');
        \App\Models\User::find($sale->created_by)->forceFill(['signature_enabled' => true])->save();
        $this->put(route('company.update'), ['company_name' => 'Kanozay', 'paper_dn_signature' => '0', 'paper_dn_received' => '1', 'paper_grn_signature' => '1', 'paper_grn_received' => '0']);
        $this->get(route('purchases.show', ['id' => $grn->id, 'print' => 1]))->assertSee('Signature / Stamp')->assertDontSee('Received by');
        // the bill has its own lines only: no empty rows
        $this->assertSame(1, substr_count($this->get(route('sales.print', ['id' => $sale->id]))->getContent(), '<tr class="line">'));

        // the second switch on the signature page: delivery notes and GRNs only
        $this->put(route('company.update'), ['company_name' => 'Kanozay', 'paper_dn_signature' => '1', 'paper_dn_received' => '1', 'paper_grn_signature' => '1', 'paper_grn_received' => '1']);
        $maker = User::find($sale->created_by);
        $this->actingAs($maker)->get(route('signature.mine'))->assertSee('Delivery notes and GRNs');
        $this->post(route('signature.mine.toggle'), ['signature_on_delivery' => 0])->assertSessionHas('success');
        $this->assertFalse((bool) $maker->fresh()->signature_on_delivery);
        $this->admin();
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertOk()->assertDontSee('Received by')->assertDontSee('Signature / Stamp');
        $this->get(route('sales.print', ['id' => $sale->id]))->assertSee('امضا / مهر');   // the bill keeps it
        $grnMaker = User::find($grn->created_by);
        $grnMaker->forceFill(['signature_on_delivery' => false])->save();
        $this->get(route('purchases.show', ['id' => $grn->id, 'print' => 1]))->assertSee('Received by')->assertDontSee('Signature / Stamp');   // the GRN keeps 'received by'
        $grnMaker->forceFill(['signature_on_delivery' => true])->save();
        $this->post(route('users.signature.toggle', ['id' => $maker->id]), ['signature_on_delivery' => 1]);
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertSee('Received by')->assertSee('Signature / Stamp');
        // turned off in Company settings, 'received by' is off the quotation too
        \App\Models\Setting::updateOrCreate(['key' => 'paper.dn.received'], ['value' => '0']);
        app()->forgetInstance('erp.settings');
        $this->get(route('sales.print', ['id' => $signed->id]))->assertOk()->assertDontSee('Received by')->assertSee('Signature / Stamp');
        \App\Models\Setting::updateOrCreate(['key' => 'paper.dn.received'], ['value' => '1']);
        app()->forgetInstance('erp.settings');
        $this->get(route('sales.print', ['id' => $signed->id]))->assertSee('Received by');
        // every paper has Download PDF and Print on top
        $this->get(route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']))->assertSee('data-paper-download', false)->assertSee('js/paper.js', false);
        $this->get(route('purchases.show', ['id' => $grn->id, 'print' => 1]))->assertSee('data-paper-download', false);

        // only pictures
        $this->post(route('users.signature.update', ['id' => $seller->id]), ['signature' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('signature');

        // the demo: a picture every visitor would see cannot be put up
        config(['demo.enabled' => true]);
        $this->post(route('signature.mine.update'), ['signature' => $this->png()])->assertSessionHas('danger');
    }
}
