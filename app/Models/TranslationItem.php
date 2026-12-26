<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TranslationItem extends Model
{
    protected $fillable = [
        'batch_id',
        'image_id',
        'target_locale',
        'source_locale',
        'source_headline',
        'source_description',
        'translated_headline',
        'translated_description',
        'status',
        'error',
        'attempts',
        'translated_at',
        'applied_at',
    ];

    protected $casts = [
        'translated_at' => 'datetime',
        'applied_at'    => 'datetime',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(TranslationBatch::class, 'batch_id');
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }
}
