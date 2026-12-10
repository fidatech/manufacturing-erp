<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabTest extends Model
{
    use Audited;

    protected $guarded = [];

    /** The three kinds of test: only a final product test decides the quality status of a production batch. */
    public const TYPES = [
        'raw' => 'Raw Material Test',
        'semi' => 'Semi Final Product Test',
        'product' => 'Final Product Test',
    ];

    /** The address word of each kind's own form: lab/raw-material/create ... */
    public const FORMS = ['raw' => 'raw-material', 'semi' => 'semi-final', 'product' => 'final-product'];

    public function typeName(): string
    {
        return __(self::TYPES[$this->subject] ?? 'Final Product Test');
    }

    protected $casts = ['date' => 'date:Y-m-d', 'results' => 'array'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }
}
