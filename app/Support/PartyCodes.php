<?php

namespace App\Support;

use App\Models\Account;
use App\Models\AccountType;

/**
 * Codes people use for a customer, such as CUS001. The user may type one; when it is left empty
 * the system gives the next free number. One customer keeps one code in every currency.
 * (The chart of accounts code, 1200-001-AFN, is a different thing: see AccountCodes.)
 */
class PartyCodes
{
    /** Kinds of account that have such a code, and how their codes start. */
    public const PREFIXES = ['customer' => 'CUS'];

    public static function prefixFor(Account $account): ?string
    {
        return self::PREFIXES[AccountType::whereKey($account->account_type_id)->value('key')] ?? null;
    }

    /** CUS001-style code for an account that has none: the code of the same name in another currency, or the next number. */
    public static function for(Account $account): ?string
    {
        $prefix = self::prefixFor($account);
        if (! $prefix) {
            return null;
        }

        return self::ofSameName($account) ?? self::next($prefix);
    }

    /** The code the same customer already has in another currency. */
    public static function ofSameName(Account $account): ?string
    {
        $holder = AccountCodes::holder((string) $account->name);
        foreach (Account::withoutGlobalScopes()->where('account_type_id', $account->account_type_id)->whereNotNull('party_code')
            ->when($account->exists, fn ($q) => $q->whereKeyNot($account->id))->get(['name', 'party_code']) as $other) {
            if (AccountCodes::holder($other->name) === $holder) {
                return $other->party_code;
            }
        }

        return null;
    }

    /** The next free code: CUS001, CUS002 ... (CUS1000 after CUS999). */
    public static function next(string $prefix): string
    {
        $highest = 0;
        foreach (Account::withoutGlobalScopes()->where('party_code', 'like', $prefix.'%')->pluck('party_code') as $code) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/i', $code, $found)) {
                $highest = max($highest, (int) $found[1]);
            }
        }

        return $prefix.str_pad((string) ($highest + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Is this code already used by another customer (another name)? */
    public static function usedByAnother(string $code, Account $account): bool
    {
        $holder = AccountCodes::holder((string) $account->name);

        return Account::withoutGlobalScopes()->where('account_type_id', $account->account_type_id)->where('party_code', $code)
            ->when($account->exists, fn ($q) => $q->whereKeyNot($account->id))->get(['name'])
            ->contains(fn (Account $other) => AccountCodes::holder($other->name) !== $holder);
    }

    /** Codes are kept in capitals without spaces at the ends: " cus007 " becomes "CUS007". */
    public static function clean(?string $code): ?string
    {
        $code = mb_strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }
}
