<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TranslationBatch extends Model
{
    protected $fillable = [
        'source_locale',
        'target_locales',
        'include_existing',
        'auto_apply',
        'status',
        'total_items',
        'created_by',
        'started_at',
        'paused_at',
        'completed_at',
    ];

    protected $casts = [
        'target_locales'   => 'array',
        'include_existing' => 'boolean',
        'auto_apply'       => 'boolean',
        'started_at'       => 'datetime',
        'paused_at'        => 'datetime',
        'completed_at'     => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(TranslationItem::class, 'batch_id');
    }

    public function counts(): array
    {
        $rows = $this->items()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->toArray();

        $counts = [
            'total'      => array_sum($rows),
            'pending'    => (int) ($rows['pending'] ?? 0),
            'processing' => (int) ($rows['processing'] ?? 0),
            'translated' => (int) ($rows['translated'] ?? 0),
            'applied'    => (int) ($rows['applied'] ?? 0),
            'failed'     => (int) ($rows['failed'] ?? 0),
            'skipped'    => (int) ($rows['skipped'] ?? 0),
        ];

        return $counts;
    }
}
