<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountType;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\LabTest;
use App\Models\Payroll;
use App\Models\Recipe;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AssetService;
use App\Services\Ledger;
use App\Services\ProductionService;
use App\Services\PurchaseService;
use App\Services\Rates;
use App\Services\SaleService;
use App\Services\Sequence;
use App\Services\Stock;
use App\Services\StockDocService;
use App\Support\Num;
use App\Support\PartyCodes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Made-up but believable data for the public demo (karkhana.fida.af): a small paint and cleaning
 * products factory with four months of purchases, production, lab tests, sales, money, expenses
 * and salaries, ending today. Everything goes through the same services the screens use, so every
 * report, balance and statement adds up.
 *
 *   php artisan db:seed                                         (the starting records first)
 *   php artisan db:seed --class="Database\Seeders\DemoSeeder"
 *
 * Never run on a client's site: the names, figures and people are invented.
 */
class DemoSeeder extends Seeder
{
    private CarbonImmutable $start;

    private CarbonImmutable $today;

    /** @var array<string, Account> */
    private array $a = [];

    /** @var array<string, Item> */
    private array $items = [];

    /** @var array<string, int> */
    private array $wh = [];

    /** @var array<string, Recipe> */
    private array $recipes = [];

    /** @var list<Account> */
    private array $customers = [];

    /** @var list<Account> */
    private array $suppliers = [];

    /** @var list<Account> */
    private array $employees = [];

    public function run(): void
    {
        if (Setting::where('key', 'seed.demo')->exists()) {
            $this->command?->warn('The demo data is already there. Nothing was changed.');

            return;
        }
        mt_srand(20261205);
        $this->today = CarbonImmutable::today();
        $this->start = $this->today->subMonthsNoOverflow(4)->startOfMonth();

        // the services write who did it; the demo administrator did
        if (! auth()->check() && ($admin = User::where('email', UserSeeder::EMAIL)->first())) {
            auth()->setUser($admin);
        }

        DB::transaction(function () {
            $this->company();
            $this->rates();
            $this->warehouses();
            $this->itemsAndRecipes();
            $this->accounts();
            $this->opening();
            $this->days();
            $this->openPapers();
            Setting::create(['key' => 'seed.demo', 'value' => now()->toDateTimeString()]);
        });

        // the shareholders' part of every ended month, and the monthly write-off of the machines
        for ($m = $this->start; $m->lt($this->today->startOfMonth()); $m = $m->addMonth()) {
            AssetService::runMonth($m->format('Y-m'));
        }
        \Illuminate\Support\Facades\Artisan::call('profit:distribute');

        app()->forgetInstance('erp.settings');
        $this->command?->info('Demo data loaded: '.$this->start->toDateString().' to '.$this->today->toDateString().'.');
    }

    // ------------------------------------------------------------------ the set-up

    private function company(): void
    {
        foreach ([
            'company_name' => 'Karkhana Demo Industries',
            'company_name_local' => 'صنایع نمونه کارخانه',
            'company_phone' => '+93 700 000 000',
            'company_email' => 'demo@fida.af',
            'company_address' => 'Industrial Park, Kabul, Afghanistan',
            'company_address_local' => 'پارک صنعتی، کابل، افغانستان',
            'invoice_note' => 'Demo company: every name and figure here is invented.',
        ] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    private function rates(): void
    {
        $afn = $this->currency('AFN');
        $pkr = $this->currency('PKR');
        $r = [70.40, 281.0];
        for ($d = $this->start->subDays(7); $d->lte($this->today); $d = $d->addWeek()) {
            $r[0] = round($r[0] + mt_rand(-40, 45) / 100, 2);
            $r[1] = round($r[1] + mt_rand(-60, 70) / 100, 2);
            ExchangeRate::updateOrCreate(['currency_id' => $afn, 'date' => $d->toDateString()], ['rate' => $r[0]]);
            ExchangeRate::updateOrCreate(['currency_id' => $pkr, 'date' => $d->toDateString()], ['rate' => $r[1]]);
        }
        Rates::forget();
    }

    private function warehouses(): void
    {
        Warehouse::query()->where('name', 'Main Warehouse')->update(['name' => 'Raw Materials Store', 'location' => 'Factory, block A']);
        $this->wh['raw'] = Warehouse::firstOrCreate(['name' => 'Raw Materials Store'], ['location' => 'Factory, block A', 'is_active' => true])->id;
        $this->wh['goods'] = Warehouse::firstOrCreate(['name' => 'Finished Goods Store'], ['location' => 'Factory, block B', 'is_active' => true])->id;
        $this->wh['shop'] = Warehouse::firstOrCreate(['name' => 'Kabul Showroom'], ['location' => 'Shar-e-Naw, Kabul', 'is_active' => true])->id;
    }

    private function itemsAndRecipes(): void
    {
        $cat = fn (string $name, string $type) => ItemCategory::firstOrCreate(['name' => $name, 'type' => $type])->id;
        $unit = fn (string $name) => Unit::firstOrCreate(['name' => $name], ['symbol' => strtolower($name)])->id;

        // key => [type, code, name, unit, category, avg cost (USD), sale price (USD), weight of one (kg), min stock]
        $rows = [
            'tio2' => ['raw', 'RM-001', 'Titanium dioxide', 'Kilogram', 'Raw materials', 2.90, 0, 1, 400],
            'caco3' => ['raw', 'RM-002', 'Calcium carbonate', 'Kilogram', 'Raw materials', 0.18, 0, 1, 1500],
            'acrylic' => ['raw', 'RM-003', 'Acrylic emulsion', 'Kilogram', 'Raw materials', 1.65, 0, 1, 600],
            'thick' => ['raw', 'RM-004', 'Thickener (HEC)', 'Kilogram', 'Raw materials', 6.20, 0, 1, 40],
            'sles' => ['raw', 'RM-005', 'SLES 70%', 'Kilogram', 'Raw materials', 1.45, 0, 1, 500],
            'soda' => ['raw', 'RM-006', 'Caustic soda', 'Kilogram', 'Raw materials', 0.55, 0, 1, 150],
            'salt' => ['raw', 'RM-007', 'Industrial salt', 'Kilogram', 'Raw materials', 0.08, 0, 1, 300],
            'perfume' => ['raw', 'RM-008', 'Perfume (lemon)', 'Kilogram', 'Raw materials', 9.50, 0, 1, 20],
            'colour' => ['raw', 'RM-009', 'Colour pigment', 'Kilogram', 'Raw materials', 7.80, 0, 1, 20],
            'can20' => ['raw', 'PK-001', 'Plastic can 20 kg', 'Piece', 'Packing materials', 0.95, 0, 0.9, 300],
            'bucket4' => ['raw', 'PK-002', 'Plastic bucket 4 kg', 'Piece', 'Packing materials', 0.38, 0, 0.25, 400],
            'bottle5' => ['raw', 'PK-003', 'Bottle 5 litre', 'Piece', 'Packing materials', 0.30, 0, 0.18, 500],
            'bottle1' => ['raw', 'PK-004', 'Bottle 1 litre', 'Piece', 'Packing materials', 0.11, 0, 0.05, 1000],
            'carton' => ['raw', 'PK-005', 'Carton 12 bottles', 'Piece', 'Packing materials', 0.42, 0, 0.4, 200],
            'paint20' => ['product', 'FP-001', 'Wall paint white 20 kg', 'Can', 'Finished products', 0, 34.00, 20, 60],
            'paint4' => ['product', 'FP-002', 'Wall paint white 4 kg', 'Can', 'Finished products', 0, 7.60, 4, 100],
            'dish5' => ['product', 'FP-003', 'Dish wash liquid 5 L', 'Bottle', 'Finished products', 0, 4.40, 5, 120],
            'floor1' => ['product', 'FP-004', 'Floor cleaner lemon 1 L', 'Bottle', 'Finished products', 0, 1.15, 1, 300],
        ];
        foreach ($rows as $key => [$type, $code, $name, $unitName, $category, $cost, $price, $weight, $min]) {
            $this->items[$key] = Item::create([
                'type' => $type, 'code' => $code, 'name' => $name, 'unit_id' => $unit($unitName),
                'item_category_id' => $cat($category, $type), 'avg_cost' => $cost, 'sale_price' => $price,
                'min_stock' => $min, 'packing' => $type === 'product' ? $unitName.' '.$weight.($weight >= 4 ? ' kg' : ' L') : null,
                'is_active' => true,
            ]);
            $this->weight[$key] = $weight;
        }

        // product => [name, method, pack weight, extra cost per unit, shelf life, [material => qty per unit]]
        $recipes = [
            'paint20' => ['Wall paint white, 20 kg can', 'liquid', 20, 0.80, 24, ['tio2' => 2.4, 'caco3' => 7.0, 'acrylic' => 4.2, 'thick' => 0.12, 'can20' => 1]],
            'paint4' => ['Wall paint white, 4 kg bucket', 'liquid', 4, 0.22, 24, ['tio2' => 0.48, 'caco3' => 1.4, 'acrylic' => 0.84, 'thick' => 0.025, 'bucket4' => 1]],
            'dish5' => ['Dish wash liquid, 5 litre', 'liquid', 5, 0.25, 18, ['sles' => 0.75, 'soda' => 0.08, 'salt' => 0.15, 'perfume' => 0.01, 'colour' => 0.002, 'bottle5' => 1]],
            'floor1' => ['Floor cleaner lemon, 1 litre', 'liquid', 1, 0.06, 18, ['sles' => 0.09, 'soda' => 0.01, 'perfume' => 0.004, 'colour' => 0.001, 'bottle1' => 1, 'carton' => 0.0834]],
        ];
        foreach ($recipes as $product => [$name, $method, $pack, $extra, $life, $lines]) {
            $recipe = Recipe::create([
                'item_id' => $this->items[$product]->id, 'name' => $name, 'method' => $method, 'pack_weight' => $pack,
                'extra_cost' => $extra, 'shelf_life_months' => $life, 'is_active' => true,
            ]);
            foreach ($lines as $item => $qty) {
                $recipe->lines()->create(['item_id' => $this->items[$item]->id, 'qty' => $qty]);
            }
            $this->recipes[$product] = $recipe->load(['lines.item', 'item']);
        }
    }

    /** @var array<string, float> */
    private array $weight = [];

    private function accounts(): void
    {
        $this->a['cash'] = Account::ofType('cash')->where('currency_id', Rates::base()->id)->firstOrFail();
        $this->a['cash_afn'] = Account::ofType('cash')->where('currency_id', $this->currency('AFN'))->firstOrFail();
        $this->a['cash_pkr'] = Account::ofType('cash')->where('currency_id', $this->currency('PKR'))->firstOrFail();
        $this->a['bank'] = $this->make('bank', 'Demo Bank', 'USD', ['bank_account_number' => '0000-1111-2222']);
        $this->a['bank_afn'] = $this->make('bank', 'Demo Bank', 'AFN', ['bank_account_number' => '0000-1111-3333']);
        $this->a['sarafi'] = $this->make('sarafi', 'Sarai Shahzada Sarafi', 'USD', [], '+93 700 100 200');
        $this->a['sarafi_pkr'] = $this->make('sarafi', 'Peshawar Exchange', 'PKR', [], '+92 300 000 0000');

        foreach ([
            ['Ahmad Shah Trading', 'USD', 'Wholesaler', 'Mandawi, Kabul', '+93 701 111 001'],
            ['Baran Construction', 'USD', 'Factory', 'Darulaman Road, Kabul', '+93 701 111 002'],
            ['Herat Paint House', 'USD', 'Distributor', 'Herat city', '+93 701 111 003'],
            ['Mazar Home Store', 'AFN', 'Retailer', 'Mazar-i-Sharif', '+93 701 111 004'],
            ['Kandahar Cleaning Supplies', 'AFN', 'Distributor', 'Kandahar city', '+93 701 111 005'],
            ['Khurshid Supermarket', 'AFN', 'Retailer', 'Karte Se, Kabul', '+93 701 111 006'],
            ['Jalalabad Builders', 'USD', 'Wholesaler', 'Jalalabad', '+93 701 111 007'],
            ['Pamir Hotels', 'AFN', 'Factory', 'Wazir Akbar Khan, Kabul', '+93 701 111 008'],
            ['Nangarhar Traders', 'AFN', 'Wholesaler', 'Jalalabad', '+93 701 111 009'],
            ['Tajik Border Export', 'USD', 'Export', 'Sher Khan Bandar', '+93 701 111 010'],
        ] as [$name, $cur, $category, $address, $phone]) {
            $this->customers[] = $this->make('customer', $name, $cur, ['category' => $category], $phone, $address, $name);
        }
        foreach ([
            ['Karachi Chemicals Ltd', 'PKR', 'Karachi, Pakistan'],
            ['Lahore Packaging Co', 'PKR', 'Lahore, Pakistan'],
            ['Dubai Pigments FZE', 'USD', 'Jebel Ali, UAE'],
            ['Kabul Plastic Industries', 'AFN', 'Industrial Park, Kabul'],
            ['Global Polymers Trading', 'USD', 'Mersin, Turkey'],
        ] as $n => [$name, $cur, $address]) {
            $supplier = $this->make('supplier', $name, $cur, [], '+93 702 222 00'.($n + 1), $address, $name);
            $supplier->update(['supplier_kind' => str_contains($address, 'Kabul') ? 'internal' : 'external']);
            $this->suppliers[] = $supplier;
        }
        foreach ([
            ['Mohammad Karim', 'Production Manager', 32000],
            ['Zahra Ahmadi', 'Lab Manager', 26000],
            ['Abdul Wali', 'Accountant', 24000],
            ['Gul Agha', 'Machine Operator', 15000],
            ['Hamid Noori', 'Machine Operator', 15000],
            ['Sadiq Rahimi', 'Driver', 13000],
        ] as [$name, $job, $salary]) {
            $this->employees[] = $this->make('employee', $name, 'AFN', ['job_title' => $job, 'salary' => $salary, 'join_date' => $this->start->subYear()->toDateString()]);
        }
        $this->a['owner1'] = $this->make('shareholder', 'Founder One', 'USD', ['share_percent' => 60]);
        $this->a['owner2'] = $this->make('shareholder', 'Founder Two', 'USD', ['share_percent' => 40]);
        $this->a['loan'] = $this->make('liability', 'Machinery loan', 'USD', [], null, null, 'Demo Bank');
        $this->a['keeper'] = $this->make('warehouse_manager', 'Nasir Store Keeper', 'AFN', [], '+93 703 333 001');
    }

    private function opening(): void
    {
        $d = $this->start->toDateString();
        $opening = Account::system('opening');
        $put = function (Account $account, string $side, float $amount) use ($d, $opening) {
            $amount = Num::money($amount);
            $base = Rates::toBase($amount, $account->currency_id, $d);
            Ledger::post('opening', $d, 'Opening balance: '.$account->name, [
                ['account' => $account, $side => $amount, 'base' => $base],
                ['account' => $opening, ($side === 'debit' ? 'credit' : 'debit') => $base],
            ], $account);
        };
        // money the company starts with, the owners' capital and the loan
        $put($this->a['cash'], 'debit', 18000);
        $put($this->a['cash_afn'], 'debit', 650000);
        $put($this->a['cash_pkr'], 'debit', 400000);
        $put($this->a['bank'], 'debit', 42000);
        $put($this->a['bank_afn'], 'debit', 900000);
        $put($this->a['sarafi'], 'debit', 6500);
        $put($this->a['owner1'], 'credit', 90000);
        $put($this->a['owner2'], 'credit', 60000);
        $put($this->a['loan'], 'credit', 25000);
        // a few customers already owed us, one supplier was owed
        $put($this->customers[0], 'debit', 2400);
        $put($this->customers[3], 'debit', 85000);
        $put($this->customers[5], 'debit', 42000);
        $put($this->suppliers[0], 'credit', 650000);

        AssetService::create(['name' => 'Paint mixer 1000 L', 'class' => 'fixed', 'kind' => 'tangible', 'category' => 'Machinery', 'purchase_date' => $d, 'cost' => 18500, 'currency_id' => Rates::base()->id, 'life_months' => 120]);
        AssetService::create(['name' => 'Liquid filling machine', 'class' => 'fixed', 'kind' => 'tangible', 'category' => 'Machinery', 'purchase_date' => $d, 'cost' => 9800, 'currency_id' => Rates::base()->id, 'life_months' => 96]);
        AssetService::create(['name' => 'Delivery truck', 'class' => 'fixed', 'kind' => 'tangible', 'category' => 'Vehicles', 'purchase_date' => $d, 'cost' => 21000, 'currency_id' => Rates::base()->id, 'life_months' => 84]);

        // opening stock: materials in the raw store, some goods ready in the goods store
        $lines = [];
        foreach (['tio2' => 900, 'caco3' => 3000, 'acrylic' => 1500, 'thick' => 60, 'sles' => 1200, 'soda' => 300, 'salt' => 600, 'perfume' => 30, 'colour' => 25, 'can20' => 500, 'bucket4' => 800, 'bottle5' => 900, 'bottle1' => 2000, 'carton' => 250] as $key => $qty) {
            $lines[] = ['item_id' => $this->items[$key]->id, 'qty' => $qty, 'unit_cost' => $this->items[$key]->avg_cost, 'batch_no' => 'OPEN-'.$this->start->format('ym')];
        }
        StockDocService::create(['type' => 'opening', 'date' => $d, 'warehouse_id' => $this->wh['raw'], 'notes' => 'Opening stock', 'lines' => $lines]);
        $goods = [];
        foreach (['paint20' => [80, 22.40], 'paint4' => [150, 4.95], 'dish5' => [200, 2.30], 'floor1' => [400, 0.52]] as $key => [$qty, $cost]) {
            $goods[] = ['item_id' => $this->items[$key]->id, 'qty' => $qty, 'unit_cost' => $cost, 'batch_no' => 'OPEN-'.$this->start->format('ym'), 'mfg_date' => $d, 'expiry_date' => $this->start->addMonths(18)->toDateString()];
        }
        StockDocService::create(['type' => 'opening', 'date' => $d, 'warehouse_id' => $this->wh['goods'], 'notes' => 'Opening stock', 'lines' => $goods]);
    }

    // ------------------------------------------------------------------ four months of work, day by day

    private function days(): void
    {
        $day = 0;
        for ($d = $this->start; $d->lte($this->today); $d = $d->addDay()) {
            $date = $d->toDateString();
            if ($d->isFriday()) {   // the weekly holiday
                continue;
            }
            $day++;

            if ($day % 6 === 2) {
                $this->purchase($date);
            }
            $this->produce($date);
            if ($day % 2 === 0) {
                $this->produce($date);
            }
            foreach (range(1, mt_rand(1, 3)) as $_) {
                $this->sell($date);
            }
            if ($day % 3 === 0) {
                $this->collect($date);
            }
            if ($day % 4 === 1) {
                $this->paySupplier($date);
            }
            if ($day % 6 === 1) {
                $this->expense($date, 'Fuel and generator', mt_rand(80, 220) * 100, 'cash_afn');
            }
            if ($day % 5 === 3) {
                $this->expense($date, 'Transport and delivery', mt_rand(30, 90) * 100, 'cash_afn');
            }
            if ($day % 8 === 4) {
                $this->expense($date, ['Loading and labour', 'Food and hospitality', 'Office supplies', 'Repair and maintenance', 'Cleaning and security'][mt_rand(0, 4)], mt_rand(15, 60) * 100, 'cash_afn');
            }
            if ($day % 7 === 6) {
                $this->transfer($date);
            }
            if ($d->day === 1 || ($d->day === 2 && $d->subDay()->isFriday())) {
                $this->expense($date, 'Rent', 1200, 'bank', 'Factory rent '.$d->format('F Y'));
            }
            if ($d->day === 5 || ($d->day === 6 && $d->subDay()->isFriday())) {
                $this->expense($date, 'Electricity', mt_rand(38, 62) * 1000, 'bank_afn', 'Electricity bill '.$d->subMonth()->format('F Y'));
                $this->expense($date, 'Phone and internet', 4500, 'cash_afn');
            }
            if ($d->day === 15 && $d->month % 2 === 0) {
                $this->loanPayment($date);
            }
            if ($d->day === 28 || ($d->isLastOfMonth() && $d->day < 28)) {
                $this->payroll($d);
            }
        }
    }

    private function purchase(string $date): void
    {
        // buy what is getting low; the paint materials and the cleaning materials come from different places
        $low = collect($this->items)->filter(fn (Item $i) => $i->type === 'raw'
            && Num::cmp(Stock::onHand($i->id, $this->wh['raw']), Num::mul($i->min_stock, 3)) < 0)->keys()->all();
        if (! $low) {
            return;
        }
        $from = [
            'tio2' => 2, 'colour' => 2, 'acrylic' => 4, 'thick' => 4, 'caco3' => 3, 'sles' => 0, 'soda' => 0, 'salt' => 3, 'perfume' => 2,
            'can20' => 3, 'bucket4' => 3, 'bottle5' => 1, 'bottle1' => 1, 'carton' => 1,
        ];
        foreach (collect($low)->groupBy(fn ($k) => $from[$k]) as $n => $keys) {
            $supplier = $this->suppliers[$n];
            $rate = Rates::rate($supplier->currency_id, $date);
            $lines = [];
            foreach ($keys as $key) {
                $item = $this->items[$key];
                $usd = (float) $item->avg_cost ?: 1;
                $lines[] = [
                    'item_id' => $item->id,
                    'qty' => (int) ceil($item->min_stock * mt_rand(50, 70) / 10),
                    'price' => round($usd * (float) $rate * mt_rand(95, 106) / 100, $supplier->currency_id === Rates::base()->id ? 2 : 0),
                    'batch_no' => strtoupper(substr($key, 0, 3)).'-'.date('ymd', strtotime($date)),
                ];
            }
            $abroad = in_array($n, [0, 1, 2, 4], true);
            // what arrives from abroad is tested at the gate
            if ($abroad) {
                $first = $lines[0];
                $ok = mt_rand(1, 12) > 1;
                LabTest::create([
                    'number' => Sequence::next('QC'), 'date' => $date, 'subject' => 'raw', 'item_id' => $first['item_id'], 'batch_no' => $first['batch_no'],
                    'results' => [['parameter' => 'Appearance', 'standard' => 'As the sample', 'result' => $ok ? 'As the sample' : 'Darker than the sample', 'ok' => $ok],
                        ['parameter' => 'Moisture (%)', 'standard' => '<= 0.5', 'result' => number_format(mt_rand(1, 5) / 10, 1), 'ok' => true]],
                    'status' => $ok ? 'passed' : 'failed', 'tested_by' => 'Zahra Ahmadi (Lab Manager)', 'created_by' => auth()->id(),
                    'notes' => $ok ? null : 'Supplier told; used after a second check.',
                ]);
            }
            if ($abroad && (float) Ledger::balance($this->a['sarafi']->id) < 2000) {
                $this->money('transfer', $date, $this->a['sarafi'], $this->a['bank'], 5000, 'Dollars put with the sarafi for customs', 'HW-'.mt_rand(1000, 9999));
            }
            PurchaseService::create([
                'type' => 'invoice', 'date' => $date, 'supplier_id' => $supplier->id, 'warehouse_id' => $this->wh['raw'],
                'supplier_invoice_no' => 'INV-'.mt_rand(10000, 99999), 'lines' => $lines, 'received' => true,
                'costs' => array_values(array_filter([
                    ['name' => 'Transport', 'amount' => $abroad ? mt_rand(250, 600) : mt_rand(40, 90) * 100, 'paid_from_id' => $abroad ? $this->a['cash']->id : $this->a['cash_afn']->id],
                    $abroad ? ['name' => 'Customs and clearance', 'amount' => mt_rand(300, 900), 'paid_from_id' => $this->a['sarafi']->id] : null,
                ])),
            ]);
        }
    }

    private function produce(string $date): void
    {
        // make what is shortest in the goods store
        $product = collect(array_keys($this->recipes))->sortBy(fn ($k) => (float) Stock::onHand($this->items[$k]->id, $this->wh['goods']) / max(1, $this->items[$k]->min_stock))->first();
        if (Num::cmp(Stock::onHand($this->items[$product]->id, $this->wh['goods']), Num::mul($this->items[$product]->min_stock, 4)) > 0) {
            return;   // the store is full enough
        }
        $qty = ['paint20' => mt_rand(8, 14) * 10, 'paint4' => mt_rand(15, 25) * 10, 'dish5' => mt_rand(15, 25) * 10, 'floor1' => mt_rand(40, 70) * 12][$product];
        $recipe = $this->recipes[$product];
        foreach (ProductionService::needs($recipe, $qty, $this->wh['raw']) as $need) {
            if (! $need['enough']) {
                $qty = (int) floor($qty / 2);
                break;
            }
        }
        if ($qty < 10 || collect(ProductionService::needs($recipe, $qty, $this->wh['raw']))->contains('enough', false)) {
            return;
        }
        $batch = ProductionService::create([
            'recipe_id' => $recipe->id, 'qty' => $qty, 'date' => $date, 'warehouse_id' => $this->wh['raw'], 'to_warehouse_id' => $this->wh['goods'],
        ]);

        // a check of the mix before it is filled, now and then
        if (mt_rand(1, 3) === 1) {
            LabTest::create([
                'number' => Sequence::next('QC'), 'date' => $date, 'subject' => 'semi', 'item_id' => $batch->item_id, 'batch_no' => $batch->batch_no,
                'production_batch_id' => $batch->id, 'stage' => str_starts_with($product, 'paint') ? 'Base mix before filling' : 'Liquid before bottling',
                'results' => [['parameter' => 'Mixing time (min)', 'standard' => '>= 30', 'result' => (string) mt_rand(30, 45), 'ok' => true],
                    ['parameter' => 'Lumps', 'standard' => 'None', 'result' => 'None', 'ok' => true]],
                'status' => 'passed', 'tested_by' => 'Zahra Ahmadi (Lab Manager)', 'created_by' => auth()->id(),
            ]);
        }

        // the lab tests nearly every batch; now and then one fails
        if (mt_rand(1, 10) <= 9) {
            $paint = str_starts_with($product, 'paint');
            $ok = mt_rand(1, 25) > 1;
            $results = $paint
                ? [['parameter' => 'Viscosity (KU)', 'standard' => '95 - 110', 'result' => (string) ($ok ? mt_rand(96, 108) : 118), 'ok' => $ok],
                    ['parameter' => 'Density (g/ml)', 'standard' => '1.35 - 1.50', 'result' => number_format(mt_rand(137, 148) / 100, 2), 'ok' => true],
                    ['parameter' => 'Whiteness', 'standard' => 'Matches the standard', 'result' => 'Matches', 'ok' => true]]
                : [['parameter' => 'pH', 'standard' => '6.5 - 8.0', 'result' => number_format($ok ? mt_rand(68, 78) / 10 : 8.6, 1), 'ok' => $ok],
                    ['parameter' => 'Active matter (%)', 'standard' => '>= 10', 'result' => (string) mt_rand(10, 14), 'ok' => true],
                    ['parameter' => 'Smell', 'standard' => 'Lemon, no off-smell', 'result' => 'Good', 'ok' => true]];
            $test = LabTest::create([
                'number' => Sequence::next('QC'), 'date' => $date, 'subject' => 'product', 'item_id' => $batch->item_id,
                'batch_no' => $batch->batch_no, 'production_batch_id' => $batch->id, 'results' => $results,
                'status' => $ok ? 'passed' : 'failed', 'tested_by' => 'Zahra Ahmadi (Lab Manager)',
                'notes' => $ok ? null : 'Adjusted and tested again on the next batch.', 'created_by' => auth()->id(),
            ]);
            $batch->update(['qc_status' => $test->status]);
        }
    }

    private function sell(string $date): void
    {
        // the bigger customers come more often
        $customer = $this->customers[min(9, (int) floor(pow(mt_rand(0, 1000) / 1000, 1.6) * 10))];
        $rate = (float) Rates::rate($customer->currency_id, $date);
        $usd = $customer->currency_id === Rates::base()->id;
        $warehouse = mt_rand(1, 6) === 1 ? $this->wh['shop'] : $this->wh['goods'];
        $lines = [];
        foreach (collect(['paint20', 'paint4', 'dish5', 'floor1'])->shuffle()->take(mt_rand(1, 3)) as $key) {
            $item = $this->items[$key];
            $have = (float) Stock::onHand($item->id, $warehouse);
            $want = ['paint20' => mt_rand(8, 45), 'paint4' => mt_rand(20, 90), 'dish5' => mt_rand(20, 80), 'floor1' => mt_rand(48, 240)][$key];
            $qty = (int) min($want, floor($have));
            if ($qty < 1) {
                continue;
            }
            $price = (float) $item->sale_price * $rate * mt_rand(96, 104) / 100;
            $lines[] = ['item_id' => $item->id, 'qty' => $qty, 'price' => $usd ? round($price, 2) : round($price / 5) * 5];
        }
        if (! $lines) {
            // the showroom is empty: send it goods from the store
            if ($warehouse === $this->wh['shop']) {
                $this->restockShop($date);
            }

            return;
        }
        $total = array_sum(array_map(fn ($l) => $l['qty'] * $l['price'], $lines));
        $discount = mt_rand(1, 5) === 1 ? ($usd ? round($total * 0.02, 2) : round($total * 0.02 / 10) * 10) : 0;
        $pays = mt_rand(1, 10);
        $received = $pays <= 3 ? $total - $discount : ($pays <= 5 ? round(($total - $discount) * mt_rand(3, 6) / 10, $usd ? 2 : -1) : 0);
        SaleService::create([
            'type' => 'invoice', 'date' => $date, 'customer_id' => $customer->id, 'warehouse_id' => $warehouse,
            'lines' => $lines, 'discount' => $discount, 'received' => $received,
            'received_in_id' => $received > 0 ? ($usd ? $this->a['cash']->id : $this->a['cash_afn']->id) : null,
            'driver' => mt_rand(1, 3) === 1 ? 'Sadiq Rahimi' : null,
        ]);
    }

    private function restockShop(string $date): void
    {
        $lines = [];
        foreach (['paint20' => 20, 'paint4' => 40, 'dish5' => 40, 'floor1' => 96] as $key => $qty) {
            $qty = (int) min($qty, floor((float) Stock::onHand($this->items[$key]->id, $this->wh['goods']) / 3));
            if ($qty > 0) {
                $lines[] = ['item_id' => $this->items[$key]->id, 'qty' => $qty];
            }
        }
        if ($lines) {
            StockDocService::create(['type' => 'transfer', 'date' => $date, 'warehouse_id' => $this->wh['goods'], 'to_warehouse_id' => $this->wh['shop'], 'notes' => 'Goods for the showroom', 'lines' => $lines]);
        }
    }

    private function collect(string $date): void
    {
        $balances = Ledger::balances(collect($this->customers)->pluck('id')->all());
        $owing = collect($this->customers)->filter(fn ($c) => Num::isPositive($balances[$c->id]['own'] ?? 0))->shuffle()->take(mt_rand(1, 2));
        foreach ($owing as $customer) {
            $usd = $customer->currency_id === Rates::base()->id;
            $amount = (float) $balances[$customer->id]['own'] * mt_rand(35, 90) / 100;
            $amount = $usd ? round($amount, -1) : round($amount, -3);
            if ($amount <= 0) {
                continue;
            }
            $into = $usd ? (mt_rand(0, 1) ? $this->a['bank'] : $this->a['cash']) : (mt_rand(0, 2) ? $this->a['cash_afn'] : $this->a['bank_afn']);
            $this->money('receipt', $date, $into, $customer, $amount, 'Received from '.$customer->name, mt_rand(0, 1) ? 'RC-'.mt_rand(1000, 9999) : null);
        }
    }

    private function paySupplier(string $date): void
    {
        $balances = Ledger::balances(collect($this->suppliers)->pluck('id')->all());
        $owed = collect($this->suppliers)->filter(fn ($s) => Num::isNegative($balances[$s->id]['own'] ?? 0))->sortBy(fn ($s) => (float) $balances[$s->id]['own'])->first();
        if (! $owed) {
            return;
        }
        $amount = -(float) $balances[$owed->id]['own'] * mt_rand(50, 100) / 100;
        $code = Currency::whereKey($owed->currency_id)->value('code');
        $from = ['PKR' => $this->a['sarafi_pkr'], 'AFN' => $this->a['bank_afn'], 'USD' => $this->a['bank']][$code];
        $amount = $code === 'USD' ? round($amount, -1) : round($amount, -3);
        // the PKR sarafi account is topped up with dollars sent through the main sarafi
        if ($code === 'PKR' && Num::cmp(Ledger::balance($from->id), $amount) < 0) {
            $cashPkr = (float) Ledger::balance($this->a['cash_pkr']->id);
            if ($cashPkr > 0) {
                $this->money('transfer', $date, $from, $this->a['cash_pkr'], $cashPkr, 'Cash rupees given to the sarafi', null);
            }
            $short = $amount - (float) Ledger::balance($from->id);
            if ($short > 0) {   // dollars from the bank, received as rupees in Peshawar
                $this->money('transfer', $date, $from, $this->a['bank'], round($short, -3) + 1000, 'Dollars sent to Peshawar Exchange', 'HW-'.mt_rand(1000, 9999));
            }
        }
        if ($amount > 0) {
            $this->money('payment', $date, $from, $owed, $amount, 'Paid to '.$owed->name, 'TT-'.mt_rand(10000, 99999));
        }
    }

    private function expense(string $date, string $category, float $amount, string $from, ?string $text = null): void
    {
        $account = Account::ofType('expense')->where('name', $category)->firstOrFail();
        $this->money('expense', $date, $this->a[$from], $account, $amount, $text ?? $category, null);
    }

    private function transfer(string $date): void
    {
        $sarafi = (float) Ledger::balance($this->a['sarafi']->id);
        if ($sarafi < 2500) {
            $this->money('transfer', $date, $this->a['sarafi'], $this->a['bank'], 5000, 'Dollars put with the sarafi for customs', 'HW-'.mt_rand(1000, 9999));
        }
        $cash = (float) Ledger::balance($this->a['cash']->id);
        if ($cash > 15000) {
            $this->money('transfer', $date, $this->a['bank'], $this->a['cash'], round($cash - 8000, -2), 'Cash deposited in the bank', 'DEP-'.mt_rand(100, 999));
        }
        $afn = (float) Ledger::balance($this->a['cash_afn']->id);
        if ($afn > 700000) {
            $this->money('transfer', $date, $this->a['bank_afn'], $this->a['cash_afn'], round($afn - 400000, -4), 'Afghani deposited in the bank', 'DEP-'.mt_rand(100, 999));
        }
    }

    private function loanPayment(string $date): void
    {
        $this->money('payment', $date, $this->a['bank'], $this->a['loan'], 2500, 'Machinery loan instalment', 'LN-'.date('ym', strtotime($date)));
    }

    /** Salaries of the month, then paid in cash a day later. */
    private function payroll(CarbonImmutable $d): void
    {
        $date = $d->toDateString();
        $payroll = Payroll::create(['period' => $d->format('Y-m'), 'date' => $date, 'status' => 'posted', 'created_by' => auth()->id()]);
        $entry = [];
        $expense = '0';
        foreach ($this->employees as $e) {
            $salary = Num::money($e->metaValue('salary'));
            $bonus = Num::money(mt_rand(1, 6) === 1 ? 2000 : 0);
            $net = Num::money(Num::add($salary, $bonus));
            $payroll->lines()->create(['employee_id' => $e->id, 'salary' => $salary, 'bonus' => $bonus, 'deduction' => 0, 'tax' => 0, 'net' => $net]);
            $base = Rates::toBase($net, $e->currency_id, $date);
            $entry[] = ['account' => $e, 'credit' => $net, 'base' => $base, 'memo' => 'Salary '.$d->format('Y-m')];
            $expense = Num::add($expense, $base);
        }
        array_unshift($entry, ['account' => Account::system('salaries'), 'debit' => Num::money($expense)]);
        Ledger::post('payroll', $date, 'Salaries of '.$d->format('Y-m'), $entry, $payroll);

        $payday = $d->addDay()->isFriday() ? $d->addDays(2) : $d->addDay();
        if ($payday->lte($this->today)) {
            foreach ($this->employees as $e) {
                $this->money('payment', $payday->toDateString(), $this->a['cash_afn'], $e, (float) Ledger::balance($e->id) * -1, 'Salary '.$d->format('F Y').': '.$e->name, null);
            }
        }
    }

    /** A few quotations and orders still open, so those screens are not empty. */
    private function openPapers(): void
    {
        $date = $this->today->subDays(2)->toDateString();
        foreach ([[1, 'quotation'], [2, 'order'], [6, 'quotation']] as [$n, $type]) {
            $c = $this->customers[$n];
            $rate = (float) Rates::rate($c->currency_id, $date);
            $usd = $c->currency_id === Rates::base()->id;
            SaleService::create(['type' => $type, 'date' => $date, 'customer_id' => $c->id, 'warehouse_id' => $this->wh['goods'], 'lines' => [
                ['item_id' => $this->items['paint20']->id, 'qty' => 120, 'price' => $usd ? 32.5 : round(32.5 * $rate, -1)],
                ['item_id' => $this->items['paint4']->id, 'qty' => 200, 'price' => $usd ? 7.25 : round(7.25 * $rate, -1)],
            ], 'notes' => 'Price valid for 15 days']);
        }
        PurchaseService::create(['type' => 'order', 'date' => $date, 'supplier_id' => $this->suppliers[4]->id, 'warehouse_id' => $this->wh['raw'], 'lines' => [
            ['item_id' => $this->items['acrylic']->id, 'qty' => 4000, 'price' => 1.58],
        ], 'notes' => 'Arrives in about three weeks']);
    }

    // ------------------------------------------------------------------ helpers

    /** Money in, money out, an expense or a transfer, as the money screens write it. */
    private function money(string $type, string $date, Account $money, Account $other, float $amount, string $text, ?string $reference): void
    {
        $amount = Num::money($amount);
        if (! Num::isPositive($amount)) {
            return;
        }
        $base = Rates::toBase($amount, $money->currency_id, $date);
        $otherAmount = $other->currency_id === $money->currency_id ? $amount
            : ($other->currency_id === Rates::base()->id ? $base : Rates::fromBase($base, $other->currency_id, $date));
        [$moneySide, $otherSide] = $type === 'receipt' ? ['debit', 'credit'] : ['credit', 'debit'];
        if ($type === 'transfer') {   // $money receives, $other gives
            [$moneySide, $otherSide] = ['debit', 'credit'];
        }
        $entry = Ledger::post($type, $date, $text, [
            ['account' => $money, $moneySide => $amount, 'base' => $base],
            ['account' => $other, $otherSide => $otherAmount, 'base' => $base],
        ]);
        if ($reference) {
            $entry->update(['reference' => $reference]);
        }
    }

    private function make(string $type, string $name, string $currency, array $meta = [], ?string $phone = null, ?string $address = null, ?string $company = null): Account
    {
        $account = new Account([
            'account_type_id' => AccountType::where('key', $type)->value('id'),
            'name' => $name, 'currency_id' => $this->currency($currency), 'phone' => $phone, 'address' => $address,
            'company' => $company, 'meta' => $meta ?: null, 'is_active' => true,
        ]);
        $account->party_code = PartyCodes::for($account);
        $account->save();

        return $account;
    }

    private function currency(string $code): int
    {
        return (int) Currency::where('code', $code)->value('id');
    }
}
