<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Suppliers are internal or external, and a person may be allowed to see one kind, the other or both
 * (permissions supplier.internal and supplier.external). A supplier they may not see is left out
 * everywhere: the supplier lists and statements, the supplier boxes of every form, purchases,
 * money paid or received (the whole entry) and the reports. Totals of the books stay whole.
 */
class SupplierPrivacy
{
    /** Suppliers the signed-in person may not see, as a subquery of ids; null when they see them all. */
    public static function hidden(): ?\Closure
    {
        $kinds = Access::supplierKinds();
        if ($kinds === null) {
            return null;
        }

        return function (QueryBuilder $q) use ($kinds) {
            $q->from('accounts as hidden_suppliers')->select('hidden_suppliers.id')
                ->whereIn('hidden_suppliers.account_type_id', fn ($t) => $t->from('account_types')->select('id')->where('key', 'supplier'))
                ->where(fn ($k) => $kinds
                    ? $k->whereNotIn(DB::raw("COALESCE(hidden_suppliers.supplier_kind, 'internal')"), $kinds)
                    : $k->whereRaw('1 = 1'));
        };
    }

    /** Accounts: leave out the suppliers the person may not see. */
    public static function accounts(Builder $query): void
    {
        if ($hidden = self::hidden()) {
            $query->whereNotIn($query->getModel()->qualifyColumn('id'), $hidden);
        }
    }

    /** Anything with a supplier_id column (purchases), Eloquent or a plain query. */
    public static function bySupplier(Builder|QueryBuilder $query, string $column = 'supplier_id'): void
    {
        if ($hidden = self::hidden()) {
            $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $hidden));
        }
    }

    /** Journal entries: leave out every entry that touches a supplier the person may not see. */
    public static function entries(Builder|QueryBuilder $query, string $table = 'journal_entries'): void
    {
        if ($hidden = self::hidden()) {
            $query->whereNotExists(fn ($q) => $q->from('journal_lines as private_lines')->selectRaw('1')
                ->whereColumn('private_lines.journal_entry_id', $table.'.id')->whereIn('private_lines.account_id', $hidden));
        }
    }
}
