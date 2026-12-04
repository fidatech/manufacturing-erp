<?php

namespace App\Exports;

use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Reports\ReportController;
use App\Models\ProductionBatch;
use App\Models\User;
use App\Support\Access;
use App\Support\Num;
use App\Support\XlsxBook;
use App\Support\XlsxSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The whole business in one Excel file: an Overview with the key figures and a table of contents,
 * then one designed sheet per report. Figures come from the same code as the report screens
 * (they are read from what each screen shows), so the file and the screens always agree.
 * The key figures on the Overview are formulas pointing at the sheets they come from; every sheet links back.
 * A person only gets the sheets (and the money columns) their permissions allow.
 */
class EnterpriseReportXlsx
{
    private const OVERVIEW = 'Overview';

    /** kind of account => [sheet, what it shows] */
    private const STATEMENTS = [
        'customer' => ['Customer statements', 'Every customer: opening balance, every movement and the balance after it'],
        'supplier' => ['Supplier statements', 'Every supplier: opening balance, every movement and the balance after it'],
        'cash' => ['Cash box statements', 'Every cash box: money at the start, in, out and the balance after each'],
        'bank' => ['Bank statements', 'Every bank account: money at the start, in, out and the balance after each'],
        'sarafi' => ['Sarafi statements', 'Every sarafi account: opening balance, every movement and the balance after it'],
        'expense' => ['Expense statements', 'Every expense category: what was spent, line by line'],
        'income' => ['Income statements', 'Every income category: what came in, line by line'],
        'shareholder' => ['Shareholder statements', 'Every shareholder: money put in, taken out and profit shared'],
        'employee' => ['Employee statements', 'Every employee: salaries due and paid'],
        'liability' => ['Loan statements', 'Every loan and liability: opening balance and every movement'],
        'warehouse_manager' => ['Warehouse manager statements', 'Every warehouse manager: opening balance and every movement'],
    ];

    /** Lines of all statements in one file, at most (a shorter period gives the rest). */
    private const STATEMENT_LINES = 30000;

    private int $statementLines = 0;

    private string $from;

    private string $to;

    private string $base;

    private string $company;

    private bool $rtl;

    /** sheet title => [sheet, what it shows] */
    private array $sheets = [];

    /** key figure => [label, "'Sheet'!C9", value, money?, sheet] */
    private array $figures = [];

    public function __construct(private User $user, string $from, string $to)
    {
        $this->from = $from;
        $this->to = $to;
        $this->base = \App\Services\Rates::base()->code;
        $this->company = (string) (setting('company_name') ?: config('app.name'));
        $this->rtl = text_dir() === 'rtl';
    }

    public function bytes(): string
    {
        $can = fn (string $p) => Access::has($this->user, $p);
        // the report screens read the request: they get their own, and the real one comes back afterwards
        $request = app('request');
        try {
            $can('report_profit.view') && $this->profit();
            $can('report_balance.view') && $this->balanceSheet();
            $can('report_trial.view') && $this->trial();
            $can('report_cash.view') && $this->cash();
            $can('report_sales.view') && $this->sales();
            $can('report_purchases.view') && $this->purchases();
            $can('report_balances.view') && $this->owed();
            $can('stock.view') && $this->stock();
            $can('production.view') && $this->production();
            $can('report_transactions.view') && $this->transactions();
            // a statement sheet for every kind of account the person may see the statements of
            foreach (self::STATEMENTS as $type => [$title, $about]) {
                $can(Access::accountScreen($type).'.balance') && $this->statements($type, $title, $about);
            }
        } finally {
            app()->instance('request', $request);
        }

        return (new XlsxBook(array_merge([$this->overview()], array_column($this->sheets, 0))))->bytes();
    }

    // ------------------------------------------------------------------ building blocks

    /** What a report screen shows, as data (the same calculation as the screen). */
    private function screen(string $method, array $query = [], string $controller = ReportController::class): array
    {
        $request = Request::create('/', 'GET', $query);
        $request->setUserResolver(fn () => $this->user);
        app()->instance('request', $request);

        return app($controller)->{$method}($request)->getData();
    }

    private function period(): string
    {
        return __('From :from to :to', ['from' => fmt_date($this->from), 'to' => fmt_date($this->to)]);
    }

    /** A new sheet with its title band, the line under it and the link back to the Overview. Returns the sheet. */
    private function sheet(string $title, string $about, array $widths, string $when, bool $landscape = false): XlsxSheet
    {
        $x = new XlsxSheet(__($title), $this->rtl, $landscape);
        $last = XlsxSheet::column(count($widths));
        $x->widths($widths);
        $x->set('A1', __($title), 'title')->merge('A1:'.$last.'1', 'title')->height(1, 32);
        $x->set('A2', $this->company.'  ·  '.$when.'  ·  '.__('Amounts in :base', ['base' => $this->base]), 'subtitle')->merge('A2:'.$last.'2', 'subtitle')->height(2, 20);
        $x->set('A3', '← '.__('Overview'), 'link')->link('A3', __(self::OVERVIEW), 'A1', __('Back to the overview'));
        $x->height(3, 18);
        $this->sheets[$title] = [$x, $about];

        return $x;
    }

    /** A table: headings on $row, then one row per item. Returns the first and last data row. */
    private function table(XlsxSheet $x, int $row, array $heads, array $rows): array
    {
        foreach (array_values($heads) as $i => $head) {
            $x->set(XlsxSheet::column($i + 1).$row, __($head), 'head');
        }
        $x->height($row, 28);
        $first = $row + 1;
        $r = $first;
        foreach ($rows as $cells) {
            foreach (array_values($cells) as $i => $cell) {
                [$value, $style] = is_array($cell) ? $cell : [$cell, 'text'];
                $x->set(XlsxSheet::column($i + 1).$r, $value, $style, number: in_array($style, ['money', 'qty', 'money_bold', 'qty_bold', 'pct', 'center_num'], true));
            }
            $x->height($r, 18);
            $r++;
        }
        if ($rows === []) {
            $x->set('A'.$first, __('Nothing in this period.'), 'muted')->merge('A'.$first.':'.XlsxSheet::column(count($heads)).$first, 'muted');
            $r = $first + 1;
        }

        return [$first, $r - 1];
    }

    /** A total row: a label over the first columns, SUM formulas (or given formulas) under the others. */
    private function total(XlsxSheet $x, int $row, int $labelCols, int $cols, string $label, array $sums): void
    {
        $x->set('A'.$row, __($label), 'total_label');
        if ($labelCols > 1) {
            $x->merge('A'.$row.':'.XlsxSheet::column($labelCols).$row, 'total_label');
        }
        for ($c = $labelCols + 1; $c <= $cols; $c++) {
            $col = XlsxSheet::column($c);
            if (isset($sums[$col])) {
                [$formula, $value, $style] = $sums[$col] + [2 => 'total_money'];
                $x->formula($col.$row, $formula, $value, $style);
            } else {
                $x->set($col.$row, null, 'total_blank');
            }
        }
        $x->height($row, 22);
    }

    private function figure(string $key, string $label, string $sheet, string $cell, string $value, bool $money = true): void
    {
        $this->figures[$key] = [$label, "'".str_replace("'", "''", XlsxSheet::sheetName(__($sheet)))."'!".$cell, $value, $money, $sheet];
    }

    private function sum(iterable $values): string
    {
        return Num::money(Num::sum(collect($values)->all()));
    }

    // ------------------------------------------------------------------ the sheets

    private function profit(): void
    {
        $d = $this->screen('profit', ['from' => $this->from, 'to' => $this->to]);
        $x = $this->sheet('Profit and loss', 'What we earned, what it cost and what is left', [44, 20, 20], $this->period());
        $r = 5;
        $x->set('A'.$r, __('Income'), 'section')->merge('A'.$r.':C'.$r, 'section');
        [$f, $l] = $this->table($x, $r + 1, ['Account', 'Amount', 'Share of income'], $d['income']->map(fn ($i) => [$i['name'], [Num::money($i['amount']), 'money'], [Num::isZero($d['incomeTotal']) ? 0 : round((float) $i['amount'] / (float) $d['incomeTotal'], 4), 'pct']])->all());
        $r = $l + 1;
        $this->total($x, $r, 1, 3, 'Total income', ['B' => ['SUM(B'.$f.':B'.$l.')', $d['incomeTotal']], 'C' => ['IF(B'.$r.'=0,0,1)', '1', 'total_pct']]);
        $incomeRow = $r;
        $x->bars('B'.$f.':B'.$l);
        $r += 2;
        $x->set('A'.$r, __('Cost of goods sold'), 'text_bold');
        $x->set('B'.$r, $d['cogs'], 'money_bold', number: true);
        $x->formula('C'.$r, 'IF(B'.$incomeRow.'=0,0,B'.$r.'/B'.$incomeRow.')', null, 'pct');
        $cogsRow = $r;
        $r++;
        $x->set('A'.$r, __('Gross profit'), 'total_label');
        $x->formula('B'.$r, 'B'.$incomeRow.'-B'.$cogsRow, $d['gross'], 'total_money');
        $x->formula('C'.$r, 'IF(B'.$incomeRow.'=0,0,B'.$r.'/B'.$incomeRow.')', null, 'total_pct');
        $grossRow = $r;
        $r += 2;
        $x->set('A'.$r, __('Expenses'), 'section')->merge('A'.$r.':C'.$r, 'section');
        [$f, $l] = $this->table($x, $r + 1, ['Account', 'Amount', 'Share of income'], $d['expenses']->map(fn ($e) => [$e['name'], [Num::money($e['amount']), 'money'], [Num::isZero($d['incomeTotal']) ? 0 : round((float) $e['amount'] / (float) $d['incomeTotal'], 4), 'pct']])->all());
        $r = $l + 1;
        $this->total($x, $r, 1, 3, 'Total expenses', ['B' => ['SUM(B'.$f.':B'.$l.')', $d['expenseTotal']], 'C' => ['IF(B'.$incomeRow.'=0,0,B'.$r.'/B'.$incomeRow.')', null, 'total_pct']]);
        $x->bars('B'.$f.':B'.$l, 'FFF87171');
        $expenseRow = $r;
        $r += 2;
        $x->set('A'.$r, __('Net profit'), 'total_label');
        $x->formula('B'.$r, 'B'.$grossRow.'-B'.$expenseRow, $d['net'], 'total_money');
        $x->formula('C'.$r, 'IF(B'.$incomeRow.'=0,0,B'.$r.'/B'.$incomeRow.')', null, 'total_pct');
        $x->when('B'.$r, '$B$'.$r.'<0', 'bad');
        $x->height($r, 26);

        $this->figure('income', 'Income', 'Profit and loss', 'B'.$incomeRow, $d['incomeTotal']);
        $this->figure('gross', 'Gross profit', 'Profit and loss', 'B'.$grossRow, $d['gross']);
        $this->figure('expenses', 'Expenses', 'Profit and loss', 'B'.$expenseRow, $d['expenseTotal']);
        $this->figure('net', 'Net profit', 'Profit and loss', 'B'.$r, $d['net']);
    }

    private function balanceSheet(): void
    {
        $d = $this->screen('balanceSheet', ['to' => $this->to]);
        $x = $this->sheet('Balance sheet', 'What the company has, owes and what belongs to the owners', [6, 40, 20, 20], __('On :date', ['date' => fmt_date($this->to)]));
        $r = 5;
        $totalRows = [];
        foreach (['asset' => 'What we have (assets)', 'liability' => 'What we owe (liabilities)', 'equity' => 'Owners (equity)'] as $nature => $heading) {
            $x->set('A'.$r, __($heading), 'section')->merge('A'.$r.':D'.$r, 'section');
            $r++;
            $groupRows = [];
            foreach ($d['sections'][$nature] as $group) {
                $x->set('A'.$r, null, 'text');
                $x->set('B'.$r, $group['name'], 'text_bold');
                $x->set('C'.$r, null, 'text');
                $groupRow = $r;
                $r++;
                $first = $r;
                foreach ($group['members'] as $member) {
                    $x->set('A'.$r, null, 'text');
                    $x->set('B'.$r, '   '.$member['name'], 'text');
                    $x->set('C'.$r, $member['amount'], 'money', number: true);
                    $x->set('D'.$r, null, 'text');
                    $r++;
                }
                $x->formula('D'.$groupRow, $r > $first ? 'SUM(C'.$first.':C'.($r - 1).')' : '0', $group['amount'], 'money_bold');
                $groupRows[] = 'D'.$groupRow;
            }
            if ($nature === 'equity') {
                $x->set('A'.$r, null, 'text');
                $x->set('B'.$r, __('Profit not yet shared'), 'text_bold');
                $x->set('C'.$r, null, 'text');
                $x->set('D'.$r, $d['profit'], 'money_bold', number: true);
                $groupRows[] = 'D'.$r;
                $r++;
            }
            $this->total($x, $r, 3, 4, ['asset' => 'Total assets', 'liability' => 'Total liabilities', 'equity' => 'Total equity'][$nature], [
                'D' => [$groupRows ? implode('+', $groupRows) : '0', $d['totals'][$nature]],
            ]);
            $totalRows[$nature] = $r;
            $r += 2;
        }
        $x->set('A'.$r, __('Liabilities + equity'), 'total_label')->merge('A'.$r.':C'.$r, 'total_label');
        $x->formula('D'.$r, 'D'.$totalRows['liability'].'+D'.$totalRows['equity'], Num::money(Num::add($d['totals']['liability'], $d['totals']['equity'])), 'total_money');
        $r++;
        $x->set('A'.$r, __('Check'), 'label')->merge('A'.$r.':C'.$r, 'label');
        $x->formula('D'.$r, 'IF(ROUND(D'.$totalRows['asset'].'-D'.($r - 1).',2)=0,"'.str_replace('"', '""', __('Balanced')).'","'.str_replace('"', '""', __('Not balanced')).'")', $d['balanced'] ? __('Balanced') : __('Not balanced'), $d['balanced'] ? 'good' : 'bad', text: true);

        $this->figure('assets', 'Total assets', 'Balance sheet', 'D'.$totalRows['asset'], $d['totals']['asset']);
    }

    private function trial(): void
    {
        $d = $this->screen('trial', ['to' => $this->to]);
        $x = $this->sheet('Trial balance', 'Every account with its debit or credit balance', [16, 40, 22, 16, 18, 18], __('On :date', ['date' => fmt_date($this->to)]));
        $rows = $d['rows']->map(fn ($a) => [
            [$a->code, 'center'], $a->name, __($a->type->name), [$a->currency->code ?? '', 'center'],
            [Num::isPositive($a->base) ? Num::money($a->base) : '0', 'money'],
            [Num::isNegative($a->base) ? Num::money(Num::neg($a->base)) : '0', 'money'],
        ])->all();
        [$f, $l] = $this->table($x, 5, ['Code', 'Account', 'Kind', 'Currency', 'Debit', 'Credit'], $rows);
        $r = $l + 1;
        $this->total($x, $r, 4, 6, 'Total', ['E' => ['SUM(E'.$f.':E'.$l.')', $d['debit']], 'F' => ['SUM(F'.$f.':F'.$l.')', $d['credit']]]);
        $x->set('A'.($r + 1), __('Difference'), 'label')->merge('A'.($r + 1).':D'.($r + 1), 'label');
        $x->formula('E'.($r + 1), 'E'.$r.'-F'.$r, Num::money(Num::sub($d['debit'], $d['credit'])), 'money_bold');
        $x->merge('E'.($r + 1).':F'.($r + 1), 'money_bold');
        $x->freezeAbove(6);
    }

    private function cash(): void
    {
        $d = $this->screen('cashFlow', ['from' => $this->from, 'to' => $this->to]);
        $x = $this->sheet('Cash flow', 'Money at the start, in, out and at the end, per cash box, bank and sarafi', [34, 12, 18, 18, 18, 18], $this->period());
        $rows = array_map(fn ($row) => [
            $row['account']->name, [$row['account']->currency->code, 'center'],
            [Num::money($row['opening']), 'money'], [$row['in'], 'money'], [$row['out'], 'money'], [Num::money($row['closing']), 'money_bold'],
        ], $d['rows']);
        [$f, $l] = $this->table($x, 5, ['Cash box, bank or sarafi', 'Currency', 'At the start', 'Money in', 'Money out', 'At the end'], $rows);
        $x->when('F'.$f.':F'.$l, 'F'.$f.'<0', 'bad');
        $r = $l + 3;
        $x->set('A'.($r - 1), __('Money in and out by kind of entry (:base)', ['base' => $this->base]), 'section')->merge('A'.($r - 1).':F'.($r - 1), 'section');
        $byType = $d['byType']->map(fn ($t) => [$d['typeNames'][$t->type] ?? __(ucfirst(str_replace('_', ' ', $t->type))), [Num::money($t->money_in), 'money'], [Num::money($t->money_out), 'money']])->all();
        [$f2, $l2] = $this->table($x, $r, ['Kind', 'Money in', 'Money out'], $byType);
        $this->total($x, $l2 + 1, 1, 3, 'Total', ['B' => ['SUM(B'.$f2.':B'.$l2.')', $this->sum($d['byType']->pluck('money_in'))], 'C' => ['SUM(C'.$f2.':C'.$l2.')', $this->sum($d['byType']->pluck('money_out'))]]);

        // in the main currency, as the books keep it
        $ids = collect($d['rows'])->map(fn ($row) => $row['account']->id)->all();
        $money = Num::money(collect(\App\Services\Ledger::balances($ids, null, $this->to))->reduce(fn ($s, $b) => Num::add($s, $b['base']), '0'));
        $this->figures['money'] = [__('Money in cash boxes and banks'), null, $money, true, 'Cash flow'];
    }

    private function sales(): void
    {
        $d = $this->screen('sales', ['from' => $this->from, 'to' => $this->to]);
        $x = $this->sheet('Sales', 'Sales by product and by customer, with cost, profit and margin', [14, 38, 14, 18, 18, 18, 12], $this->period(), true);
        $x->set('A5', __('By product'), 'section')->merge('A5:G5', 'section');
        $rows = $d['byItem']->map(fn ($i) => [[$i->code, 'center'], $i->name, [Num::qty($i->qty), 'qty'], [Num::money($i->amount), 'money'], [Num::money($i->cost), 'money'], null, null])->all();
        [$f, $l] = $this->table($x, 6, ['Code', 'Product', 'Quantity', 'Sales', 'Cost', 'Profit', 'Margin'], $rows);
        foreach (range($f, max($f, $l)) as $r) {
            if ($rows === []) {
                break;
            }
            $x->formula('F'.$r, 'D'.$r.'-E'.$r, null, 'money_bold');
            $x->formula('G'.$r, 'IF(D'.$r.'=0,0,F'.$r.'/D'.$r.')', null, 'pct');
        }
        $salesTotal = $this->sum($d['byItem']->pluck('amount'));
        $r = $l + 1;
        $this->total($x, $r, 3, 7, 'Total', [
            'D' => ['SUM(D'.$f.':D'.$l.')', $salesTotal], 'E' => ['SUM(E'.$f.':E'.$l.')', $this->sum($d['byItem']->pluck('cost'))],
            'F' => ['D'.$r.'-E'.$r, null], 'G' => ['IF(D'.$r.'=0,0,F'.$r.'/D'.$r.')', null, 'total_pct'],
        ]);
        $x->bars('D'.$f.':D'.$l);
        $x->when('G'.$f.':G'.$l, 'G'.$f.'<0', 'bad');
        $this->figure('sales', 'Sales', 'Sales', 'D'.$r, $salesTotal);

        $r += 3;
        $x->set('A'.($r - 1), __('By customer'), 'section')->merge('A'.($r - 1).':G'.($r - 1), 'section');
        $rows = $d['byCustomer']->map(fn ($c) => [$c->name, null, null, [Num::money($c->amount), 'money'], [Num::money($c->cost), 'money'], null, null])->all();
        [$f, $l] = $this->table($x, $r, ['Customer', '', '', 'Sales', 'Cost', 'Profit', 'Margin'], $rows);
        foreach (range($f, max($f, $l)) as $row) {
            if ($rows === []) {
                break;
            }
            $x->merge('A'.$row.':C'.$row, 'text');
            $x->formula('F'.$row, 'D'.$row.'-E'.$row, null, 'money_bold');
            $x->formula('G'.$row, 'IF(D'.$row.'=0,0,F'.$row.'/D'.$row.')', null, 'pct');
        }
        $x->merge('A'.$r.':C'.$r, 'head');
        $t = $l + 1;
        $this->total($x, $t, 3, 7, 'Total', [
            'D' => ['SUM(D'.$f.':D'.$l.')', $this->sum($d['byCustomer']->pluck('amount'))], 'E' => ['SUM(E'.$f.':E'.$l.')', $this->sum($d['byCustomer']->pluck('cost'))],
            'F' => ['D'.$t.'-E'.$t, null], 'G' => ['IF(D'.$t.'=0,0,F'.$t.'/D'.$t.')', null, 'total_pct'],
        ]);
        $x->bars('D'.$f.':D'.$l, 'FF34D399');
    }

    private function purchases(): void
    {
        $d = $this->screen('purchases', ['from' => $this->from, 'to' => $this->to]);
        $x = $this->sheet('Purchases', 'Purchases by item and by supplier', [14, 40, 16, 20], $this->period());
        $x->set('A5', __('By item'), 'section')->merge('A5:D5', 'section');
        [$f, $l] = $this->table($x, 6, ['Code', 'Item', 'Quantity', 'Amount'], $d['byItem']->map(fn ($i) => [[$i->code, 'center'], $i->name, [Num::qty($i->qty), 'qty'], [Num::money($i->amount), 'money']])->all());
        $total = $this->sum($d['byItem']->pluck('amount'));
        $r = $l + 1;
        $this->total($x, $r, 3, 4, 'Total', ['D' => ['SUM(D'.$f.':D'.$l.')', $total]]);
        $x->bars('D'.$f.':D'.$l, 'FFFBBF24');
        $this->figure('purchases', 'Purchases', 'Purchases', 'D'.$r, $total);

        $r += 3;
        $x->set('A'.($r - 1), __('By supplier'), 'section')->merge('A'.($r - 1).':D'.($r - 1), 'section');
        $rows = $d['bySupplier']->map(fn ($s) => [$s->name, null, null, [Num::money($s->amount), 'money']])->all();
        [$f, $l] = $this->table($x, $r, ['Supplier', '', '', 'Amount'], $rows);
        $x->merge('A'.$r.':C'.$r, 'head');
        foreach ($rows ? range($f, $l) : [] as $row) {
            $x->merge('A'.$row.':C'.$row, 'text');
        }
        $this->total($x, $l + 1, 3, 4, 'Total', ['D' => ['SUM(D'.$f.':D'.$l.')', $this->sum($d['bySupplier']->pluck('amount'))]]);
        $x->bars('D'.$f.':D'.$l, 'FFFBBF24');
    }

    private function owed(): void
    {
        $d = $this->screen('balances', ['to' => $this->to]);
        $x = $this->sheet('Who owes whom', 'Customers and others who owe us, and those we owe', [34, 18, 10, 18, 20], __('On :date', ['date' => fmt_date($this->to)]));
        $party = fn ($a) => [$a->name, __($a->type->name), [$a->currency->code, 'center'], [Num::money(abs((float) $a->own)), 'money'], [Num::money(abs((float) $a->base)), 'money_bold']];
        $x->set('A5', __('They owe us'), 'section')->merge('A5:E5', 'section');
        [$f, $l] = $this->table($x, 6, ['Name', 'Kind', 'Currency', 'Amount', 'In :base'], $d['owesUs']->map($party)->all());
        $owesUs = $this->sum($d['owesUs']->map(fn ($a) => Num::money(abs((float) $a->base))));
        $r = $l + 1;
        $this->total($x, $r, 4, 5, 'Total they owe us', ['E' => ['SUM(E'.$f.':E'.$l.')', $owesUs]]);
        $x->bars('E'.$f.':E'.$l, 'FF34D399');
        $this->figure('owes_us', 'They owe us', 'Who owes whom', 'E'.$r, $owesUs);

        $r += 3;
        $x->set('A'.($r - 1), __('We owe them'), 'section')->merge('A'.($r - 1).':E'.($r - 1), 'section');
        [$f, $l] = $this->table($x, $r, ['Name', 'Kind', 'Currency', 'Amount', 'In :base'], $d['weOwe']->map($party)->all());
        $weOwe = $this->sum($d['weOwe']->map(fn ($a) => Num::money(abs((float) $a->base))));
        $this->total($x, $l + 1, 4, 5, 'Total we owe', ['E' => ['SUM(E'.$f.':E'.$l.')', $weOwe]]);
        $x->bars('E'.$f.':E'.$l, 'FFF87171');
        $this->figure('we_owe', 'We owe', 'Who owes whom', 'E'.($l + 1), $weOwe);
        // headings say "In USD"
        $x->set('E6', __('In :base', ['base' => $this->base]), 'head')->set('E'.$r, __('In :base', ['base' => $this->base]), 'head');
    }

    private function stock(): void
    {
        $d = $this->screen('index', [], StockController::class);
        $value = Access::has($this->user, 'stock.value');
        $x = $this->sheet('Stock', 'What we have now in every warehouse'.($value ? ', and what it is worth' : ''), $value ? [14, 38, 16, 12, 14, 16, 18] : [14, 38, 16, 12, 14], __('On :date', ['date' => fmt_date(today_iso())]));
        $rows = array_map(fn ($row) => array_merge(
            [[$row['item']->code, 'center'], $row['item']->name, __($row['item']->type === 'raw' ? 'Raw material' : 'Product'), [$row['item']->unit->symbol ?: $row['item']->unit->name, 'center'], [$row['qty'], 'qty_bold']],
            $value ? [[Num::format($row['item']->avg_cost, 4, true), 'money'], [$row['value'], 'money']] : [],
        ), $d['rows']);
        $heads = array_merge(['Code', 'Item', 'Kind', 'Unit', 'In stock'], $value ? ['Average cost', 'Worth'] : []);
        [$f, $l] = $this->table($x, 5, $heads, $rows);
        foreach ($d['rows'] as $i => $row) {
            if ($row['low']) {
                $x->set('E'.($f + $i), $row['qty'], 'bad', number: true);
            }
        }
        if ($value) {
            $r = $l + 1;
            $this->total($x, $r, 6, 7, 'Total worth', ['G' => ['SUM(G'.$f.':G'.$l.')', Num::money($d['value'])]]);
            $x->bars('G'.$f.':G'.$l, 'FFA78BFA');
            $this->figure('stock', 'Stock value', 'Stock', 'G'.$r, Num::money($d['value']));
        }
        $noteRow = $l + ($value ? 3 : 2);
        $x->set('A'.$noteRow, __('Red: below the lowest stock set for the item.'), 'note')->merge('A'.$noteRow.':'.XlsxSheet::column(count($heads)).$noteRow, 'note');
        $x->freezeAbove(6);
    }

    private function production(): void
    {
        $cost = Access::has($this->user, 'production.cost');
        $batches = ProductionBatch::with(['item.unit', 'warehouse'])->where('status', 'posted')
            ->whereDate('date', '>=', $this->from)->whereDate('date', '<=', $this->to)->orderBy('date')->orderBy('id')->get();
        $x = $this->sheet('Production', 'Batches made in the period'.($cost ? ', with their cost' : ''), $cost ? [16, 12, 34, 14, 12, 14, 16, 16] : [16, 12, 34, 14, 12, 14], $this->period(), true);
        $rows = $batches->map(fn ($b) => array_merge(
            [[$b->number, 'center'], [fmt_date($b->date), 'date'], $b->item->name, [$b->batch_no, 'center'], [__(ucfirst($b->qc_status)), 'center'], [Num::qty($b->qty), 'qty_bold']],
            $cost ? [[Num::format($b->unit_cost, 4, true), 'money'], [Num::money($b->cost_base), 'money']] : [],
        ))->all();
        $heads = array_merge(['Batch', 'Date', 'Product', 'Batch no.', 'Lab', 'Quantity'], $cost ? ['Cost of one', 'Cost'] : []);
        [$f, $l] = $this->table($x, 5, $heads, $rows);
        $r = $l + 1;
        $sums = ['F' => ['SUM(F'.$f.':F'.$l.')', Num::qty($batches->reduce(fn ($s, $b) => Num::add($s, $b->qty), '0')), 'total_num']];
        if ($cost) {
            $sums['H'] = ['SUM(H'.$f.':H'.$l.')', $this->sum($batches->pluck('cost_base'))];
        }
        $this->total($x, $r, 5, $cost ? 8 : 6, 'Total', $sums);
        foreach ($batches->values() as $i => $b) {
            $x->set('E'.($f + $i), __(ucfirst($b->qc_status)), match ($b->qc_status) { 'passed' => 'good', 'failed' => 'bad', default => 'center' });
        }
        $this->figure('batches', 'Batches made', 'Production', 'A'.$r, (string) $batches->count(), false);
        $x->formula('A'.$r, 'COUNTA(A'.$f.':A'.$l.')&" '.str_replace('"', '""', __('batches')).'"', $batches->count().' '.__('batches'), 'total_label', text: true);
        $x->freezeAbove(6);
    }

    private function transactions(): void
    {
        $limit = 20000;
        $query = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_lines.is_void', false)->whereBetween('journal_lines.date', [$this->from, $this->to]);
        $count = (clone $query)->count();
        $lines = $query->orderBy('journal_lines.date')->orderBy('journal_lines.journal_entry_id')->orderBy('journal_lines.id')->limit($limit)
            ->get(['journal_lines.date', 'journal_entries.number', 'journal_entries.type', 'journal_entries.description', 'accounts.code', 'accounts.name', 'journal_lines.base_debit', 'journal_lines.base_credit']);
        $modules = collect(ReportController::MODULES)->map(fn ($m) => __($m[0]));
        $x = $this->sheet('Transactions', 'Every line of every entry in the period, with its module', [12, 14, 16, 14, 30, 36, 16, 16], $this->period(), true);
        $rows = $lines->map(fn ($l) => [
            [fmt_date($l->date), 'date'], [$l->number, 'center'], $modules[ReportController::moduleOf($l->type)] ?? '', [$l->code, 'center'], $l->name, (string) $l->description,
            [Num::money($l->base_debit), 'money'], [Num::money($l->base_credit), 'money'],
        ])->all();
        [$f, $l] = $this->table($x, 5, ['Date', 'Entry', 'Module', 'Code', 'Account', 'Description', 'Debit', 'Credit'], $rows);
        $this->total($x, $l + 1, 6, 8, 'Total', ['G' => ['SUM(G'.$f.':G'.$l.')', $this->sum($lines->pluck('base_debit'))], 'H' => ['SUM(H'.$f.':H'.$l.')', $this->sum($lines->pluck('base_credit'))]]);
        if ($count > $limit) {
            $x->set('A'.($l + 3), __('Only the first :n of :total lines are here. Choose a shorter period for the rest.', ['n' => number_format($limit), 'total' => number_format($count)]), 'note');
        }
        $x->freezeAbove(6);
    }

    /**
     * One sheet for one kind of account: a summary of every account (each name opens its statement below),
     * then the statement of each account with its opening balance, every line and a running balance
     * that is a live formula. Amounts in the account's own currency; the summary also has the main currency.
     */
    private function statements(string $type, string $title, string $about): void
    {
        $accounts = \App\Models\Account::ofType($type)->with(['currency', 'type'])->orderBy('name')->orderBy('currency_id')->get();
        if ($accounts->isEmpty()) {
            return;
        }
        $ids = $accounts->pluck('id')->all();
        $dayBefore = \Carbon\CarbonImmutable::parse($this->from)->subDay()->toDateString();
        $opening = \App\Services\Ledger::balances($ids, null, $dayBefore);
        $closing = \App\Services\Ledger::balances($ids, null, $this->to);
        $room = max(0, self::STATEMENT_LINES - $this->statementLines);
        $lines = \App\Models\JournalLine::with('entry:id,number,type,description,reference')->whereIn('account_id', $ids)->where('is_void', false)
            ->whereDate('date', '>=', $this->from)->whereDate('date', '<=', $this->to)
            ->orderBy('date')->orderBy('id')->limit($room + 1)
            ->get(['id', 'journal_entry_id', 'account_id', 'date', 'debit', 'credit', 'memo'])->groupBy('account_id');
        $cut = $lines->flatten()->count() > $room;
        $this->statementLines += min($room, $lines->flatten()->count());

        // only accounts with a balance or a movement in the period
        $accounts = $accounts->filter(fn ($a) => isset($lines[$a->id]) || ! Num::isZero($opening[$a->id]['own'] ?? 0) || ! Num::isZero($closing[$a->id]['own'] ?? 0))->values();
        $kind = $accounts->first()?->type ?? \App\Models\AccountType::where('key', $type)->first();
        [$in, $out] = match (true) {
            (bool) $kind?->is_money => ['In', 'Out'],
            $type === 'shareholder' => ['Took out', 'Put in'],
            $type === 'employee' => ['Paid to them', 'Due to them'],
            (bool) $kind?->is_party => ['We gave', 'We received'],
            default => ['Debit', 'Credit'],
        };

        $x = $this->sheet($title, $about, [12, 14, 16, 36, 14, 16, 16, 18, 16], $this->period(), true);
        $sheet = __($title);
        $x->set('A5', __('Summary'), 'section')->merge('A5:I5', 'section');
        $heads = ['#', 'Code', 'Currency', 'Name', 'At the start', $in, $out, 'At the end', 'At the end (:base)'];
        foreach ($heads as $i => $head) {
            $x->set(XlsxSheet::column($i + 1).'6', __($head, ['base' => $this->base]), 'head');
        }
        $x->height(6, 30);
        $first = 7;
        $summaryRow = [];
        foreach ($accounts as $n => $a) {
            $summaryRow[$a->id] = $first + $n;
        }
        $last = $first + max(count($accounts), 1) - 1;
        if ($accounts->isEmpty()) {
            $x->set('A7', __('Nothing in this period.'), 'muted')->merge('A7:I7', 'muted');
        }

        // the statements, below the summary
        $r = $last + 3;
        $x->set('A'.($r - 1), __('Statements'), 'section')->merge('A'.($r - 1).':I'.($r - 1), 'section');
        $blocks = [];
        foreach ($accounts as $a) {
            $own = $a->currency->code;
            $start = $r;
            $x->set('A'.$r, $a->name.($a->code ? '  ·  '.$a->code : '').'  ·  '.$own, 'subtitle')->merge('A'.$r.':H'.$r, 'subtitle');
            $x->set('I'.$r, '↑ '.__('Summary'), 'back')->link('I'.$r, $sheet, 'A5', __('Back to the summary'));
            $x->height($r, 22);
            $r++;
            foreach (['Date', 'Entry', 'Kind', 'Description', 'Reference', $in, $out, 'Balance', ''] as $i => $head) {
                $x->set(XlsxSheet::column($i + 1).$r, $head === '' ? null : __($head), 'head');
            }
            $x->height($r, 24);
            $r++;
            $x->set('A'.$r, null, 'muted')->set('B'.$r, null, 'muted')->set('C'.$r, null, 'muted');
            $x->set('D'.$r, __('Balance at the start'), 'text_bold')->set('E'.$r, null, 'muted')->set('F'.$r, null, 'muted')->set('G'.$r, null, 'muted');
            $x->set('H'.$r, $opening[$a->id]['own'] ?? '0', 'money_bold', number: true);
            $openingRow = $r;
            $r++;
            $firstLine = $r;
            $running = $opening[$a->id]['own'] ?? '0';
            foreach ($lines[$a->id] ?? [] as $line) {
                $running = Num::money(Num::add($running, Num::sub($line->debit, $line->credit)));
                $meta = \App\Support\EntryType::meta($line->entry?->type);
                $x->set('A'.$r, fmt_date($line->date), 'date');
                $x->set('B'.$r, $line->entry?->number, 'center');
                $x->set('C'.$r, $meta['label'] ?? ($meta[0] ?? ''), 'text');
                $x->set('D'.$r, $line->memo ?: (string) $line->entry?->description, 'text');
                $x->set('E'.$r, $line->entry?->reference, 'center');
                $x->set('F'.$r, Num::money($line->debit), 'money', number: true);
                $x->set('G'.$r, Num::money($line->credit), 'money', number: true);
                $x->formula('H'.$r, 'H'.($r - 1).'+F'.$r.'-G'.$r, $running, 'money_bold');
                $x->set('I'.$r, null, 'text');
                $r++;
            }
            $lastLine = $r - 1;
            $hasLines = $lastLine >= $firstLine;
            $this->total($x, $r, 5, 9, 'Total and balance at the end', [
                'F' => [$hasLines ? 'SUM(F'.$firstLine.':F'.$lastLine.')' : '0', $this->sum(($lines[$a->id] ?? collect())->pluck('debit'))],
                'G' => [$hasLines ? 'SUM(G'.$firstLine.':G'.$lastLine.')' : '0', $this->sum(($lines[$a->id] ?? collect())->pluck('credit'))],
                'H' => ['H'.$openingRow.'+F'.$r.'-G'.$r, $running],
            ]);
            $x->when('H'.$openingRow.':H'.$r, 'H'.$openingRow.'<0', 'bad');
            $blocks[$a->id] = [$start, $openingRow, $r];
            $r += 3;
        }
        if ($cut) {
            $x->set('A'.$r, __('Only the first :n lines of all statements are in this file. Choose a shorter period for the rest.', ['n' => number_format(self::STATEMENT_LINES)]), 'note')->merge('A'.$r.':I'.$r, 'note');
        }

        // the summary, now that every statement has its place: each name opens its statement
        foreach ($accounts as $n => $a) {
            $row = $summaryRow[$a->id];
            [$start, $openingRow, $totalRow] = $blocks[$a->id];
            $x->set('A'.$row, $n + 1, 'center', number: true);
            $x->set('B'.$row, $a->code, 'center');
            $x->set('C'.$row, $a->currency->code, 'center');
            $x->set('D'.$row, $a->name, 'link_box')->link('D'.$row, $sheet, 'A'.$start, __('Open the statement'));
            $x->formula('E'.$row, 'H'.$openingRow, $opening[$a->id]['own'] ?? '0', 'money');
            $x->formula('F'.$row, 'F'.$totalRow, $this->sum(($lines[$a->id] ?? collect())->pluck('debit')), 'money');
            $x->formula('G'.$row, 'G'.$totalRow, $this->sum(($lines[$a->id] ?? collect())->pluck('credit')), 'money');
            $x->formula('H'.$row, 'H'.$totalRow, $closing[$a->id]['own'] ?? '0', 'money_bold');
            $x->set('I'.$row, $closing[$a->id]['base'] ?? '0', 'money', number: true);
            $x->height($row, 18);
        }
        if ($accounts->isNotEmpty()) {
            $baseTotal = $this->sum(collect($accounts)->map(fn ($a) => $closing[$a->id]['base'] ?? '0'));
            $this->total($x, $last + 1, 8, 9, 'Total (:base)', ['I' => ['SUM(I'.$first.':I'.$last.')', $baseTotal]]);
            $x->set('A'.($last + 1), __('Total (:base)', ['base' => $this->base]), 'total_label');
            $x->bars('I'.$first.':I'.$last, 'FF60A5FA');
            $x->when('H'.$first.':H'.$last, 'H'.$first.'<0', 'bad');
        }
        $x->freezeAbove(7);
    }

    // ------------------------------------------------------------------ the first sheet

    private function overview(): XlsxSheet
    {
        $x = new XlsxSheet(__(self::OVERVIEW), $this->rtl, false);
        $x->widths([5, 20, 20, 20, 20, 20, 20, 20, 20]);
        $x->set('A1', __('Enterprise report'), 'title')->merge('A1:I1', 'title')->height(1, 40);
        $x->set('A2', $this->company.'  ·  '.$this->period().'  ·  '.__('Amounts in :base', ['base' => $this->base]), 'subtitle')->merge('A2:I2', 'subtitle')->height(2, 22);
        $x->set('A3', __('Made on :date by :name', ['date' => fmt_date(today_iso()).' '.now()->format('H:i'), 'name' => $this->user->name]), 'note')->merge('A3:I3', 'note');

        // key figures: four tiles a row (label, figure, link to its sheet)
        $r = 5;
        $x->set('A'.$r, __('Key figures'), 'section')->merge('A'.$r.':I'.$r, 'section');
        $r += 1;
        $tiles = array_values($this->figures);
        foreach (array_chunk($tiles, 4) as $row) {
            foreach ($row as $i => [$label, $ref, $value, $money, $sheet]) {
                $from = XlsxSheet::column(2 + $i * 2);
                $to = XlsxSheet::column(3 + $i * 2);
                $x->set($from.$r, __($label), 'kpi_label')->merge($from.$r.':'.$to.$r, 'kpi_label');
                if ($ref) {
                    $x->formula($from.($r + 1), $ref, $value, $money ? 'kpi_money' : 'kpi_num');
                } else {
                    $x->set($from.($r + 1), $value, $money ? 'kpi_money' : 'kpi_num', number: true);
                }
                $x->merge($from.($r + 1).':'.$to.($r + 1), $money ? 'kpi_money' : 'kpi_num');
                $x->set($from.($r + 2), __('Open :sheet', ['sheet' => __($sheet)]).' →', 'link')->link($from.($r + 2), __($sheet), 'A1');
            }
            $x->height($r, 20)->height($r + 1, 34)->height($r + 2, 18);
            $r += 4;
        }
        if (! $tiles) {
            $x->set('B'.$r, __('Your permissions show no report figures.'), 'note');
            $r += 2;
        }

        // contents
        $x->set('A'.$r, __('Contents'), 'section')->merge('A'.$r.':I'.$r, 'section');
        $r++;
        $x->set('A'.$r, '#', 'head');
        $x->set('B'.$r, __('Sheet'), 'head')->merge('B'.$r.':C'.$r, 'head');
        $x->set('D'.$r, __('What it shows'), 'head')->merge('D'.$r.':I'.$r, 'head');
        $x->height($r, 24);
        $n = 0;
        foreach ($this->sheets as $title => [$sheet, $about]) {
            if ($n === count(array_filter(array_keys($this->sheets), fn ($t) => ! in_array($t, array_column(self::STATEMENTS, 0), true))) && in_array($title, array_column(self::STATEMENTS, 0), true)) {
                $r++;
                $x->set('A'.$r, __('Statements'), 'label')->merge('A'.$r.':I'.$r, 'label');
            }
            $r++;
            $n++;
            $x->set('A'.$r, $n, 'center', number: true);
            $x->set('B'.$r, __($title), 'link_box')->merge('B'.$r.':C'.$r, 'link_box')->link('B'.$r, __($title), 'A1', __($about));
            $x->set('D'.$r, __($about), 'text')->merge('D'.$r.':I'.$r, 'text');
            $x->height($r, 20);
        }
        $r += 2;
        $x->set('A'.$r, __('Click a sheet name, or a key figure, to open it. Each sheet has a link back here. Figures are worked out by the system from the books; totals in the sheets are live formulas.'), 'note')->merge('A'.$r.':I'.$r, 'note')->height($r, 30);

        return $x;
    }
}
