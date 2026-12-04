<?php

namespace App\Exports;

use App\Models\Recipe;
use App\Support\Num;
use App\Support\XlsxSheet;

/**
 * The materials check as a designed Excel sheet: a title band, the batch details, one row per raw material
 * with live formulas, short rows in red, totals and an A4 landscape print setup.
 * The yellow box is the quantity: type another number and every row is worked out again.
 */
class MaterialsCheckXlsx
{
    /**
     * @param  list<array{item: \App\Models\Item, needed: string, have: string, enough: bool, short: string, short_cost: string}>  $rows
     */
    public static function build(Recipe $recipe, string $qty, string $warehouse, array $rows, ?string $canMake, string $water, string $base): string
    {
        $x = new XlsxSheet(__('Materials Check'), text_dir() === 'rtl');
        $x->widths([6, 22, 36, 9, 12, 14, 14, 13, 14, 15, 13]);
        $q = fn (string $text) => str_replace('"', '""', $text);
        $product = $recipe->item;
        $productUnit = $product->unit?->name ?? '';
        $today = fmt_date(today_iso());
        $company = setting('company_name') ?: config('app.name');

        // title and the line under it
        $x->set('A1', __('Materials Check'), 'title')->merge('A1:K1', 'title')->height(1, 34);
        $x->set('A2', $company.'  ·  '.$product->label().'  ·  '.$today, 'subtitle')->merge('A2:K2', 'subtitle')->height(2, 20);
        $x->set('A3', null)->height(3, 8);

        $first = 10;
        $last = $first + max(count($rows), 1) - 1;
        $shortRange = 'H'.$first.':H'.$last;

        // the batch: product, quantity (the yellow box), warehouse, what the stock is enough for
        $label = fn (string $ref, string $range, string $text) => $x->set($ref, $text, 'label')->merge($range, 'label');
        $label('A4', 'A4:B4', __('Product'));
        $x->set('C4', $product->label(), 'value')->merge('C4:F4', 'value');
        $label('G4', 'G4:H4', __('Raw materials from'));
        $x->set('I4', $warehouse, 'value')->merge('I4:K4', 'value');

        $label('A5', 'A5:B5', __('How many to make?'));
        $x->set('C5', Num::qty($qty), 'input', number: true);
        $x->set('D5', $productUnit.'  '.(text_dir() === 'rtl' ? '→' : '←').'  '.__('Type another quantity here'), 'note')->merge('D5:F5', 'note');
        $label('G5', 'G5:H5', __('Date'));
        $x->set('I5', $today, 'value')->merge('I5:K5', 'value');

        $label('A6', 'A6:B6', __('Stock is enough for'));
        $x->set('C6', $canMake, 'value_num', number: true);
        $x->set('D6', $productUnit, 'value')->merge('D6:F6', 'value');
        $label('G6', 'G6:H6', __('Materials short'));
        $shortNow = collect($rows)->where('enough', false)->count();
        $x->formula('I6', 'COUNTIF('.$shortRange.',">0")&" / '.count($rows).'"', $shortNow.' / '.count($rows), 'value', text: true)->merge('I6:K6', 'value');

        $label('A7', 'A7:B7', __('Cost of what is short (:base)', ['base' => $base]));
        $totalShort = Num::money(collect($rows)->reduce(fn ($sum, $row) => Num::add($sum, $row['short_cost']), '0'));
        $x->formula('C7', 'SUM(J'.$first.':J'.$last.')', $totalShort, 'value_money')->merge('C7:F7', 'value_money');
        $label('G7', 'G7:H7', __('Status'));
        $ok = __('Everything is in stock');
        $buy = __('Buy or transfer the short materials first');
        $x->formula('I7', 'IF(COUNTIF('.$shortRange.',">0")>0,"'.$q($buy).'","'.$q($ok).'")', $shortNow ? $buy : $ok, 'value', text: true)->merge('I7:K7', 'value');
        foreach ([4, 5, 6, 7] as $r) {
            $x->height($r, 21);
        }
        $x->set('A8', null)->height(8, 10);

        // the table
        $heads = ['#', __('Code'), __('Raw material or packing'), __('Unit'), __('Per one'), __('Needed'), __('In stock'), __('Short'),
            __('Average cost (:base)', ['base' => $base]), __('Cost of short (:base)', ['base' => $base]), __('Status')];
        foreach ($heads as $i => $text) {
            $x->set(XlsxSheet::column($i + 1).'9', $text, 'head');
        }
        $x->height(9, 32);

        $shortText = __('Short');
        $enoughText = __('Enough');
        foreach (array_values($rows) as $n => $row) {
            $r = $first + $n;
            $item = $row['item'];
            $perOne = Num::qty($recipe->lines->firstWhere('item_id', $item->id)?->qty ?? '0');
            $x->set('A'.$r, $n + 1, 'center', number: true);
            $x->set('B'.$r, $item->code, 'center');
            $x->set('C'.$r, $item->name.($item->packing ? ' · '.$item->packing : ''), 'text');
            $x->set('D'.$r, $item->unit->symbol ?: $item->unit->name, 'center');
            $x->set('E'.$r, $perOne, 'qty', number: true);
            $x->formula('F'.$r, 'E'.$r.'*$C$5', $row['needed'], 'qty_bold');
            $x->set('G'.$r, Num::qty($row['have']), 'qty', number: true);
            $x->formula('H'.$r, 'MAX(0,F'.$r.'-G'.$r.')', $row['short'], 'qty_bold');
            $x->set('I'.$r, Num::money($item->avg_cost), 'money', number: true);
            $x->formula('J'.$r, 'ROUND(H'.$r.'*I'.$r.',2)', $row['short_cost'], 'money');
            $x->formula('K'.$r, 'IF(H'.$r.'>0,"'.$q($shortText).'","'.$q($enoughText).'")', $row['enough'] ? $enoughText : $shortText, $row['enough'] ? 'good' : 'bad', text: true);
            $x->height($r, 20);
        }

        // status colours follow the formulas, so they change with the quantity too
        $x->when('K'.$first.':K'.$last, '$H'.$first.'>0', 'bad');
        $x->when('K'.$first.':K'.$last, '$H'.$first.'<=0', 'good');
        $x->when('A'.$first.':J'.$last, '$H'.$first.'>0', 'bad_row');

        $r = $last + 1;
        if (Num::isPositive($water)) {
            $x->set('A'.$r, null, 'muted');
            $x->set('B'.$r, null, 'muted');
            $x->set('C'.$r, __('Water (not kept in stock)'), 'muted');
            $x->set('D'.$r, 'kg', 'muted');
            $x->set('E'.$r, Num::qty($recipe->water()), 'muted_qty', number: true);
            $x->formula('F'.$r, 'E'.$r.'*$C$5', $water, 'muted_qty');
            foreach (['G', 'H', 'I', 'J', 'K'] as $c) {
                $x->set($c.$r, null, 'muted');
            }
            $x->height($r, 20);
            $r++;
        }

        $x->set('A'.$r, __('Total cost of what is short (:base)', ['base' => $base]), 'total_label')->merge('A'.$r.':I'.$r, 'total_label');
        $x->formula('J'.$r, 'SUM(J'.$first.':J'.$last.')', $totalShort, 'total_money');
        $x->set('K'.$r, null, 'total_blank');
        $x->height($r, 22);

        $r += 2;
        $x->set('A'.$r, __('Needed = per one × how many to make. In stock is the stock of :warehouse on :date. Costs are at average cost in :base.', ['warehouse' => $warehouse, 'date' => $today, 'base' => $base]), 'note')
            ->merge('A'.$r.':K'.$r, 'note')->height($r, 28);

        $x->freezeAbove($first);

        return $x->bytes();
    }
}
