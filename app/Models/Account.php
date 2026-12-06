<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use Audited;

    protected $guarded = [];

    protected $casts = ['meta' => 'array', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        // suppliers of a kind the signed-in person may not see are not there for them (App\Support\SupplierPrivacy)
        static::addGlobalScope('supplier_kind', fn ($query) => \App\Support\SupplierPrivacy::accounts($query));
        static::saving(function (Account $account) {
            if ($account->supplier_kind === null && ! $account->system_key && $account->account_type_id
                && $account->account_type_id === AccountType::where('key', 'supplier')->value('id')) {
                // the kind the person adding it may see (internal when they may see both)
                $account->supplier_kind = \App\Support\Access::supplierKinds()[0] ?? 'internal';
            }
        });

        // every account gets its chart of accounts code by itself (see App\Support\AccountCodes)
        static::creating(function (Account $account) {
            if (blank($account->code)) {
                $account->code = \App\Support\AccountCodes::for($account);
            }
        });

        // a customer code (CUS001): the one typed, otherwise the same customer's code in another currency, otherwise the next number
        static::saving(function (Account $account) {
            $account->party_code = \App\Support\PartyCodes::clean($account->party_code);
            if ($account->party_code === null && ! $account->system_key && \App\Support\PartyCodes::prefixFor($account)) {
                $account->party_code = \App\Support\PartyCodes::for($account);
            }
        });
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(AccountType::class, 'account_type_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** The account the system itself posts to: Account::system('sales'). */
    public static function system(string $key): self
    {
        static $cache = [];

        return $cache[$key] ??= static::where('system_key', $key)->firstOrFail();
    }

    /** Accounts of one kind, e.g. Account::ofType('customer'). */
    public function scopeOfType($query, string|array $keys)
    {
        return $query->whereHas('type', fn ($q) => $q->whereIn('key', (array) $keys));
    }

    /** Cash boxes, banks and sarafis: accounts money can be paid from or received in. */
    public function scopeMoney($query)
    {
        return $query->whereHas('type', fn ($q) => $q->where('is_money', true));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function metaValue(string $key, mixed $default = null): mixed
    {
        return $this->meta[$key] ?? $default;
    }

    /**
     * A balance in plain words. Positive means debit (they owe us / we have),
     * negative means credit (we owe them).
     */
    public function describeBalance(mixed $balance): string
    {
        $code = $this->currency?->code ?? '';
        if (\App\Support\Num::isZero($balance)) {
            return '0.00 '.$code;
        }
        $amount = \App\Support\Num::format(\App\Support\Num::abs($balance), 2).' '.$code;
        $words = $this->balanceWords($balance);
        if ($words !== '' || $this->type?->is_money || $this->type?->is_party || $this->type?->key === 'shareholder') {
            return $amount.($words !== '' ? ' · '.$words : '');
        }

        return (\App\Support\Num::isPositive($balance) ? '' : '-').$amount;
    }

    /** What a balance means in plain words: "owes us", "we owe" ... Empty when there is nothing to say. */
    public function balanceWords(mixed $balance): string
    {
        if (\App\Support\Num::isZero($balance)) {
            return '';
        }
        $positive = \App\Support\Num::isPositive($balance);
        $type = $this->type;

        if ($type?->is_money) {
            return $positive ? '' : __('we owe');
        }
        if ($type?->key === 'shareholder') {
            return $positive ? __('owes the company') : __('capital');
        }
        if ($type?->is_party) {
            return $positive ? __('owes us') : __('we owe');
        }

        return '';
    }

    /**
     * The colour of a balance: "due" (they owe us, green), "owe" (we owe them, red),
     * "capital" (owners' money, blue), "zero" or "plain".
     */
    public function balanceTone(mixed $balance): string
    {
        if (\App\Support\Num::isZero($balance)) {
            return 'zero';
        }
        $positive = \App\Support\Num::isPositive($balance);
        $type = $this->type;

        if ($type?->key === 'shareholder') {
            return $positive ? 'due' : 'capital';
        }
        if ($type?->is_money || $type?->is_party) {
            return $positive ? 'due' : 'owe';
        }

        return 'plain';
    }

    /** A balance ready for the page: the amount in its colour with a small label ("owes us", "we owe"). */
    public function balanceHtml(mixed $balance): \Illuminate\Support\HtmlString
    {
        $tone = $this->balanceTone($balance);
        $words = $this->balanceWords($balance);
        $code = $this->currency?->code ?? '';
        $plain = $tone === 'plain';
        $amount = $plain ? \App\Support\Num::format($balance, 2) : \App\Support\Num::format(\App\Support\Num::abs($balance), 2);

        return new \Illuminate\Support\HtmlString(
            '<span class="bal bal-'.$tone.'"><span class="bal-amount">'.e(trim($amount.' '.$code)).'</span>'
            .($words !== '' ? '<span class="bal-tag">'.e($words).'</span>' : '').'</span>'
        );
    }

    /** First letters of the name, for the round badge on a statement. */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $word) => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: '?';
    }

    /** Name with currency, as shown in pick lists. */
    public function label(): string
    {
        return $this->name.' ('.($this->currency?->code ?? '').')';
    }
}
