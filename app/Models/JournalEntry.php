<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{

    protected static function booted(): void
    {
        // what touches a supplier the signed-in person may not see is not there for them (App\Support\SupplierPrivacy)
        static::addGlobalScope('supplier_kind', fn ($query) => \App\Support\SupplierPrivacy::entries($query));
    }
    protected $guarded = [];

    protected $casts = ['date' => 'date:Y-m-d', 'voided_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** The photo or scan of the paper receipt kept with a money entry (Money in / Money out / Expense). */
    public function receiptFile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Attachment::class, 'subject_id')->where('subject_type', 'JournalEntry')->latestOfMany();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    public function auditLabel(): string
    {
        return $this->number;
    }
}
